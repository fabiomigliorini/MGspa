---
id: TASK-319
title: Fotos de produto e prancheta sem lixeira e sem tamanho para listagem
status: To Do
assignee: []
created_date: '2026-12-13 01:22'
updated_date: '2026-12-22 20:49'
labels:
  - estoque
dependencies: []
priority: high
type: feature
ordinal: 330000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
As fotos de produto, marca, hierarquia (seção, família, grupo, subgrupo) e categoria da prancheta continuam na tblimagem: pasta única com 94 mil arquivos servida por symlink, URL montada à mão em vários pontos do backend e do front, sem lixeira usável e sem tamanho reduzido (a lista carrega a foto inteira). O upload do produto no estoque está quebrado por código (ImagemService chama ProdutoImagemService, que não existe; SlimAdapter chama read()/toJpeg(), que não existem no Intervention 4.1.2).

O motor novo já existe (TASK-82, midia): tblmidia, tamanhos thumb/card/detalhe/full em webp, lixeira com Restaurar e Eliminar, MgGaleria, MgUpload e MgCamera em @components/midia. Falta passar estas imagens para ele.

Origem: AC #9 da TASK-82, movido para cá pelo Fábio em 12/12/2026 para fechar a TASK-82. Decisões e plano em specs/SPEC-IMAGENS.md e nas notas da TASK-82.

Levantamento no dev (12/12/2026): tblprodutoimagem 84.243 (48.469 produtos, codimagem único por linha); ponteiros codprodutoimagem em tblproduto (5.949), tblprodutovariacao (66.541) e tblprodutoembalagem (177); tblprodutoimagemprodutovariacao 12.319; tblwooprodutoimagem 9.008; tblmercosprodutoimagem 16.264 (2.778 apontando para codimagem fora da tblprodutoimagem); marca 162 com imagem; hierarquia 0; tblpranchetacategoria.imagem 99 (arquivos em negocios/public/categorias). O MGLara ainda lê a tblimagem (Mercos).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Produto e prancheta migram da tblimagem para a midia (MgGaleriaProduto; jpg quando uma integração pedir), sem URL de imagem montada fora do motor (ex-TASK-64) e sem a pasta e o symlink velhos
- [ ] #2 Tela do produto liga cada foto a uma ou mais variações (tblprodutoimagemprodutovariacao e a foto principal da variação), para a galeria do site trocar ao escolher a cor
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
19/12/2026: pré-requisito e primeira fase do site de pedidos que substitui o Mercos e o Woo (decisão do Fábio). Prioridade de Low para Medium. As bolinhas de cor do site usam a miniatura da foto da variação, sem campo de cor novo.

19/12/2026: prioridade Medium → High, a pedido do Fábio.

20/12/2026: virou a fase 6 do refatorar do cadastro de produtos (fases TASK-347 a TASK-351), a pedido do Fábio: cada foto na fase do seu cadastro. A foto da marca foi para a TASK-348; a da hierarquia (o antigo AC #3) para a TASK-349, como foto do nó. Aqui ficam produto e prancheta. Quebrado no código (20/12): o upload grava o arquivo e a tblimagem e dá 500 sem transação (imagem órfã a cada tentativa); a foto principal (tblproduto.codprodutoimagem) nunca é gravada, então reordenar não troca a capa; o SlimAdapter cai sempre no catch e grava o binário cru com nome .jpg (é ele que vai para o Woo e o Mercos).

O que o site consome deste cadastro está no doc-13 (Cadastro de produto: o que o site consome); ao fechar a fase, atualizar o doc.

21/12/2026: os painéis foram para o fim do refatorar (TASK-347, fase 6) e esta passou a ser a fase 5 (tabela no doc-13).
<!-- SECTION:NOTES:END -->
