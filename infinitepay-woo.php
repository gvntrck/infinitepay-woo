<?php
/**
 * Plugin Name:       InfinitePay Gateway for WooCommerce
 * Plugin URI:        https://github.com/gvntrck/infinitepay-woo
 * Update URI:        https://github.com/gvntrck/infinitepay-woo
 * Description:       Integração independente do WooCommerce com o Checkout Integrado da InfinitePay. Aceite Pix e cartão de crédito com confirmação automática de pagamento e suporte ao checkout em blocos e ao HPOS.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   10.0
 * Author:            Giovani
 * Author URI:        https://github.com/gvntrck
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       infinitepay-woo
 * Domain Path:       /languages
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

// Prevent direct access.
defined( 'ABSPATH' ) || exit;

// Plugin constants.
define( 'INFINITEPAY_WOO_VERSION', '1.1.0' );
define( 'INFINITEPAY_WOO_ICON', plugin_dir_url( __FILE__ ) . 'assets/images/infinitepay-icon.svg?ver=' . INFINITEPAY_WOO_VERSION );
define( 'INFINITEPAY_WOO_FILE', __FILE__ );
define( 'INFINITEPAY_WOO_PATH', plugin_dir_path( __FILE__ ) );
define( 'INFINITEPAY_WOO_URL', plugin_dir_url( __FILE__ ) );
define( 'INFINITEPAY_WOO_BASENAME', plugin_basename( __FILE__ ) );

// Manual includes (sem Composer no MVP para approval no wordpress.org).
// NOTA: gateway e blocks NÃO são incluídos aqui porque estendem classes do Woo
// (WC_Payment_Gateway / AbstractPaymentMethodType). Carregamento lazy em Plugin.
require_once INFINITEPAY_WOO_PATH . 'includes/class-plugin.php';
require_once INFINITEPAY_WOO_PATH . 'includes/class-api-client.php';
require_once INFINITEPAY_WOO_PATH . 'includes/class-order-mapper.php';
require_once INFINITEPAY_WOO_PATH . 'includes/class-webhook-handler.php';
require_once INFINITEPAY_WOO_PATH . 'includes/class-return-handler.php';
require_once INFINITEPAY_WOO_PATH . 'includes/class-reconciler.php';

/**
 * Declara compatibilidade HPOS + Cart/Checkout Blocks.
 *
 * IMPORTANTE: precisa rodar DENTRO do hook before_woocommerce_init.
 * O WooCommerce ignora (e registra doing_it_wrong) qualquer chamada fora dele,
 * então não chamar esta função diretamente em nenhum outro ponto.
 */
function declare_compatibility(): void {
	if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
}
add_action( 'before_woocommerce_init', __NAMESPACE__ . '\\declare_compatibility' );

/**
 * Diagnóstico temporário HPOS (REMOVER após validação).
 * Exibe linha azul apenas para admins na tela de Plugins com ?infinitepay_diag=1.
 */
add_action(
	'admin_notices',
	function (): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- flag de leitura para diagnóstico, sem alterar estado.
		if ( ! isset( $_GET['infinitepay_diag'] ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		$lines   = array();
		$lines[] = 'versao=' . INFINITEPAY_WOO_VERSION;
		$lines[] = 'arquivo_executado=' . INFINITEPAY_WOO_FILE;
		$lines[] = 'did_action(before_woocommerce_init)=' . did_action( 'before_woocommerce_init' );
		$lines[] = 'has_action(callback)=' . var_export( has_action( 'before_woocommerce_init', __NAMESPACE__ . '\\declare_compatibility' ), true );
		$lines[] = 'FeaturesUtil=' . var_export( class_exists( 'Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ), true );
		if ( function_exists( 'wc_get_container' ) && class_exists( 'Automattic\\WooCommerce\\Internal\\Features\\FeaturesController' ) ) {
			try {
				$controller = wc_get_container()->get( 'Automattic\\WooCommerce\\Internal\\Features\\FeaturesController' );
				$info       = $controller->get_compatible_features_for_plugin( INFINITEPAY_WOO_BASENAME, false, false );
				$lines[]    = 'buckets=' . wp_json_encode( $info );
			} catch ( \Throwable $e ) {
				$lines[] = 'erro=' . $e->getMessage();
			}
		}
		echo '<div class="notice notice-info"><p><strong>InfinitePay Diag HPOS:</strong> ' . esc_html( implode( ' | ', $lines ) ) . '</p></div>';
	}
);

/**
 * Load textdomain.
 */
add_action(
	'init',
	function (): void {
		load_plugin_textdomain( 'infinitepay-woo', false, dirname( INFINITEPAY_WOO_BASENAME ) . '/languages' );
	}
);

/**
 * Activation checks.
 */
function activate(): void {
	if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
		deactivate_plugins( INFINITEPAY_WOO_BASENAME );
		wp_die(
			esc_html__( 'InfinitePay Gateway requer PHP 8.1 ou superior.', 'infinitepay-woo' ),
			esc_html__( 'Erro de ativação', 'infinitepay-woo' ),
			array( 'back_link' => true )
		);
	}

	global $wp_version;
	if ( version_compare( $wp_version, '6.4', '<' ) ) {
		deactivate_plugins( INFINITEPAY_WOO_BASENAME );
		wp_die(
			esc_html__( 'InfinitePay Gateway requer WordPress 6.4 ou superior.', 'infinitepay-woo' ),
			esc_html__( 'Erro de ativação', 'infinitepay-woo' ),
			array( 'back_link' => true )
		);
	}

	// Woo será validado em runtime com admin notice (não bloqueia ativação
	// para permitir ativação em lote), mas agenda reconciliação.
	if ( ! wp_next_scheduled( 'infinitepay_woo_reconcile_pending' ) ) {
		wp_schedule_event( time(), 'hourly', 'infinitepay_woo_reconcile_pending' );
	}

	set_transient( 'infinitepay_woo_activated', true, 30 );
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );

/**
 * Deactivation cleanup (não apaga settings nem pedidos — ver uninstall.php).
 */
function deactivate(): void {
	wp_clear_scheduled_hook( 'infinitepay_woo_reconcile_pending' );
	delete_transient( 'infinitepay_woo_activated' );
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate' );

/**
 * Bootstrap após plugins carregados.
 */
add_action(
	'plugins_loaded',
	function (): void {
		$plugin = new Plugin();
		$plugin->run();
	},
	11
);
