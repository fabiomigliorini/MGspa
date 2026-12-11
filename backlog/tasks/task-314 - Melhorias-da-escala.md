---
id: TASK-314
title: Melhorias da escala
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-11 14:55'
updated_date: '2026-12-11 20:40'
labels:
  - pessoas
dependencies: []
priority: medium
type: enhancement
ordinal: 325000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Task guarda-chuva dos ajustes pedidos na escala de folgas (doc-10) depois de ela entrar em produção: cada pedido vira um critério de aceite aqui.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Janela do horário mostra as horas de cada trecho, o intervalo entre eles e os avisos (almoço menor que 1 h ou maior que 2 h, mais de 10 h no dia) enquanto se digita; o cadastro do colaborador mostra o aviso no horário padrão
- [x] #2 Horário padrão diferente por dia da semana (hoje só o sábado pode ser diferente de segunda a sexta)
- [x] #3 Na semana, quem trabalha em outra unidade aparece também na aba da unidade onde está trabalhando, numa linha De outras unidades, e conta no Trabalham de lá (não no da unidade dele)
- [x] #4 Colaborador que mudou de unidade no RH depois de a escala montada vai para a unidade nova ao montar ou refazer o rascunho dela: o rascunho da unidade antiga solta ele; se a semana da antiga já foi publicada, fica lá e se altera dia a dia
- [x] #5 Aviso quando um trecho do horário passa de 5h30 sem intervalo (na janela do horário, no cadastro do colaborador e na escala)
- [x] #6 Janela do horário padrão com um dia por linha, sem rolagem
- [x] #7 Toda contagem e todo texto de folga da escala contam o domingo: a linha do setor no mês soma as folgas da semana com o domingo (como a coluna Folgas), a célula do mês mostra o domingo junto da folga do rodízio e a Próxima folga do Meu Painel pode ser o domingo
- [x] #8 No Minha escala, o botão de assinar o ciente fica no card da semana a que ele se refere, no lugar do aviso no topo da tela
- [x] #9 Montar rascunho sugere o primeiro dia da tela (a segunda da primeira semana: 30/11 em dezembro, 28/12 em janeiro), não o dia 1º do mês, e a dica diz até que dia monta
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
AC #1 (11/12/2026): o EditorHorario (janela do horário padrão, do dia e da diária) mostra as horas de cada trecho, o intervalo e os avisos enquanto se digita; no cadastro do colaborador (CardHorarioPadrao), o horário com aviso troca o ícone pelo ⚠ laranja e escreve o aviso embaixo. Os avisos saem do avisosHorario de pessoas/src/utils/escala.js, cópia da regra do EscalaService::avisosDia da API (comentado nos dois lados). O aviso de menos de 11 h entre um dia e outro continua só na escala, porque precisa do dia anterior. Primeira versão no commit a4efde4cc; ele achou feia (horas desalinhadas, o aviso mudando o tamanho da janela). Refeito: entrada e saída com o texto no centro, as horas de cada trecho num campo desabilitado Horas ao lado da saída, o total do dia num campo desabilitado Total embaixo da mesma coluna, o intervalo escrito embaixo da saída (Intervalo 2h01) e os avisos à esquerda do Total, na linha que já existe, então a janela não muda de tamanho ao digitar. Teste: pessoa 5912 (Gardenia), Horário padrão > lápis: 08:00–11:30 e 13:31–18:24 mostram 3h30, 4h53, Intervalo 2h01, Total 8h23 e o aviso Almoço maior que 2 h; trocar 13:31 por 13:30 some o aviso sem a janela mexer.

AC #2 (11/12/2026): ele escolheu um horário para cada dia de segunda a sábado, com um botão para copiar do dia anterior (em vez de um horário base com exceções). tblcolaboradorhorario.sabado virou diasemana (1 segunda … 6 sábado, como o dayOfWeekIso) em api/database/escala_horario_dia.sql, que já rodou no dev: o horário que existia é repetido de segunda a sexta, e o sábado fica com o de sábado ou, se não tinha, com o de segunda a sexta (era o que a escala usava), então a escala monta igual a antes. A API devolve e recebe dias = {1: [...], …, 6: [...]}; montagem do rascunho, janela do dia e Usar o horário padrão pegam o horário do próprio dia. No cadastro do colaborador, dias seguidos com o mesmo horário ficam numa linha (Segunda a sexta, Sábado). Na janela, os seis dias rolam entre o título e os botões; do segundo dia em diante, o botão de copiar (content_copy) copia os trechos do dia anterior. Teste: pessoa 5912 > Horário padrão > lápis: digitar segunda, copiar em terça a sexta, mudar a sexta, salvar; o card mostra Segunda a quinta, Sexta e Sábado. Depois Montar rascunho de uma semana da unidade dela: a sexta sai com o horário da sexta.

AC #3 e #4 (11/12/2026): a Gardenia mudou do Imperial para a Casa Paineiras no RH depois de a escala do Imperial estar montada. Os dias dela continuavam no rascunho do Imperial com o Imperial gravado (a montagem grava a unidade e o setor em cada dia), então a Casa Paineiras mostrava "no Imperial" e o Imperial não mostrava ela: a semana só listava os colaboradores da própria unidade, e o Montar da unidade nova pulava quem já tinha dia gravado em outra unidade. AC #3: EscalaVisaoService::semana devolve visitantes por unidade (quem tem dia de trabalho com a unidade gravada diferente da dele), e a EscalaSemana mostra a linha De outras unidades, com o horário e o setor de cada dia e a unidade de origem; clicar no dia abre a janela do dia da pessoa. O Trabalham conta o dia na unidade onde a pessoa está, como já fazia a régua do dia. AC #4: EscalaMontagemService::montarSemana apaga, antes de montar, os dias dos colaboradores da unidade que estão no rascunho de outra unidade naquela semana; o que está em semana publicada de outra unidade continua lá (pula a pessoa, como antes). Teste no dev: mudar a Gardenia (pessoa 5912) no RH para um setor de outra unidade; na semana de 14/12 da unidade nova ela aparece com "no Imperial" e, na aba do Imperial, em De outras unidades; a varinha (Refazer o rascunho) da unidade nova tira ela do Imperial e monta os dias dela na nova.

AC #5 e #6 (11/12/2026): ele achou a janela de seis blocos ridícula e pediu um dia por linha, sem rolagem. O EditorHorario virou uma linha: o nome do dia, os trechos com entrada – saída lado a lado (sem rótulo, com a dica Entrada/Saída no campo vazio), o total do dia num campo desabilitado no fim e os botões copiar (só no horário padrão; desabilitado na segunda) e +. Embaixo, uma linha pequena com as horas de cada trecho, o intervalo (2h30 + 5h54 · intervalo de 2h) e os avisos em laranja. Trecho se tira apagando as duas horas (a API já ignorava trecho vazio); o X por trecho saiu. Janela do horário padrão com 600 px e sem a área de rolagem. A mesma linha vale na janela do dia e na da diária. Aviso novo, pedido por ele: trecho com mais de 5h30 sem intervalo, no avisosHorario do pessoas e no EscalaService::avisosDia da API (célula da escala). Teste: pessoa 13777 > Horário padrão > lápis: os seis dias em linhas sem rolar; segunda 07:30–08:30 e 09:30–17:54 mostra Total 9h24 e o aviso Mais de 5h30 sem intervalo.

AC #7 (11/12/2026): no mês, a linha do setor dizia "1 folga" (era quantas pessoas do setor tinham folga de segunda a sábado) e a coluna Folgas dizia "8 de 8" (dias, com o domingo). Padronizado: toda conta de folga conta o domingo. EscalaVisaoService::mes põe o domingo na lista de folgas da célula e a linha do setor passa a somar as folgas da semana (setores[].folgas no lugar de folgam): a Casa Paineiras, uma pessoa, mostra "2 folgas". A célula mostra "qua 09 e dom 13"; na unidade que não abre sábado, "sáb e dom" em cinza; quem só tem o domingo mostra "dom 13" com o ⚠ (antes, "sem folga"). O ⚠ continua só para a falta da folga de segunda a sábado. MeuPainelEscalaService: a Próxima folga do Minha escala pode ser o domingo. Semana e dia já contavam o domingo (Folgam por dia). doc-10 atualizado. Teste: Escala > dezembro de 2026, aba de qualquer unidade: a linha do setor soma os domingos e as células trazem o dom; na Casa Paineiras, "2 folgas" por semana e "sáb e dom" na Gardenia. Minha escala de alguém cuja folga da semana já passou: a Próxima folga é o domingo.

AC #8 (11/12/2026): a Gardenia tinha os quatro cientes das semanas de dezembro (publicadas juntas em 11/12) e o aviso no topo do Minha escala mostrava um de cada vez, com textos quase iguais (Semana de X a Y publicada em 11/12): ela assinava e a tela parecia não mudar. O aviso laranja saiu; cada card de semana com ciente pendente traz o botão Assinar (laranja) no cabeçalho, ao lado do selo mudou em, e o botão some quando ela assina. O card Ciente do resumo (Falta N) e a lista Meus cientes ficam. O ciente de semana fora das três mostradas (a de 30/11, já passada) só se assina pela lista Meus cientes. Só front: pessoas/src/pages/escala/MinhaEscala.vue. Teste: Minha escala de quem tem ciente pendente; o botão aparece só nas semanas pendentes, assinar faz o botão sumir e o Falta N baixar.

AC #6, refeito (11/12/2026): a linha do dia ainda quebrava (os trechos um embaixo do outro) e as horas de cada trecho iam num texto embaixo. Ele pediu grade: uma linha por dia e os trechos em colunas, Entrada 1 | Saída 1 | Total 1 | Entrada 2 | Saída 2 | Total 2 | … | + | Total dia | Copiar. O EditorHorario virou uma linha de grade com colunas de largura fixa e sem quebra, com cabeçalho (Entrada 1, Saída 1, Total 1…, Total dia) na primeira linha; o Total de cada trecho é um campo desabilitado ao lado da saída. O dia com menos trechos mostra os que faltam vazios, então as colunas batem em todos os dias; o + abre mais uma coluna e a janela alarga junto (290 + 208 px por trecho: 706 px com dois trechos). A linha de baixo (2h30 + 5h54 · intervalo de 2h) saiu; os avisos viraram um ⚠ laranja no fim da linha, com o texto no tooltip. A janela do dia alarga para 600 px ao editar e a da diária ficou como estava; nas duas a grade aparece sem o nome do dia, com o cabeçalho. Teste: pessoa 13777 > Horário padrão > lápis: seis linhas, uma por dia; segunda com saída 2 às 20:00 mostra Total 2 6h30, Total dia 10h30 e o ⚠ (Mais de 10 h no dia, Mais de 5h30 sem intervalo); o + da terça abre Entrada 3/Saída 3/Total 3 em todos os dias.

AC #6, erro sem mexer na linha (11/12/2026): hora inválida ou faltando mostrava "Hora inválida" embaixo do campo, a linha aumentava, e o ícone vermelho cobria a hora. As regras do EditorHorario devolvem false, sem texto, e os campos têm no-error-icon: o erro fica só na borda vermelha e o Salvar continua barrado. Teste: pessoa 13777 > Horário padrão > lápis: apagar a Saída 1 da segunda ou digitar só "1": borda vermelha, a linha não muda de altura.

AC #9 (11/12/2026): a janela Montar rascunho sugeria o dia 1º do mês (ou hoje, se caía no mês do calendário), mas a tela vai da segunda da primeira semana ao domingo da última (as semanas com o sábado no mês): em janeiro, 28/12 a 31/01. O resultado já era o mesmo, porque o servidor pega a semana inteira do dia, mas o campo mostrava 01/01. O DialogMontarMes recebe as semanas da tela (dados.semanas da EscalaMes) e sugere a primeira; a dica diz 'Da semana deste dia até 31/01' no lugar de 'até o fim do mês'. Só front. Teste: Escala > janeiro de 2027 > Imperial > varinha: o campo vem 28/12/2026 e a dica diz até 31/01; em dezembro, 30/11/2026 e até 27/12; em abril, 29/03/2027 e até 25/04.
<!-- SECTION:NOTES:END -->
