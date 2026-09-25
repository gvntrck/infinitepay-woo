# Taxas públicas de cartão para pagamentos online no Brasil

_Consulta em 07/09/2026. Escopo: tarifas públicas de checkout/link/API para venda online, não taxas de maquininha presencial. A comparação não inclui propostas comerciais, campanhas temporárias nem taxas a repassar ao comprador._

## Resposta curta

- **Menor taxa pública anunciada, com condição de volume:** **InfinitePay, 2,29% no crédito à vista**, no Link e plano **Sem Antecipação**, para faturamento em cartão **acima de R$ 80 mil/mês**. O recebimento é gradual/sem antecipação; portanto, não é comparável a uma liquidação D+1 ou D+0. [Fonte oficial](https://www.infinitepay.io/blog/gerar-link-de-pagamento)
- **Menor taxa pública para uma operação sem faixa mínima de faturamento, em venda à vista:** **Asaas, 2,99% + R$ 0,49 por cobrança**. A tarifa base prevê uma parcela a cada 32 dias; para antecipar há custo adicional sujeito a análise. Ela fica menor que 3,49% somente em vendas acima de aproximadamente **R$ 98** (sem considerar antecipação). [Fonte oficial](https://www.asaas.com/precos-e-taxas)
- **Para receber o total da venda à vista em até 31 dias, sem taxa fixa por cobrança:** **Efí, 3,49%** é a menor tarifa claramente publicada neste recorte. [Fonte oficial](https://sejaefi.com.br/tarifas)

Não há um único “mais barato” sem fixar **ticket médio, prazo de recebimento, parcelamento, bandeira e volume mensal**.

## Comparativo de tarifas padrão publicadas

| Provedor | Cartão crédito à vista | Prazo/condição publicada | Parcelado e observações relevantes |
|---|---:|---|---|
| [Asaas](https://www.asaas.com/precos-e-taxas) | **2,99% + R$ 0,49** | Uma parcela a cada **32 dias**; antecipação a partir de 1,25% ao mês, sujeita a análise. | 2–6x: 3,49% + R$ 0,49; 7–12x: 3,99% + R$ 0,49; 13–21x: 4,29% + R$ 0,49. Há taxa promocional inferior por 3 meses, excluída desta comparação. |
| [Efí](https://sejaefi.com.br/tarifas) | **3,49%** | Valor total em conta em até **31 dias**. | Se receber cada parcela: 3,99% (2–6x) ou 4,39% (7–12x), uma parcela a cada 31 dias. Para antecipar todas as parcelas: 3,49% + 1,29% por parcela antecipada. |
| [InfinitePay — Link](https://www.infinitepay.io/blog/gerar-link-de-pagamento) | **4,20% D+1**; **2,29%** no Sem Antecipação e >R$ 80 mil/mês | D+1 em 1 dia útil; o plano de 2,29% requer >R$ 20 mil/mês para ser disponibilizado gradualmente e >R$ 80 mil/mês para aquela faixa. | Link aceita cartão, Apple Pay e Google Pay; não aceita Pix ou débito. Em 12x: 16,66% no D+1; no Sem Antecipação, a fonte mostra 5,89% na faixa R$ 20–40 mil/mês. |
| [Mercado Pago](https://empreendedores.mercadopago.com.br/quantocusta) | **3,99%** | **30 dias**. | A página informa 4,49% em 14 dias e 4,99% na hora para crédito à vista; não expõe na página uma tabela geral do parcelado. |
| [PagBank](https://pagbank.com.br/para-seu-negocio/online/) | **3,99% + R$ 0,40** | **30 dias**. | Em 14 dias: 4,99% + R$ 0,40. Parcelamento sem acréscimo ao cliente adiciona 2,99% ao mês; taxas podem variar conforme negociação. |
| [Stripe Brasil](https://stripe.com/br/pricing) | **3,99% + R$ 0,39** | A página de preços não declara neste ponto o prazo de repasse; confirmar no contrato/dashboard. | Cartões internacionais: +2% sobre a taxa; sem mensalidade ou taxa de configuração no preço padrão. |
| [Pagar.me / Stone](https://www.pagar.me/) | **Não divulgada publicamente** | A página promete recebimento no dia seguinte, mas não publica MDR/tabela. | Solicitar proposta. O site informa que a operação foi consolidada à Stone e preserva integrações do Pagar.me. |
| [iugu](https://www.iugu.com/saiba-mais) | **3,34% + R$ 0,40** | A página do plano não declara prazo de repasse; os termos preveem recebimento a cada 30 dias por parcela. | 2–6x: 4,28% + R$ 0,40; 7–12x: 4,79% + R$ 0,40. Taxas para o plano Motor são negociadas. |

## Como usar a conclusão

1. Para **ticket acima de R$ 98**, sem urgência de caixa e até 21x, o preço padrão do **Asaas** é o menor desta lista para o crédito à vista nominal; some a antecipação se quiser receber antes de D+32.
2. Para **D+31 e preço simples**, a **Efí** é a referência mais barata publicada (3,49%).
3. Para operação já acima de **R$ 80 mil/mês em cartões** e que aceite o calendário sem antecipação, a **InfinitePay** anuncia a menor taxa (2,29%). Não se deve usar esse número para estimar uma loja nova ou D+1.
4. Em ticket baixo, a taxa fixa do Asaas pesa: em uma venda de R$ 50, a cobrança é R$ 1,985 (3,97% efetivos); na Efí, R$ 1,745 (3,49%). A taxa pública da iugu (3,34% + R$ 0,40) não vence a Efí abaixo desse ponto nem o Asaas acima de aproximadamente R$ 98.

## Limites da comparação

- Taxas podem mudar por data de contratação, perfil, bandeira, MCC, antifraude, volume e negociação; a própria Efí e o PagBank explicitam essa possibilidade.
- “Taxa de cartão” não é custo total quando há parcelamento: pode haver antecipação, taxa mensal de parcelamento, tarifa fixa, disputa/chargeback e tributos.
- Pagar.me e Stone foram mantidos no levantamento por serem gateways relevantes, mas **não receberam uma taxa inventada**: suas páginas oficiais atuais pedem contratação/negociação em vez de exibir uma MDR pública comparável.
