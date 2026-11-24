---
id: TASK-291
title: 'Registrar e pagar holerites, férias, rescisões e 13º'
status: Done
assignee:
  - '@fabio'
created_date: '2026-11-21 17:43'
updated_date: '2026-11-24 04:37'
labels:
  - pessoas
  - api
dependencies: []
priority: critical
type: feature
ordinal: 302000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 21/11/2026. O escritório contábil manda os holerites, férias, rescisões e 13º salário para a empresa pagar, e hoje não há lugar no sistema para registrar. Fluxo pedido: registrar os valores de cada colaborador; depois dizer como cada um vai ser pago (dinheiro, banco etc.); o que for pago no banco gera o arquivo de remessa para importar no BB; gerado o lote, nasce um título anônimo com o valor total, para quem tem acesso ao contas a pagar não ver o salário de cada um; quando o banco liquida a remessa ou o dinheiro é separado, o financeiro baixa esse título. Prioridade Critical por decisão do Fábio (21/11/2026). Relacionada: TASK-196 (pagamento em lote do BB pela API, para fornecedor): o lote do banco pode ser o mesmo mecanismo; aqui é arquivo de remessa, lá é API.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Registrar num lote da filial o líquido de cada colaborador (Folha Mensal, 13º 1ª parcela, 13º 2ª parcela, Férias, Rescisão)
- [x] #2 Finalizar o lote gera um título anônimo em nome da filial com o valor total, sem mostrar no contas a pagar o salário de cada um
- [x] #3 O lote se altera até o título ser baixado; no contas o título da folha só se baixa
- [x] #4 O financeiro baixa o título escolhendo o portador quando o banco paga ou quando o dinheiro é separado
- [x] #5 Todo lote gera o arquivo de importação da folha do BB (CPF e valor)
- [x] #6 Importar o PDF do escritório preenche os valores do lote
- [x] #7 A tela do colaborador mostra as folhas pagas a ele
- [x] #8 Os PDFs do escritório ficam guardados no lote (os importados entram ao gravar; no detalhe dá para abrir, acrescentar e mandar para a lixeira)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Plano fechado com o Fábio em 21/11/2026 (modo plano). Lote = folha, por filial, sem forma de pagamento: um título tipo 200 em nome da pessoa da filial, conta contábil nova 'Folha de Pagamento' (a 312 vira 'Recarga Bee Colaboradores'), número 'FOLHA {código do lote}', observação = tipo, vencimento = 'Pagar em', sem portador; o financeiro baixa pela tela normal. Tipo smallint 1-5 (constantes), sem competência (observação livre; o PDF escreve a referência). Lote editável até qualquer baixa (o título acompanha por TituloService::ajustarValor); no contas o título fica travado como o da maquineta (geradoAutomaticamente + banner com link). Inativar estorna o título. Arquivo BB = CSV 'CPF;Valor' (formato conferido no teste2.csv importado no BB: ';', cabeçalho, CPF 11 dígitos, valor com ponto, LF), sem conta e sem convênio. Importar PDF (só holerite: 'Folha Mensal', '13o. Adiantamento', '13o. Integral'): dedup das 2 vias, casa por tblcolaborador.numerocontabilidade e depois pelo nome único na filial; não achou = linha com select; Corrigir código grava o código; segundo PDF substitui valores e troca o tipo; PDF com CNPJ diferente recusa, sem CNPJ só avisa. Etapas: 1 lote+título, 2 arquivo BB, 3 importar PDF, 4 histórico no colaborador. DDL api/database/folha_pagamento.sql.

Implementação (21/11/2026, na árvore, sem commit; etapas 1 a 4). Backend api/app/Mg/Rh: FolhaPagamento(+Colaborador) models, FolhaPagamentoService (finalizar/alterar/inativar, arquivoBb, importarPdf, corrigirCodigo, doColaborador), FolhaPagamentoPdfService (lê o holerite pelas coordenadas dos rótulos 'Nome do Funcionário'/'Valor Líquido' com smalot/pdfparser ^2.13, PHP puro; conferido com os 2 PDFs de exemplo), Controller, Resource e 3 Requests; rotas v1/rh/folha-pagamento. TituloService::ajustarValor (valor do título pela origem, sem baixa, diferença como ajuste 200). Titulo::FolhaPagamento + geradoAutomaticamente; TituloController::estornar recusa com mensagem própria; TituloDetalheResource devolve codfolhapagamento; contas titulo/Detalhe.vue trava e mostra 'Folha de Pagamento #' com link para o pessoas. DDL api/database/folha_pagamento.sql (rodado em dev): tblfolhapagamento, tblfolhapagamentocolaborador, conta contábil 1000 'Folha de Pagamento' (código fixo, verificação no SQL), 312 renomeada 'Recarga Bee Colaboradores'. Front pessoas: store folhaPagamento.js, páginas rh/FolhaPagamento{Lista,Form,Detalhe}.vue (rotas /folha-pagamento, /novo, /:cod, /:cod/editar), menu RH 'Folha de Pagamento', components/pessoa/CardFolhaPagamento.vue dentro do CardColaborador (seção FOLHAS PAGAS). Go-live: folha_pagamento.sql antes do deploy e composer install (smalot/pdfparser).

Testes (21/11/2026, a pedido): API ponta a ponta numa transação desfeita (62 verificações: validações, finalizar, título em nome da filial/conta 1000/número/observação/vencimento, trava no contas, alterar com ajuste no título, arquivo BB, importar PDF com os 2 exemplos, casamento por código e por nome, CNPJ de outra filial, PDF inválido, corrigir código, histórico, baixa trava, inativar) — tudo OK; o banco de dev ficou sem resto. Telas no Chrome headless com a API simulada (sem login): fluxo novo → importar PDF → escolher colaborador da linha sem cadastro → corrigir código → finalizar → detalhe → arquivo BB → alterar → inativar → lista, em desktop e celular. Bugs corrigidos: upload do PDF ia como JSON (Content-Type padrão da instância; agora multipart), filtro do select da linha sem cadastro não rodava, mensagem crua do parser para arquivo que não é PDF, tabela cortando o líquido no celular.

Segunda rodada de testes (21/11/2026): baixa real pelo contas (POST v1/pagamento, BB 101, meio 18) trava o lote e o cancelamento do pagamento destrava, com o alterar acompanhando o título; usuário Financeiro sem RH leva 403 em todas as rotas do lote e não vê nome nem valor individual no título nem na listagem; bordas (sem CPF no arquivo, 404, filtros, valor zero/arredondado, observação longa, data inválida, código vazio). Telas (API simulada a partir de respostas reais): filtros da lista, validações do formulário, + Colaborador com rescindido, pesquisa por nome e código, erros 422 de salvar/importar/arquivo BB aparecem com a mensagem da API, avisos do PDF, editar com rescindido, seção Folhas pagas na pessoa com link, título no contas travado com link para o lote, Tab pula o Corrigir código, duplo clique grava uma vez. Bug corrigido: mensagens de validação do lote vinham em inglês.

PDFs guardados no lote (24/11/2026, a pedido): disco folha-pagamento (FOLHA_PAGAMENTO_PATH, padrão storage/app/folha-pagamento), uma pasta por lote com ativos/, inativos/ (lixeira) e indice.json, como os anexos da pessoa; FolhaPagamentoArquivoService. O Importar PDF guarda cópia em _temporarios/ e devolve o código; finalizar/alterar movem os importados para o lote (confere todos antes de mover; temporário com mais de 1 dia some na próxima importação). Detalhe: card PDFs do escritório com abrir, acrescentar um ou vários (um pedido por arquivo, limite 16 MB), lixeira, restaurar e excluir de vez (só da lixeira). Só RH. Testado na API com os PDFs de exemplo (temporário, finalizar/alterar guardando, temporário sumido recusa sem gravar, abrir, lixeira, restaurar, excluir, 403 para Financeiro, caminho com ../ barrado) e nas telas com API simulada. Achado sem task: os anexos da pessoa (GET pessoa/{cod}/anexo/{status}/{arquivo}) não conferem grupo; qualquer usuário logado abre.
<!-- SECTION:NOTES:END -->

## Final Summary

<!-- SECTION:FINAL_SUMMARY:BEGIN -->
Lote da folha no RH do pessoas (menu Folha de Pagamento): digita o líquido de cada colaborador da filial ou importa o PDF do holerite do escritório, gera um título anônimo em nome da filial (conta Folha de Pagamento, tipo 200), gera o arquivo de importação da folha do BB (CPF;Valor), altera até o título ter baixa e inativa estornando o título. No contas o título da folha só se baixa e leva ao lote. Histórico na tela da pessoa (Folhas pagas). Go-live: folha_pagamento.sql antes do deploy + composer install.

PDFs do escritório guardados no lote (importados entram ao gravar; detalhe com abrir, acrescentar, lixeira, restaurar e excluir de vez). Formulário e detalhe em lista, com o valor à esquerda do nome e link para a pessoa.
<!-- SECTION:FINAL_SUMMARY:END -->
