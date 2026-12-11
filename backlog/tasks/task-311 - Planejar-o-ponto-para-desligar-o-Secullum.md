---
id: TASK-311
title: Planejar o ponto para desligar o Secullum
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-11 03:09'
updated_date: '2026-12-11 18:11'
labels:
  - pessoas
dependencies: []
priority: high
type: spike
ordinal: 322000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 6 da escala de folgas (doc-10): o ponto completo no sistema, para desligar o Secullum. Hoje o Secullum controla mal (jornadas nem cadastradas, tolerância não tratada, banco de horas quase todo na mão) e não reordena as batidas que chegam fora de ordem: o RH acerta à mão toda vez. Escopo levantado em 10/12/2026: tratar e ordenar as batidas pelo horário previsto da escala, batida manual como incluída com motivo (sem alterar a original), apuração com tolerância de 5/10 min (art. 58), hora extra da convenção (60%, 110% no domingo, feriado em dobro ou folga em até 15 dias), intervalo, DSR, abono, banco de horas, espelho do mês com a assinatura do ciente, AEJ, atestado técnico da Portaria 671 e totais para a folha. Roda um ou dois meses em paralelo com o controle manual do RH antes de desligar o Secullum. A escala já dá o horário previsto, folgas, feriados, afastamentos, carga e quem não bate ponto; as batidas vêm dos relógios (TASK-307, TASK-309).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Levantar o que o contador recebe hoje do Secullum para a folha
- [x] #2 Levantar com o RH as regras da convenção: tolerância, extras, intervalo, DSR e banco de horas
- [x] #3 Plano aprovado pelo Fábio, para a TASK-312 (Controlar o ponto)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Levantamento (10/12/2026):
- O contador recebe do RH, no fechamento do mês, o relatório do Secullum em PDF e digita as horas no sistema de folha dele. Não há arquivo de exportação.

- O PDF é o relatório de totais por pessoa: uma linha por colaborador com os totais do mês. Não vai o espelho.

- Totais que o contador usa: extras 50% e 100%, faltas e atrasos, DSR perdido e adicional noturno.

- Tolerância: hoje não é controlada.

- Convenção que vale: CCT 2025/2027 Sintracom/MT × Fecomércio/MT, registro MTE MT000345/2025, vigência 01/03/2025 a 28/02/2027, abrange Sinop (https://fecomerciomt.org.br/wp-content/uploads/2025/08/Sinop-CCT-2025-2027.pdf). Lida em 10/12/2026:
  - Cl. 8: hora extra 60% sobre a hora normal; no domingo, 110%.
  - Cl. 32: feriado trabalhado em dobro (com as comissões do dia) ou folga compensatória em até 15 dias, à escolha do empregado; domingo de descanso pelo menos 1 a cada 3 semanas (Lei 11.603/2007).
  - Cl. 23: compensação dentro do mês por acordo individual escrito; o que não compensar no mês é pago com 60%.
  - Cl. 24: banco de horas de até 6 meses por acordo individual (art. 59 CLT); mais que isso só por acordo coletivo (até 2 h/dia, 1 h vale 1h20, prazo de 1 ano, sobra paga com 60%). Proibido em domingo e feriado, para menor de 18 anos e para gestante até 5 meses após o parto.
  - Cl. 25: lanche gratuito de até 15 min de manhã e/ou à tarde não conta como jornada.
  - Cl. 26: aleitamento, 2 × 30 min até 6 meses, podem juntar no início ou no fim de um turno.
  - Cl. 27 a 29: abono de 1 falta/mês para consulta de filho até 12 anos; vestibular; atestado entregue em até 48 h (internação 72 h da alta), senão não abona.
  - Não constam na convenção: tolerância, adicional noturno e DSR; vale a lei.

- Decidido em 10/12/2026: no ponto novo vale a convenção, 60% em dia normal, 110% no domingo e feriado em dobro ou folga em até 15 dias. O relatório para o contador sai com essas colunas, não com as de 50% e 100% do Secullum.

- Decidido em 10/12/2026: banco de horas de até 6 meses, por acordo individual (cl. 24 da convenção, art. 59 da CLT); a sobra no fim do prazo é paga com 60%.

- Decidido em 10/12/2026: o banco de horas corre por semestre fixo, o mesmo para todos. No fim do semestre a sobra positiva é paga com 60% e o banco zera.

- Decidido em 10/12/2026: saldo negativo no fim do semestre se decide caso a caso, por colaborador: desconta na folha ou passa para o período seguinte. Na rescisão e no aviso prévio não se desconta (cl. 24, I).

- Decidido em 10/12/2026: DSR caso a caso. O sistema mostra a semana com falta ou atraso sem justificativa, e o RH decide se desconta o DSR.

- Decidido em 10/12/2026: só o RH lança abono (falta ou atraso) e batida incluída. O gerente recebe o atestado e repassa.

- Decidido em 10/12/2026 (revisto no mesmo dia): almoço menor que 1 hora paga só a indenização do art. 71, §4 da CLT (o tempo que faltou para 1 hora, com 50%, na folha). Esses minutos não viram saldo positivo no banco de horas, para não pagar duas vezes: o saldo do dia diminui por eles, no máximo até zero. Quem almoçou menos e saiu mais cedo não tem minutos a mais; o banco dele fica como está e só a indenização vale. Depois da reforma de 2017 a Justiça não firmou se indenização e hora trabalhada se somam.

- Decidido em 11/12/2026: o ponto inteiro numa task só, sem fases: TASK-312 (Controlar o ponto). O plano vai para o doc-10.

Gaps em aberto para o plano da TASK-312 (levantados em 11/12/2026):
1. Período de apuração: mês civil ou 26 a 25, como o período do RH (tblperiodo).
2. Fechamento do mês do ponto: travar as batidas e os abonos depois de mandar o relatório ao contador.
3. Domingo e feriado trabalhados: onde se registra se é pago (110% ou dobro) ou vira folga em até 15 dias. Hoje a escala deixa essa escolha fora do sistema.
4. Falta de dia inteiro sem justificativa: desconta na folha ou vira saldo negativo no banco.
5. Acordo individual do banco de horas: se todos assinaram. Quem não assinou não tem banco e recebe a hora extra no mês. A convenção proíbe banco para menor de 18 anos e para gestante até 5 meses após o parto, e a gestação não está no cadastro.
6. Saldo inicial do banco quando o ponto começar.
7. Atestado: lançado como afastamento na escala ou como abono no ponto (um lugar só).
8. 22 dos 100 colaboradores ativos estão sem PIS no cadastro (dev, 11/12): as batidas deles não casam com a pessoa.
9. Dia sem escala lançada: de onde vem o horário previsto.
10. Atestado técnico e termo de responsabilidade da Portaria 671 (art. 89): o desenvolvedor do programa de ponto é a própria empresa, e alguém assina como responsável técnico e como representante legal.

- Gap 1 decidido em 11/12/2026: o mês do ponto vai de 26 a 25, o mesmo corte do período do RH (tblperiodo). O semestre do banco segue o mesmo corte (confirmado em 11/12): 26/12 a 25/06 e 26/06 a 25/12, com a sobra paga na folha de junho e na de dezembro.

- Gap 2 decidido em 11/12/2026: o RH fecha o mês do ponto (botão Fechar o mês), e fechado nada muda: batida incluída, abono e DSR. O RH pode reabrir para corrigir, e o relatório sai de novo.

- Gap 3 decidido em 11/12/2026: no domingo ou feriado trabalhado, o gerente ou o RH marca na janela do dia da escala se é "Paga" (110% no domingo, dobro no feriado) ou "Folga". Marcou folga, o ponto espera a folga a mais na escala em até 15 dias e destaca se ela não vier.

- Gap 4 decidido em 11/12/2026: falta de dia inteiro sem justificativa vai ao contador como falta e é descontada na folha; o banco de horas não muda. O DSR da semana fica para o RH decidir.

- Gap 5 decidido em 11/12/2026: marcação "Tem acordo de banco de horas" no colaborador. Sem ela, a hora a mais vai à folha no próprio mês, com 60%. Menor de 18 anos sai pela data de nascimento. A gestante ainda está em aberto.

- Gestante, decidido em 11/12/2026: a gestação é uma tabela própria, com várias por colaboradora (início, previsão e data do parto). Precisa prever o caso de perda do bebê. O ponto tira a colaboradora do banco de horas pelas datas.

- Perda do bebê, decidido em 11/12/2026 (pela lei): até a 23ª semana é aborto, com 2 semanas de repouso (CLT art. 395), e o banco volta depois delas. Da 23ª semana em diante conta como parto: licença de 120 dias e 5 meses fora do banco.

- Gap 6 decidido em 11/12/2026: o RH lança o saldo inicial do banco de cada colaborador, com motivo, a partir do controle manual.

- Gap 7 decidido em 11/12/2026: o atestado ganha uma tabela própria (não uma tela). O RH lança o que está no documento e sobe a foto. Hoje o afastamento (tblafastamento) tem o motivo "atestado longo", que sobrepõe essa tela.

- Atestado na escala, decidido em 11/12/2026: a escala lê a tabela de atestados e mostra os dias em roxo, junto com os afastamentos, sem lançamento à parte. O afastamento deixa de ser usado para atestado e fica para INSS, maternidade e parecidos.

- Gap 8 decidido em 11/12/2026: o RH completa o PIS na tela da pessoa antes de o ponto começar. O ponto mostra a lista de quem bate ponto e está sem PIS.

- Gap 9 decidido em 11/12/2026: sem escala no dia, o ponto não usa o horário padrão. O previsto é a carga do dia (carga semanal ÷ 5, hoje 8h24), sem horário. A diferença do dia segue as regras do banco de horas e da hora extra. Sem horário não há atraso nem tolerância: conta só o total do dia.

- Gap 10 decidido em 11/12/2026: o atestado técnico e termo de responsabilidade (Portaria 671, art. 89) fica fora do sistema. O PDF é gerado aqui, no chat, e assinado pelo Fábio.

Gaps da segunda rodada (11/12/2026):
11. Saldo do dia com escala: contra a carga do dia (8h24) ou contra o horário escalado. No planejamento da escala ficou "sábado mais curto vai para o banco", o que só fecha se for contra a carga.
12. Amamentação: na escala, os 2 intervalos de 30 min são só buracos entre os trechos, iguais ao almoço. Pela lei (art. 396) são tempo pago, e o ponto descontaria.
13. Diária avulsa de CLT na folga: o colaborador bate ponto e recebe a diária por título. O ponto contaria as mesmas horas de novo, como banco ou hora extra.
14. Rescisão no meio do mês: o contador precisa do ponto até o dia da rescisão, antes de o mês fechar, com a sobra do banco paga com 60% (cl. 24 G) e o saldo negativo sem desconto (cl. 24 I).
15. Batida repetida (bateu duas vezes seguidas): o ponto ignora sozinho ou o RH desconsidera, com motivo, sem apagar a original.
16. Menos de 11 h entre jornadas (dezembro, loja aberta até tarde): o tempo que faltou é pago como hora extra (art. 66, OJ 355 do TST). A escala só avisa.
17. Batida ímpar (faltou entrada ou saída) na hora de fechar o mês: só avisa ou recusa fechar.

- Gap 11 decidido em 11/12/2026: o saldo do dia é o trabalhado menos a carga do dia (carga semanal ÷ 5, hoje 8h24), com ou sem escala. O horário escalado serve só para o atraso e a tolerância. Sábado escalado mais curto vira saldo negativo no banco.

- Gap 12 decidido em 11/12/2026: o RH lança a amamentação na mesma tabela do atestado, com outro tipo, com o período e o documento. Dentro do período, o ponto conta os 2 intervalos de 30 min como trabalhados (art. 396), no meio ou juntos no começo ou no fim do turno (cl. 26).

- Gap 13 decidido em 11/12/2026: diária avulsa de CLT com batida no dia, caso a caso. O ponto destaca o dia, e o RH decide se as horas ficam com a diária, fora da apuração, ou entram no ponto.

- Gap 14 decidido em 11/12/2026: na rescisão, o RH tira o relatório só desse colaborador, do dia 26 até a data da rescisão, com a sobra do banco a pagar com 60% (cl. 24 G). O saldo negativo não é descontado (cl. 24 I). O mês dos outros continua aberto.

- Gap 15 decidido em 11/12/2026: batida repetida (mesma pessoa, menos de 5 minutos entre as duas) o ponto resolve sozinho. Na entrada vale a primeira, na saída vale a segunda; a outra aparece riscada, sem apagar. O RH pode trocar à mão qual delas vale.

- Gap 16 decidido em 11/12/2026: menos de 11 h entre jornadas, o tempo que faltou vai para a folha como hora extra da convenção, com 60% (OJ 355 do TST), e não vira saldo no banco.

- Gap 17 decidido em 11/12/2026: com dia de batida ímpar, o Fechar o mês recusa e lista os dias. O RH inclui a batida que falta, com motivo, e fecha depois.

- Plano escrito em 11/12/2026 no doc-10, seção Ponto (fase 6, TASK-312), esperando a aprovação do Fábio. A Portaria 671 trouxe mais dois pontos, que estão em Em aberto: o AEJ vai assinado com certificado ICP-Brasil (.p7s, arts. 86 e 88), e o atestado técnico pede assinatura qualificada de pessoa física (art. 89, §2).

- Quem vê e ajusta o ponto, decidido em 11/12/2026: o gerente e o RH veem e fazem ajustes; o colaborador vê o dele, só leitura. O ponto do colaborador é um componente só, reutilizado na tela do Ponto e na Minha escala. Isso muda a decisão anterior de que só o RH lança abono e batida incluída; falta dizer até onde vão os ajustes do gerente.

- Ajustes do gerente, decidido em 11/12/2026: nas unidades da filial dele, o gerente faz tudo menos fechar: batidas, abono, diária, DSR e a decisão do saldo negativo no fim do semestre. Só o RH fecha e reabre o mês e cuida dos cadastros (acordo de banco, gestações, atestados e saldo inicial).

- Decidido em 11/12/2026: o Fechar o mês também recusa enquanto houver decisão pendente (domingo ou feriado sem Paga ou Folga, diária de CLT, DSR, saldo negativo no fim do semestre) e lista o que falta.

- Desenvolvedora do programa de ponto, dito pelo Fábio em 11/12/2026: a FDF (filial 201 no sistema, com certificado A1). Ela vai no registro 08 do AEJ e no atestado técnico. A assinatura do AEJ ficou em aberto: ele respondeu "A1 de cada filial", mas a Portaria 671 (art. 86, parágrafo único, II) pede a assinatura do desenvolvedor.

- Assinatura do AEJ, decidido em 11/12/2026: com o certificado A1 de cada filial empregadora, o mesmo da NF-e. O Fábio decidiu sabendo que o art. 86, parágrafo único, II, fala na assinatura do desenvolvedor.

- Atestado técnico, decidido em 11/12/2026: o PDF é gerado no chat, com o Fábio como responsável técnico e como representante legal da FDF, e ele assina os dois com o e-CPF. Com isso não sobrou ponto em aberto no plano do doc-10.

Gaps da terceira rodada (11/12/2026, revisando o plano do doc-10):
18. Quem não tem banco e foi escalado abaixo da carga (ex.: sábado curto): o saldo negativo do dia vai à folha como atraso, e o colaborador seria descontado por horas que a empresa não escalou.
19. Dia sem escala no AEJ e no espelho: o leiaute exige um horário contratual, com entrada e saída, na primeira entrada do dia (registro 04 e campo codHorContratual do 05), e sem escala não há horário.

- Gap 18 decidido em 11/12/2026: para quem não tem banco também vale a conta contra a carga. O dia escalado abaixo da carga (sábado curto) é descontado na folha como atraso.

- Gap 19 decidido em 11/12/2026: num dia sem escala, o espelho e o AEJ mostram o horário padrão do colaborador como horário contratual. A apuração do dia continua só pela carga, sem atraso nem tolerância.
<!-- SECTION:NOTES:END -->
