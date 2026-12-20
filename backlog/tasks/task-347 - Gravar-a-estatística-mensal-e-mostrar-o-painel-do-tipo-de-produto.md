---
id: TASK-347
title: Gravar a estatística mensal e mostrar o painel do tipo de produto
status: To Do
assignee: []
created_date: '2026-12-20 22:21'
updated_date: '2026-12-20 23:10'
labels:
  - estoque
dependencies: []
priority: high
type: feature
ordinal: 329100
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 1 do refatorar do cadastro de produtos (pedido do Fábio em 20/12/2026). As fases, nesta ordem: esta; refazer a marca; criar a hierarquia nova; passar os produtos para ela; refazer o detalhe do produto; fotos do produto (TASK-319). Cada cadastro ganha um painel de indicadores, e todos saem desta base.

## Decisões (20/12/2026)
- A estatística mora na própria tblestoquemes (variação × local × mês, só o físico): colunas novas de venda (quantidade, valor e custo), compra, transferência e ajuste. O valor da venda vem do item do negócio, que o movimento já aponta (codnegocioprodutobarra).
- O EstoqueCalculaCustoMedio do MGLara grava a tblestoquemes por Eloquent, só nas colunas dele: as novas ficam seguras.
- Uma rotina da noite na api refaz só os meses com alteracao nova. Carga inicial do histórico inteiro (o gráfico tem "desde o início").
- Mês sem movimento não tem linha: o saldo vem do mês anterior, na consulta.
- Produto que não controla estoque (xerox, serviço; ~R$ 215 mil em nov/2026) ganha saldo e mês zerados só para a venda entrar no painel.
- Painel (mockup aprovado em 20/12, números reais do dev ago/2025–jul/2026): um componente só, para tipo, marca e nó da hierarquia.
  - 8 cards: vendido, margem bruta, comprado a custo, estoque a custo, giro (custo vendido ÷ estoque médio), cobertura em dias, retorno do estoque e parado (variações sem venda no período).
  - Gráfico principal = o "Venda Mensal" do app antigo (quasar/src/components/views/estoque-estatistica/grafico-vendas-geral.vue), que é o mais usado: vendido e estoque no fim do mês em linha, comprado em barra ("não compra todo mês"), tudo a custo no agrupador; botões desde o início, 3 anos, 2 anos, 1 ano e 6 meses.
  - Por loja (% do vendido × % do estoque), volta às aulas (vendido de jan a mar, ano a ano) e tabela por filho (seção hoje, nó filho na hierarquia nova).
  - Período (3, 6, 12, 24 meses) e loja no cabeçalho.
- Rentável = retorno do estoque ≥ R$ 1: margem do período, no ano, ÷ estoque médio a custo (GMROI). Hoje a Mercadoria dá R$ 1,25.

## Levantamento (produção, 20/12/2026)
- Serve: tblestoquemovimento (o tipo separa VDA, DVV, CMP, DVC, TRS, TRE, AJU e perdas; VDA e DVV já saem a custo médio, ou seja, custo da mercadoria vendida), tblestoquemes (saldo e custo médio mensais) e o negócio (receita; o valortotal do item já é líquido). O físico está completo e em dia.
- VendaMensalService::sumarizarVendaMensal (api/app/Mg/Estoque/MinimoMaximo/VendaMensalService.php) apaga toda noite as linhas que não mudaram: o save() do firstOrNew não toca a alteracao, e o DELETE por alteracao < início leva a linha junto. Nov/2026: R$ 1,08 mi na tblestoquelocalprodutovariacaovenda × R$ 1,49 mi pelo negócio. Quem lê (EstoqueEstatisticaService, mínimo/máximo) vê venda a menos.
- Mortos: venda* e vendadiaquantidadeprevisao da tblestoquelocalprodutovariacao (job do MGLara parado desde 15/01/2022; MarcaService::produtos ainda lê para os "dias"), venda* da tblprodutovariacao, venda*/abc* da tblmarca (MarcaService::calculaVenda zera e não recalcula, sem chamador), abc* da tblproduto (digitado à mão), mvwestoque2019–2025 (foto fiscal de fim de ano) e mvrankingvendasproduto (só quantidade, para o Woo).
- Cuidados: devolução de venda abate; venda para pessoa que é filial fica fora; quantidade na unidade base (negócio × tblprodutoembalagem.quantidade); compra de insumo e uso e consumo entra junto no negócio de compra (usar o CMP do movimento); custo médio sujo em poucos "diversos" (3 produtos somam −R$ 4,8 mi de saldo negativo): zerar saldo negativo no estoque médio; tblestoquemovimento.data e tblestoquemes.mes sem índice.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 A tblestoquemes guarda, por mês, venda (quantidade, valor e custo), compra, transferência e ajuste, com o histórico inteiro carregado
- [ ] #2 A rotina da noite atualiza só os meses que mudaram, e o total de um mês bate com o negócio e com o movimento
- [ ] #3 Produto que não controla estoque tem a venda gravada também
- [ ] #4 A tela do tipo de produto abre o painel do mockup, com período e loja
- [ ] #5 Ninguém mais lê a tblestoquelocalprodutovariacaovenda nem os campos de venda mortos: quem lia passa a ler a base nova
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
O que o site consome deste cadastro está no doc-13 (Cadastro de produto: o que o site consome); ao fechar a fase, atualizar o doc.
<!-- SECTION:NOTES:END -->
