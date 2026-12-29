<?php
/**
 * Reconciliação de pedidos pendentes (fallback ao webhook).
 *
 * Cron hourly: infinitepay_woo_reconcile_pending
 * Para cada pedido pending/on-hold InfinitePay com NSU salvo e criado há >15min,
 * consulta payment_check e baixa se pago. Limite 20/ciclo para não estourar timeout.
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Class Reconciler
 */
final class Reconciler {

	/** Mantém identificadores ainda não confirmados separados da transação paga. */
	public static function remember_attempt( \WC_Order $order, string $txn, string $slug ): void {
		if ( $order->is_paid() || '' === $txn || '' === $slug ) {
			return;
		}
		$order->update_meta_data( '_infinitepay_woo_retry', array( 'txn' => $txn, 'slug' => $slug ) );
		$order->save_meta_data();
	}

	/**
	 * Executa reconciliação.
	 */
	public static function reconcile(): void {
		$settings = get_option( 'woocommerce_infinitepay_settings', array() );
		$handle   = isset( $settings['handle'] ) ? sanitize_key( (string) $settings['handle'] ) : '';
		$debug    = isset( $settings['debug'] ) && 'yes' === $settings['debug'];

		if ( '' === $handle ) {
			return;
		}

		$orders = wc_get_orders(
			array(
				'limit'          => 20,
				'status'         => array( 'pending', 'on-hold' ),
				'payment_method' => 'infinitepay',
				'date_created'   => ( time() - 7 * DAY_IN_SECONDS ) . '...' . ( time() - 15 * MINUTE_IN_SECONDS ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- reconcile hourly, lote 20, aceitável.
				'meta_key'       => '_infinitepay_woo_retry',
				'orderby'        => 'rand',
			)
		);

		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}

			// Pula muito antigos (>7 dias) para não processar lixo eternamente.
			$created = $order->get_date_created();
			if ( $created instanceof \WC_DateTime && ( time() - $created->getTimestamp() ) > 7 * DAY_IN_SECONDS ) {
				continue;
			}

			$order_nsu = (string) $order->get_meta( '_infinitepay_woo_order_nsu', true );
			$attempt   = $order->get_meta( '_infinitepay_woo_retry', true );
			$txn       = (string) ( $attempt['txn'] ?? '' );
			$slug      = (string) ( $attempt['slug'] ?? '' );

			// Sem txn/slug ainda (cliente nem abriu o checkout ou webhook não chegou):
			// nada a consultar — payment_check exige os três.
			if ( '' === $order_nsu || '' === $txn || '' === $slug ) {
				continue;
			}

			if ( $order->is_paid() ) {
				continue;
			}

			$check = Api_Client::check_payment( $handle, $order_nsu, $txn, $slug, $debug );

			if ( is_wp_error( $check ) ) {
				if ( $debug ) {
					Api_Client::log( "reconcile order {$order->get_id()}: erro — " . $check->get_error_message() );
				}
				continue;
			}

			if ( ! empty( $check['paid'] ) && Order_Mapper::payment_amount_matches_order( $order, $check ) ) {
				$order->update_meta_data( '_infinitepay_woo_transaction_nsu', $txn );
				$order->update_meta_data( '_infinitepay_woo_invoice_slug', $slug );
				$order->delete_meta_data( '_infinitepay_woo_retry' );
				$order->add_order_note(
					sprintf(
						/* translators: %s: transaction NSU */
						__( 'Pagamento confirmado via reconciliação automática (txn %s).', 'infinitepay-woo' ),
						$txn
					)
				);
				$order->payment_complete( $txn );
			} elseif ( ! empty( $check['paid'] ) ) {
				$order->delete_meta_data( '_infinitepay_woo_retry' );
				$order->update_status(
					'on-hold',
					__( 'InfinitePay: pagamento confirmado, mas o valor diverge do pedido. Em análise manual.', 'infinitepay-woo' )
				);
			}
		}
	}
}
