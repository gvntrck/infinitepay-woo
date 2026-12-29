<?php
/**
 * Mapeia WC_Order para payload da API InfinitePay.
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Class Order_Mapper
 */
final class Order_Mapper {

	/**
	 * Monta payload completo para POST /links.
	 *
	 * @param \WC_Order $order    Pedido Woo.
	 * @param array     $settings Settings do gateway (handle, order_prefix).
	 * @return array|WP_Error Payload ou erro se pedido inválido.
	 */
	public static function build_payload( \WC_Order $order, array $settings ) {
		$handle = isset( $settings['handle'] ) ? sanitize_key( $settings['handle'] ) : '';

		if ( '' === $handle ) {
			return new \WP_Error(
				'infinitepay_no_handle',
				__( 'InfiniteTag (handle) não configurada. Acesse WooCommerce > Configurações > Pagamentos > InfinitePay.', 'infinitepay-woo' )
			);
		}

		$total_cents = self::order_total_to_cents( $order );

		if ( $total_cents <= 0 ) {
			return new \WP_Error(
				'infinitepay_invalid_total',
				__( 'Total do pedido inválido para pagamento via InfinitePay.', 'infinitepay-woo' )
			);
		}

		$order_nsu = self::build_order_nsu( $order, isset( $settings['order_prefix'] ) ? (string) $settings['order_prefix'] : '' );
		$items     = self::build_items( $order, $total_cents );

		$payload = array(
			'handle'       => $handle,
			'order_nsu'    => $order_nsu,
			'redirect_url' => self::build_redirect_url( $order ),
			'webhook_url'  => self::build_webhook_url(),
			'items'        => $items,
		);

		$customer = self::build_customer( $order );
		if ( ! empty( $customer ) ) {
			$payload['customer'] = $customer;
		}

		$address = self::build_address( $order );
		if ( ! empty( $address ) ) {
			$payload['address'] = $address;
		}

		return $payload;
	}

	/**
	 * Gera order_nsu único e rastreável.
	 *
	 * Formato: {prefix}{order_id}-{8 primeiros da order_key sem prefixo wc_order_}.
	 *
	 * @param \WC_Order $order  Pedido.
	 * @param string    $prefix Prefixo configurado.
	 * @return string
	 */
	public static function build_order_nsu( \WC_Order $order, string $prefix = '' ): string {
		$prefix = sanitize_key( $prefix );
		// Limita prefixo a 20 chars para não estourar limites da API.
		$prefix = substr( $prefix, 0, 20 );

		$key = (string) $order->get_order_key();
		$key = preg_replace( '/^wc_order_/', '', $key );
		$key = substr( sanitize_key( $key ), 0, 8 );

		return $prefix . $order->get_id() . '-' . $key;
	}

	/**
	 * Localiza pedido pelo order_nsu salvo em meta (HPOS compatível).
	 *
	 * @param string $order_nsu NSU.
	 * @return \WC_Order|null
	 */
	public static function find_order_by_nsu( string $order_nsu ): ?\WC_Order {
		$order_nsu = sanitize_text_field( $order_nsu );

		if ( '' === $order_nsu ) {
			return null;
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => '_infinitepay_woo_order_nsu', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- lookup pontual por webhook/retorno, com limite 1.
				'meta_value' => $order_nsu, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- idem.
			)
		);

		if ( empty( $orders ) ) {
			return null;
		}

		return $orders[0] instanceof \WC_Order ? $orders[0] : null;
	}

	/**
	 * Total do pedido em centavos.
	 *
	 * @param \WC_Order $order Pedido.
	 * @return int
	 */
	public static function order_total_to_cents( \WC_Order $order ): int {
		return (int) round( (float) $order->get_total() * 100 );
	}

	/**
	 * Confirma que o valor retornado pela API corresponde ao pedido.
	 *
	 * @param \WC_Order $order   Pedido.
	 * @param array     $payment Resposta normalizada de payment_check.
	 * @return bool
	 */
	public static function payment_amount_matches_order( \WC_Order $order, array $payment ): bool {
		// paid_amount pode incluir juros do parcelamento pagos pelo comprador.
		$amount = (int) ( $payment['amount'] ?? 0 );

		return $amount > 0 && $amount === self::order_total_to_cents( $order );
	}

	/**
	 * Monta itens + ajuste para fechar com o total.
	 *
	 * @param \WC_Order $order       Pedido.
	 * @param int       $total_cents Total esperado em centavos.
	 * @return array
	 */
	private static function build_items( \WC_Order $order, int $total_cents ): array {
		$items = array();
		$sum   = 0;

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$qty = max( 1, (int) $item->get_quantity() );
			// Usa total da linha (já com descontos) dividido pela qtd.
			$line_total = (float) $item->get_total() + (float) $item->get_total_tax();
			$unit_cents = (int) round( $line_total * 100 / $qty );

			if ( $unit_cents <= 0 ) {
				continue;
			}

			$name = $item->get_name();
			// Descrição curta + segura, máx 120 chars.
			$description = mb_substr( sanitize_text_field( $name ), 0, 120 );

			$items[] = array(
				'quantity'    => $qty,
				'price'       => $unit_cents,
				'description' => $description,
			);
			$sum      += $unit_cents * $qty;
		}

		// Frete como item separado.
		$shipping_cents = (int) round( (float) $order->get_shipping_total() * 100 + (float) $order->get_shipping_tax() * 100 );
		if ( $shipping_cents > 0 ) {
			$items[] = array(
				'quantity'    => 1,
				'price'       => $shipping_cents,
				'description' => __( 'Frete', 'infinitepay-woo' ),
			);
			$sum    += $shipping_cents;
		}

		// Taxas (fees) como itens.
		foreach ( $order->get_fees() as $fee ) {
			$fee_cents = (int) round( (float) $fee->get_total() * 100 + (float) $fee->get_total_tax() * 100 );
			if ( 0 === $fee_cents ) {
				continue;
			}
			// Se taxa negativa (desconto), acumula no ajuste final.
			if ( $fee_cents < 0 ) {
				continue;
			}
			$items[] = array(
				'quantity'    => 1,
				'price'       => $fee_cents,
				'description' => mb_substr( sanitize_text_field( $fee->get_name() ), 0, 120 ),
			);
			$sum    += $fee_cents;
		}

		// Ajuste de arredondamento / descontos para fechar com o total do pedido.
		$diff = $total_cents - $sum;
		if ( 0 !== $diff ) {
			if ( $diff > 0 ) {
				$items[] = array(
					'quantity'    => 1,
					'price'       => $diff,
					/* translators: %s: order number */
					'description' => sprintf( __( 'Ajuste pedido #%s', 'infinitepay-woo' ), (string) $order->get_order_number() ),
				);
			} else {
				// Desconto residual: distribui a redução em unidades inteiras para fechar o total.
				$remaining = abs( $diff );
				for ( $index = 0; $index < count( $items ) && $remaining > 0; $index++ ) {
					$item     = $items[ $index ];
					$quantity = max( 1, (int) $item['quantity'] );
					$price    = max( 1, (int) $item['price'] );
					$capacity = ( $price - 1 ) * $quantity;

					if ( $capacity <= 0 ) {
						continue;
					}

					$reduction  = min( $remaining, $capacity );
					$new_total  = $price * $quantity - $reduction;
					$new_price  = intdiv( $new_total, $quantity );
					$remainder  = $new_total % $quantity;
					$replacement = array();

					if ( $quantity > $remainder ) {
						$replacement[] = array_merge(
							$item,
							array(
								'quantity' => $quantity - $remainder,
								'price'    => $new_price,
							)
						);
					}
					if ( $remainder > 0 ) {
						$replacement[] = array_merge(
							$item,
							array(
								'quantity' => $remainder,
								'price'    => $new_price + 1,
							)
						);
					}

					array_splice( $items, $index, 1, $replacement );
					$remaining -= $reduction;
					$index     += count( $replacement ) - 1;
				}
			}
		}

		// Fallback: se tudo zerou, envia item único com total.
		if ( empty( $items ) ) {
			$items[] = array(
				'quantity'    => 1,
				'price'       => $total_cents,
				/* translators: %s: order number */
				'description' => sprintf( __( 'Pedido #%s', 'infinitepay-woo' ), (string) $order->get_order_number() ),
			);
		}

		return array_values( $items );
	}

	/**
	 * Monta customer (opcional).
	 *
	 * @param \WC_Order $order Pedido.
	 * @return array
	 */
	private static function build_customer( \WC_Order $order ): array {
		$first = sanitize_text_field( (string) $order->get_billing_first_name() );
		$last  = sanitize_text_field( (string) $order->get_billing_last_name() );
		$name  = trim( $first . ' ' . $last );

		$email = sanitize_email( (string) $order->get_billing_email() );
		$phone = self::normalize_phone( (string) $order->get_billing_phone() );

		$customer = array();

		if ( '' !== $name ) {
			$customer['name'] = mb_substr( $name, 0, 120 );
		}
		if ( '' !== $email && is_email( $email ) ) {
			$customer['email'] = $email;
		}
		if ( '' !== $phone ) {
			$customer['phone_number'] = $phone;
		}

		return $customer;
	}

	/**
	 * Normaliza telefone para E.164 BR quando possível.
	 *
	 * @param string $raw Telefone bruto.
	 * @return string
	 */
	private static function normalize_phone( string $raw ): string {
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return '';
		}

		// 10-11 dígitos => assume Brasil.
		if ( ( 10 === strlen( $digits ) || 11 === strlen( $digits ) ) && '55' !== substr( $digits, 0, 2 ) ) {
			$digits = '55' . $digits;
		}

		// Já com DDI mas sem +.
		if ( strlen( $digits ) >= 12 && strlen( $digits ) <= 15 && '+' !== substr( $raw, 0, 1 ) ) {
			return '+' . $digits;
		}

		if ( '+' === substr( $raw, 0, 1 ) ) {
			return '+' . $digits;
		}

		return $digits;
	}

	/**
	 * Monta address (opcional — só envia se tiver CEP).
	 *
	 * @param \WC_Order $order Pedido.
	 * @return array
	 */
	private static function build_address( \WC_Order $order ): array {
		$cep = preg_replace( '/\D+/', '', (string) $order->get_billing_postcode() );
		if ( ! is_string( $cep ) || 8 !== strlen( $cep ) ) {
			return array();
		}

		$street = sanitize_text_field( (string) $order->get_billing_address_1() );
		if ( '' === $street ) {
			return array();
		}

		return array(
			'cep'          => $cep,
			'street'       => mb_substr( $street, 0, 120 ),
			'neighborhood' => mb_substr( sanitize_text_field( (string) $order->get_meta( '_billing_neighborhood', true ) ), 0, 80 ),
			'number'       => sanitize_text_field( (string) $order->get_meta( '_billing_number', true ) ),
			'city'         => mb_substr( sanitize_text_field( (string) $order->get_billing_city() ), 0, 80 ),
			'state'        => sanitize_text_field( (string) $order->get_billing_state() ),
			'complement'   => mb_substr( sanitize_text_field( (string) $order->get_billing_address_2() ), 0, 80 ),
		);
	}

	/**
	 * URL de retorno após pagamento (redirect_url).
	 *
	 * @param \WC_Order $order Pedido.
	 * @return string
	 */
	private static function build_redirect_url( \WC_Order $order ): string {
		return add_query_arg(
			array(
				'wc-api'   => 'wc_gateway_infinitepay_return',
				'order_id' => $order->get_id(),
				'key'      => $order->get_order_key(),
			),
			home_url( '/' )
		);
	}

	/**
	 * URL do webhook (webhook_url dinâmica por loja).
	 *
	 * @return string
	 */
	private static function build_webhook_url(): string {
		return add_query_arg(
			array( 'wc-api' => 'wc_gateway_infinitepay_webhook' ),
			home_url( '/' )
		);
	}
}
