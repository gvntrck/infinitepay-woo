# InfinitePay Gateway for WooCommerce — MVP scaffold

Fluxo redirect (Form-based) conforme https://www.infinitepay.io/checkout-documentacao.

## Estrutura

```
infinitepay-woo.php
uninstall.php
includes/
  class-plugin.php
  class-wc-gateway-infinitepay.php
  class-api-client.php
  class-order-mapper.php
  class-webhook-handler.php
  class-return-handler.php
  class-reconciler.php
  class-blocks-support.php
assets/js/blocks/infinitepay-blocks.js (sem build — globals wc.wcBlocksRegistry)
assets/images/infinitepay-icon.svg
languages/
```

## Configurar

1. `WooCommerce > Configurações > Pagamentos > InfinitePay`
2. `handle` = InfiniteTag sem `$`
3. Ativar + testar com pedido R$1

## Endpoints gerados

* Webhook: `/?wc-api=wc_gateway_infinitepay_webhook`
* Retorno: `/?wc-api=wc_gateway_infinitepay_return&order_id=X&key=Y`

## Validar

```bash
php -l infinitepay-woo.php
phpcs --standard=WordPress includes/ infinitepay-woo.php
```

## Notas de segurança

* Webhook sem HMAC na API atual → sempre revalidado via `POST /payment_check`.
* O valor original (`amount`) confirmado pelo `payment_check` precisa corresponder ao pedido. `paid_amount` pode incluir juros.
* A reconciliação horária repete consultas pendentes ou com erro por até sete dias. Sem webhook e sem retorno do comprador, faltam os identificadores para consultar a API.
* Retorno valida `order_key` com `hash_equals` + `payment_check` antes de `payment_complete`.
* Sem tabela custom; metas HPOS-safe (`$order->update_meta_data` + `wc_get_orders` meta lookup).
