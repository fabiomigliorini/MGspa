---
id: TASK-375
title: 'Gravar e mostrar as ocorrências do ponto no dia, com o desconto do DSR'
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-26 17:03'
updated_date: '2026-12-26 19:25'
labels:
  - pessoas
dependencies: []
priority: medium
type: feature
ordinal: 381000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 26/12, depois da TASK-374: levantar as ocorrências do dia do ponto, gravá-las, recalcular a cada batida (automática ou manual), o RH ajustar, e o desconto do DSR conforme a ocorrência, marcado no dia, com o RH marcando e desmarcando.

Levantamento (26/12):
- Já gravadas como contas do dia (tblpontodiatotalizador, regravadas a cada batida, corrigidas pelo RH, congeladas no fechamento): falta do dia, atraso (saldo negativo de quem não tem banco), banco, extra, abono, desconsiderado, noturno, intervalo menor que o mínimo (art. 71), interjornada menor que 11 h (art. 66), DSR no domingo.
- Calculadas na hora, sem gravar: falta de turno (TASK-374, dia['turnofaltado']), atraso contra a escala (aviso), batida ímpar, Paga ou Folga, diária.
- Novas, escolhidas pelo Fábio (todas): chegou atrasado e saiu antes separados; intervalo maior que 2 h (art. 71, salvo acordo); jornada longa (mais de 10 h no dia, art. 59; mais de 6 h direto sem intervalo); folgas da semana e do domingo (mais de 6 dias seguidos sem folga, OJ 410 do TST; mais de 3 semanas sem folga num domingo, Lei 10.101/2000 art. 6º; mulher a cada 15 dias, art. 386).

Proposta discutida: as ocorrências novas entram como contas à parte do dia (como noturno, intervalo e interjornada), sem tabela nova e sem duplicar o que já é conta; o RH ajusta na mesma correção do dia (TASK-336). O desconto do DSR passa a ser marcado no dia da ocorrência (o ponto marca sozinho na falta do dia e na falta de turno; o RH marca e desmarca) e o domingo só soma, no lugar da chave do DSR no domingo da TASK-374. Limite da lei é aviso, nunca trava.

Cuidado com o nome: no sistema, Ocorrências já é a tela das batidas a conferir (rosto, batida rejeitada; TASK-371).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Chegou atrasado e saiu antes, separados, com os minutos de cada um
- [x] #2 Intervalo maior que 2 h
- [x] #3 Mais de 2 h extras no dia e mais de 6 h direto sem intervalo
- [x] #4 Mais de 6 dias seguidos sem folga e mais de 3 semanas sem folga num domingo (mulher: 15 dias)
- [x] #5 Falta de turno gravada no dia
- [x] #6 As ocorrências ficam gravadas e se recalculam a cada batida, do relógio, do app ou incluída à mão; o RH ajusta
- [x] #7 O desconto do DSR é marcado no dia: o ponto marca sozinho na falta do dia e na falta de turno, o RH marca e desmarca, e o domingo soma
- [x] #8 As ocorrências aparecem na escala do mês, na tela do colaborador e no espelho
- [x] #9 Limite da lei é aviso, nunca trava
- [x] #10 O RH ignora uma ocorrência sem congelar as contas do dia; se o valor dela mudar depois, ela volta a valer
- [x] #11 A marca do DSR muda enquanto o período do domingo estiver aberto, mesmo com o dia já fechado
- [x] #12 No espelho, o domingo com DSR descontado diz o dia e a ocorrência que causaram o desconto
- [x] #13 Lançar ou apagar atestado recalcula os dias dele
- [x] #14 A conta Atraso passa a se chamar Horas falta, e a falta do dia também aparece como Horas falta; nos totais, uma linha de Horas falta com os dias faltados
- [x] #15 Turno faltado vai para Horas falta, também de quem tem banco; o RH decide mandar para o banco (corrigindo as contas, ou ignorando a falta de turno, que também tira a sugestão do DSR)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
26/12/2026, plano (prévia com dados da produção mostrada ao Fábio):
- Cada ocorrência gravada como conta à parte do dia (tblpontodiatotalizador, nomes novos liberados por .sql): falta de turno, chegou atrasado, saiu antes, intervalo maior que 2 h, mais de 10 h no dia, mais de 6 h direto, 7º dia seguido sem folga, domingo sem folga. Recalcula a cada batida (regravar, como as contas); dia corrigido pelo RH fica; fechado congela. O RH ajusta na correção das contas do dia.
- DSR marcado no dia (Desconta o DSR da semana): o ponto marca na falta do dia e na falta de turno; o RH marca e desmarca; a semana desconta se algum dia estiver marcado. Sai a chave do domingo (TASK-374); o dsr já gravado num domingo continua valendo (o domingo é um dia da semana).
- Chegou atrasado = só a primeira entrada do dia; saiu antes = só a última saída, fora da tolerância do art. 58; almoço em outro horário não é atraso; com falta de turno, sem atraso repetido.
- Decidido pelo Fábio em 26/12: 7º dia seguido e domingo sem folga só avisam e o RH decide, porque a convenção deixa compensar a folga dentro do mês; se não compensou, paga.
- Domingo da mulher a cada 15 dias (art. 386) depende do sexo no cadastro da pessoa: na produção, 52 dos 83 colaboradores ativos estão sem (o RH preenche); sem o sexo vale a regra das 3 semanas.

26/12/2026, revisão do plano (falhas achadas e decisões):
- A marca do DSR não pode ser correção do dia (congelaria as contas de um dia de trabalho): vira campo próprio do dia (o ponto decide / sim / não). Pode mudar enquanto o período do domingo estiver aberto, mesmo com o dia já fechado (semana em dois períodos: 21 a 25/12 no 16, domingo 27/12 no 17). O resultado da semana continua gravado no domingo (totalizador dsr), derivado dos dias; o dsr já gravado num domingo corrigido pelo RH fica (na produção, 6 domingos com dsr, 1 corrigido).
- Decidido pelo Fábio: o RH ignora a ocorrência, corrige a causa (escala do dia ou batida) ou mantém; a ocorrência vale sozinha, sem clicar em manter, e não trava o fechamento. Por isso as ocorrências vão para tabela própria, com a decisão do RH (ignorada, por quem, quando e com o valor de quando ignorou), fora da tblpontodiatotalizador e da correção das contas; ignorada volta a valer se o valor mudar.
- 7º dia seguido e domingo sem folga olham até 6 dias e 3 domingos para trás (às vezes no período anterior), e a batida recalcula os dias seguintes até lá: alargar o contexto e a cascata do recalcular.
- Achado: salvar ou apagar atestado não regrava os dias (PontoCadastroService::salvarAtestado/excluirAtestado não chamam o recalcular); as telas calculam na hora e o fechamento regrava, mas o gravado fica velho até a próxima batida.
- O período 16 fecha antes: fica sem as ocorrências novas; valem do 17 em diante.
- Nome: no menu, Ocorrências do Ponto já é a tela das batidas a conferir; na janela do dia, Ocorrências do dia.

26/12/2026, decidido pelo Fábio: Atraso e Horas falta são coisas diferentes. Atraso (chegou atrasado, saiu antes) é só ocorrência e não desconta. Horas falta é o que desconta: horas a menos que a jornada, turno faltado ou dia faltado. A conta atraso (tblpontodiatotalizador) passa a aparecer como Horas falta, e a falta do dia também (o dia nunca tem as duas); o nome gravado não muda. Turno faltado vai para Horas falta por padrão, também de quem tem banco (hoje vai para o banco); o RH pode mandar para o banco, porque às vezes foi o gerente que combinou.

26/12/2026, decidido pelo Fábio: na célula da semana da escala do mês aparecem só as que pesam (falta do dia, falta de turno, DSR descontado e os limites da lei: 7º dia, domingo, mais de 10 h); chegou atrasado, saiu antes e intervalo maior que 2 h ficam na janela do dia e no espelho.

26/12/2026, implementado no dev (sem commit):
- Tabela tblpontodiaocorrencia e as colunas descontadsr/decisaodsr/codusuariodecisaodsr no tblpontodia (api/database/ponto_ocorrencia.sql, rodado no dev).
- PontoApuracaoService calcula as ocorrências do dia; o PontoDiaService::regravar grava a cada batida, também no dia corrigido, e o fechamento congela. O recalcular regrava o dia de antes (que era hoje na última batida), os 6 seguintes e, no domingo, os 2 domingos seguintes; salvar e apagar atestado também recalcula.
- Falta de turno: veio menos vezes do que os turnos (atestado de horas conta como um), e falta o turno com menos da metade de presença; quem trabalhou direto pelos dois turnos não faltou nenhum.
- Chegou atrasado e saiu antes passam da tolerância de 5 min; intervalo maior que 2 h, mais de 6 h direto, 7º dia seguido e domingo sem folga (3ª semana; mulher, 2ª) são aviso.
- DSR: com o domingo aberto, a semana desconta se algum dia estiver marcado (o ponto marca a falta do dia e a falta de turno; o gerente desmarca, o RH marca e desmarca em qualquer dia). O fechamento grava o dsr no domingo, também no corrigido, e o domingo fechado vale pelo que ficou gravado: o fechado não recalcula.
- O RH ignora a ocorrência só no dia aberto; a falta de turno ignorada sai das horas falta e da marca do DSR.
- Telas: janela do dia (Ocorrências no card das contas, botão do RH para ignorar, a marca do DSR do dia e, no domingo, o que descontou), escala do mês (Horas falta e os avisos da lei na semana), tela do colaborador (card Horas falta e as ocorrências na linha do dia), dia de todos (coluna Atraso = chegou atrasado + saiu antes), correção das contas (Horas falta; o DSR só no domingo que já tem), espelho (ocorrências, Horas falta com os dias faltados, o domingo com a causa do DSR) e relatório do contador (Atrasos vira Horas falta).

26/12/2026, decidido pelo Fábio: no espelho (cartão ponto) só as ocorrências que pesam no pagamento: falta de turno e Desconta o DSR (com Faltou o dia, Horas falta e o DSR descontado do domingo, que são contas). Chegou atrasado, saiu antes, intervalo maior que 2 h, mais de 6 h direto e os avisos da lei ficam só nas telas. A Portaria 671, art. 84, não obriga nenhuma delas: o espelho exige empregador, trabalhador, período, horário contratual, marcações (com as tratadas) e duração das jornadas.

26/12/2026, depois do commit: no teste da tela, a marca do DSR foi para logo abaixo das ocorrências e, no domingo de folga, sai só o "DSR descontado" (o "Não desconta o DSR" do RH ficava repetido).

26/12/2026, decidido pelo Fábio: intervalo maior que 2 h só avisa quando passa de 2h10 (folga de 10 min, como a da batida); os minutos contam a partir das 2 h. No período 16 do dev eram 43 avisos, 30 deles de menos de 10 min. A mesma folga vale para mais de 6 h direto (só avisa depois de 6h10; com os dados da produção, de 6 avisos ficam 3).

26/12/2026, testado com os dados da produção (cópia do RH num schema à parte do dev, desfeita no fim; o mgsis não mudou): a bateria inteira passou e as telas não deram erro. Nos 80 colaboradores, os 6 dias corrigidos pelo RH não mudaram; as 5 faltas de turno conferem com as batidas; dos 5 DSR que a produção desconta hoje no domingo 20/12 (regra antiga, por qualquer atraso), fica só o da Francilene (falta de turno em 17/12).
26/12/2026, decidido pelo Fábio: o aviso de jornada é pelas horas extras, não pelas horas do dia (quem faz 12x36 estouraria sempre): avisa quando passa de 2 h extras, carga + 2 h (com 8:24 por dia, depois de 10:24; no dia sem carga, depois de 10 h). Era o que já estava feito.
<!-- SECTION:NOTES:END -->
