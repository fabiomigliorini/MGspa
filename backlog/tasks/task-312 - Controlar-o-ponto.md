---
id: TASK-312
title: Controlar o ponto
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-11 04:06'
updated_date: '2026-12-12 20:39'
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
- [x] #1 Ordenar as batidas pelo horário e casar com o horário previsto da escala, nunca pela ordem de chegada
- [x] #2 Batida incluída pelo gerente ou pelo RH, com motivo, sem alterar a original
- [x] #3 Apurar o dia: atraso, falta, tolerância do art. 58, hora extra da convenção (60%, 110% no domingo, feriado em dobro ou folga em até 15 dias), indenização do almoço curto e adicional noturno
- [x] #4 Abono de falta e atraso pelo gerente ou pelo RH, com motivo
- [x] #5 DSR: mostrar a semana com falta ou atraso sem justificativa para o gerente ou o RH decidir
- [x] #6 Espelho do mês com a assinatura do ciente do colaborador
- [x] #7 Relatório de totais por pessoa para o contador
- [x] #8 AEJ da Portaria 671, e o PDF do atestado técnico feito fora do sistema
- [x] #9 Fechar e reabrir o mês do ponto, de 26 a 25
- [x] #10 Paga ou Folga no domingo e no feriado trabalhados, na janela do dia da escala
- [x] #11 Marcação de acordo de banco de horas e gestações do colaborador, com a perda do bebê
- [x] #12 Saldo inicial do banco lançado pelo RH
- [x] #13 Tabela de atestados com a foto do documento, lida pelo ponto e pela escala
- [x] #14 Lista de quem bate ponto e está sem PIS
- [x] #15 Banco de horas por semestre (26/12 a 25/06 e 26/06 a 25/12); saldo negativo decidido caso a caso
- [x] #16 Amamentação lançada na tabela do atestado, com outro tipo, contada como trabalhada
- [x] #17 Relatório da rescisão: só o colaborador, do dia 26 até a rescisão
- [x] #18 Batida repetida: na entrada vale a primeira, na saída a segunda; o gerente ou o RH pode trocar
- [x] #19 Ponto do colaborador num componente só: gerente e RH ajustam, o colaborador vê o dele só leitura na Minha escala
- [x] #20 Número de fabricação do relógio lido da página de Configurações em toda importação; aparelho trocado vira relógio novo
<!-- AC:END -->

## Implementation Plan

<!-- SECTION:PLAN:BEGIN -->
Spec: doc-10, seção Ponto (fase 6, TASK-312). Ordem do core para as beiradas; cada etapa fica na árvore e é conferida na tela da etapa anterior.

1. Tabelas: api/database/ponto.sql com tudo o que está no doc-10 (tblbatida origem/tratamento, tblrelogioponto.numerofabricacao, tblcolaborador.bancohoras, tblgestacao, tblatestado, tblescaladia.compensacao e codescaladiacompensada, tbldiaria.ponto, tblpontomes, tblpontodia, tblpontodsr, tblbancohoras, tblpontociente). Roda no dev.
2. Core, só leitura: apuração do dia (Mg\Ponto\PontoApuracaoService, cálculo puro) e o ponto do colaborador num componente só (pessoas/src/components/ponto/PontoColaborador.vue, rota /ponto/:mes/:codcolaborador). Batidas ordenadas em pares, batida repetida, carga, trabalhado, saldo, tolerância, atraso, falta, almoço curto, interjornada, adicional noturno e dia sem escala.
3. Janela do dia com os ajustes: incluir, desconsiderar e trocar a batida que vale, com motivo. Permissão: RH em tudo, gerente nas unidades da filial dele.
4. Tela do mês /ponto/:mes (menu Recursos Humanos, RH e gerente): resumo em cards, colaboradores por filial com os totais e o ⚠, lista de quem bate ponto sem PIS.
5. Cadastros do colaborador (RH, tela da pessoa): marcação do acordo de banco, card Gestações e card Atestados (tipos, período, documento e foto no disco atestado; amamentação e abono). A apuração usa os atestados, e a escala os mostra em roxo no lugar do afastamento.
6. Decisões do dia: Paga ou Folga no domingo e no feriado trabalhados (janela do dia da escala, com a folga que compensa), diária de CLT com batida, DSR da semana.
7. Banco de horas: impedidos (menor de 18 e gestação), saldo do semestre, saldo inicial, fim do semestre (sobra paga com 60%, negativa decidida por colaborador).
8. Fechar e reabrir o mês (só o RH): recusa com batida ímpar ou decisão pendente; grava tblpontodia.
9. Relatório do contador (PDF por filial) e relatório da rescisão.
10. Espelho em PDF, Minha escala com o componente só leitura, e ciente do espelho com a assinatura.
11. AEJ (Anexo VI) por filial e período, com o número de fabricação lido do cabeçalho do AFD, assinado em .p7s com o A1 da filial.
12. Atestado técnico: o PDF gerado no chat, fora do sistema, para o Fábio assinar com o e-CPF.
<!-- SECTION:PLAN:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Etapas 1 a 12 feitas em 11/12, na árvore, sem commit. Decisões de implementação a conferir:
- Sem escala, a carga do dia só conta no dia em que bateu ponto (o doc diz carga em todo dia sem escala).
- Reabrir o mês apaga o pedido de ciente que ninguém assinou; o assinado fica. O espelho em PDF mostra a assinatura do último pedido.
- AEJ: um zip por filial e mês do ponto (o .txt e o .txt.p7s), só o RH. O mês corrente vai até ontem. Recusa se o relógio ainda não tem o número de fabricação (lido do cabeçalho do AFD na importação), se alguém não tem horário contratual no mês ou não tem CPF.
- AEJ, registro 04/05: o horário do dia é o escalado; sem escala, o padrão do dia da semana; no domingo ou na folga trabalhados, o do dia de trabalho anterior.
- AEJ, registro 07: DSR (1) = dia de folga ou domingo sem batida; folga que compensa domingo/feriado = 4; falta sem justificativa = 2; banco = 3, só o movimento do dia (sem o saldo inicial nem a sobra paga do semestre).
- AEJ, registro 08: MGspa 1.0, FDF Serviços Administrativos (filial 201), e-mail do cadastro da pessoa.
- Atestado técnico: modelo do gov.br de 08/06/2022 (art. 89, § 1º, PAdES); 3 PDFs, um por empresa com gente batendo ponto (Migliorini & Migliorini, FDF Serviços, Vitorio Migliorini), Fábio como responsável legal e técnico. Fora do sistema.

Testes de 12/12 (API ponta a ponta em transação desfeita, AEJ conferido com openssl, telas no headless): corrigidos a folga a mais que mudava em mês fechado, o saldo negativo do banco que pedia decisão antes de o semestre acabar, a decisão do banco que ficava velha quando o saldo mudava depois (volta a pedir), o cadeado de fechar o mês que abria a confirmação com pendência ou antes do dia 25 (agora desabilitado com o motivo) e o plural de 'colaborador que bate ponto'.

Corte em 14/12/2026 (decidido em 12/12, PontoService::INICIO): o ponto só conta a partir do dia em que a escala começou; antes disso tudo fica de fora. Dezembro de 2026 vai de 14/12 a 25/12, o primeiro semestre do banco também começa em 14/12, os meses anteriores recusam ('O ponto conta a partir de 14/12/2026') e a seta do mês anterior fica desabilitada. Batida, tratamento, DSR, Paga ou Folga, diária e saldo inicial de antes do corte recusam; atestado que atravessa o corte grava e só conta do corte em diante. Motivo: sem escala o sistema supunha 8h24 em todo dia batido e o sábado de meio período virava 4h24 de atraso.

12/12/2026, número de fabricação do relógio (para o registro 02 do AEJ): o AFD filtrado por NSR ou por data vem sem o cabeçalho, e só o inteiro (3 MB, quase 1 minuto) traz o número; por isso ele nunca era gravado. Agora toda importação (a agendada e o botão Importar) entra no relógio e lê o 'Número do REP' da página de Configurações (rep.html?pgCode=4&opType=0, 4 KB, 0,1 s), HenrySuperFacil::numeroFabricacao. RelogioPontoService::aparelho: sem número, grava; igual, segue; diferente é outro aparelho (decidido pelo Fábio em 12/12): o relógio antigo fica inativo com as batidas dele e nasce um novo com o mesmo nome, unidade, modelo, endereço, usuário e senha, lido desde o NSR 1. O AEJ passou a ligar a batida ao relógio pelo codrelogioponto (antes era pelo nome, e dois 'Depósito' dariam o número errado). Lidos no dev: Depósito 00004001900072290, Botânico 00004001900052405, Imperial 00004001900045189.
<!-- SECTION:NOTES:END -->
