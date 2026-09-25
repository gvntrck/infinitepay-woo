<?php
/**
 * Handler do webhook InfinitePay (fonte da verdade para baixa automática).
 *
 * Endpoint: home_url('/?wc-api=wc_gateway_infinitepay_webhook')
 * Hook: woocommerce_api_wc_gateway_infinitepay_webhook
 *
 * Payload esperado:
 * { invoice_slug, amount, paid_amount, installments, capture_method,
 *   transaction_nsu, order_nsu, receipt_url, items }
 *
 * Responder 200 rápido (<1s). 400 faz a InfinitePay retentar.
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Class Webhook_Handler
 */
final class Webhook_Handler {

	/**
	 * Processa webhook.
	 */
	public static function handle(): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- método comparado de forma estrita, sem uso como dado.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '';

		if ( 'POST' !== $method ) {
			status_header( 405 );
			echo 'Method Not Allowed';
			exit;
		}

		$raw  = file_get_contents( 'php://input' );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;

		if ( ! is_array( $data ) ) {
			Api_Client::log( 'webhook: JSON inválido' );
			status_header( 400 );
			echo 'Bad Request';
			exit;
		}

		$order_nsu       = isset( $data['order_nsu'] ) ? sanitize_text_field( (string) $data['order_nsu'] ) : '';
		$transaction_nsu = isset( $data['transaction_nsu'] ) ? sanitize_text_field( (string) $data['transaction_nsu'] ) : '';
		$invoice_slug    = isset( $data['invoice_slug'] ) ? sanitize_text_field( (string) $data['invoice_slug'] ) : '';
		$amount          = isset( $data['amount'] ) ? absint( $data['amount'] ) : 0;
		$paid_amount     = isset( $data['paid_amount'] ) ? absint( $data['paid_amount'] ) : 0;
		$installments    = isset( $data['installments'] ) ? absint( $data['installments'] ) : 1;
		$capture_method  = isset( $data['capture_method'] ) ? sanitize_key( (string) $data['capture_method'] ) : '';
		$receipt_url     = isset( $data['receipt_url'] ) ? esc_url_raw( (string) $data['receipt_url'] ) : '';

		if ( '' === $order_nsu || '' === $transaction_nsu || '' === $invoice_slug ) {
			Api_Client::log( 'webhook: order_nsu/transaction_nsu/invoice_slug ausentes' );
			status_header( 400 );
			echo 'Bad Request';
			exit;
		}

		if ( ! in_array( $capture_method, array( 'pix', 'credit_card', '' ), true ) ) {
			$capture_method = '';
		}

		$order = Order_Mapper::find_order_by_nsu( $order_nsu );

		if ( ! $order instanceof \WC_Order ) {
			Api_Client::log( "webhook: pedido não encontrado para order_nsu {$order_nsu}" );
			status_header( 400 );
			echo 'Bad Request';
			exit;
		}

		// Idempotência: mesmo transaction_nsu já processado + pedido pago.
		$existing_txn = (string) $order->get_meta( '_infinitepay_woo_transaction_nsu', true );
		if ( '' !== $existing_txn && hash_equals( $existing_txn, $transaction_nsu ) && $order->is_paid() ) {
			status_header( 200 );
			echo 'OK';
			exit;
		}

		// Valida valor para impedir baixa com amount adulterado.
		$expected = Order_Mapper::order_total_to_cents( $order );
		if ( $amount > 0 && $amount !== $expected ) {
			$order->update_status(
				'on-hold',
				sprintf(
					/* translators: 1: received amount, 2: expected amount, 3: transaction NSU */
					__( 'InfinitePay: valor do webhook (%1$s) diverge do pedido (%2$s). Transação %3$s em análise manual.', 'infinitepay-woo' ),
					number_format( $amount / 100, 2, ',', '.' ),
					number_format( $expected / 100, 2, ',', '.' ),
					$transaction_nsu
				)
			);
			Api_Client::log( "webhook order {$order->get_id()}: divergência de valor (recebido {$amount}, esperado {$expected})" );
			// 200 para NÃO retentar indefinidamente um caso que exige revisão manual.
			status_header( 200 );
			echo 'OK';
			exit;
		}

		// Revalidação server-to-server obrigatória (não confia só no POST do webhook).
		$settings = get_option( 'woocommerce_infinitepay_settings', array() );
		$handle   = isset( $settings['handle'] ) ? sanitize_key( (string) $settings['handle'] ) : '';
		$debug    = isset( $settings['debug'] ) && 'yes' === $settings['debug'];

		if ( '' === $handle ) {
			// Sem handle não há como revalidar com a InfinitePay: análise manual, nunca baixa automática.
			$order->update_status(
				'on-hold',
				sprintf(
					/* translators: %s: transaction NSU */
					__( 'InfinitePay: webhook recebido (txn %s) mas handle não configurado — impossível revalidar o pagamento. Pedido em análise manual.', 'infinitepay-woo' ),
					$transaction_nsu
				)
			);
			Api_Client::log( "webhook order {$order->get_id()}: handle ausente, pedido em análise manual (txn {$transaction_nsu})" );
			// 200 para NÃO retentar indefinidamente um caso que exige revisão manual.
			status_header( 200 );
			echo 'OK';
			exit;
		}

		$check = Api_Client::check_payment( $handle, $order_nsu, $transaction_nsu, $invoice_slug, $debug );

		if ( is_wp_error( $check ) ) {
			Api_Client::log( "webhook order {$order->get_id()}: payment_check falhou, pedindo retry — " . $check->get_error_message() );
			status_header( 400 );
			echo 'Bad Request';
			exit;
		}

		if ( empty( $check['paid'] ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: transaction NSU */
					__( 'InfinitePay: webhook recebido mas payment_check indica não pago (txn %s). Aguardando confirmação.', 'infinitepay-woo' ),
					$transaction_nsu
				)
			);
			status_header( 200 );
			echo 'OK';
			exit;
		}

		if ( ! Order_Mapper::payment_amount_matches_order( $order, $check ) ) {
			$order->update_status(
				'on-hold',
				__( 'InfinitePay: pagamento confirmado, mas o valor diverge do pedido. Em análise manual.', 'infinitepay-woo' )
			);
			Api_Client::log( "webhook order {$order->get_id()}: valor confirmado diverge do pedido" );
			status_header( 200 );
			echo 'OK';
			exit;
		}

		// Baixa.
		$order->update_meta_data( '_infinitepay_woo_transaction_nsu', $transaction_nsu );
		$order->update_meta_data( '_infinitepay_woo_invoice_slug', $invoice_slug );
		$order->update_meta_data( '_infinitepay_woo_capture_method', $capture_method );
		$order->update_meta_data( '_infinitepay_woo_paid_amount', $paid_amount > 0 ? $paid_amount : $amount );
		$order->update_meta_data( '_infinitepay_woo_receipt_url', $receipt_url );
		$order->update_meta_data( '_infinitepay_woo_installments', max( 1, $installments ) );
		$order->save();

		$method_label = 'pix' === $capture_method ? 'Pix' : ( 'credit_card' === $capture_method ? __( 'Cartão de crédito', 'infinitepay-woo' ) : __( 'InfinitePay', 'infinitepay-woo' ) );

		$order->add_order_note(
			sprintf(
				/* translators: 1: method, 2: installments, 3: transaction, 4: receipt URL */
				__( 'Pagamento confirmado via %1$s em %2$dx. Transação: %3$s. Comprovante: %4$s', 'infinitepay-woo' ),
				$method_label,
				max( 1, $installments ),
				$transaction_nsu,
				$receipt_url
			)
		);

		if ( ! $order->is_paid() ) {
			$order->payment_complete( $transaction_nsu );
		}

		status_header( 200 );
		echo 'OK';
		exit;
	}
}
