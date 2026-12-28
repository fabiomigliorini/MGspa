---
id: TASK-348
title: Refazer a marca com foto
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-20 22:21'
updated_date: '2026-12-28 20:05'
labels:
  - estoque
dependencies: []
priority: high
type: feature
ordinal: 329200
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 1 do refatorar do cadastro de produtos (20/12/2026). Lista e detalhe da marca no padrão do doc-9, com a foto na midia. O painel da marca, com o ABC e os itens faltando/sobrando, ficou para a TASK-347 (decisão do Fábio em 21/12/2026: cadastro simples primeiro, painéis depois).

## Levantamento (20/12/2026)
- Os números da marca estão congelados: vendas, ABC e faltando/sobrando da tblmarca ninguém recalcula (MarcaService::calculaVenda, api/app/Mg/Marca/MarcaService.php:62-109, zera e não recalcula, sem chamador; tblmarca.dataultimacompra parou em 2017).
- v1/marca/{id}/detalhes devolve produtosAbaixoMinimo e produtosAcimaMaximo como [] fixo (MarcaService.php:119-120); MarcaService::produtos não tem rota e usa DB sem import.
- As planilhas de pedido e de distribuição devolvem um caminho de arquivo no servidor (api/app/Mg/Estoque/MinimoMaximo/ComprasService.php:386), e o window.open de estoque/src/pages/marca/Detalhe.vue:81 não abre nada.
- Criar e editar são dois dialogs copiados (marca/Index.vue:257-304 e marca/Detalhe.vue:309-351); as ações estão repetidas na lista e no detalhe.
- O update faz fill($request->all()) com fillable que inclui os campos calculados (abccategoria, vendaanovalor, itens*): o cliente pode sobrescrever.
- A foto da marca (162 marcas) está na tblimagem e não tem upload no estoque. O Woo exporta a marca: nada pode quebrar enquanto o Woo e o Mercos estiverem no ar.

## Absorve a TASK-259 (Produto aparece em marca diferente dependendo da tela)
Decisão do Fábio em 25/10/2026: eliminar a marca da variação; vale só a marca do produto. Hoje cada tela usa uma regra: ProdutoService.php:65 só p.codmarca; MarcaService.php:171 e EstoqueSaldoRelatorioService.php:136 coalesce(pv.codmarca, p.codmarca); EstoqueSaldoGridService.php:122 OR. O Detalhe do produto ainda oferece "Marca específica" na variação (Detalhe.vue:1275-1281) e a unificação copia a marca para a barra (ProdutoVariacaoService.php:176). O destino das variações com marca própria (94 ativas em 25/10) se decide aqui.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 A marca tem lista e detalhe no padrão do doc-9, com um formulário só para criar e editar
- [x] #2 O detalhe da marca mostra a quantidade de produtos (ativos, no site, inativos, sem foto) com link para a listagem de produtos filtrada pela marca, e os fornecedores da marca
- [x] #3 A foto da marca vai para a midia, sem quebrar o Woo e o Mercos
- [x] #4 O formulário não grava mais os campos calculados da tblmarca
- [x] #5 A marca da variação sai do sistema: as variações com marca própria têm destino decidido e todas as telas usam só a marca do produto (ex-TASK-259)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
O que o site consome deste cadastro está no doc-13 (Cadastro de produto: o que o site consome); ao fechar a fase, atualizar o doc.

Prévia aprovada em 23/12/2026 (mockup em /tmp/marca/mock.html, não guardado):
- Lista no padrão da TASK-177: uma linha por marca (logotipo, nome, código, produtos ativos e quantos no site, selos Site e Controlada), só navega; filtros no painel lateral: nome, código, situação, no site e controlada. Saem as estrelas do ABC, venda/ano, faltando/sobrando, última compra e a ordem pela curva ABC (números congelados; voltam na TASK-347).
- Detalhe: cabeçalho com logotipo e os botões (criado/alterado, planilha de pedido, distribuição do saldo, trocar logotipo, editar, inativar, excluir); resumo com produtos ativos, no site, inativos (links para a listagem de produtos filtrada) e sem foto; card Marca (no site, controlada, curva ABC, descrição do site); card Fornecedores.
- Sem a lista de produtos no detalhe (pedido do Fábio): só a quantidade, com link para a listagem de produtos filtrada pela marca.
- Fornecedores (pedido do Fábio): quem vendeu produtos da marca, pelas NF-e de terceiro (tblnfeterceiroitem.codprodutobarra), sem as nossas lojas (tblfilial). Agrupado por grupo econômico no estilo da listagem do Pessoas (faixa azul do grupo, pessoas penduradas no fio), com última compra, notas e valor do período. Botões 1 ano, 2 anos e Tudo, padrão 1 ano. Endpoint próprio (GET v1/marca/{id}/fornecedores), para não segurar o detalhe. Cópia da árvore na marca, sem mexer na listagem do Pessoas (decisão dele). Dev: Tilibra 0,03 s em 1 ano, 2 s em tudo.
- Formulário: uma janela só para criar e editar; sim/não em rádio; nome até 50 letras (tamanho da coluna).
- Logotipo na midia, no molde do avatar do grupo econômico (TASK-317).

24/12/2026: as planilhas de pedido e de distribuição vão nascer direto como planilha do Google, no Drive (decisão do Fábio); o trabalho saiu desta task para a TASK-365 (Planilhas de pedido e de distribuição no Google Drive), com o AC que era o #5. Até lá, os botões do detalhe da marca continuam gravando o .xlsx na pasta pública e a tela avisa onde ficou.
Logotipo antigo (tblimagem) para a midia: comando marca:converter-logotipo (pedido do Fábio em 24/12), que copia só a marca ainda sem logotipo na midia e pode rodar de novo. Na produção são 177 marcas (174 jpg, 3 png); em 81 o nome do arquivo está na tblimagem.observacoes (gravado pelo MGLara), e o comando lê os dois. A tblmarca.codimagem fica: o quiosque do MGLara ainda lê.

Marca da variação (AC #5), 24/12/2026: o Fábio conserta produto a produto na produção antes de o sistema tirar a coluna. Variações ativas com marca diferente da do produto (produção, 24/12): #001368 Linha Novelo La Corrente Cisne (25 de 45 Dprimeira), #005068 Livro Diversos Historias Atividades e Colorir (55 de 60, 5 editoras), #105041 Papel P/Trufa Conexao Festas (10 Carber/Packpel), #021571 Mochila Vast Sky Infantil Masculino Preto (1 Mormaii). Inativas: 15 variações em #003465, #021574, #018954, #301235, #317605, #930795, #069966. Barras com marca diferente da do produto: 187 em 40 produtos (86 delas nos 4 acima).

Testes (24/12): bateria da API (~60 verificações) e das telas (47, navegador sem tela) passando; build de produção do estoque ok. Corrigido no caminho: nome repetido com outra caixa ("tilibra" × "Tilibra") passava; o Limpar do painel de produtos não limpava depois de vir do resumo da marca (o painel guardava o objeto antigo dos filtros).

26/12: testes repetidos sobre o código atual (API, telas, comando de conversão, build de produção) e a lixeira de fotos do Pessoas testada na tela com o logotipo da marca: tudo passando.

26/12: o Limpar dos filtros do Saldo de estoque tinha o mesmo defeito do painel de produtos (o painel guardava o objeto antigo); corrigido no estoqueSaldoStore a pedido do Fábio, sem task nova.

28/12/2026, critério #5 (decisão do Fábio): apagar as colunas tblprodutovariacao.codmarca e tblprodutobarra.codmarca, e o MGLara para de ler as duas (o MGsis está abandonado e não foi mexido). Os 11 produtos com variação de outra marca não seguram o deploy: o script guarda essas variações em _bkp_produtovariacaomarca (codprodutovariacao, codproduto, variacao, codmarca) e o Fábio acerta os produtos depois (decisão dele, 28/12).

O que mudou no critério #5:
- api/database/produto_variacao_sem_marca.sql: guarda as variações com marca diferente da do produto em _bkp_produtovariacaomarca, refaz a vwprodutobarra só com a marca do produto e apaga as duas colunas. Saem junto os índices e chaves delas, inclusive o único (codproduto, variacao, codmarca), que não volta: já existem variações repetidas no mesmo produto. Na produção, o único objeto preso às colunas, além dos índices e chaves, é a vwprodutobarra.
- API: ProdutoVariacao e ProdutoBarra sem codmarca nem Marca(); Marca sem ProdutoVariacaoS/ProdutoBarraS; o filtro de marca do Saldo de estoque, o comparativo de vendas e a impressão da requisição usam a marca do produto; o índice do gerador de models sem as quatro relações.
- Estoque: a janela da variação perde o campo "Marca específica".
- MGLara: models, formulário e listagens da variação sem marca; ProdutoBarra->Marca é sempre a do produto; filtros e relatórios do saldo pela marca do produto.

Testado no dev com as colunas já apagadas: variação criada, editada e apagada pela API e pela tela (a marca enviada é ignorada); saldo filtrado por marca, comparativo de vendas e PDF da requisição (térmica e A5); no MGLara, produto, listagem por marca, formulário da variação, saldo, análise, comparativo e transferências. O físico × fiscal do MGLara não abriu no dev por falta de memória do Postgres (/dev/shm de 64 MB), sem ligação com a mudança: a consulta dele não foi mexida.
<!-- SECTION:NOTES:END -->
