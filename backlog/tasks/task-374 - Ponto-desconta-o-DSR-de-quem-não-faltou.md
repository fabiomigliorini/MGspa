---
id: TASK-374
title: Ponto desconta o DSR de quem não faltou
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-26 11:53'
updated_date: '2026-12-26 16:25'
labels:
  - pessoas
dependencies: []
priority: high
type: bug
ordinal: 380000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Visto nos espelhos com os dados da produção em 26/12 (período 16): o Igor Soares dos Santos (199) almoça das 12:58 às 14:57, a escala diz almoço das 10:50 às 12:30, ele trabalhou 8:25 por dia, e o ponto sugere descontar o DSR de 20/12 (8:24). Hoje o atraso do dia para o DSR soma a entrada atrasada e a saída adiantada de cada trecho contra a escala (PontoApuracaoService, $dia['atraso'] e atrasoDsr, ATRASO_DSR = 120): a volta do almoço fora da escala vira atraso de mais de 2 h.

Regra decidida pelo Fábio em 26/12: "A gente só desconta DSR quando faltou um turno inteiro ou o dia inteiro." Quando o almoço muda de horário, normalmente é a pedido da empresa. O RH continua podendo ligar e desligar o desconto na semana.

Prioridade High: o período 16 está fechando e o desconto sai do salário; o RH desliga na mão enquanto isso.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Atraso (chegar tarde, sair cedo, almoço fora do horário da escala) não desconta mais o DSR
- [x] #2 Faltar um turno inteiro da escala no dia desconta o DSR da semana
- [x] #3 Faltar o dia inteiro continua descontando o DSR da semana
- [x] #4 O RH desconta ou não desconta o DSR à mão em qualquer semana, também na que o ponto não achou falta
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
26/12/2026: o DSR da semana agora se desconta só com falta do dia ou turno faltado. Turno faltado (decidido pelo Fábio em 26/12) = veio menos vezes do que os turnos da escala do dia: os pares de batidas mais os atestados e abonos de horas (cada um cobre um turno) contra os turnos do dia (tblpontodiahorario); dia['turnofaltado'] no PontoApuracaoService. Quem trabalha direto, sem almoço, num dia de dois turnos sai como turno faltado: o RH desliga o DSR. Saiu o atrasoDsr/ATRASO_DSR (atraso de mais de 2 h); o dia['atraso'] continua só como aviso no dia e para oferecer o abono em horas. A semana troca 'atrasos' por 'turnos' (PontoApuracaoService::semanas, PontoVisaoService::resumoSemanas, PontoDecisaoService::dsr).

O RH muda à mão o que o ponto calculou: na semana com falta, o gerente ou o RH liga e desliga o DSR na janela do dia da falta (como já era); na semana sem falta, o RH desconta na janela do domingo (PontoDecisaoService::dsr aceita o RH em qualquer semana; DialogDia mostra a chave no domingo para o RH).

Telas: escala do mês mostra 'falta de turno qua 16' no lugar de 'atraso qua 16'; a janela do dia mostra '1 turno faltado' no lugar de '1 atraso de mais de 2 h', e 'o ponto não achou falta' na semana sem falta.

Conferido na produção (só leitura), período 16, 83 colaboradores: o Igor e mais 9 com atraso de mais de 2 h não descontam mais; a Francilene (chegou 12:07 em 17/12, sem a manhã) continua descontando o DSR de 20/12; Tatiane 21/12, Maria José 23/12 e Juliana 22/12 faltaram a tarde (DSR de 27/12, no próximo período); Emilly 23/12 e Aline 22/12 sem a tarde mas com abono de horas cobrindo: não é turno faltado.
<!-- SECTION:NOTES:END -->
