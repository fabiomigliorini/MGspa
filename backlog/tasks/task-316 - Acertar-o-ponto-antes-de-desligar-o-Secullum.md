---
id: TASK-316
title: Acertar o ponto antes de desligar o Secullum
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-12 21:44'
updated_date: '2026-12-13 00:15'
labels:
  - pessoas
dependencies: []
priority: high
type: feature
ordinal: 327000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Revisão do ponto da TASK-312 (Controlar o ponto), feita em 12/12/2026, antes de desligar o Secullum. O período do ponto estava fixo no código (26 a 25) e a tblpontomes repetia as datas do tblperiodo do RH, que é o mesmo período da meta. A revisão achou furos na apuração, no banco de horas, no AEJ e nos relógios. As telas do ponto ficaram ruins para o uso diário e vão ser refeitas no modelo do Secullum: o Ponto Diário (todo mundo num dia) e o Cálculos (o mês de um colaborador), com o desenho aprovado antes de codar. As decisões, uma a uma, estão nas notas.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Ponto segue o período do RH (tblperiodo): o fechamento do ponto fica no próprio período (pontofechado, codusuariopontofechamento), tblpontodia e tblpontociente apontam para o codperiodo, a tblpontomes sai e os endereços usam o codperiodo
- [x] #2 Período do RH sem sobreposição: o banco recusa período que se sobrepõe e o processamento de vendas não cria período duplicado
- [x] #3 O dia do ponto é o dia da escala (tblescaladia): um horário só, o mesmo na escala e no ponto; dia sem escala ganha o dia da escala com o horário padrão quando chega a primeira batida; o RH altera o horário pelo caminho da escala (motivo, antes e depois) e toda alteração pede o ciente do colaborador de novo; o RH inclui e exclui batida; dia de período fechado não se altera
- [x] #4 Período fechado sai só do gravado: espelho, AEJ, relatório do contador e lista de pessoas
- [x] #5 Banco de horas fechado por colaborador quando o RH quiser, no lugar do semestre fixo, gravando a sobra paga e a negativa
- [x] #6 Fechar e reabrir em ordem: reabrir exige os períodos seguintes abertos e o banco desfeito; fechar exige o anterior fechado
- [x] #7 Aviso na tela do banco aberto há mais de 6 meses
- [x] #8 Convenção coletiva em cadastro com vigência (extra, domingo, feriado, prazo da folga, meses de banco, nome no relatório); o dia grava o percentual que valeu
- [x] #9 Abono ou atestado de dia inteiro em dia com batida completa até a carga, sem virar hora extra
- [x] #10 Semana do DSR pertence ao período do domingo, com os 7 dias
- [x] #11 DSR decidido no meio da semana volta a pedir se as faltas ou os atrasos mudarem
- [x] #12 Atraso só pede decisão de DSR acima de 2 h no dia
- [x] #13 Relatório da rescisão recusa enquanto houver batida ímpar ou decisão pendente até o dia da saída
- [x] #14 Ciente do espelho não é pedido a quem saiu antes do fechamento
- [x] #15 Foto do atestado anexada a qualquer hora, mesmo com o período fechado
- [x] #16 Quem bate ponto sem PIS fica fora da apuração e do AEJ
- [x] #17 Fechar recusa enquanto algum relógio ativo não foi lido depois do fim do período, dizendo qual
- [x] #18 CID, médico e CRM do atestado só para o RH
- [x] #19 Rescisão com banco negativo não pede decisão de desconto (cl. 24 I)
- [x] #20 Saldo inicial do banco recusado para quem não tem acordo de banco
- [x] #21 Aviso da folga a mais que não veio continua aparecendo depois que o período fecha
- [x] #22 Espelho e relatório mostram CPF ou CNPJ do empregador conforme a pessoa
- [x] #23 Arquivo do relógio em formato não reconhecido recusa a leitura em vez de gravar 0 batidas
- [x] #24 Trocar o endereço do relógio exige a senha de novo; número de fabricação único entre relógios ativos
- [x] #25 Batida incluída ligada ao colaborador, sem depender do PIS
- [x] #26 AEJ com o código da filial no nome do arquivo e o e-mail suporte@mgpapelaria.com.br da desenvolvedora; leiaute conferido com o Anexo VI
- [x] #27 DDL e doc-10 acertados: tipos do tblbancohoras, número de fabricação, origem O da batida
- [x] #28 Tela do dia única para escala e ponto: o dia da escala ganha a tabela do Ponto Diário (batida em cima, horário do dia embaixo) e a digitação rápida de batida, desenho aprovado antes de codar
- [x] #29 Tela do colaborador única para escala e ponto, no estilo Cálculos, desenho aprovado antes de codar; o colaborador não vê as perguntas do gerente
- [x] #30 Tela do mês única para escala e ponto, no período do RH (tblperiodo), desenho aprovado antes de codar
- [x] #31 Uma entrada só no menu para escala e ponto: "Escala e ponto"
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Decisões com o Fábio em 12/12/2026: (1) fechamento do ponto em colunas do tblperiodo, separado do status A/F da meta. (2) Centro, André Maggi e Renascer não têm relógio: o RH informa o ponto à mão. (3) Cadastro faltando no dev não é decisão: o RH cadastra. (4) Abono de dia inteiro em dia com batida completa até a carga. (5) Semana do DSR no período do domingo. (6) DSR cedo volta a pedir se mudar. (7) Atraso só pede DSR acima de 2 h no dia. (8) Gerente não bate ponto (art. 62); se bater, ajusta o próprio e fica gravado quem fez. (9) Banco fechado por colaborador, quando o RH quiser (aqui se fecha mês sim, mês não); o saldo passa de um mês pro outro, então fecha e reabre em ordem; aviso depois de 6 meses. (10) Rescisão recusa com pendência. (11) Sem ciente de quem saiu. (12) Foto do atestado a qualquer hora. (13) O dia do ponto é o dia da escala: horário gravado num lugar só (tblescaladia.horario); alteração do RH pede o ciente do colaborador de novo; fechado nunca recalcula. (17) Escala e ponto unificados: telas do dia, do mês e do colaborador uma só cada, uma entrada só no menu ("Escala e ponto"), e o mês da escala passa a ser o período do RH; os cientes continuam dois (escala da semana e espelho do mês). (14) Convenção em cadastro com vigência. (15) AEJ por filial, com a filial no nome do arquivo. (16) E-mail da FDF trocado para suporte@ em api/database/fdf_email_suporte.sql (rodou no dev). Origem dos 9 períodos duplicados no dev (codperiodo 13 a 21): ProcessarVendaService::resolverPeriodo rodando em paralelo.

Desenho da tela do dia aprovado em 12/12/2026 (prévia 11): https://claude.ai/artifact/R6xyEcGacv8ZfNxxdNL6zY. Uma tabela só por unidade: régua da escala com uma barra por pessoa (escala azul claro no fundo, batidas azul forte por cima com o horário escrito, verde = passou da escala, vermelho = atraso ou falta, laranja = falta a saída, linha preta = agora); batida na folga/atestado por cima do cinza com alerta no nome; totais de Trab., Saldo, Extra e Atraso no cabeçalho, como o 'quantos na loja' das horas; uma cor por significado, não por setor. Falta devolver ao desenho o que a escala do dia já tem: 'Em outra unidade', 'de <unidade>' de quem veio emprestado e a linha da diária.

12/12/2026, prévia 12: diária fica cinza-escura com o horário, como na escala de hoje, e ganha o aviso 'Diária' embaixo do nome; voltaram ao desenho o 'de <unidade>' de quem veio emprestado e a linha 'Em outra unidade'.

12/12/2026, prévia 13: a diária se executa na tela do dia (tocar na barra: inteira, meia ou outro percentual, que já gera o título a pagar). A executar: barra cinza-escura e aviso 'Diária a executar' no nome; executada: barra azul forte, como as batidas, e 'Diária executada, inteira/meia' no nome.

12/12/2026: as decisões do dia (abono, falta justificada, extra paga ou folga, DSR) ficam na janela do dia da pessoa, que abre ao tocar na barra (batidas em cima, decisões embaixo); o aviso laranja embaixo do nome leva para a mesma janela.

12/12/2026: tela do colaborador = a mesma tabela da tela do dia, um dia do período por linha (régua com escala e batidas, Trab., Saldo, Extra, Atraso, totais no cabeçalho) e o banco de horas.

12/12/2026: tela do mês da unidade = o layout da escala do mês de hoje, como está, acrescentando os dados do ponto; sem layout novo.

12/12/2026: a tela do colaborador é uma só para o colaborador e para o RH; o que muda são as opções conforme o usuário (ajuste, fechamento do banco e decisões só para o RH). Banco de horas num card próprio, como extrato: saldo inicial do período, cada dia que somou ou diminuiu (e os ajustes do RH com o motivo), saldo final; o RH lança ajuste e fecha o banco nesse card. Totais do período em cards de resumo (pela escala, trabalhadas, abonadas, faltas, extra 60%, domingo 110%, feriado em dobro, noturno, intervalo indenizado, interjornada, atrasos a descontar, DSR descontado). Prévia: https://claude.ai/artifact/A7xTFBZoLU8yUZ5WnLgZFT

Desenho da tela do colaborador aprovado em 12/12/2026 (prévia 10): https://claude.ai/artifact/A7xTFBZoLU8yUZ5WnLgZFT. É a Minha escala com o ponto junto, uma tela só para o colaborador e o RH (botões do RH só para o RH). Cards na ordem: escala (próxima folga, folgas no período, ciente) e ponto até ontem (trabalhadas com a escala e as abonadas embaixo; banco com 'este mês' e 'mês passado'; hora extra com o total grande e embaixo só os percentuais que tiveram hora; faltas em horas com 'desconta X DSR'). Embaixo, o banco de horas em extrato enxuto (saldo do mês passado, só data e minutos de cada dia que mexeu, ajuste do RH com motivo curto, saldo de hoje; o detalhe fica no dia), com o cadeado de fechar e o + de ajuste (precisa de um tipo novo de ajuste no tblbancohoras), ao lado dos Meus cientes. Depois, as semanas em cards com um dia por linha e a régua do dia (7h às 19h), trabalhadas e saldo à direita, DSR descontado no título da semana.

12/12/2026: desenhos do mês e da janela do dia aprovados junto com o 'faz tudo' (prévia 1): https://claude.ai/artifact/BSo5vvRzUqaJcNsNecwU6H. Mês = a escala do mês de hoje no período do RH, com espelhos e fechar o ponto no cabeçalho, os cards da escala e embaixo os do ponto somados na unidade (falta decidir, banco, hora extra, faltas), e na tabela o que o ponto achou embaixo das folgas de cada semana mais as colunas Banco, Extra e Faltas. Janela do dia = o DialogDia de hoje com o ponto em cima (barra do dia, contas do dia, batidas uma por linha com a origem, + e X do RH) e as decisões embaixo (atestado ou abono, DSR, batida ímpar, Paga ou Folga).
<!-- SECTION:NOTES:END -->
