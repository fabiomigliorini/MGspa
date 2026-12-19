---
id: TASK-336
title: RH não consegue corrigir as contas do dia no ponto
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-19 21:43'
updated_date: '2026-12-19 21:57'
labels:
  - pessoas
dependencies: []
priority: high
type: feature
ordinal: 347000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: 19/12/2026. Um colaborador ganhou o acordo de banco de horas no meio do mês e o RH não tinha como dizer quais dias iam para o banco e quais não. Hoje o ponto decide sozinho cada conta do dia, e o destino do saldo é tudo ou nada (banco, ou hora extra, ou desconto), lido da marcação do cadastro como ela está agora.

Decisão do Fábio (19/12/2026): o RH é soberano. Toda conta do dia é a sugestão do sistema, e o RH tem onde corrigir aquele dia: se vai para o banco, se é hora extra, o percentual, etc. Pode ser parcial (passou 2 h: um pedaço no banco, outro como hora extra), e há dias combinados com o colaborador para não ir ao banco. Regra de lei ou convenção vira aviso. A única validação do sistema é o total corrigido bater com o total das batidas.

Contas que o ponto faz hoje sem correção do RH (api/app/Mg/Ponto/PontoApuracaoService.php): carga do dia, tolerância, atraso, falta, hora noturna reduzida, intervalo curto, interjornada, destino do saldo (temBanco), percentual da hora extra, domingo e feriado sem banco, gestante e menor de 18 fora do banco. Já têm correção: incluir ou desconsiderar batida, Paga/Folga, DSR, diária, atestado/abono.

Absorveu a TASK-335 (Ponto tira gestante e menor de 18 do banco de horas sem o RH decidir), arquivada.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Cada conta do dia no ponto é uma sugestão, e o RH tem onde corrigir aquele dia
- [ ] #2 O saldo do dia pode ser dividido entre banco, hora extra (com o percentual) e desconto
- [ ] #3 O sistema só recusa a correção quando o total não bate com as batidas
- [ ] #4 O ponto deixa de tirar do banco de horas sozinho o menor de 18 anos e a gestante: vale a decisão do RH
- [ ] #5 O ponto mostra ao RH um aviso quando o colaborador com banco de horas é menor de 18 anos ou está gestante
- [ ] #6 A janela do dia mostra a escala e as batidas lado a lado, numa tabela (Entrada 1, Saída 1… × Escala e Batida), e a barra do dia acompanha cada alteração
- [ ] #7 As batidas entram na ordem do horário: o + da Batida inclui uma com motivo e as outras se reorganizam; a incluída tem alterar e excluir, a do relógio só excluir com motivo (a original fica guardada)
- [ ] #8 A escala do dia se altera na mesma janela, sem esconder as batidas: tocar num horário abre o trecho inteiro (entrada e saída, com Excluir), o + da Escala inclui trecho; Trabalha/Folga/Feriado, usar o padrão e unidade/setor também; cada popup grava na hora e, na semana publicada, pede o motivo e gera o ciente
- [ ] #9 Atraso e falta saem do Decidir: o ponto sempre calcula o desconto, e o RH altera depois no popup das contas; o lançamento de atestado ou abono continua na janela, no + de Atestados e abonos
- [x] #10 A barra do dia tem canto arredondado só nas pontas de cada trecho, e reto onde uma cor encosta na outra
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
19/12/2026 — Janela do dia (pessoas/src/components/escala/DialogDia.vue) entrou nesta task a pedido do Fábio. Sintoma: "alterar o dia parece que vai alterar as batidas, e esconde tudo"; escala e batida são coisas diferentes, mas convivem na mesma tela. É nessa mesma janela que o RH corrige as contas do dia (banco, hora extra, percentual…), ACs #1 e #2. Desenho combinado no chat: tabela Entrada/Saída × Escala/Batida; batidas sempre na ordem do horário (com 3 batidas não dá pra saber qual faltou: o ? fica na última linha); repetida/desconsiderada fica embaixo, riscada, em "Fora da conta"; afastamento, Tirou/Não tirou, trocar folga, diária, atestados/abonos e Decidir continuam abaixo da tabela. Esboço: /tmp/claude-1000/-opt-www-MGspa/33e3066c-e924-56b2-ad1e-8d884fa3716e/scratchpad/dia/mock.png

19/12/2026 — Onde o RH corrige as contas (AC #1/#2), decidido pelo Fábio: tocar na linha Trab. / Saldo / Extra / Atraso da janela do dia abre um popup que divide o saldo entre Banco, Hora extra (com o percentual) e Desconto; o total tem que bater com as batidas e o popup grava na hora, como os outros.

19/12/2026 — Atraso e falta, decidido pelo Fábio: "você sempre vai calcular, mas o RH pode alterar depois". Não há mais decisão pendente de atraso/falta no Decidir; o desconto calculado é a sugestão e o RH altera no popup das contas. O botão "Lançar atestado ou abono", que hoje mora nesse item do Decidir, vai para um + no título Atestados e abonos da janela.
<!-- SECTION:NOTES:END -->
