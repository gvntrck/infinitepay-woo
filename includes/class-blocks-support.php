<?php
/**
 * Suporte ao Checkout Blocks (Cart/Checkout Block).
 *
 * Docs: https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/checkout-payment-methods/payment-method-integration
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Class Blocks_Support
 */
final class Blocks_Support extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {

	/**
	 * ID igual ao do gateway server-side + JS.
	 *
	 * @var string
	 */
	protected $name = 'infinitepay';

	/**
	 * Carrega settings do gateway.
	 */
	public function initialize(): void {
		$this->settings = get_option( 'woocommerce_infinitepay_settings', array() );
	}

	/**
	 * Ativo apenas se gateway habilitado no admin.
	 *
	 * @return boolean
	 */
	public function is_active(): bool {
		return filter_var( $this->get_setting( 'enabled', false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Registra script do bloco.
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles(): array {
		wp_register_script(
			'infinitepay-woo-blocks',
			INFINITEPAY_WOO_URL . 'assets/js/blocks/infinitepay-blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			INFINITEPAY_WOO_VERSION,
			true
		);

		return array( 'infinitepay-woo-blocks' );
	}

	/**
	 * Também necessário no editor (admin do bloco).
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles_for_admin(): array {
		return $this->get_payment_method_script_handles();
	}

	/**
	 * Dados expostos ao JS via wc.wcSettings.getSetting('infinitepay_data').
	 *
	 * @return array
	 */
	public function get_payment_method_data(): array {
		return array(
			'title'       => $this->get_setting( 'title', __( 'Pix e Cartão via InfinitePay', 'infinitepay-woo' ) ),
			'description' => $this->get_setting( 'description', '' ),
			'supports'    => array( 'products' ),
			'icon'        => esc_url( INFINITEPAY_WOO_URL . 'assets/images/infinitepay-icon.svg' ),
		);
	}
}
