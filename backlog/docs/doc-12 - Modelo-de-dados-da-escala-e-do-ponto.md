---
id: doc-12
title: Modelo de dados da escala e do ponto
type: specification
created_date: '2026-12-20 08:59'
---


# Modelo de dados da escala e do ponto

Discutido com o Fábio em 19 e 20/12/2026, depois da TASK-336 (RH não consegue corrigir as contas
do dia no ponto). O desenho ER final está no chat de 20/12 (er7.png). As fases são as tasks
TASK-339 (dia do ponto), TASK-340 (telas), TASK-341 (escala assinada, depende da TASK-337) e
TASK-342 (tirar o que sobrou).

## Ideias que mandam

- **A escala de verdade é o dia do ponto (`tblpontodia`).** O RH mexe à vontade e o colaborador
  vê no celular, ao vivo, sem assinar nada. Colaborador doente, convocar outro, trocar folga:
  edita os dias, sem documento e sem histórico.
- **A escala assinada é outra coisa.** Quando o RH quiser, emite um documento (PDF) por
  colaborador com o período (ex. o mês), no módulo de Documentos (TASK-337). Os dias que foram
  para o PDF ficam na `tblescaladia`, presos ao documento, e só servem para mostrar o dia que
  diverge do último assinado. Prazo de 10 dias: só aviso, "a vida real é diferente".
- **RH soberano.** Toda conta é sugestão do ponto; o RH decide no dia. A única trava é bater com
  as batidas. Lei e convenção viram aviso, nunca trava nem automação.
- **Dado numa tabela só.** Nada de saldo, trabalhado ou lugar copiados de outra tabela.

## Tabelas

### `tblpontodia` (nasce da `tblescaladia` de hoje, renomeada)

Um por colaborador e data (unique). Nasce na montagem da escala ou na primeira batida.

| Coluna | O que é |
|---|---|
| codpontodia | PK (o codescaladia de hoje) |
| codcolaborador, data | unique |
| tipo | T trabalha, F folga, H feriado (não trabalha e não conta como folga). T pode não ter turno (sem horário definido) |
| carga | minutos devidos no dia. Sugestão do ponto (cargo, feriado, folga a mais); o RH troca |
| codpontodiacompensada | no dia de folga: o feriado ou domingo trabalhado que ela compensa |
| correcao, codusuariocorrecao | o RH assumiu a conta do dia: a conta da máquina não sobrescreve |
| motivo | opcional |
| codescalasemana | fica até a TASK-341 (publicação e ciente da semana de hoje) |

Saem da `tblescaladia` de hoje: horario (vira turno), codunidadenegocio e codsetor (vão para o
turno), confirmada/confirmacao/codusuarioconfirmacao, compensacao (pago = carga 0; folga = outro
dia aponta pelo codpontodiacompensada).

### `tblpontodiahorario`

Os turnos da escala do dia: codpontodia, entrada, saida (timestamp), codsetor (a loja vem do
setor). Hoje o turno termina no mesmo dia: passar da meia-noite pede remodelar a leitura das
batidas (TASK-344). De manhã numa loja e à tarde em outra: dois turnos.
O dia sem turno (folga, feriado, trabalha sem horário) aparece no setor do colaborador no período
(`tblperiodocolaborador`).

### `tblpontodiatotalizador`

N por dia: codpontodia, totalizador, percentual, minutos. Unique (codpontodia, totalizador,
percentual).

- **Fecham com as batidas:** banco (±), extra (por percentual), falta, atraso, abono,
  desconsiderado (±).
- **À parte:** noturno, intervalo (indenização do almoço curto), interjornada, dsr.

Única trava: `banco + extra − falta − atraso − abono ± desconsiderado = trabalhado das batidas − carga`.
O trabalhado sai das batidas válidas, com a hora noturna reduzida; não é gravado.

Sem `correcao`, o ponto regrava os totalizadores a cada batida e a cada mudança do dia. Com
`correcao`, ficam os do RH, e se a soma deixar de fechar o dia mostra o aviso.

### `tblbatida`

Continua o registro legal (nsr, pis, batida, origem, tratamento). Ganha `codpontodia`: a batida
até as 5h entra no dia anterior uma vez só, quando entra; o RH pode mudar o dia. O codcolaborador
saiu na TASK-342: de quem é a batida, o dia diz. A incluída, a do celular e a do Secullum (o número
do ponto no lugar do PIS) sempre têm dia: o dia que não existe nasce, mesmo sem setor no período
(nasce sem turno) e fora do contrato. A do relógio por PIS sem dono fica sem dia.

### `tblescaladia` (TASK-341)

A foto de cada dia no documento assinado: coddocumento, codcolaborador, data, tipo, horario
(jsonb, turnos com setor). Nunca se edita. Compara pelo codcolaborador + data com o último
documento assinado.

## O que o RH decide e onde

| Decisão | Onde |
|---|---|
| Alterar a escala, realocar jornada, trocar folga, convocar outro | tipo e turnos dos dias |
| Folga descontada do banco | dia F com carga → banco negativo |
| Abonar falta parcial ou total | abono, com ou sem atestado (o tblatestado só sugere) |
| Banco ou hora extra | banco / extra com o percentual; a sugestão põe até 2 h por dia no banco e o resto em extra (TASK-379) |
| Adicional noturno, intervalo, interjornada | totalizadores à parte |
| Tolerância (só de quem não tem banco; quem tem leva os minutos para o banco, TASK-379), almoço já indenizado, horas pagas na diária | desconsiderado |
| Feriado trabalhado | pago: carga 0 e extra; folga: outro dia F com codpontodiacompensada |
| DSR | liga ou desliga o totalizador dsr (no domingo da semana) |
| Batida no dia errado, esquecida, repetida | muda o codpontodia, inclui manual, desconsidera |

## Regras do servidor (nenhuma muda tabela)

- Quem não bate ponto (`tblcolaborador.bateponto` falso) tem escala e não tem conta.
- Recálculo em cascata: o dia seguinte (interjornada) e a semana (DSR); atestado, afastamento,
  feriado e convenção mexem em vários dias. Respeita `correcao` e período fechado.
- Batida que chega depois do fechamento entra presa ao dia; a conta não muda; aviso.
- Batida ímpar: a conta do dia espera o RH incluir ou desconsiderar.
- Dia sem `tblpontodia` não tem carga e não vira falta: aviso "sem escala".
- Antes da contratação ou depois da rescisão: aviso.
- `desconsiderado` positivo, banco de menor de 18 ou gestante, banco no domingo ou feriado,
  menos de 11 h, menos de 10 dias: aviso.
- Turnos do dia não encavalam.

## Saem

tblescalasemana, tblescalaalteracao, tblescalaciente e tblpontociente (viram documento),
tblpontodsr, tblescaladiatotalizador, tbldiaria.ponto, e da tblpontodia de hoje (a foto do
fechamento) banco e dados. Fechar o período só trava (`tblperiodo.pontofechado`).

## Fechamento e conferência (TASK-379)

- `tblpontofechamento` (codperiodo, codcolaborador): a linha existe = o ponto do colaborador está
  fechado no período, e nada dele muda. Reabrir apaga a linha.
- `tblperiodo.pontofechado`: só fecha com todos os que batem ponto fechados.
- Fechar não envia o espelho: o RH envia para assinar em outro botão, com o ponto dele fechado.
- O espelho enviado é um documento (`tbldocumento`, `integracao = 'espelho-ponto'`, com `codperiodo` e
  `codcolaborador`), que se assina pelo QR code, pelo link ou em Meus documentos (TASK-341). A pessoa
  vê e assina o próprio PDF do espelho, congelado no envio (`original`). Reabrir o ponto cancela o
  que falta assinar. A `tblpontociente` saiu.
- `tblpontoconferencia` (codunidadenegocio, data): o RH marcou o dia da unidade como conferido.
  Não trava nada.
