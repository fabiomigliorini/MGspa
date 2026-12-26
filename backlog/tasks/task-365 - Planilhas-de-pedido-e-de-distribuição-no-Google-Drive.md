---
id: TASK-365
title: Planilhas de pedido e de distribuição no Google Drive
status: To Do
assignee: []
created_date: '2026-12-24 17:07'
updated_date: '2026-12-24 17:07'
labels:
  - estoque
dependencies: []
priority: low
type: feature
ordinal: 371000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: TASK-348 (Refazer a marca com foto), em 24/12/2026. As planilhas de pedido e de distribuição do saldo do depósito, que se geram pelos botões do detalhe da marca, passam a nascer direto como planilha do Google, no Google Drive, e a tela abre a planilha numa aba nova. Decisão do Fábio: criar direto pelo Google, refazendo toda a montagem; nada de montar .xlsx e converter. A pasta pública da rede deixa de receber os arquivos.

## Levantamento (24/12/2026)
- Hoje as duas montam .xlsx com o PhpSpreadsheet e gravam na pasta pública da rede (config mg.paths.pedido e mg.paths.transferencia; .env PEDIDO_PATH e TRANSFERENCIA_PATH = /media/publico/Documentos/Estoque/Compras/Pedidos/ e .../Estoque/Transferencias/). A rota devolve o caminho do arquivo no servidor.
- Pedido: ComprasService::criarPlanilhaPedido (api/app/Mg/Estoque/MinimoMaximo/ComprasService.php:135-386, ~250 linhas de montagem e formatação). Distribuição: DistribuicaoService::criarPlanilhaDistribuicaoSaldoDeposito (DistribuicaoService.php:299-556).
- O comando estoque:calcular-minimo-maximo gera a de pedido quando roda à mão com --codmarca e --gerar-pedido (api/app/Console/Commands/EstoqueCalcularMinimoMaximo.php:72); a rotina noturna não gera planilha.
- A api já fala com o Google Drive por uma conta de serviço (PessoaGoogleDriveService, .env GOOGLE_DRIVE_CREDENTIALS_PATH; pastas dos colaboradores num drive compartilhado). A biblioteca google/apiclient já traz o Sheets.
- Rotas: PUT v1/marca/{id}/planilha/pedido e PUT v1/marca/{id}/planilha/distribuicao-saldo-deposito.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 A planilha de pedido da marca nasce como planilha do Google, numa pasta do Drive, e abre numa aba nova
- [ ] #2 A planilha de distribuição do saldo do depósito nasce como planilha do Google, numa pasta do Drive, e abre numa aba nova
<!-- AC:END -->
