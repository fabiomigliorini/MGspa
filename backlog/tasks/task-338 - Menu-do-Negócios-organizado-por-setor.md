---
id: TASK-338
title: Menu do Negócios organizado por setor
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-19 23:10'
updated_date: '2026-12-19 23:25'
labels:
  - negocios
dependencies: []
priority: low
type: enhancement
ordinal: 349000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: pedido do Fábio em 19/12/2026. O menu do Negócios misturava telas de setores diferentes: o Totem ao lado do PDV, as Requisições junto da Confissão, a Prancheta em Configuração. Os grupos passam a ser os setores que usam cada tela, na ordem e com os nomes que ele definiu.

Arquivo: negocios/src/layouts/MainLayout.vue (menuGroups). O MgAppsMenu já esconde item com hide e grupo que fica vazio. O cadastro do dispositivo (PdvResource) já traz ponto e totem; o sincronizacao.aplicarDispositivo passa a guardá-los em sSinc.pdv.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Grupos e itens, nesta ordem: Caixa (PDV, Pagamentos, Meu Caixa, Listagem de Negócios, Comandas de Vendedores); Cópias (Fila de Senhas, Atendimentos); Cobrança (Escanear Confissão, PagarMe); Depósito (Requisições, Entregas); Totem (Senhas, Bater o Ponto, Consulta de Preços); Configurações (Prancheta, Modelos de Vale Compras, Meu Dispositivo, Outros Dispositivos, Impressoras)
- [x] #2 Rótulos novos no menu: Caixa vira Meu Caixa, Imprimir Comandas vira Comandas de Vendedores, Cobranças PagarMe vira PagarMe, Totem de Senhas vira Senhas
- [x] #3 O grupo Totem mostra só o que o dispositivo tem habilitado no cadastro: Senhas com o Totem de senhas do atendimento (tblpdv.totem), Bater o Ponto com o Habilitado para bater o ponto (tblpdv.ponto); sem nenhum, o grupo some
<!-- AC:END -->
