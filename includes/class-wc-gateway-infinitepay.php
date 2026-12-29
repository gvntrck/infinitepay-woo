<?php
/**
 * Gateway WooCommerce — InfinitePay (Pix + Cartão redirect).
 *
 * Tipo: Form-based / redirect (sem PCI no site).
 * Docs base: https://developer.woocommerce.com/docs/features/payments/payment-gateway-api
 *
 * @package InfinitePay\Woo
 */

declare( strict_types=1 );

namespace InfinitePay\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Class WC_Gateway_InfinitePay
 *
 * Carregada apenas se WC_Payment_Gateway existir (ver Plugin::register_gateway()).
 */
class WC_Gateway_InfinitePay extends \WC_Payment_Gateway {

	/**
	 * Constructor — define id, títulos, settings e hooks.
	 */
	public function __construct() {
		$this->id                 = 'infinitepay';
		$this->method_title       = __( 'InfinitePay', 'infinitepay-woo' );
		$this->method_description = __( 'Aceite Pix com taxa zero e cartão de crédito em até 12x via Checkout Integrado da InfinitePay (redirecionamento seguro).', 'infinitepay-woo' );
		$this->icon               = esc_url( INFINITEPAY_WOO_ICON );
		$this->has_fields         = false;
		// Redirect-only: sem tokenização, sem reembolso automático no MVP.
		$this->supports = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title', __( 'Pix e Cartão via InfinitePay', 'infinitepay-woo' ) );
		$this->description = $this->get_option( 'description', __( 'Pague com Pix (aprovação imediata) ou cartão de crédito em até 12x em ambiente seguro da InfinitePay.', 'infinitepay-woo' ) );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Campos de configuração no admin Woo > Pagamentos.
	 */
	public function init_form_fields(): void {
		$this->form_fields = array(
			'enabled'      => array(
				'title'   => __( 'Ativar/Desativar', 'infinitepay-woo' ),
				'type'    => 'checkbox',
				'label'   => __( 'Ativar InfinitePay (Pix + Cartão)', 'infinitepay-woo' ),
				'default' => 'no',
			),
			'title'        => array(
				'title'       => __( 'Título no checkout', 'infinitepay-woo' ),
				'type'        => 'text',
				'description' => __( 'Nome exibido ao cliente na finalização.', 'infinitepay-woo' ),
				'default'     => __( 'Pix e Cartão via InfinitePay', 'infinitepay-woo' ),
				'desc_tip'    => true,
			),
			'description'  => array(
				'title'       => __( 'Descrição no checkout', 'infinitepay-woo' ),
				'type'        => 'textarea',
				'description' => __( 'Instruções exibidas abaixo do título.', 'infinitepay-woo' ),
				'default'     => __( 'Pague com Pix (aprovação imediata) ou cartão de crédito em até 12x em ambiente seguro da InfinitePay.', 'infinitepay-woo' ),
			),
			'handle'       => array(
				'title'       => __( 'InfiniteTag (handle)', 'infinitepay-woo' ),
				'type'        => 'text',
				'description' => __( 'Seu nome de usuário no app InfinitePay, SEM o $ inicial. Ex: se seu link é infinitepay.io/l/minhaloja, use apenas minhaloja.', 'infinitepay-woo' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'order_prefix' => array(
				'title'       => __( 'Prefixo do order_nsu', 'infinitepay-woo' ),
				'type'        => 'text',
				'description' => __( 'Opcional. Útil para múltiplas lojas na mesma conta InfinitePay. Ex: loja1-. Use apenas letras, números, - e _.', 'infinitepay-woo' ),
				'default'     => '',
			),
			'paid_status'  => array(
				'title'       => __( 'Status após confirmação do pagamento', 'infinitepay-woo' ),
				'type'        => 'select',
				'default'     => '',
				'options'     => array(
					''           => __( 'Automático (padrão do WooCommerce)', 'infinitepay-woo' ),
					'processing' => __( 'Processando', 'infinitepay-woo' ),
					'completed'  => __( 'Concluído', 'infinitepay-woo' ),
				),
				'description' => __( 'Use Processando se ainda precisar enviar o produto. Concluído pode disparar o e-mail de conclusão antes do envio.', 'infinitepay-woo' ),
			),
			'debug'        => array(
				'title'       => __( 'Log de depuração', 'infinitepay-woo' ),
				'type'        => 'checkbox',
				'label'       => __( 'Ativar logs em WooCommerce > Status > Logs (fonte infinitepay-woo)', 'infinitepay-woo' ),
				'default'     => 'no',
			),
		);
	}

	/**
	 * Validação extra ao salvar settings (sanitiza handle/prefixo).
	 *
	 * @return bool
	 */
	public function process_admin_options(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- process_admin_options do Woo já verifica nonce + capability manage_woocommerce.
		if ( isset( $_POST[ $this->plugin_id . $this->id . '_handle' ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ver comentário acima.
			$raw_handle = sanitize_text_field( wp_unslash( $_POST[ $this->plugin_id . $this->id . '_handle' ] ) );
			$raw_handle = ltrim( $raw_handle, '$@' );
			$raw_handle = sanitize_key( $raw_handle );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ver comentário acima.
			$_POST[ $this->plugin_id . $this->id . '_handle' ] = $raw_handle;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ver comentário acima.
		if ( isset( $_POST[ $this->plugin_id . $this->id . '_order_prefix' ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ver comentário acima.
			$_POST[ $this->plugin_id . $this->id . '_order_prefix' ] = substr( sanitize_key( wp_unslash( $_POST[ $this->plugin_id . $this->id . '_order_prefix' ] ) ), 0, 20 );
		}

		return parent::process_admin_options();
	}

	/**
	 * Processa pagamento: cria link InfinitePay e redireciona.
	 *
	 * @param int $order_id ID do pedido.
	 * @return array{result: string, redirect?: string}
	 */
	public function process_payment( $order_id ): array {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			wc_add_notice( __( 'Pedido inválido.', 'infinitepay-woo' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$settings = array(
			'handle'       => $this->get_option( 'handle', '' ),
			'order_prefix' => $this->get_option( 'order_prefix', '' ),
		);
		$debug    = 'yes' === $this->get_option( 'debug', 'no' );

		$payload = Order_Mapper::build_payload( $order, $settings );

		if ( is_wp_error( $payload ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: error message */
					__( 'InfinitePay: falha ao montar pagamento — %s', 'infinitepay-woo' ),
					$payload->get_error_message()
				)
			);
			wc_add_notice( __( 'Não foi possível iniciar o pagamento InfinitePay. Tente novamente ou escolha outro método.', 'infinitepay-woo' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$result = Api_Client::create_link( $payload, $debug );

		if ( is_wp_error( $result ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: error message */
					__( 'InfinitePay: erro na API — %s', 'infinitepay-woo' ),
					$result->get_error_message()
				)
			);
			wc_add_notice( __( 'Erro ao conectar com a InfinitePay. Tente novamente em instantes.', 'infinitepay-woo' ), 'error' );
			return array( 'result' => 'failure' );
		}

		// Persiste NSU para conciliação webhook/retorno (HPOS-safe via order meta).
		$order->update_meta_data( '_infinitepay_woo_order_nsu', sanitize_text_field( $payload['order_nsu'] ) );
		$order->update_meta_data( '_infinitepay_woo_checkout_url', esc_url_raw( $result['url'] ) );
		$order->save();

		$order->update_status(
			'pending',
			sprintf(
				/* translators: %s: order NSU */
				__( 'Aguardando pagamento InfinitePay (order_nsu %s). Cliente redirecionado ao checkout.', 'infinitepay-woo' ),
				$payload['order_nsu']
			)
		);

		// Reduz risco de duplo clique: limpa carrinho antes do redirect.
		if ( function_exists( 'WC' ) && null !== WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return array(
			'result'   => 'success',
			'redirect' => $result['url'],
		);
	}

	/**
	 * Reembolso não suportado no MVP (fazer estorno manual no app InfinitePay).
	 *
	 * @param int        $order_id ID.
	 * @param float|null $amount   Valor.
	 * @param string     $reason   Motivo.
	 * @return \WP_Error Sempre erro explicativo.
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ): \WP_Error {
		return new \WP_Error(
			'infinitepay_no_refund',
			__( 'Reembolso automático indisponível no MVP. Faça o estorno no app InfinitePay e marque o pedido como reembolsado manualmente no WooCommerce.', 'infinitepay-woo' )
		);
	}
}
