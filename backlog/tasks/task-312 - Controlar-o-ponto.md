---
id: TASK-312
title: Controlar o ponto
status: To Do
assignee: []
created_date: '2026-12-11 04:06'
updated_date: '2026-12-11 13:14'
labels:
  - pessoas
dependencies:
  - TASK-311
priority: high
type: feature
ordinal: 323000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 6 da escala de folgas (doc-10): o ponto inteiro no sistema, para desligar o Secullum. Decidido em 11/12/2026: numa task só, sem fases. As regras foram levantadas na TASK-311 (Planejar o ponto para desligar o Secullum) e estão nas notas dela: convenção do comércio de Sinop (CCT 2025/2027 Sintracom/MT), banco de horas, DSR, abono e intervalo. Antes de codar, o plano (tabelas, telas e regras) vai para o doc-10 e passa pela aprovação do Fábio. A escala já dá o horário previsto, folgas, feriados, afastamentos, carga e quem não bate ponto; as batidas vêm dos relógios (TASK-307, TASK-309). Roda um ou dois meses em paralelo com o controle manual do RH antes de desligar o Secullum.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Ordenar as batidas pelo horário e casar com o horário previsto da escala, nunca pela ordem de chegada
- [ ] #2 Batida incluída pelo gerente ou pelo RH, com motivo, sem alterar a original
- [ ] #3 Apurar o dia: atraso, falta, tolerância do art. 58, hora extra da convenção (60%, 110% no domingo, feriado em dobro ou folga em até 15 dias), indenização do almoço curto e adicional noturno
- [ ] #4 Abono de falta e atraso pelo gerente ou pelo RH, com motivo
- [ ] #5 DSR: mostrar a semana com falta ou atraso sem justificativa para o gerente ou o RH decidir
- [ ] #6 Espelho do mês com a assinatura do ciente do colaborador
- [ ] #7 Relatório de totais por pessoa para o contador
- [ ] #8 AEJ da Portaria 671, e o PDF do atestado técnico feito fora do sistema
- [ ] #9 Fechar e reabrir o mês do ponto, de 26 a 25
- [ ] #10 Paga ou Folga no domingo e no feriado trabalhados, na janela do dia da escala
- [ ] #11 Marcação de acordo de banco de horas e gestações do colaborador, com a perda do bebê
- [ ] #12 Saldo inicial do banco lançado pelo RH
- [ ] #13 Tabela de atestados com a foto do documento, lida pelo ponto e pela escala
- [ ] #14 Lista de quem bate ponto e está sem PIS
- [ ] #15 Banco de horas por semestre (26/12 a 25/06 e 26/06 a 25/12); saldo negativo decidido caso a caso
- [ ] #16 Amamentação lançada na tabela do atestado, com outro tipo, contada como trabalhada
- [ ] #17 Relatório da rescisão: só o colaborador, do dia 26 até a rescisão
- [ ] #18 Batida repetida: na entrada vale a primeira, na saída a segunda; o gerente ou o RH pode trocar
- [ ] #19 Ponto do colaborador num componente só: gerente e RH ajustam, o colaborador vê o dele só leitura na Minha escala
<!-- AC:END -->
