---
id: TASK-303
title: Receber título por PIX não grava depois que o cliente pagou
status: Done
assignee:
  - '@fabio'
created_date: '2026-11-30 16:08'
updated_date: '2026-12-03 21:42'
labels:
  - negocios
dependencies: []
priority: high
type: bug
ordinal: 314000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: 30/11/2026, Centro Caixa 05. A caixa recebeu títulos de uma cliente no PDV por PIX QR Code de R$ 472,80 (codpixcob 297794, Sicredi 82676-1 MIG). O banco confirmou e a tela viu a confirmação (cobrança CONCLUIDA às 11:14:28, um segundo depois de paga), mas o pagamento não foi gravado: os títulos ficaram abertos e o PIX ficou em Novos na tela PIX. A caixa ainda gerou mais dois QR Codes do mesmo valor (297795 e 297796).

Causa: o POST v1/pdv/pagamento passa pelo PagamentoTituloAutorizador, que exige o papel de depositante no portador do PIX. Os caixas receberam no go-live (pagamento_amarracao.sql) o papel só nas contas bancárias da filial deles; o Sicredi e o BB Matriz são da filial 101. O QR Code é gerado sem conferir papel e a recusa (403) só vem depois do cliente pagar.

Decisão do Fábio, 30/11/2026: o pagamento por QR Code não exige essa validação, como a venda não exige.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 PIX QR Code grava o recebimento de título e o adiantamento sem exigir papel no portador, no PDV e no contas
- [x] #2 PIX que caiu pela chave e as outras formas continuam exigindo o papel
- [x] #3 Depois do pagamento confirmado, se a gravação falhar, o Receber título não deixa cobrar de novo: só o Gravar
- [x] #4 O cartão da maquininha integrada (Stone e SafraPay) também grava o recebimento de título e o adiantamento sem exigir papel no portador
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementado em 30/11/2026, não commitado:
- api/app/Mg/Pagamento/PagamentoTituloAutorizador.php: motivoBloqueioForma não confere o papel quando o PIX pagou um QR Code nosso (tblpix.codpixcob). A regra do gestor para data de antes do go-live e as outras formas seguem iguais.
- components/MgBaixaTitulos.vue: com o dinheiro já confirmado (PIX, Stone, SafraPay) e não gravado, o botão Receber some e fica o Gravar, como no Vale / Adiantamento.

Testes em dev: 16 casos pela API, em transação com rollback, com caixa sem papel no Sicredi e no BB Matriz (a versão do HEAD reproduz o 403); tela do PDV no navegador com a API simulada (a versão antiga gera o segundo QR Code, a nova não). PIX de verdade, pago no banco, não foi testado.

Cartão integrado (decisão do Fábio, 03/12/2026): motivoBloqueioForma também não confere o papel com codpagarmepedido ou codsauruspedido (pago, sem uso e no valor certo seguem conferidos no pagar() da Stone e da SafraPay). Testes em dev: 16 casos pela API com caixa sem papel na Stone e na SafraPay (receber título e adiantamento no PDV e no contas gravam; data antes do go-live dá 403; valor diferente e cartão já usado dão 422; PIX pela chave segue 403). Cartão de verdade não foi testado.

Mudar a seleção depois do dinheiro confirmado apagava o PIX da tela e o Receber voltava: no MgBaixaTitulos a forma confirmada agora fica até gravar ou sair da tela. Testado no navegador com a API simulada.

Reteste em 03/12/2026, tudo em dev sem gravar nada: os 16 casos do PIX e os 16 do cartão pela API passam de novo; cartão ou PIX com títulos que não somam o valor dá 422 ("O pagamento (4,99) não bate com o líquido dos títulos (5,99)!"). Tela do PDV (pagou e gravou sozinho; gravação recusada; fechar e reabrir; mudar a seleção) e tela do contas (pagou e gravou sozinho; gravação recusada, fechar, reabrir e Gravar) no navegador com a API simulada: só um QR Code por cobrança. A versão antiga do contas gerava o segundo QR Code. O cartão na tela não foi simulado (o botão usa a mesma regra do PIX).
<!-- SECTION:NOTES:END -->
