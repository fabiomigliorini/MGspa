---
id: TASK-310
title: Selfie no ciente da escala
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-11 03:06'
updated_date: '2026-12-15 03:38'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 321000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Segunda etapa da assinatura do ciente da escala de folgas (doc-10). Hoje o colaborador dá o ciente com a assinatura desenhada; a selfie reforça a prova de quem assinou, já que a senha inicial (duas letras do nome + 6 dígitos do CPF) é fácil de deduzir. Validação própria, sem serviço de fora: foto de referência tirada pelo RH, consentimento da LGPD e prova de vida simples, com biblioteca aberta.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Foto de referência do colaborador tirada pelo RH, com o consentimento da LGPD
- [x] #2 Nome da pessoa nas visões mês, semana e dia da escala abre o cadastro da pessoa
- [x] #3 Rodízio alterna as folgas do grupo também depois de semana de sábado fechado (as duas do Vendas Imperial folgavam sempre juntas)
- [x] #4 Escala com uma aba por unidade no mês, na semana e no dia: abre na última aba que a pessoa olhou, a aba segue ao entrar na semana e no dia e ao voltar, e os cards do topo contam só a unidade da aba
- [x] #5 Título da semana e do dia com a trilha de links para voltar (Janeiro de 2027 › 04 a 10/01); a seta da barra azul continua como está
- [x] #6 Régua do dia mostra todos os colaboradores da unidade no dia, por setor, e não só quem tem algum lançamento: quem ainda não tem o dia na escala aparece com Sem escala no lugar das horas
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
AC #3 (11/12/2026, pedido no chat da TASK-309): o nome da pessoa vira link para o cadastro (pessoaView) na escala do mês, da semana (colaborador e diária) e do dia (quem trabalha e diária); a API das três visões passou a mandar o codpessoa. No dia, o clique no nome abre o cadastro e o resto da linha continua abrindo a janela do dia. Os nomes da linha Folgam continuam abrindo a janela da folga (Tirou / Não tirou). Testado no Playwright: links com o código certo nas três visões, clique no nome sem abrir a janela, barra e célula da semana abrindo a janela.

AC #4 (11/12/2026): na Imperial, que não abre no sábado, a Aline e a Francilene do grupo Vendas Imperial folgavam sempre no mesmo dia. Causa: o rodízio olhava só a semana anterior; na de sábado fechado as duas folgaram no sábado (folga de todos), caíram na mesma posição da fila e passaram a girar juntas (ter 19, sáb 30, ter 02). Correção em EscalaMontagemService::rodizio: a fila continua da última semana em que a unidade abriu no sábado (até 52 semanas para trás), e os dias do grupo ficam com a mesma quantidade de gente (quem caiu num dia cheio vai para o mais vazio), o que também separa quem já estava junto. doc-10 atualizado. Teste: Refazer o rascunho da Imperial em 25/01/2027, uma na terça e a outra no sábado; a janela do rodízio mostra a fila de 01/02 alternada.

AC #5 e #6 (11/12/2026): com a escala em produção, as unidades empilhadas ficaram ruins de trabalhar, e de Mês > Semana > Dia parecia não ter volta. A seta existe na barra azul, mas o q-header reveal do MGLayout esconde a barra ao rolar; decidido manter a seta como está e pôr a trilha de links no título.

AC #5, #6 e #7 (11/12/2026): uma aba por unidade no mês, na semana e no dia (AbasUnidade + composable useUnidadeEscala). A unidade vai no endereço (?unidade=) e segue nos links entre mês, semana e dia, nas setas ‹ › e na seta de voltar; sem ela no endereço, abre na última olhada (localStorage escalaUnidade). A API passou a mandar o resumo dentro de cada unidade (mês: rascunho, ciente pendente, folgas a compensar, diárias; semana: ciente pendente, diárias, abaixo da carga; dia: trabalham, folgam, afastados, diárias), e os cards mostram o da aba; a janela Ciente pendente filtra pela unidade da aba. Na semana, o card Situação passou a ser da unidade (Publicada em dd/mm, Rascunho com publicar até dd/mm, Sem escala), e a linha de baixo do título é a trilha (Janeiro de 2027); no dia, a trilha é Janeiro de 2027 › 04 a 10/01, com o feriado depois. A régua do dia ajusta as horas só à unidade da aba. No dia, EscalaVisaoService::dia não pula mais quem não tem dia gravado nem afastamento: entra na linha do setor dele com Sem escala. Teste: /escala/2027-01, trocar de aba e ver os cards mudarem; entrar numa semana e num dia e ver a mesma aba; voltar pela trilha e pela seta; fechar e abrir /escala de novo, abre na última aba. Dia 08/12/2026 no Botânico: todos os colaboradores, o Gustavo em Férias e os outros com Sem escala.

Endereços (11/12/2026, pedido dele): a unidade saiu do ?unidade= e foi para o caminho: /escala/{codunidade}/{ano}/{mes}, /escala/{codunidade}/{ano}/{mes}/{dia}/semana e /escala/{codunidade}/{ano}/{mes}/{dia}/dia. /escala sozinho abre na última unidade olhada (localStorage escalaUnidade), no mês de hoje, e o endereço se completa sozinho; a semana aberta por um dia do meio dela vai para a segunda; unidade sem ninguém no período troca para a última olhada ou a primeira. Os endereços antigos (/escala/2026-12, /escala/semana/…, /escala/dia/…) deixaram de abrir.

AC #1 (14/12/2026, conferido no código): atendido pela TASK-82. A foto de referência é a foto marcada como rosto na galeria da pessoa (MgGaleriaPessoa, tblpessoamidia.assinaturarosto), e marcar pede antes o termo da LGPD assinado com o dedo na tela de quem cadastra (MgTermoRosto, PessoaConsentimentoService). O texto do termo (versão 1) cita o ponto e a compra, não o ciente da escala.

AC #2 (14/12/2026): a selfie no ciente saiu desta task e virou critério da TASK-320 (Confirmar com selfie as operações delicadas), que faz a confirmação com selfie genérica e liga nela o ciente da escala e o do espelho do ponto. A TASK-310 fecha com os outros critérios feitos, por decisão do Fábio.
<!-- SECTION:NOTES:END -->
