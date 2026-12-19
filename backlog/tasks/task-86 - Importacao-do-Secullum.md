---
id: TASK-86
title: Importacao do Secullum
status: Done
assignee:
  - '@fabio'
created_date: '2026-09-12 15:56'
updated_date: '2026-12-19 20:55'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 89000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: blueprint-rh-indicadores .md — secao Pos-MVP.

Em 19/12/2026: Centro e André Maggi batem ponto no app da Secullum (Ponto Virtual), sem relógio. O RH gera no Secullum o AFD de cada equipamento virtual (Exportação de batidas) e sobe os arquivos juntos na tela Relógios de Ponto, num relógio só, cadastrado com o modelo próprio para arquivo. O arquivo vem no leiaute da Portaria 1510, mas no lugar do PIS vem o número do colaborador no ponto (tblcolaborador.numeroponto).

Quem bate no próprio celular (em 19/12: Luiz e Gardenia) não sai no AFD: a batida não fica em equipamento nenhum. O RH seleciona essas pessoas e exporta num layout próprio (Exportação de batidas > Configurar layout, campos com tamanho fixo, Tipo "Todas"): Texto fixo 0000000003, Data ddMMyyyy, Hora HHmm, Nº Identificador 000000000000, Manual|App M|A. A linha sai igual à do AFD, com o NSR zerado e o M no fim da batida incluída à mão no Secullum. A numeração (NSR) é uma só no Secullum para os dois equipamentos: para a lei é um relógio só, e o NSR é único nele. O relógio 'Secullum Legado' nasce no api/database/relogioponto_arquivo.sql (decidido em 19/12, no lugar de um relógio por equipamento).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Cadastro do relógio com o modelo Secullum (arquivo AFD), sem endereço, usuário e senha; fica fora da leitura pela rede e da importação agendada
- [x] #2 Upload dos arquivos AFD só no relógio desse modelo: os dos dois equipamentos juntos e do mesmo período; um arquivo só, períodos diferentes ou o mesmo equipamento duas vezes recusam
- [x] #3 Importação idempotente: o NSR é único no relógio; os mesmos arquivos de novo não duplicam, e NSR já gravado com outro conteúdo recusa tudo
- [x] #4 A batida cai no colaborador pelo número do ponto (numeroponto); número sem colaborador aparece na tela e casa quando o número for cadastrado e o arquivo importado de novo
- [x] #5 Sem buraco: o período dos arquivos começa no dia da última importação ou antes, e a leitura vale até a geração ou o fim do período, no arquivo mais antigo
- [x] #6 Folga com batida do Secullum não vira tirada sozinha
- [x] #7 Arquivo do celular junto com os AFD, no mesmo período: a batida manual (M) e a que já veio pelo equipamento (mesma pessoa, mesmo minuto) ficam de fora, e importar de novo não duplica (pessoa + minuto, NSR zerado)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
19/12/2026:
- api/database/relogioponto_arquivo.sql (já rodou no dev): tblrelogioponto.endereco aceita nulo e nasce o relógio 'Secullum Legado' (unidade 2, só para a tela), modelo secullum_arquivo. No dev, os dois relógios por equipamento que existiram por algumas horas viraram este (codrelogioponto 64, as batidas do 65 foram para ele).
- RelogioPontoService: modelo secullum_arquivo em POR_ARQUIVO (sem driver de rede); lerArquivos pede ARQUIVOS_SECULLUM (2) arquivos juntos, lê o cabeçalho (período e geração), recusa período diferente, equipamento repetido (NSR em dois arquivos), buraco e NSR gravado com outra batida; gravar liga a batida pelo numeroponto (casarNumeroPonto) e não volta a ultimaleitura com arquivo antigo; dia() mostra o colaborador da batida que já veio ligada.
- POST v1/relogio-ponto/{cod}/arquivo (RelogioPontoController::importarArquivo). A importação agendada pula o modelo por arquivo.
- EscalaDiaService::confirmarPeloRelogio olha também a batida pelo codcolaborador.
- Henry fica como estava: único por NSR + hora + PIS, porque o relógio do Botânico repete NSR (43 casos no dev, o último 172555 em 10 e 11/12/2026).
- Front (pessoas): modelo no DialogRelogioPonto, DialogImportarArquivo (vários arquivos), botão upload_file na tela Relógios de Ponto.
- Os 42 NSRs que faltam na sequência dos dois AFD (17841 a 18252) são, ao menos em boa parte, as batidas do celular: 35 do Luiz e da Gardenia sem equipamento. A exportação de todos os equipamentos (19/12) trouxe 370 batidas dos virtuais, iguais às dos AFD, 529 dos Henry (a leitura direta tem mais), 35 do celular e 32 manuais sem equipamento.
- lerCelular: arquivo sem cabeçalho = do celular; linha 000000000 3 DDMMAAAA HHMM número (12) [M|A]. Só entra junto com os AFD e no período deles; não muda a ultimaleitura.

Testado em 19/12 (API, apuração e tela). O AEJ recusa o período com batida do Secullum Legado, porque ele não tem número de fabricação; a mensagem (PontoAejService) diz isso, em vez de mandar importar de novo o relógio.
<!-- SECTION:NOTES:END -->
