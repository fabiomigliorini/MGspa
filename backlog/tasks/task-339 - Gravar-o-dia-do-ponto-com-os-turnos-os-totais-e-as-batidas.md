---
id: TASK-339
title: 'Gravar o dia do ponto com os turnos, os totais e as batidas'
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-20 08:59'
updated_date: '2026-12-20 12:52'
labels:
  - pessoas
dependencies: []
priority: medium
type: enhancement
ordinal: 350000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 1 da reestruturação da escala e do ponto (doc-12). O dia do ponto (tblpontodia) passa a ser a escala viva e a conta gravada: uma linha por colaborador e data, com os turnos (tblpontodiahorario), os totalizadores (tblpontodiatotalizador) e as batidas (tblbatida.codpontodia). Hoje a conta é feita na hora e só fica gravada no fechamento; a escala fica na tblescaladia, a correção do RH na tblescaladiatotalizador, o DSR na tblpontodsr e a diária na tbldiaria.ponto.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 A escala vira o dia do ponto: tblescaladia renomeada para tblpontodia, com os turnos (tblpontodiahorario, setor no turno) e os totais (tblpontodiatotalizador)
- [x] #2 A batida aponta para o dia (tblbatida.codpontodia) quando entra, pelo relógio, pelo aparelho ou pelo RH; a de PIS sem dono fica sem dia
- [x] #3 Batida em dia sem escala cria o dia de trabalho com o horário padrão
- [x] #4 A conta fica gravada no dia: sem correção do RH, o ponto regrava a carga e os totais dos dias passados em aberto, e refaz o dia seguinte e o domingo da semana (DSR)
- [x] #5 O RH corrige a carga e os totais do dia; a única trava é a soma bater com o trabalhado menos a carga
- [x] #6 Paga ou Folga do domingo e do feriado, a folga que compensa, a diária e o DSR viram correção do dia; as decisões antigas convertidas (ponto:converter-decisoes)
- [x] #7 Fechar o período só trava e grava a conta; reabrir não apaga nada
- [x] #8 Montagem, alteração do dia, publicação, relógio, AEJ, banco de horas e espelho lendo a tblpontodia
- [x] #9 Colaborador sem PIS no cadastro entra no ponto: o PIS só acha o dono da batida do relógio de terceiro; a batida do sistema já sabe de quem é
- [x] #10 Desfazer a execução da diária tira a decisão dela no dia do ponto (o dia volta à conta do ponto); no período fechado, recusa
- [x] #11 Montar de novo a semana em rascunho mantém a folga a mais marcada pelo RH
- [x] #12 A folga a mais que vira dia de trabalho (na escala ou na troca) solta o domingo ou feriado, que volta a esperar a folga
- [x] #13 O dia que nasceu da batida sai quando fica sem batida (excluída ou passada para outro dia); se o RH deu a escala do dia, ele fica
- [x] #14 O dia que nasceu da batida, com todas as batidas desconsideradas, conta como dia sem escala (sem falta)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
No dev já rodaram, nesta ordem: api/database/pontodia.sql, php artisan ponto:converter-decisoes, api/database/pontodia_limpeza.sql.

Motor: dia aberto é conta ao vivo; dia com correcao ou até o tblperiodo.pontofechado usa a carga e os totalizadores gravados. PontoDiaService::regravar guarda a sugestão nos dias passados, abertos e sem correção (hoje e futuro ficam ao vivo); PontoDiaService::recalcular faz a cascata (dia seguinte e domingo da semana). Correção, Paga/Folga, diária e DSR estão em PontoDecisaoService; mudar o dia da batida em PontoBatidaService::mudarDia (PUT v1/ponto/batida/{codbatida}/dia).

Saldo mostrado no ponto continua banco + extra - atraso da folha; o alvo (trabalhado - carga) é o da correção. A tolerância agora vai para o desconsiderado e o trabalhado é o das batidas, puro.

Comparação antes x depois (todos os colaboradores, 14 a 22/12): mesma conta, só mudam saldo 0 -> vazio nos dias sem conta, o desconsiderado novo e um trabalhado (tolerância) do colaborador 200 em 16/12.

Roteiro de teste: escala semana/mês/dia; janela do dia (turnos com setor, Paga ou Folga, folga que compensa, diária); alterar o dia com dois setores; ponto do colaborador: contas do dia (trocar carga, abono, desconsiderado), DSR liga/desliga, batida 'Passar para dd/mm'; fechar e reabrir o período; banco de horas e espelho.

O dia que nasce fora da montagem (batida, DSR) entra na semana da unidade do setor do cadastro; a partir de 14/12, se a semana não existe, nasce publicada, como o garantir antigo fazia. Sem setor no período, o dia nasce sem turno e sem semana.

Batida que chega depois do fechamento (relógio lido atrasado): o dia fechado continua com a carga, os totais e o saldo gravados, não ganha pendência de batida ímpar, e mostra o aviso 'Batida depois do fechamento: a conta do dia não muda' quando o trabalhado deixa de bater com o gravado.
<!-- SECTION:NOTES:END -->
