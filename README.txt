=== InfinitePay Gateway for WooCommerce ===
Tags: woocommerce, pix, credit card, infinitepay, payment gateway
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.1
Requires Plugins: woocommerce
WC requires at least: 8.0
WC tested up to: 10.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Aceite Pix com taxa zero e cartão de crédito em até 12x via Checkout Integrado da InfinitePay.

== Description ==

Integração independente desenvolvida por Giovani para conectar o WooCommerce ao **Checkout Integrado da InfinitePay**:

* Pix com taxa zero e aprovação imediata.
* Cartão de crédito à vista ou em até 12x + Apple/Google Pay.
* Fluxo redirect seguro (sem dados de cartão no seu servidor — escopo PCI reduzido).
* Baixa automática via webhook dinâmico + revalidação server-to-server (`payment_check`).
* Retorno ao thankyou do Woo com validação de `order_key`.
* Reconciliação horária de pedidos pendentes.
* Compatível com HPOS e Checkout Blocks.

Documentação da API: https://www.infinitepay.io/checkout-documentacao
Documentação do gateway Woo: https://developer.woocommerce.com/docs/features/payments/payment-gateway-api

== Installation ==

1. Instale e ative o WooCommerce 8.0+.
2. Envie esta pasta para `/wp-content/plugins/infinitepay-woo/` ou instale o .zip em Plugins > Adicionar novo.
3. Ative o plugin.
4. Acesse WooCommerce > Configurações > Pagamentos > InfinitePay > Gerenciar.
5. Preencha a **InfiniteTag (handle)** sem o `$` inicial e ative o método.
6. Faça um pedido teste de baixo valor (Pix + cartão).

== Frequently Asked Questions ==

= Onde encontro minha InfiniteTag? =
No app InfinitePay, seu nome de usuário (ex: `$minhaloja` → use `minhaloja`).

= Preciso configurar webhook manual no painel InfinitePay? =
Não. O plugin envia `webhook_url` dinâmica a cada pedido (`/?wc-api=wc_gateway_infinitepay_webhook`).

= Como testo? =
Use a documentação interativa em https://www.infinitepay.io/checkout-documentacao (playground) + pedido real de R$1,00. Ative o log em Woo > Status > Logs (fonte `infinitepay-woo`).

= Reembolso automático? =
Não no MVP. Faça o estorno no app InfinitePay e marque como reembolsado manualmente no WooCommerce.

== Changelog ==

= 1.1.0 =
* Permite escolher o status após a confirmação do pagamento: Automático, Processando ou Concluído.

= 1.0.7 =
* Substitui o ícone provisório pelo logotipo da InfinitePay no checkout clássico e em blocos.

= 1.0.6 =
* Atualiza a autoria e os links do plugin e esclarece que a integração é independente.

= 1.0.5 =
* Valida o valor original da cobrança sem incluir juros de parcelamento.
* Guarda os identificadores recebidos pelo webhook ou retorno para repetir consultas pendentes ou com erro.
* Corrige o envio de cidade, estado, bairro e número do endereço de cobrança.

= 1.0.4 =
* Corrige a declaração de HPOS usando o identificador oficial `custom_order_tables`.

= 1.0.3 =
* Adiciona aviso temporário de autodiagnóstico HPOS (`?infinitepay_diag=1` na tela de Plugins).

= 1.0.2 =
* Remove fallback de declaração fora do hook (o Woo ignora chamadas fora de `before_woocommerce_init`); mantém padrão oficial.

= 1.0.1 =
* Corrige aviso de incompatibilidade com HPOS: declara compatibilidade via `before_woocommerce_init` + fallback imediato.

= 1.0.0 =
* MVP: redirect checkout, webhook com idempotência, retorno com payment_check, reconciliação horária, Blocks + HPOS, logs.
