---
id: TASK-390
title: Tela do portador fica em branco quando o período tem muitos lançamentos
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 19:35'
updated_date: '2026-12-29 21:08'
labels:
  - contas
dependencies: []
priority: high
type: bug
ordinal: 396000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 29/12/2026, com print de contas.mgpapelaria.com.br/portador/202052 em branco: "precisa colocar paginação na listagem do portador".

Causa: o portador 202052 (Sicredi 82676-1 MIG, banco) tem um período só, aberto desde 12/10/2026, com 17.727 lançamentos (produção, 29/12). A tela pede tudo numa chamada (GET v1/portador/{cod}/periodo, PortadorPeriodoController::tela → PortadorPeriodoResource::comLancamentos), a resposta passa dos 15 s do axios e o periodoStore zera o portador: a tela não mostra nada.

Outros grandes na produção (29/12): Safra FDF 00580796-5 (2.250), Bb Matriz 13.387-6 (1.106), Bb Botanico 22.956-3 (1.096), todos tipo B com o período aberto desde 12/10. Os de espécie não passam de ~130 por período.

No portador banco, quem é do Financeiro vê a conciliação (ConciliacaoBanco, TASK-301) no lugar dos lançamentos, e ela também carrega o período inteiro (GET v1/portador/{cod}/conciliacao).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Lista de lançamentos do período carrega de 100 em 100 ao rolar, os mais novos primeiro, com o saldo depois de cada linha; o resumo continua com o período inteiro
- [x] #2 Conciliação do portador banco carrega de 100 em 100 ao rolar, os mais novos primeiro; o que foi marcado continua marcado ao carregar mais
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Decisões do Fábio (29/12/2026): task nova (não AC da TASK-301); lista rolando de 100 em 100 com os mais novos primeiro; a conciliação também rola de 100 em 100.

Feito em 29/12/2026 (na árvore, sem commit):
- Servidor: PortadorPeriodoResource com comLancamentos traz só o resumo do período inteiro (SQL, sem montar as linhas) e o número de cancelados; a espécie continua com as linhas todas (quadro, cópia da contagem, régua do dividir, total cancelado). A lista vem de GET v1/portador-periodo/{id}/lancamento (PortadorPeriodoController@lancamentos → PortadorPeriodoResource::pagina): origem, cancelados, deslocamento e limite (100), a mais nova primeiro, o saldo de cada linha por window function sobre o período inteiro. O R14 das ações também deixou de mandar as linhas no banco.
- Conciliação: ConciliacaoService::tela aceita desde/limite: com limite, os dias mais novos até juntar as linhas (dia inteiro); o resumo (agora com extratoTotal e extratoConciliado) é do período inteiro em SQL. As ações mandam o desde da tela e devolvem os mesmos dias. Sem limite (a tela do investimento), o período todo como antes.
- Front: periodoStore com lancamentos/maisLancamentos/atualizarLancamentos (depois de cada ação, as mesmas linhas de novo); PeriodoLancamentos com q-infinite-scroll; conciliacaoStore com carregar(true)/carregarMais (marcadas continuam); ConciliacaoBanco do mais novo para o mais antigo.
- Conferido no dev com tinker: saldo por linha igual ao cálculo antigo, resumo igual, páginas de 10 sem repetir nem faltar, filtros por origem e I:cod/M:cod batendo com o quadro; resumo da conciliação igual ao antigo e a janela crescendo por dia.

Testes em 29/12/2026 (pedido do Fábio):
- API (script com o kernel, numa transação desfeita): 31/31. Com 17 mil linhas no período, a tela em 15 ms, a página em ~80 ms (também a do fundo), a conciliação em 46 ms e o ajuste (R14) em 22 ms. Quem não vê o portador leva 403 também na lista; o PDV 514 vê só a gaveta dele.
- Telas no Chrome headless (contas-dev como fabio, negocios-dev /caixa como laryssa no PDV 514), com 17 mil ajustes de teste no período 114 do Bb Matriz e 150 no 126 da gaveta, apagados no fim: 33/33.
- Bug achado e corrigido: na espécie, o quadro à esquerda é mais alto que a tela e a lista ficava vazia até rolar até o fim (a rolagem infinita só pede quando a página chega no fim). A primeira página agora vem logo que a lista abre ou recomeça (PeriodoLancamentos, watch na chaveLancamentos).
<!-- SECTION:NOTES:END -->
