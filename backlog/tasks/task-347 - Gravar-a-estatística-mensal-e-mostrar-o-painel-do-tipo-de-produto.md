---
id: TASK-347
title: Fazer os painéis de indicadores do cadastro de produto
status: To Do
assignee: []
created_date: '2026-12-20 22:21'
updated_date: '2026-12-22 20:48'
labels:
  - estoque
dependencies:
  - TASK-348
  - TASK-350
  - TASK-351
priority: high
type: feature
ordinal: 330500
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 6 do refatorar do cadastro de produtos, a última. Em 21/12/2026 o Fábio decidiu fazer primeiro o cadastro simples (TASK-348 marca, TASK-349 hierarquia nova, TASK-350 passar os produtos, TASK-351 detalhe do produto e TASK-319 fotos do produto) e deixar os painéis para depois: o painel do tipo de produto, da marca, do nó e do produto ficam todos aqui.

## Decisões
- 20/12/2026: base de estatística por mês, só o físico, com carga do histórico inteiro (o gráfico tem "desde o início").
- 20/12/2026: produto que não controla estoque (xerox, serviço; ~R$ 215 mil em nov/2026) entra também, só com a venda.
- 20/12/2026: painel (mockup aprovado em 20/12, números reais do dev ago/2025–jul/2026): um componente só, para tipo, marca e nó da hierarquia.
  - 8 cards: vendido, margem bruta, comprado a custo, estoque a custo, giro (custo vendido ÷ estoque médio), cobertura em dias, retorno do estoque e parado (variações sem venda no período).
  - Gráfico principal = o "Venda Mensal" do app antigo (quasar/src/components/views/estoque-estatistica/grafico-vendas-geral.vue), que é o mais usado: vendido e estoque no fim do mês em linha, comprado em barra ("não compra todo mês"), tudo a custo no agrupador; botões desde o início, 3 anos, 2 anos, 1 ano e 6 meses.
  - Por loja (% do vendido × % do estoque), volta às aulas (vendido de jan a mar, ano a ano) e tabela por filho (seção hoje, nó filho na hierarquia nova).
  - Período (3, 6, 12, 24 meses) e loja no cabeçalho.
- 20/12/2026: rentável = retorno do estoque ≥ R$ 1: margem do período, no ano, ÷ estoque médio a custo (GMROI). Hoje a Mercadoria dá R$ 1,25.
- 20/12/2026: o motor do estoque (gerar o movimento do negócio e da nota e calcular o custo médio) vem do MGLara para a api antes da estatística. Hoje são jobs do MGLara chamados por HTTP (NegocioService.php:204 e PdvNegocioService.php:393).
- 21/12/2026: montado como BI. Uma tabela fato por produto × loja × mês com o que o painel mostra (estoque no fim do mês, vendido, receita, custo da mercadoria vendida, comprado), com linha em todo mês que tem saldo ou venda; os cadastros (tipo, marca, nó, loja) são as dimensões. A tblestoquemes não ganha colunas (substitui a decisão de 20/12) e a divisão por variação, no painel do produto, sai na hora.
- 21/12/2026: o job que atualiza o estoque dispara um segundo job, que refaz o produto e a loja mexidos a partir do mês do movimento (movimento com data antiga muda o fim de todos os meses seguintes). Substitui a rotina da noite.
- 21/12/2026: custo, margem, lucro e retorno do estoque aparecem para quem entra no app estoque (Administrador, Gerente, Estoque e Compras), a mesma regra de hoje.
- Em aberto: o painel soma a tabela fato na hora, ou guarda também linhas já somadas por tipo, marca e nó (leitura quase instantânea, mas cada venda e cada reclassificação atualizam todos os níveis).

## Painéis
- Tipo de produto: o do mockup.
- Marca: o painel, o ABC e os itens faltando/sobrando (veio da TASK-348; hoje os números da tblmarca estão congelados).
- Nó: o painel somando a subárvore (veio da TASK-349).
- Produto: o painel em quantidade, mais o que o app antigo tinha só no produto (quasar/src/components/views/estoque-estatistica): faixas de mínimo/máximo no gráfico mês a mês, "Recomendado" (faltando/sobrando) e variações. E o estoque por local com venda, previsão de 15 dias e dias de estoque (tela EstoqueLocalProdutoVariacao do MGLara). Veio da TASK-351.

## Medições (dev, 21/12/2026)
- Estoque mês a mês direto da tblestoquemes: uma busca por saldo (o saldo do mês de partida) mais as linhas do período, cada linha valendo até a próxima (generate_series). A busca por saldo × mês levava 15 a 47 s. Um índice em tblestoquemes.mes só tirou 0,2 s.
- Com o banco em memória: tipo Mercadoria (375 mil saldos) 2,9 s em 12 meses e 5 s em 4 anos; a maior marca 0,7 s; um produto 0,3 s.
- Protótipo da tabela fato produto × loja × mês: 685 mil linhas por ano (todos os tipos); o painel do tipo Mercadoria somando na hora levou 0,33 s em 12 meses e 0,77 s em 4 anos.

## A avaliar (revisão de 20 e 21/12/2026)
- Custo médio zerado infla a margem: 421 produtos com custo zero (produção).
- Comparar com o mesmo período do ano anterior.
- Card "Em falta": 1.974 das 15.951 variações vendidas em 90 dias estão sem estoque hoje (produção).
- Idade do estoque pela tblestoquesaldo.dataentrada: R$ 2,98 mi dos R$ 8,60 mi entraram há mais de 1 ano (produção).
- Giro, retorno e cobertura sempre em 12 meses móveis, e cobertura considerando a sazonalidade.
- Margem antes e depois dos impostos da nota (11 a 13% do faturado): o retorno da Mercadoria cai de ~R$ 1,25 para ~R$ 1,0.
- Tabela por filho com lucro bruto, participação e ABC.
- O mínimo/máximo calculado toda noite (estoque:calcular-minimo-maximo) lê a tblestoquelocalprodutovariacaovenda, que perde linhas; passa a ler a base nova junto com os outros leitores.

## Levantamento (produção, 20/12/2026)
- Serve: tblestoquemovimento (o tipo separa VDA, DVV, CMP, DVC, TRS, TRE, AJU e perdas; VDA e DVV já saem a custo médio, ou seja, custo da mercadoria vendida), tblestoquemes (saldo e custo médio mensais) e o negócio (receita; o valortotal do item já é líquido). O físico está completo e em dia.
- VendaMensalService::sumarizarVendaMensal (api/app/Mg/Estoque/MinimoMaximo/VendaMensalService.php) apaga toda noite as linhas que não mudaram: o save() do firstOrNew não toca a alteracao, e o DELETE por alteracao < início leva a linha junto. Nov/2026: R$ 1,08 mi na tblestoquelocalprodutovariacaovenda × R$ 1,49 mi pelo negócio. Quem lê (EstoqueEstatisticaService, mínimo/máximo) vê venda a menos.
- Mortos: venda* e vendadiaquantidadeprevisao da tblestoquelocalprodutovariacao (job do MGLara parado desde 15/01/2022; MarcaService::produtos ainda lê para os "dias"), venda* da tblprodutovariacao, venda*/abc* da tblmarca (MarcaService::calculaVenda zera e não recalcula, sem chamador), abc* da tblproduto (digitado à mão), mvwestoque2019–2025 (foto fiscal de fim de ano) e mvrankingvendasproduto (só quantidade, para o Woo).
- Cuidados: devolução de venda abate; venda para pessoa que é filial fica fora; quantidade na unidade base (negócio × tblprodutoembalagem.quantidade); compra de insumo e uso e consumo entra junto no negócio de compra (usar o CMP do movimento); custo médio sujo em poucos "diversos" (3 produtos somam −R$ 4,8 mi de saldo negativo): zerar saldo negativo no estoque médio; tblestoquemovimento.data e tblestoquemes.mes sem índice.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O motor do estoque (movimento do negócio e da nota, custo médio) roda na api, sem chamar o MGLara
- [ ] #2 A tabela fato (produto × loja × mês) tem o histórico inteiro carregado, e o segundo job, disparado pelo do estoque, refaz o produto e a loja mexidos; o total de um mês bate com o negócio e com o movimento
- [ ] #3 Produto que não controla estoque tem a venda gravada também
- [ ] #4 A tela do tipo de produto abre o painel do mockup, com período e loja
- [ ] #5 A marca mostra o painel, o ABC e os itens faltando/sobrando
- [ ] #6 Cada nó mostra o painel somando a subárvore
- [ ] #7 O detalhe do produto mostra o painel em quantidade, com mínimo/máximo e variações, e o estoque por local com venda, previsão e dias de estoque
- [ ] #8 Ninguém mais lê a tblestoquelocalprodutovariacaovenda nem os campos de venda mortos: quem lia passa a ler a base nova
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
O que o site consome deste cadastro está no doc-13 (Cadastro de produto: o que o site consome); ao fechar a fase, atualizar o doc.
<!-- SECTION:NOTES:END -->
