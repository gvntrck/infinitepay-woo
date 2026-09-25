<?php
/**
 * Cliente HTTP da API InfinitePay Checkout.
 *
 * Docs: https://www.infinitepay.io/checkout-documentacao
 *  - POST https://api.checkout.infinitepay.io/links
 *  - POST https://api.checkout.infinitepay.io/payment_check
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Class Api_Client
 */
final class Api_Client {

	/**
	 * Base da API.
	 */
	public const API_BASE = 'https://api.checkout.infinitepay.io';

	/**
	 * Cria link de pagamento.
	 *
	 * @param array $payload Payload montado por Order_Mapper::build_payload().
	 * @param bool  $debug   Se true, registra request/response via WC_Logger.
	 * @return array|WP_Error Array com 'url' em caso de sucesso.
	 */
	public static function create_link( array $payload, bool $debug = false ) {
		$url = self::API_BASE . '/links';

		if ( $debug ) {
			self::log( 'create_link request: ' . wp_json_encode( self::redact( $payload ) ) );
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			if ( $debug ) {
				self::log( 'create_link WP_Error: ' . $response->get_error_message() );
			}
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( $debug ) {
			self::log( "create_link response {$code}: {$body}" );
		}

		$data = json_decode( $body, true );

		if ( 200 !== $code && 201 !== $code ) {
			return new \WP_Error(
				'infinitepay_api_error',
				/* translators: %d: HTTP status code */
				sprintf( __( 'InfinitePay retornou HTTP %d ao criar o link de pagamento.', 'infinitepay-woo' ), $code )
			);
		}

		if ( ! is_array( $data ) || empty( $data['url'] ) ) {
			return new \WP_Error(
				'infinitepay_invalid_response',
				__( 'Resposta inválida da InfinitePay ao criar link de pagamento.', 'infinitepay-woo' )
			);
		}

		return array( 'url' => esc_url_raw( $data['url'] ) );
	}

	/**
	 * Consulta status do pagamento (server-to-server).
	 *
	 * @param string $handle          InfiniteTag sem $.
	 * @param string $order_nsu       NSU do pedido na loja.
	 * @param string $transaction_nsu NSU da transação.
	 * @param string $slug            invoice_slug.
	 * @param bool   $debug           Log extra.
	 * @return array|WP_Error Array com keys success/paid/amount/paid_amount/installments/capture_method.
	 */
	public static function check_payment( string $handle, string $order_nsu, string $transaction_nsu, string $slug, bool $debug = false ) {
		$url = self::API_BASE . '/payment_check';

		$body = array(
			'handle'          => sanitize_key( $handle ),
			'order_nsu'       => sanitize_text_field( $order_nsu ),
			'transaction_nsu' => sanitize_text_field( $transaction_nsu ),
			'slug'            => sanitize_text_field( $slug ),
		);

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			if ( $debug ) {
				self::log( 'payment_check WP_Error: ' . $response->get_error_message() );
			}
			return $response;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = (string) wp_remote_retrieve_body( $response );

		if ( $debug ) {
			self::log( "payment_check response {$code}: {$raw_body}" );
		}

		if ( 200 !== $code ) {
			return new \WP_Error(
				'infinitepay_check_error',
				/* translators: %d: HTTP status code */
				sprintf( __( 'InfinitePay retornou HTTP %d na consulta de pagamento.', 'infinitepay-woo' ), $code )
			);
		}

		$data = json_decode( $raw_body, true );

		if ( ! is_array( $data ) || ! array_key_exists( 'paid', $data ) ) {
			return new \WP_Error(
				'infinitepay_check_invalid',
				__( 'Resposta inválida da InfinitePay na consulta de pagamento.', 'infinitepay-woo' )
			);
		}

		return array(
			'success'        => ! empty( $data['success'] ),
			'paid'           => ! empty( $data['paid'] ),
			'amount'         => isset( $data['amount'] ) ? absint( $data['amount'] ) : 0,
			'paid_amount'    => isset( $data['paid_amount'] ) ? absint( $data['paid_amount'] ) : 0,
			'installments'   => isset( $data['installments'] ) ? absint( $data['installments'] ) : 1,
			'capture_method' => isset( $data['capture_method'] ) ? sanitize_key( $data['capture_method'] ) : '',
		);
	}

	/**
	 * Remove dados sensíveis do log.
	 *
	 * @param array $payload Payload.
	 * @return array
	 */
	private static function redact( array $payload ): array {
		if ( isset( $payload['customer']['email'] ) ) {
			$payload['customer']['email'] = '***';
		}
		if ( isset( $payload['customer']['phone_number'] ) ) {
			$payload['customer']['phone_number'] = '***';
		}
		return $payload;
	}

	/**
	 * Log via WC_Logger.
	 *
	 * @param string $message Mensagem.
	 */
	public static function log( string $message ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->info( $message, array( 'source' => 'infinitepay-woo' ) );
		}
	}
}
