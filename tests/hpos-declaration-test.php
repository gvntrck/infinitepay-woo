<?php
/**
 * Regression check for the WooCommerce HPOS compatibility declaration.
 *
 * Run: php tests/hpos-declaration-test.php
 */

declare( strict_types=1 );

namespace Automattic\WooCommerce\Utilities {
	final class FeaturesUtil {
		/** @var array<int, array{0: string, 1: string, 2: bool}> */
		public static array $declarations = array();

		public static function declare_compatibility( string $feature_id, string $plugin_file, bool $compatible ): void {
			self::$declarations[] = array( $feature_id, $plugin_file, $compatible );
		}
	}
}

namespace {
	define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

	function plugin_dir_path( string $file ): string {
		return dirname( $file ) . DIRECTORY_SEPARATOR;
	}

	function plugin_dir_url( string $file ): string {
		return '';
	}

	function plugin_basename( string $file ): string {
		return basename( dirname( $file ) ) . '/' . basename( $file );
	}

	function add_action( string $hook_name, $callback, int $priority = 10 ): void {}

	function register_activation_hook( string $file, $callback ): void {}

	function register_deactivation_hook( string $file, $callback ): void {}

	$plugin_file = dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'infinitepay-woo.php';
	require_once $plugin_file;

	\InfinitePay\Woo\declare_compatibility();

	$expected = array(
		array( 'custom_order_tables', $plugin_file, true ),
		array( 'cart_checkout_blocks', $plugin_file, true ),
	);

	if ( \Automattic\WooCommerce\Utilities\FeaturesUtil::$declarations !== $expected ) {
		fwrite( STDERR, "HPOS compatibility declaration does not match WooCommerce's feature IDs.\n" );
		exit( 1 );
	}

	echo "HPOS compatibility declaration is valid.\n";
}
