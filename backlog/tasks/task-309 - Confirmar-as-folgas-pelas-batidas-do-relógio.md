---
id: TASK-309
title: Confirmar as folgas pelas batidas do relógio
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-11 03:05'
updated_date: '2026-12-11 13:30'
labels:
  - pessoas
dependencies: []
priority: medium
type: feature
ordinal: 320000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Resto da fase 4 da escala de folgas (doc-10). Hoje o gerente ou o RH confirma à mão toda folga que passou (Tirou / Não tirou). A importação mínima dos relógios Henry (TASK-307) só mostra as batidas na tela Relógios de Ponto; esta task usa as batidas para confirmar a folga e tira esse trabalho do gerente. Decidido em 10/12/2026: o sistema só olha se houve batida no dia da folga, sem calcular jornada (não vira programa de ponto da Portaria 671).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Importar as batidas sozinho, num horário agendado
- [x] #2 Confirmar a folga pela batida: sem batida no dia, tirada; com batida, destaque para o gerente decidir; quem não bate ponto (marcação no colaborador) continua confirmado à mão
- [x] #3 Mostrar as batidas do dia nas telas da escala
- [x] #4 Mostrar o nome de quem bateu e não é colaborador, pelo cadastro de empregados do relógio
- [x] #5 Inativar relógio
- [x] #6 No celular, o horário na régua do dia não aparece cortado
- [x] #7 No celular, a contagem de quem está na loja não encavala
- [x] #8 A loja que já fechou não aparece com 0 em laranja porque outra fica aberta até mais tarde
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Decisões (10/12/2026):
- Folga passada sem nenhuma batida da pessoa: a importação GRAVA como tirada (confirmada, com o relógio no lugar do usuário), só quando todos os relógios ativos já foram lidos depois do fim daquele dia. Folga com batida fica pendente, com destaque, para o gerente decidir (Tirou / Não tirou). O gerente corrige qualquer uma.
- Quem não bate ponto (cargo de confiança): marcação "não bate ponto" no colaborador, como decidido no planejamento; para ele a folga continua confirmada à mão.

- Importação agendada a cada 15 minutos; cada leitura pega só o que entrou desde a última (decidido em 10/12).

- Batidas nas telas: na régua do dia (marquinhas sobre o horário previsto) e na janela do dia da pessoa (lista dos horários). A semana só ganha o ⚠ quando a pessoa bateu ponto na folga (decidido em 10/12; prévia antes de codar).

- Prévia aprovada em 10/12 (imagens em /tmp/previa-task309): marquinha em cada batida na régua do dia; ⚠ ao lado do nome de quem bateu ponto na folga (Folgam) e de quem tem número ímpar de batidas num dia que já passou; na janela do dia, a linha das batidas com o relógio e, na folga com batida, "Bateu ponto na folga" acima do Tirou / Não tirou. Junto: as horas do cabeçalho da régua encavalam no celular.

Implementado em 10/12/2026 (na árvore, sem commit):
- Importação agendada: comando relogio-ponto:importar (Mg\Ponto\RelogioPontoImportarCommand), a cada 15 min em routes/console.php. Lê cada relógio ativo pelo NSR, voltando 100 (RelogioPontoService::nsrDaLeitura e baixarNovos); sem cadastro de empregados, lê desde o NSR 1 uma vez. Erro num relógio não segura os outros.
- Importação à mão recusa começar depois do dia da última leitura (não deixa dia sem batida); a janela também avisa.
- Confirmação: EscalaDiaService::confirmarPeloRelogio, um UPDATE só. Cobertura = todos os relógios ativos lidos depois do fim do dia e com batida desde antes dele; fora quem não bate ponto e quem não tem PIS. O relógio serve qualquer colaborador de qualquer unidade (decidido em 11/12; os relógios atendem duas unidades: Depósito e Administrativo, Botânico e Sinopel). codusuarioconfirmacao nulo = relógio.
- tblcolaborador.bateponto e tblrelogiopontoempregado em api/database/escala_relogio.sql (rodado no dev).
- AFD tipo 5 (RelogioPontoService::lerAfd): nome do empregado, ISO-8859-1 vira UTF-8, fica o NSR mais alto.
- Telas: marquinhas na régua do dia (a régua cresce para caber a batida; o 'na loja' fica em branco fora do previsto), ⚠ ímpar e ⚠ folga com batida, linhas na janela do dia, ⚠ na semana, marcação no colaborador, inativar/ativar relógio (pause/play_arrow), nome do relógio para PIS sem pessoa. Horas do cabeçalho da régua de duas em duas no celular.
Testes: API 64 ok (transação desfeita) e bateria antiga 140 ok; telas no Playwright (desktop e celular) sem erro no console. O AFD foi testado com arquivo montado no formato da Portaria 1510; contra o relógio de verdade, a leitura do cadastro de empregados (tipo 5) e a primeira leitura desde o começo ainda não rodaram.

Testes de 11/12/2026: relógio simulado que responde como a página do Henry (login, AFD em HTTP/0.9, sair) rodou o comando de ponta a ponta: 1ª leitura desde 01/01/00, 2ª desde o dia da última, cadastro de empregados com acento, confirmação, relógio fora do ar (comando falha e diz o motivo). Permissões (gerente não mexe em relógio, vê as batidas na escala) e batida de quem faz diária. API: 41 + 64 ok; bateria antiga 140 ok.
Corrigido nos testes: (1) Desfazer na folga confirmada pelo relógio fica desabilitado, com o motivo: na rodada seguinte o relógio confirmaria de novo; o Não tirou continua valendo. (2) A última leitura passa a ser o minuto em que o AFD foi pedido, não o fim da gravação: a primeira leitura pode levar minutos e o dia não pode contar como coberto antes da hora.
Falta: rodar contra o relógio de verdade (precisa do usuário e da senha do relógio, passados na hora).

Teste nos relógios de verdade (11/12/2026, de madrugada, tudo desfeito no fim): Depósito 89.594 batidas e 487 empregados, Botânico 170.564 e 571, Imperial 95.928 e 512; primeira leitura 4,5 min no total, as seguintes 0,5 s. Os PIS que bateram em 10/12 sem pessoa no sistema (3, 5 e 2) saíram todos com o nome do relógio.
Corrigido com o que o relógio mostrou: (1) o filtro de data devolve o arquivo inteiro quando o intervalo não tem registro (de madrugada, todo 15 min seria 1 minuto e 3 MB por relógio) -> a leitura agendada passou a ser por NSR, com o fim preenchido; (2) o Botânico tem 45 NSR repetidos com batidas diferentes e perdeu um registro entre duas leituras -> batida única pelo conteúdo (NSR, hora e PIS, em escala_relogio.sql) e leitura voltando 100 NSR; (3) arquivo cortado ou com NSR faltando é recusado sem gravar, para o dia não contar como lido.
Cadastrados no dev (com o usuário e a senha, criptografada): Depósito 192.168.1.60, Botânico 192.168.2.60, Imperial 192.168.4.60. O agendador do dev (mgspa-api-scheduler) já rodou a importação: primeira leitura completa às 00h45 de 11/12 (356.086 batidas, 2011 a 10/12, 1.570 empregados) e as seguintes a cada 15 min.
11/12: tirada a exigência de a unidade da folga ter relógio ativo (o relógio serve qualquer unidade). Testes isolados das batidas reais do dev (apagadas dentro da transação desfeita): 66 + 41 + 5 ok.
Testes de 11/12/2026 com as batidas reais do dev: consultas em poucos ms (confirmação 0,2 a 0,4 s com a escala de todas as unidades), telas da escala e dos relógios sem erro no desktop e no celular, semana temporária do Botânico e Sinopel apagada no fim. Corrigido: batida repetida no mesmo minuto (a pessoa bate duas vezes por garantia; 186 vezes em 2026) aparecia duas vezes e acendia o ⚠ ímpar; agora conta uma na escala (a tela dos relógios continua mostrando o que o relógio gravou). Visto: a importação à mão desde hoje, de madrugada, baixa o arquivo inteiro (73 s no Imperial), dentro do limite de 300 s.
Lojas sem relógio (11/12): Centro e André Maggi batem ponto no celular, pelo app da Secullum (o relógio deu problema e ficou o celular até mudar de loja); o Renascer não faz controle de ponto. Nas três, o "Bate ponto no relógio" dos colaboradores fica desligado, senão a folga vira "confirmada pelo relógio" sem prova.
Régua do dia no celular (11/12, depois do commit bfabf2f32): o texto do horário vinha cortado dos dois lados ("7:30–11:3"), porque o flex-center anulava o ellipsis; já era assim desde a TASK-308 e as batidas, que alargam a régua, pioraram. Corrigido pela largura medida da régua (q-resize-observer no cabeçalho), não pelo tamanho da tela: a barra mostra o horário inteiro se couber, só o início se couber só ele, e nada se nem isso couber (o horário inteiro está na janela do dia); vale também para o trecho curto no desktop, que mostrava "07…". As horas do cabeçalho vão de uma em uma, de duas em duas ou de três em três, pelo espaço.
Achados no mesmo teste (Playwright de 360 a 1920 px, semana temporária do Botânico, Sinopel e Centro com trechos de meia hora, uma hora e até as 22h, apagada no fim): (1) no celular, a contagem de dois dígitos encavalava ("19191919"): quando não cabe, vai só nas horas do cabeçalho, e o 0 e o 1 em laranja continuam em todas; (2) o "fora do previsto, nada" usava o previsto de todas as lojas juntas, então o Centro aparecia com 0 em laranja até as 22h porque outra loja ia até lá: agora é o previsto de cada loja.
<!-- SECTION:NOTES:END -->
