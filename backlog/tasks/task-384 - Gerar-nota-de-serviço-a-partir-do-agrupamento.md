---
id: TASK-384
title: Gerar nota de serviço a partir do agrupamento
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 12:03'
updated_date: '2026-12-29 14:16'
labels:
  - contas
dependencies: []
priority: high
type: feature
ordinal: 390000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
No agrupamento de títulos do contas dá para gerar a NF-e/NFC-e dos produtos dos negócios agrupados (TituloAgrupamentoService::gerarNotaFiscal), mas os itens de serviço (tipo 9) ficam de fora e não há como gerar a nota de serviço (NFS-e) deles ali. Seguir a mesma linha da NF-e do agrupamento, para os serviços, reaproveitando a geração da nota de serviço do negócio (TASK-292, NotaFiscalServicoNegocioService).

Origem: pedido do Fábio em 29/12/2026.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Botão NFS-e (Serviço) no diálogo de gerar nota do agrupamento: gera as notas de serviço dos itens de serviço dos negócios do agrupamento, uma por filial + NBS + código de tributação, em digitação
- [x] #2 Nota de serviço ligada a vários negócios: a do agrupamento aparece na tela de cada negócio, o Nova NFS-e do negócio não gera de novo o mesmo serviço e o cancelamento do negócio respeita a nota
- [x] #3 Tomador da nota de serviço do agrupamento é a pessoa do agrupamento
- [x] #4 NF-e/NFC-e do agrupamento sai na pessoa do agrupamento, não na do primeiro negócio
- [x] #5 Card Notas Fiscais do agrupamento lista também as notas de serviço dos negócios
- [x] #6 E-mail do agrupamento anexa o DANFSe e o XML das notas de serviço autorizadas
- [x] #7 Novo Agrupamento avisa quando os títulos marcados são de mais de uma empresa, com o total de cada uma e um botão Só esta que desmarca os das outras; dá para juntar mesmo assim
- [x] #8 NF-e do agrupamento pula o negócio que não tem nada para a nota (já todo em nota, só de vale ou só de serviço) e sai com os produtos dos outros
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Decisão (29/12/2026): a nota de serviço do agrupamento fica ligada a cada negócio que entrou nela, como a NF-e: aparece na tela de cada negócio, o Nova NFS-e do negócio não gera de novo o mesmo serviço e o cancelamento do negócio respeita a nota. A ligação da nota de serviço com o negócio deixa de ser uma coluna (tblnotafiscalservico.codnegocio, TASK-292) e passa a aceitar vários negócios.

Decisão (29/12/2026): o tomador da nota de serviço do agrupamento é a pessoa do agrupamento (quem paga os títulos gerados), mesmo que os negócios sejam de outras pessoas do grupo econômico. A NF-e/NFC-e do agrupamento passa a sair também na pessoa do agrupamento (hoje sai na pessoa do primeiro negócio).

Decisão (29/12/2026): a descrição da nota de serviço do agrupamento lista item por item de cada negócio, como a NF-e (o que passar de 2000 letras é cortado com '...', como no botão do negócio).

Decisão (29/12/2026): o e-mail do agrupamento passa a anexar também o DANFSe e o XML das notas de serviço autorizadas dos negócios, como já anexa as NF-e.

Pedido do Fábio (29/12/2026): separar os títulos de serviço e de produto. Nota de serviço, boleto e título do serviço em nome da FDF; os de produto em nome da Migliorini.
- Levantado: o título do negócio nasce na filial do negócio (NegocioParcelaService, $titulo->codfilial = $negocio->codfilial); o negócio do xerox é da FDF (201), então o título dele já é da FDF (66 em aberto no dev). Quem mistura é o agrupamento: gera as parcelas numa filial só, a de maior total entre os títulos marcados (codfilialSugerida do Novo.vue).

Decisão (29/12/2026): o sistema conduz para um agrupamento por empresa quando os títulos marcados são de empresas diferentes, mas deixa juntar se a pessoa quiser. No Novo Agrupamento, um aviso em cima da lista com o total de cada empresa e um botão 'Só esta' por empresa, que desmarca os títulos das outras; o mesmo aviso no Finalizar. Quem quiser juntar ignora o aviso e finaliza.

Implementação (29/12/2026), sem commit. Banco de dev com o api/database/nfse_agrupamento.sql rodado (19 vínculos migrados).
- SQL: api/database/nfse_agrupamento.sql — tblnotafiscalserviconegocio (nota de serviço × negócio, UNIQUE, ON DELETE CASCADE da nota), migra o tblnotafiscalservico.codnegocio e tira a coluna.
- #2 Model NotaFiscalServicoNegocio; NotaFiscalServico::NotaFiscalServicoNegocioS no lugar do Negocio(). NotaFiscalServicoNegocioService::doNegocio lê pela tabela nova (NegocioResource.notasServico, validarCancelamento e o 'já gerada' do botão passam a ver a nota do agrupamento); vincular(). Duplicar e substituir copiam os vínculos. NotaFiscalServicoResource devolve codnegocios (lista); notas: detalhe da nota de serviço mostra todos os negócios.
- #1/#3 NotaFiscalServicoNegocioService::gerarDosNegocios (o botão do negócio, gerar(), passou a chamar ela com um negócio): uma nota por filial + NBS + código, itens de cada negócio um por linha, frete/seguro/outras/juros somados no fim, observações 'Referente aos Negócios #a, #b' + IE do tomador + '#a: observação'. Sem 'Incluir itens que já possuem nota fiscal', o serviço do negócio que já tem nota viva fica de fora. TituloAgrupamentoService::gerarNotaServico + POST v1/titulo-agrupamento/{id}/gerar-nota-servico (transação). Tomador = pessoa do agrupamento pela mesma regra do negócio (Consumidor e Nunca Emitir saem sem tomador).
- #4 NotaFiscalNegocioService::gerarNotaFiscalDoNegocio ganhou $tomador: o agrupamento passa a pessoa dele (checagens de Consumidor/Nunca Emitir pela pessoa do agrupamento; CPF do negócio não vai).
- #5 TituloAgrupamentoService::notasServicoDoAgrupamento (pelos negócios, como a NF-e) e TituloAgrupamentoDetalheResource.notas_servico; contas Detalhe: botão NFS-e (Serviço) no diálogo (600 px) e as notas de serviço no card Notas Fiscais com o MgNotaFiscalServicoAcoes.
- #6 TituloAgrupamentoMailService::notasServico (autorizadas) e TituloAgrupamentoMail anexa DANFSe (NfseService::danfse) + XML.
- #7 TituloAbertosFechamentoService devolve codempresa/empresa; MgSeletorTitulosAbertos repassa e desmarca o que a tela tirar do v-model; contas/src/components/agrupamento/AvisoEmpresas.vue no Novo e no Finalizar (as parcelas são refeitas quando o total muda).

Achado (29/12/2026), virou critério a pedido do Fábio: a NF-e do agrupamento dava 'Não existe nenhum produto para gerar Nota neste Negócio' e não gerava nada quando um negócio (o primeiro) já estava todo em nota, com o 'Incluir itens que já possuem nota fiscal' desmarcado. TituloAgrupamentoService::gerarNotaFiscal só pulava o só de serviço (MENSAGEM_SO_SERVICO). Agora pula também NotaFiscalNegocioService::MENSAGEM_SEM_PRODUTO e MENSAGEM_SO_VALE (mesmo sintoma: o negócio só de vale também derrubava a geração); sem nenhum produto no agrupamento inteiro, a mensagem diz isso em vez de 'Erro ao gerar Nota Fiscal!'.

Testes (29/12/2026, a pedido do Fábio), no dev:
- API (script num transação desfeita no fim, 13 cenários, todos OK): agrupamento 30010748 (Escola Estadual Cleufa Hubner, 48 negócios, serviço na FDF e na Sinopel) gera 2 notas (201: 3 negócios R$ 198,20; 301: 22 negócios R$ 331,30), valor = itens + acréscimos, tomador 1356; de novo dá 'já foram geradas'; com 'Incluir' gera outra vez; o Nova NFS-e do negócio 20113465 recusa e o negócio vê a nota; detalhe do agrupamento e da nota; duplicar/substituir mantêm os negócios; cancelar o negócio apaga a em digitação e recusa com a autorizada; NF-e na pessoa do agrupamento e sem CPF; NF-e de novo com tudo em nota dá a mensagem nova (antes caía no primeiro negócio); e-mail anexa DANFSe + XML da autorizada; botão do negócio fora de agrupamento com as observações de antes.
- Telas (Chrome sem tela, fabio): diálogo com os 4 botões, gerar pela tela, card, 'já foram geradas', detalhe da nota no notas com os 22 negócios, aviso de empresas no Novo (pessoa 545) e no Finalizar, Só esta nas duas, filial e parcelas refeitas. As notas geradas pela tela (155 a 158) foram apagadas.
- Corrigido no teste: no card Notas Fiscais a nota de serviço ficava espremida ('Nota / de / Serviço' em três linhas) pela descrição longa do NBS ao lado: no lugar vai o código de tributação (13.04.01). No aviso de empresas, o saldo da empresa saía sem DB/CR (Migliorini R$ 466,47 era crédito do cliente): agora com DB/CR e as cores da tela.
<!-- SECTION:NOTES:END -->
