<?php
/**
 * Handler do retorno (redirect_url) após pagamento no checkout InfinitePay.
 *
 * Endpoint: home_url('/?wc-api=wc_gateway_infinitepay_return&order_id=X&key=Y&slug=...&transaction_nsu=...&...')
 * Hook: woocommerce_api_wc_gateway_infinitepay_return
 *
 * Segurança: valida order_key (segredo) + revalida via payment_check.
 * Nunca marca como pago apenas com os GET params.
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Class Return_Handler
 */
final class Return_Handler {

	/**
	 * Processa retorno.
	 */
	public static function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- retorno externo da InfinitePay, sem nonce. Autenticado via order_key + payment_check.
		$order_id        = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$key             = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$slug            = isset( $_GET['slug'] ) ? sanitize_text_field( wp_unslash( $_GET['slug'] ) ) : '';
		$transaction_nsu = isset( $_GET['transaction_nsu'] ) ? sanitize_text_field( wp_unslash( $_GET['transaction_nsu'] ) ) : '';
		$order_nsu       = isset( $_GET['order_nsu'] ) ? sanitize_text_field( wp_unslash( $_GET['order_nsu'] ) ) : '';
		$capture_method  = isset( $_GET['capture_method'] ) ? sanitize_key( wp_unslash( $_GET['capture_method'] ) ) : '';
		$receipt_url     = isset( $_GET['receipt_url'] ) ? esc_url_raw( wp_unslash( $_GET['receipt_url'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;

		if ( ! $order instanceof \WC_Order ) {
			wc_add_notice( __( 'Pedido não encontrado.', 'infinitepay-woo' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		// Valida chave do pedido (segredo equivalente a senha).
		if ( '' === $key || ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			wc_add_notice( __( 'Retorno de pagamento inválido.', 'infinitepay-woo' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		// Valida que o order_nsu da URL bate com o salvo no pedido (anti-tampering).
		$saved_nsu = (string) $order->get_meta( '_infinitepay_woo_order_nsu', true );
		if ( '' !== $order_nsu && '' !== $saved_nsu && ! hash_equals( $saved_nsu, $order_nsu ) ) {
			$order->add_order_note( __( 'InfinitePay: order_nsu do retorno diverge do salvo. Verificação manual recomendada.', 'infinitepay-woo' ) );
			wc_add_notice( __( 'Retorno de pagamento inválido.', 'infinitepay-woo' ), 'error' );
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}

		// Se já pago (webhook chegou primeiro), vai direto ao thankyou.
		if ( $order->is_paid() ) {
			wp_safe_redirect( self::thankyou_url( $order ) );
			exit;
		}

		// Sem identificadores suficientes: não há como revalidar — mantém pendente.
		if ( '' === $saved_nsu ) {
			wc_add_notice( __( 'Pagamento ainda em processamento. Aguarde a confirmação.', 'infinitepay-woo' ), 'notice' );
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}

		$settings = get_option( 'woocommerce_infinitepay_settings', array() );
		$handle   = isset( $settings['handle'] ) ? sanitize_key( (string) $settings['handle'] ) : '';
		$debug    = isset( $settings['debug'] ) && 'yes' === $settings['debug'];

		$check_txn  = '' !== $transaction_nsu ? $transaction_nsu : (string) $order->get_meta( '_infinitepay_woo_transaction_nsu', true );
		$check_slug = '' !== $slug ? $slug : (string) $order->get_meta( '_infinitepay_woo_invoice_slug', true );

		if ( '' === $handle || '' === $check_txn || '' === $check_slug ) {
			// Sem dados para payment_check: orienta a aguardar webhook.
			wc_add_notice( __( 'Pagamento recebido pela InfinitePay e em confirmação. Você receberá o comprovante por e-mail.', 'infinitepay-woo' ), 'notice' );
			wp_safe_redirect( self::thankyou_url( $order ) );
			exit;
		}

		$check = Api_Client::check_payment( $handle, $saved_nsu, $check_txn, $check_slug, $debug );

		if ( is_wp_error( $check ) ) {
			Reconciler::remember_attempt( $order, $check_txn, $check_slug );
			Api_Client::log( "return order {$order->get_id()}: payment_check erro — " . $check->get_error_message() );
			wc_add_notice( __( 'Estamos confirmando seu pagamento junto à InfinitePay. Aguarde alguns instantes.', 'infinitepay-woo' ), 'notice' );
			wp_safe_redirect( self::thankyou_url( $order ) );
			exit;
		}

		if ( ! empty( $check['paid'] ) && Order_Mapper::payment_amount_matches_order( $order, $check ) ) {
			$order->delete_meta_data( '_infinitepay_woo_retry' );
			if ( '' !== $check_txn ) {
				$order->update_meta_data( '_infinitepay_woo_transaction_nsu', $check_txn );
			}
			if ( '' !== $check_slug ) {
				$order->update_meta_data( '_infinitepay_woo_invoice_slug', $check_slug );
			}
			if ( '' !== $receipt_url ) {
				$order->update_meta_data( '_infinitepay_woo_receipt_url', $receipt_url );
			}
			if ( '' !== $capture_method ) {
				$order->update_meta_data( '_infinitepay_woo_capture_method', $capture_method );
			}
			$order->save();

			$order->add_order_note(
				sprintf(
					/* translators: %s: transaction NSU */
					__( 'Pagamento confirmado no retorno do checkout (txn %s).', 'infinitepay-woo' ),
					$check_txn
				)
			);
			$order->payment_complete( $check_txn );
			wp_safe_redirect( self::thankyou_url( $order ) );
			exit;
		}

		if ( ! empty( $check['paid'] ) ) {
			$order->delete_meta_data( '_infinitepay_woo_retry' );
			$order->update_status(
				'on-hold',
				__( 'InfinitePay: pagamento confirmado, mas o valor diverge do pedido. Em análise manual.', 'infinitepay-woo' )
			);
			wc_add_notice( __( 'O valor do pagamento precisa ser confirmado manualmente pela loja.', 'infinitepay-woo' ), 'error' );
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}

		// Ainda não pago (ex: Pix expirado ou cartão recusado).
		Reconciler::remember_attempt( $order, $check_txn, $check_slug );
		wc_add_notice( __( 'Pagamento ainda não identificado. Se você já pagou, aguarde a confirmação automática.', 'infinitepay-woo' ), 'notice' );
		wp_safe_redirect( $order->get_checkout_payment_url() );
		exit;
	}

	/**
	 * URL do thankyou do Woo (sem instanciar gateway para evitar side-effects).
	 *
	 * @param \WC_Order $order Pedido.
	 * @return string
	 */
	private static function thankyou_url( \WC_Order $order ): string {
		return $order->get_checkout_order_received_url();
	}
}
