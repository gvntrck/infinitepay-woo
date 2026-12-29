<?php
// Executar via CLI com mbstring, sem WordPress ou acesso à rede.
use InfinitePay\Woo\Order_Mapper;
use InfinitePay\Woo\Reconciler;

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
require __DIR__ . '/../includes/class-order-mapper.php';
require __DIR__ . '/../includes/class-reconciler.php';
require __DIR__ . '/../includes/class-plugin.php';

function check( $ok ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Regression: ' . debug_backtrace()[0]['line'] );
	}
}
function sanitize_key( $s ) { return $s; }
function sanitize_text_field( $s ) { return $s; }
function __( $s ) { return $s; }
function get_option() { return array( 'handle' => 'loja', 'paid_status' => $GLOBALS['paid_status'] ?? '' ); }
function is_wp_error() { return false; }
function wc_get_orders( $args ) {
	global $order;
	return $order->get_meta( $args['meta_key'] ) ? array( $order ) : array();
}
class FakeClient {
	public static bool $paid = false;
	public static function check_payment( $handle, $nsu, $txn, $slug ) {
		check( array( $handle, $nsu, $txn, $slug ) === array( 'loja', 'pedido', 'txn', 'slug' ) );
		return array( 'paid' => self::$paid, 'amount' => 1000, 'paid_amount' => 1100 );
	}
}
class_alias( FakeClient::class, 'InfinitePay\Woo\Api_Client' );
class WC_Order {
	public array $meta = array( '_infinitepay_woo_order_nsu' => 'pedido', '_billing_number' => '42', '_billing_neighborhood' => 'Centro' );
	public string $paid = '';
	public string $gateway = 'infinitepay';
	public function get_payment_method() { return $this->gateway; }
	public function get_total() { return '10.00'; }
	public function get_billing_postcode() { return '01001-000'; }
	public function get_billing_address_1() { return 'Praça da Sé'; }
	public function get_billing_address_2() { return ''; }
	public function get_billing_city() { return 'São Paulo'; }
	public function get_billing_state() { return 'SP'; }
	public function get_meta( $key ) { return $this->meta[ $key ] ?? ''; }
	public function update_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
	public function delete_meta_data( $key ) { unset( $this->meta[ $key ] ); }
	public function save_meta_data() {}
	public function get_date_created() { return null; }
	public function is_paid() { return '' !== $this->paid; }
	public function add_order_note() {}
	public function payment_complete( $txn ) { $this->paid = $txn; }
}
$order = new WC_Order();
check( ! Order_Mapper::payment_amount_matches_order( $order, array( 'amount' => 900, 'paid_amount' => 1000 ) ) );
$address = ( new ReflectionMethod( Order_Mapper::class, 'build_address' ) )->invoke( null, $order );
check( '42' === $address['number'] && 'Centro' === $address['neighborhood'] );
check( 'São Paulo' === $address['city'] && 'SP' === $address['state'] );
Reconciler::remember_attempt( $order, 'txn', 'slug' );
Reconciler::reconcile();
check( ! $order->is_paid() );
FakeClient::$paid = true;
Reconciler::reconcile();
check( 'txn' === $order->paid && ! $order->get_meta( '_infinitepay_woo_retry' ) );
$plugin = new InfinitePay\Woo\Plugin();
check( 'completed' === $plugin->paid_order_status( 'completed', 1, $order ) );
$paid_status = 'processing';
check( 'processing' === $plugin->paid_order_status( 'completed', 1, $order ) );
$paid_status = 'pending';
check( 'processing' === $plugin->paid_order_status( 'processing', 1, $order ) );
$paid_status = 'completed';
check( 'completed' === $plugin->paid_order_status( 'processing', 1, $order ) );
$order->gateway = 'other';
check( 'processing' === $plugin->paid_order_status( 'processing', 1, $order ) );
echo "OK\n";
