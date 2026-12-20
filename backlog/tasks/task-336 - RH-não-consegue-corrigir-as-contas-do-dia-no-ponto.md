---
id: TASK-336
title: RH não consegue corrigir as contas do dia no ponto
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-19 21:43'
updated_date: '2026-12-20 08:55'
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
- [x] #1 Cada conta do dia no ponto é uma sugestão, e o RH tem onde corrigir aquele dia
- [x] #2 O saldo do dia pode ser dividido entre banco, hora extra (com o percentual) e desconto
- [x] #3 O sistema só recusa a correção quando o total não bate com as batidas
- [x] #4 O ponto deixa de tirar do banco de horas sozinho o menor de 18 anos e a gestante: vale a decisão do RH
- [x] #5 O ponto mostra ao RH um aviso quando o colaborador com banco de horas é menor de 18 anos ou está gestante
- [x] #6 A janela do dia mostra a escala e as batidas lado a lado, numa tabela (Entrada 1, Saída 1… × Escala e Batida), e a barra do dia acompanha cada alteração
- [x] #7 As batidas entram na ordem do horário: o + da Batida inclui uma com motivo e as outras se reorganizam; a incluída tem alterar e excluir, a do relógio só excluir com motivo (a original fica guardada)
- [x] #8 A escala do dia se altera na mesma janela, sem esconder as batidas: tocar num horário abre o trecho inteiro (entrada e saída, com Excluir), o + da Escala inclui trecho; Trabalha/Folga/Feriado, usar o padrão e unidade/setor também; cada popup grava na hora, sem motivo obrigatório
- [x] #9 Atraso e falta saem do Decidir: o ponto sempre calcula o desconto, e o RH altera depois no popup das contas; o lançamento de atestado ou abono continua na janela, no + de Atestados e abonos
- [x] #10 A barra do dia tem canto arredondado só nas pontas de cada trecho, e reto onde uma cor encosta na outra
- [x] #11 O DSR da semana com falta ou atraso de mais de 2 h sai descontado de saída (sugestão do ponto), e o gerente ou o RH liga e desliga: desconta ou não desconta; não trava mais o fechamento do período
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
19/12/2026 — Janela do dia (pessoas/src/components/escala/DialogDia.vue) entrou nesta task a pedido do Fábio. Sintoma: "alterar o dia parece que vai alterar as batidas, e esconde tudo"; escala e batida são coisas diferentes, mas convivem na mesma tela. É nessa mesma janela que o RH corrige as contas do dia (banco, hora extra, percentual…), ACs #1 e #2. Desenho combinado no chat: tabela Entrada/Saída × Escala/Batida; batidas sempre na ordem do horário (com 3 batidas não dá pra saber qual faltou: o ? fica na última linha); repetida/desconsiderada fica embaixo, riscada, em "Fora da conta"; afastamento, Tirou/Não tirou, trocar folga, diária, atestados/abonos e Decidir continuam abaixo da tabela. Esboço: /tmp/claude-1000/-opt-www-MGspa/33e3066c-e924-56b2-ad1e-8d884fa3716e/scratchpad/dia/mock.png

19/12/2026 — Onde o RH corrige as contas (AC #1/#2), decidido pelo Fábio: tocar na linha Trab. / Saldo / Extra / Atraso da janela do dia abre um popup que divide o saldo entre Banco, Hora extra (com o percentual) e Desconto; o total tem que bater com as batidas e o popup grava na hora, como os outros.

19/12/2026 — Atraso e falta, decidido pelo Fábio: "você sempre vai calcular, mas o RH pode alterar depois". Não há mais decisão pendente de atraso/falta no Decidir; o desconto calculado é a sugestão e o RH altera no popup das contas. O botão "Lançar atestado ou abono", que hoje mora nesse item do Decidir, vai para um + no título Atestados e abonos da janela.

19/12/2026 — Implementado (ACs #1–#3 e #6–#9; #4/#5 ficam para depois).
- Correção das contas (refeita em 19/12 a pedido do Fábio: "uma filha pro dia com uma linha pra cada totalizador"): tabela tblescaladiatotalizador (api/database/escaladia_totalizador.sql, rodado no dev), filha do tblescaladia, uma linha por totalizador (banco, extra com percentual da convenção, falta, atraso, noturno, intervalo). Sem linhas valem os do ponto (a sugestão). Os do saldo (banco + extra - falta - atraso) têm que somar o saldo das batidas: é a única recusa, e é também como se sabe que as batidas mudaram depois (a soma deixa de bater, a correção para de valer e aparece o aviso). Noturno e intervalo ficam à parte. O dia apurado traz totalizadores (só os com valor) e correcao (alvo, percentuais, sugestão, corrigida, mudou). Dia fechado vem do tblpontodia, sem recalcular.
- Regra única: banco + extras - desconto = saldo do dia (com a interjornada; na falta, menos a carga). PUT v1/ponto/correcao grava; DELETE v1/ponto/correcao/{cod}/{data} volta à sugestão. Só o RH (ponto.rh).
- Batida incluída se altera (PUT v1/ponto/batida/{cod}): exclui e inclui de novo, com o motivo, para a auditoria mostrar quem mudou. A do relógio só sai da conta.
- Janela do dia: pessoas/src/components/escala/DialogDia.vue, 700px em duas colunas (7 + 5): à esquerda Trabalha/Folga/Feriado em botões agrupados e a tabela Escala x Batida com os totais e o padrão embaixo do horário que difere; à direita as contas do dia em coluna (Trabalhado, Carga, Saldo, "O saldo vai para", "À parte"). Tocar na batida abre os detalhes dela com as ações. DSR: o ponto desconta e o gerente ou o RH liga e desliga, sem travar o fechamento. Escala sem motivo obrigatório (a publicação e o ciente serão revistos à parte); janelinhas novas DialogBatida, DialogContasDia (components/ponto) e DialogAlterarDia (components/escala), cada uma grava na hora. EscalaDiaService::detalhe devolve lugar (nomes da unidade e do setor do dia).
19/12/2026 — ACs #4 e #5: o temBanco (PontoApuracaoService) olha só o acordo (tblcolaborador.bancohoras). Menor de 18 e gestante até 5 meses depois do parto (na perda, ver fimImpedimentoGestacao) não saem mais do banco sozinhos: o dia que manda minutos ao banco ganha o aviso "Menor de 18 anos / Gestante / Depois do parto, até dd/mm/aaaa: a lei não permite banco de horas" (impedimentoBanco), e o RH corrige o dia no popup das contas se quiser. O card Gestações diz "Aviso no banco de horas até …".

19/12/2026 — Reestruturação da escala e do ponto discutida com o Fábio (modelo ER: tblpontodia no centro, com tblpontodiahorario, tblpontodiatotalizador e tblbatida.codpontodia; a escala assinada vira documento da TASK-337). Decisão: esta task fecha com o que tem; a tblescaladiatotalizador será migrada para a tblpontodiatotalizador na fase 1 da reestruturação.
<!-- SECTION:NOTES:END -->
