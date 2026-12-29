<?php
/**
 * Bootstrap do plugin: registra gateway, callbacks WC-API, Blocks e cron.
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Registra todos os hooks (chamado em plugins_loaded).
	 */
	public function run(): void {
		// Gateway precisa do Woo carregado.
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_gateway' ) );
		add_filter( 'woocommerce_payment_complete_order_status', array( $this, 'paid_order_status' ), 10, 3 );
		// Carrega imediatamente se plugins_loaded já rodou, além do fallback no hook.
		$this->load_gateway_class();
		add_action( 'plugins_loaded', array( $this, 'load_gateway_class' ), 12 );

		// Callbacks server-to-server (fora da classe gateway — gateways só carregam no checkout/admin).
		add_action( 'woocommerce_api_wc_gateway_infinitepay_webhook', array( Webhook_Handler::class, 'handle' ) );
		add_action( 'woocommerce_api_wc_gateway_infinitepay_return', array( Return_Handler::class, 'handle' ) );

		// Reconciliação de pendentes.
		add_action( 'infinitepay_woo_reconcile_pending', array( Reconciler::class, 'reconcile' ) );
		add_action( 'init', array( $this, 'maybe_schedule_reconcile' ) );

		// Blocks checkout.
		add_action( 'woocommerce_blocks_payment_method_type_registration', array( $this, 'register_blocks_support' ) );

		// Avisos admin.
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );

		// Link "Configurar" na lista de plugins.
		add_filter( 'plugin_action_links_' . INFINITEPAY_WOO_BASENAME, array( $this, 'action_links' ) );
	}

	/** Aplica a preferência nos três fluxos que chamam payment_complete(). */
	public function paid_order_status( $status, $order_id, $order ) {
		if ( ! $order instanceof \WC_Order || 'infinitepay' !== $order->get_payment_method() ) {
			return $status;
		}

		$settings = get_option( 'woocommerce_infinitepay_settings', array() );
		$selected = $settings['paid_status'] ?? '';
		return in_array( $selected, array( 'processing', 'completed' ), true ) ? $selected : $status;
	}

	/**
	 * Adiciona gateway à lista do Woo.
	 *
	 * @param array $methods Gateways registrados.
	 * @return array
	 */
	public function register_gateway( array $methods ): array {
		$methods[] = WC_Gateway_InfinitePay::class;
		return $methods;
	}

	/**
	 * Carrega classe do gateway quando WC_Payment_Gateway existe.
	 */
	public function load_gateway_class(): void {
		if ( ! class_exists( \WC_Payment_Gateway::class ) ) {
			return;
		}

		// Classe já incluída no bootstrap principal; aqui garantimos que o arquivo
		// do gateway foi carregado mesmo se o bootstrap for customizado.
		if ( ! class_exists( WC_Gateway_InfinitePay::class ) ) {
			require_once INFINITEPAY_WOO_PATH . 'includes/class-wc-gateway-infinitepay.php';
		}
	}

	/**
	 * Registra suporte ao Checkout Blocks.
	 *
	 * @param object $registry PaymentMethodRegistry do Woo Blocks.
	 */
	public function register_blocks_support( $registry ): void {
		if ( ! method_exists( $registry, 'register' ) ) {
			return;
		}

		if ( ! class_exists( \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class ) ) {
			return;
		}

		if ( ! class_exists( Blocks_Support::class ) ) {
			require_once INFINITEPAY_WOO_PATH . 'includes/class-blocks-support.php';
		}

		$registry->register( new Blocks_Support() );
	}

	/**
	 * Garante cron de reconciliação ativo.
	 */
	public function maybe_schedule_reconcile(): void {
		if ( ! function_exists( 'wp_next_scheduled' ) ) {
			return;
		}

		if ( ! wp_next_scheduled( 'infinitepay_woo_reconcile_pending' ) ) {
			wp_schedule_event( time(), 'hourly', 'infinitepay_woo_reconcile_pending' );
		}
	}

	/**
	 * Avisos administrativos.
	 */
	public function admin_notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) {
			return;
		}

		// Só nas telas de pagamento/plugins para não poluir.
		if ( ! in_array( $screen->id, array( 'plugins', 'woocommerce_page_wc-settings' ), true ) ) {
			return;
		}

		if ( ! class_exists( \WooCommerce::class ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'InfinitePay Gateway requer o WooCommerce ativo.', 'infinitepay-woo' )
			);
			return;
		}

		$settings = get_option( 'woocommerce_infinitepay_settings', array() );
		$handle   = isset( $settings['handle'] ) ? sanitize_key( (string) $settings['handle'] ) : '';
		$enabled  = isset( $settings['enabled'] ) ? $settings['enabled'] : 'no';

		if ( 'yes' === $enabled && '' === $handle ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'InfinitePay está ativo sem InfiniteTag configurada.', 'infinitepay-woo' ),
				esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=infinitepay' ) ),
				esc_html__( 'Configurar agora', 'infinitepay-woo' )
			);
		}
	}

	/**
	 * Link rápido para settings.
	 *
	 * @param array $links Links da listagem.
	 * @return array
	 */
	public function action_links( array $links ): array {
		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=infinitepay' ) ),
			esc_html__( 'Configurar', 'infinitepay-woo' )
		);
		return $links;
	}
}
