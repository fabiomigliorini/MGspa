---
id: TASK-319
title: 'Fotos de produto, marca e prancheta sem lixeira e sem tamanho para listagem'
status: To Do
assignee: []
created_date: '2026-12-13 01:22'
labels:
  - estoque
dependencies: []
priority: low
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
- [ ] #1 Produto, marca, hierarquia e prancheta migram da tblimagem para a midia (MgGaleriaProduto; jpg quando uma integração pedir), sem URL de imagem montada fora do motor (ex-TASK-64) e sem a pasta e o symlink velhos
<!-- AC:END -->
