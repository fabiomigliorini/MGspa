---
id: TASK-292
title: Gerar nota de serviço a partir do negócio
status: Done
assignee:
  - '@fabio'
created_date: '2026-11-21 18:28'
updated_date: '2026-12-17 17:33'
labels:
  - negocios
dependencies:
  - TASK-296
priority: high
type: feature
ordinal: 303000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Hoje a nota de serviço (NFS-e, TASK-279) só é digitada no app notas. Os departamentos de cópias das filiais da Migliorini vendem cópia, encadernação etc. como produto, em NFC-e. Passam a vender como serviço, com a nota de serviço saindo pela FDF (filial 201) a partir do negócio, e o setor (Xerox Centro etc.) guardado no negócio para a separação gerencial.

Especificação final: doc-8 (Plano da nota de serviço do xerox pela FDF). A implementação roda quando chegarem as POS Safra da FDF.

Origem: pedido do Fábio em 21/11/2026. Histórico das decisões nas notas.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Itens de cópia, encadernação etc. classificados como serviço na tblproduto
- [x] #2 Código de tributação nacional, NBS etc. no cadastro do produto
- [x] #3 Fechar o negócio não gera mais NF-e/NFC-e dos itens que são serviço
- [x] #4 Endpoint que gera a nota de serviço dos itens de serviço do negócio, uma nota por NBS
- [x] #5 PDVs de xerox reclassificados para a FDF
- [x] #6 Pinpads novos da FDF vinculados aos PDVs
- [x] #7 Negócio guarda o setor (separação gerencial), além da filial (separação fiscal)
- [x] #8 Nota de produto em filial que não emite NF-e nasce em digitação e só é recusada ao enviar, antes de numerar
- [x] #9 Comprovante reduzido da nota de serviço para a impressora térmica (número, chave, QR Code de consulta), com botão na tela da nota de serviço ao lado do DANFSe A4
- [x] #10 Botão na tela do negócio para gerar a nota de serviço na hora, quando o usuário precisar, ao lado dos de Nova NFC-e e Nova NF-e
- [x] #11 Tela no notas para fechar o movimento: total dos negócios de serviço menos as notas de serviço já emitidas no período, por NBS, e botão que gera a nota consolidada sem tomador da diferença
- [x] #12 Cálculo das comissões lê o setor do negócio, não mais o do PDV
- [x] #13 PDV aceita gaveta de outra filial, com aviso no cadastro do PDV de que a gaveta é da filial X
- [x] #14 Cartão das maquinetas da FDF vai para um portador adquirente SafraPay da FDF, separado do da Migliorini
- [x] #15 Tabela produto → NBS/código de tributação dos 63 produtos de xerox, proposta por nós e aprovada pelo Fábio/contabilidade, aplicada por SQL no go-live
- [x] #16 Lista de Negócios sem NFC-e ignora os itens de serviço (negócio só de serviço pago no cartão/PIX não fica pendente para sempre)
- [x] #17 Cancelar o negócio recusa quando há nota de serviço ativa e exclui a que está em digitação, como já faz com NF-e/NFC-e
- [x] #18 Negócio só de serviço, ao fechar, imprime o romaneio (como a venda em dinheiro), mesmo pago no cartão/PIX
- [x] #19 Permissões do negócio e do PDV conferidas pela filial da unidade de negócio do setor (Xerox Centro → Centro 103), não pela filial fiscal
- [x] #20 PIX dos PDVs da FDF cai na conta da FDF no Safra
- [x] #21 Setor do negócio escolhido no PDV como o local de estoque: nasce com o do PDV, muda no diálogo do negócio e não segue o PDV no Apropriar
- [x] #22 Nota substituta e nota duplicada continuam ligadas ao negócio da nota de origem
- [x] #23 Mercadoria recusada ao fechar em negócio de local sem controle de estoque (Fdf)
- [x] #24 Comanda lida no caixa da mesma unidade de negócio vai para a filial e o local de quem lê
- [x] #25 Orçamento mostra a unidade de negócio e o setor com o telefone fixo e o celular do setor, sem o CNPJ da filial
- [x] #26 NBS e código de tributação nacional também no cadastro de produto do MGLara
- [x] #27 Frete, seguro, outras e juros do negócio entram no valor e na descrição da nota de serviço, no botão do negócio e na nota consolidada
- [x] #28 Observações do negócio vão para as observações da nota de serviço gerada pelo botão do negócio, abaixo do Referente ao Negócio
- [x] #29 Inscrição estadual do cliente sai nas observações da nota de serviço gerada pelo botão do negócio (o grupo do tomador na nota nacional não tem campo para ela)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Contexto do Fábio (21/11/2026):
- Cada filial da Migliorini (empresa 1) tem um departamento de cópias. Hoje cópias, encadernação etc. são produtos vendidos no PDV e saem em NFC-e. Passam a sair em NFS-e.
- A NFS-e sai pela FDF (filial 201, empresa 2, Simples), com maquinetas POS Safra próprias. Exemplo: setor Xerox Centro, nota pela FDF e não pela filial Centro.
- Filial = separação fiscal; setor = separação gerencial. Hoje o setor só existe no tblpdv.codsetor e pode mudar: o negócio precisa guardar o setor da venda.

Levantado no banco de dev (21/11/2026):
- Setores Xerox ativos (tipo setor 2): Xerox Centro (3 PDVs), Xerox Botânico (2), Xerox Imperial (3), Xerox André Maggi (2).
- 63 produtos ativos com codtiposetor=2 e bonificacaoxerox, todos do tipo 0 (Mercadoria). Tipo 9 (Servicos, estoque=f) já existe, com 2 produtos.
- FDF (201): emitenfe=false, emitenfse=true, série DPS 1, sem local de estoque. A filial do PDV vem do local de estoque (TASK-257).
- Hoje a NF do negócio nasce em NotaFiscalNegocioService::gerarNotaFiscalDoNegocio (fechamento no PdvController, NFC-e faltantes, agrupamento de títulos, devolução).

Decisão (21/11/2026): a nota de serviço nasce na filial do PDV (a do negócio). Filial sem NFS-e ligada (ex.: 103) dá erro ao Enviar; para os casos raros, o usuário abre a nota, troca a filial para a FDF e emite.
- Hoje NotaFiscalServicoService::criar recusa filial sem emitenfse e tblnotafiscalservico.serie é NOT NULL: a geração a partir do negócio tem de criar a nota mesmo assim (DIG). A recusa fica no Enviar (NfseService já chama verificarFilial), e o alterar já confere a filial nova e põe a série dela.

Decisão (21/11/2026): o mesmo vale para a nota de produto: travar só no envio.
- Hoje a API não confere emitenfe em lugar nenhum (nem ao gerar do negócio, nem ao enviar); só o MgSelectFilial filtra na inutilização. Uma NFC-e da FDF iria até o NFePHPService::criar, que numera no NFePHPMakeService::montarXml (sequence tblnotafiscal_numero_{filial}_{serie}_{modelo}_seq). A recusa tem de vir no começo do criar, antes de numerar.

Vendas de 21/05 a 21/11/2026 (banco de dev, cópia até hoje), negócios de saída fechados; 'cópia' = produto com codtiposetor=2:
- PDVs de xerox: 6.160 negócios com cópia (R$ 95,5 mil). Mercadoria junto só em 17 negócios (R$ 3,7 mil), quase todos na André Maggi (papel, polaseal, tinta, um leitor de código de barras, um teclado).
- Caixas das lojas (setor Vendas): 15.064 negócios com cópia (R$ 189 mil, cerca de 2/3 do total), 6.625 deles com mercadoria junto. Por caixa: André Maggi Caixa 01 R$ 27 mil, Centro Caixa 01 R$ 22 mil, Centro Caixa 05 R$ 20,7 mil...
- Mais vendidos nos caixas: Impresso A4 P&B A, Impresso A4 Fotográfico A, Impresso A4 Colorido Comum A, Impresso A4 Colorido Cartão A, Kit Plastificação Ofício/A4.

Decisão (21/11/2026): cópia vendida no caixa da loja continua sendo exceção (caminho de trocar a filial na nota). A loja passa a cobrar a cópia no xerox, sem juntar com mercadoria: regra de operação, sem trava no sistema.
- PIX tem de sair pela FDF. Hoje o PixService::criarPixCobPdv usa o tblpdv.codportadorpix ou, sem ele, a conta do BB com chave PIX da filial do negócio (os PDVs de xerox não têm codportadorpix). A conta Bb Fdf 12.329-3 (codportador 2, filial 201) não tem chave PIX nem credenciais da API do BB: um negócio da FDF hoje daria 'Nenhum portador disponível para a filial'. Precisa configurar a conta (cadastro, sem código).
- O % do Simples, que era ponto em aberto, já vem da filial desde a TASK-280.

Decisão (21/11/2026): a nota de serviço nasce e é enviada sozinha no fechamento do negócio no PDV, igual à NFC-e.

Decisão (21/11/2026): os 63 produtos ativos com setor Xerox viram todos serviço.

Impressão (21/11/2026): não existe DANFSe simplificado nem térmico. NT SE/CGNFS-e 008/2026, item 2.2.1: 'A impressão do DANFSe deverá ser efetuada em modo retrato, utilizando-se formulários de tamanho mínimo A4 (210 x 297mm)', em uma única página (2.2). Fonte: gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc/nt-008-se-cgnfse-danfse-20260505.pdf. Comprovante térmico seria documento nosso, não DANFSe. Em aberto: o que sai impresso no PDV.

Decisão (21/11/2026): comprovante reduzido para a térmica, documento nosso (não é DANFSe). Tela da nota de serviço com dois botões: DANFSe A4 e comprovante térmico. No negócio: Consumidor imprime o comprovante, cliente identificado imprime o A4. Os PDVs de xerox hoje não têm impressora no cadastro (tblpdv.codimpressora vazio).

Decisão revista (21/11/2026): a nota de serviço NÃO nasce no fechamento do negócio. Semanalmente se geram as notas do que já está 'sacramentado', por um botão parecido com o de NFC-e faltantes do notas (ControleController::negociosSemNfce/gerarNfceFaltantes: lista os negócios fechados sem nota válida e gera os selecionados). Motivo: nota sem tomador não cancela em Sinop (E0824); gerar depois evita nota de negócio que ainda pode ser desfeito. Sai o critério de imprimir no negócio (comprovante para Consumidor, A4 para cliente): o comprovante térmico fica no botão da tela da nota de serviço.
- Não existe NFS-e de devolução: finNFSe só tem '0 - NFS-e regular' (leiaute atual e o da reforma). Desfazer = cancelamento (e101101), substituição (e105102) ou solicitação de análise fiscal (e101103, não implementada). Por ora fica assim; se o caso aparecer, testar na homologação se a análise fiscal aceita nota sem tomador.

Decisão (21/11/2026): além do lote semanal, botão na tela do negócio para gerar a nota de serviço manualmente. Hoje o negocios/src/pages/IndexPage.vue tem, no cabeçalho 'Notas, Títulos e Documentos anexos' do negócio fechado, os botões Nova NFCe (Cupom) e Nova NFe (Nota Fiscal), que chamam POST v1/pdv/negocio/{codnegocio}/nota-fiscal (ListagemNotas.nova); a nota aparece na lista do negócio com o MgNotaFiscalAcoes.

Proposta do Fábio (21/11/2026), lote semanal por volume: nota consolidada sem tomador = total dos negócios de serviço − total das notas de serviço já emitidas no período (ex.: R$ 5.000 de negócios, R$ 150 já em nota pelo botão do negócio, consolidado de R$ 4.850). Uma nota compensa a outra: não se marca qual negócio entrou em qual nota. Olha sempre os últimos 30 dias.
- Uma nota leva um código de serviço só: um consolidado por NBS/código de tributação.
- A confirmar com a contabilidade/prefeitura: se pode emitir nota consolidada pelo total do período em vez de uma por serviço.
- Em discussão: janela móvel de 30 dias × acumulado por mês de competência (ver a conversa de 21/11).

Decisão (21/11/2026): período flexível na tela do consolidado. Padrão: do início do mês corrente até hoje; pode trocar (ex.: em 02/11, fechar outubro com 01/10 a 31/10). Fica no lugar da janela móvel de 30 dias.

Decisão (21/11/2026): o usuário escolhe o período livremente, sem trava. Como cada nota tem uma competência só (e o % do Simples é do mês), período que cruza meses gera um consolidado por mês e por NBS, cada um com a competência no último dia do mês dentro do período. Competência = último dia do período (ou do mês, se cruzar); diferença negativa = sem consolidado naquele NBS.

Decisão (21/11/2026): tela do consolidado = filial e período no cabeçalho; tabela NBS | Negócios | Notas | Diferença | Ação [Gerar NFS-e]. Negócios e Notas são os totais da filial selecionada.

Decisão (21/11/2026): a coluna Notas conta todas as notas de serviço menos as canceladas (DIG, ERR, AUT): gerou, a diferença zera na hora e o botão não gera duas vezes.

Decisão (21/11/2026): 'Gerar NFS-e' cria a nota consolidada em digitação e abre a tela dela (Enviar, DANFSe, comprovante ficam lá). Período que cruza meses: uma linha por mês e NBS na tabela.

Decisão (21/11/2026): o produto de serviço guarda NBS e código de tributação nacional. O NBS não define o código sozinho (380 dos 676 NBS ligam a mais de um código; ex.: 1.2101.22.00 'Serviços relacionados à impressão' = 13.05.01 ou 14.08.01; 1.1806.51.00 fotocópias = só 13.04.01). No cadastro: escolhe o NBS e o código vem filtrado pelos ligados a ele (tblnbsitem.item = tbltributacaonacional.item), preenchido quando só há um. Agrupamento das notas (consolidado e botão do negócio) = par NBS + código.

Decisão (21/11/2026): descrição da nota consolidada = serviço + período (ex.: 'Serviços de fotocópias prestados a consumidores de 01/11/2026 a 21/11/2026').

Decisão (21/11/2026): descrição da nota do botão do negócio = itens do negócio daquele NBS/código com quantidade e valor + 'Referente ao Negócio #00123456'.

Decisão (21/11/2026): os PDVs de xerox vão para o local 201001 'Fdf' (filial 201), que já existe e está inativo desde 31/12/2016: reativar no go-live. Ele ainda tem saldos de 2016: 1 produto com saldo físico e 118 com saldo fiscal diferentes de zero.

Os saldos e o histórico de 2016 do 201001 vão ser limpos na TASK-293 (a pedido do Fábio), antes de reativar o local.

Decisão (21/11/2026): o negócio grava o setor do PDV na hora da venda; no go-live, preencher os negócios antigos com o setor atual do PDV deles (aproximação: se um PDV mudou de setor, o histórico dele fica com o setor de hoje; negócio sem PDV fica sem setor).

Pedido (21/11/2026): o cálculo das comissões passa a ler o setor do negócio. Hoje Mg\Rh\ProcessarVendaService resolve o setor por Pdv::find($negocio->codpdv)->codsetor (linha ~49) e, por item, troca para o setor do mesmo tipo do produto (Produto->codtiposetor) na mesma unidade de negócio: cópia vendida no caixa da loja já conta para o Xerox da unidade.

Correção do levantamento de vendas (21/11/2026): o banco de dev NÃO está completo até hoje. Não há negócios de agosto e setembro/2026, e só uns poucos de outubro/novembro. Os números 'de 21/05 a 21/11' são, na prática, de maio a julho. A proporção vale para jan–jul/2026, mês a mês: cópia nos PDVs de xerox ~R$ 35–52 mil/mês, nos outros PDVs ~R$ 69–92 mil/mês (cerca de 2/3 fora do xerox).

Decisão (21/11/2026): dinheiro em espécie dos PDVs de xerox (FDF) entra na gaveta do caixa da loja (Migliorini). Hoje o PdvService::salvar recusa gaveta de outra filial ('O portador X não é da filial do PDV!', criada na TASK-188 M2, 30/09/2026): PDV da FDF não consegue apontar para a gaveta da filial 103.

Decisão (21/11/2026): portador adquirente SafraPay próprio da FDF. Hoje PagamentoTituloService::portadorDaMaquineta acha a adquirente só pela pessoa da maquineta (tblmaquineta.codpessoa → tblportador tipo A da mesma pessoa): precisa considerar também a filial (tblmaquineta.codfilial × tblportador.codfilial).

Decisão (21/11/2026): no consolidado, Negócios = vendas − devoluções de serviço do período (o consolidado sai pelo líquido).

Decisão (21/11/2026): botão do negócio com Consumidor e só o CPF digitado (sem pessoa cadastrada) gera nota sem tomador; para sair com nome/CPF, cadastrar a pessoa antes. Produtos de xerox não têm saldo de estoque (nenhuma linha em tblestoquesaldo): reclassificar como serviço não deixa saldo para trás.

Gaps levantados (21/11/2026):
- ControleController::negociosSemNfce lista negócio fechado, pago por integração, com item sem NF válida: sem filtro, negócio só de serviço apareceria como 'sem NFC-e' para sempre.
- PdvNegocioService::cancelar só olha NotaFiscalNegocioService::notasDoNegocio (tblnotafiscal): recusa NF ativa e exclui a em digitação. Nota de serviço do botão (tblnotafiscalservico.codnegocio) precisa da mesma regra.
- Fechamento no PDV (negocios IndexPage romaneioOuNotaVenda): pago por cartão/PIX/boleto/integração chama a NFC-e automática; senão imprime o romaneio. Negócio só de serviço não terá NFC-e: definir o que imprime.
- Permissão por filial do negócio: reabrir (PdvNegocioReaberturaService), conferir (ConferenciaController), anexos (NegocioAnexoController) e gerenciar o PDV (PdvAutorizador) pedem Gerente da filial. Com os PDVs na FDF, o gerente da loja precisa de permissão na 201.
- Saurus (POS Safra): SaurusService::registrarPdv registra o PDV com o CNPJ da filial da maquineta: a FDF precisa estar habilitada na Saurus/Safra.
- Estoque: sem gap. O MGLara (EstoqueGeraMovimentoNegocioProdutoBarra) só movimenta quando TipoProduto->estoque, e o tipo 9 é estoque=false.
- A definir: competência da nota do botão do negócio (data do negócio ou hoje) e se as notas de serviço entram na exportação do Domínio (hoje fora, TASK-279).

Decisão (21/11/2026): a nota do botão do negócio sai com competência = hoje (cai sempre no mês corrente e o próximo consolidado compensa). Emissão e número são sempre do momento do envio; a competência pode ser passada (o Sistema Nacional só recusa futura, E0015; competência do mês anterior autorizada nos testes da TASK-279).

Decisão (21/11/2026): a permissão continua cadastrada por filial (tblgrupousuariousuario), mas no negócio e no PDV a conta usa a filial da unidade de negócio do setor (tblsetor → tblunidadenegocio.codfilial), não a filial fiscal. Afeta PdvNegocioReaberturaService, ConferenciaController, NegocioAnexoController (ConferenciaAutorizador com $negocio->codfilial) e PdvAutorizador (filial do local de estoque).

Decisão (21/11/2026): notas de serviço continuam fora da exportação do Domínio por ora; a contabilidade pega as NFS-e pelo Sistema Nacional (ADN). Entra só se ela pedir.

Decisão (21/11/2026): especificação salva no doc-8; a implementação roda quando chegarem as POS Safra da FDF. O go-live tem duas etapas: deploy (código + DDL, sem efeito para o usuário) e conversão (PDVs para a FDF e produtos para serviço), esta só com as maquinetas.

Decisão (26/11/2026): a conta da FDF para receber PIX e cartões vai ser no Safra (não mais a Bb Fdf 12.329-3). Precisa implementar a integração do PIX pelo Safra.
- Hoje o PixService escolhe a integração pelo banco do portador (numerobanco 1 = PixBbService, 748 = PixSicrediService) em transmitirPixCob, consultarPixCob e consultarPix; outro banco dá 'Sem integração definida para o Banco'. O Safra (422) entra no mesmo switch, seguindo o padrão do Sicredi (Mg\Pix\Sicredi: token, transmitirPixCob, consultarPixCob, consultarPix). Webhook em POST pix/webhook (PixController@webhook).
- criarPixCobPdv, sem codportador, só procura conta do BB (codbanco 1) da filial: os PDVs da FDF levam o portador PIX do Safra no tblpdv.codportadorpix (ou o fallback passa a aceitar o Safra).
- Cartão: o SafraPay FDF (adquirente) repassa para a conta Safra da FDF (portador novo, banco 422).
- Pendente de fora: conta Safra da FDF, chave PIX, credenciais e documentação da API Pix do Safra.

Decisão (26/11/2026): a integração do PIX pelo Safra virou task à parte, TASK-296 (o Fábio vai implementar em outra conversa). Aqui fica só o critério de o PIX dos PDVs da FDF cair na conta Safra da FDF, que depende dela.

Decisão (26/11/2026): no consolidado, a coluna Notas conta todas as notas de serviço da filial no período (menos as canceladas), inclusive as digitadas no notas.

Implementação, etapa 1 (26/11/2026), sem commit. Banco de dev com o api/database/nfse_negocio.sql rodado.
- SQL do deploy: api/database/nfse_negocio.sql — tblproduto.codnbs/codtributacaonacional, tblnegocio.codsetor (+ preenchimento dos antigos pelo setor atual do PDV: 1.002.617 no dev, 92 s), tblnotafiscalservico.codnegocio; liga o tblfilial.emitenfe de quem autorizou NF-e no último ano (no dev só a Renascer 402 estava desligada e emite: sem isso pararia de emitir com a trava do #8).
- SQL da conversão (proposta, NÃO rodado): api/database/nfse_xerox_produtos.sql — os 63 produtos com tipo 9 + NBS + código, pares conferidos na correlação oficial. Acesso à internet (990250, 990500) sem NBS: não há correlação no Anexo VIII. Plastificação, CD/DVD e ajuste de planilha/documento a confirmar.
- #2 api Produto (fillable, ProdutoService::verificarServico confere o par na tblnbsitem), estoque Form/Detalhe (NBS e código só no tipo Serviços; MgSelectTributacaoNacional ganhou :codnbs, que filtra, limpa e escolhe sozinho quando há um só; SelectTributacaoNacional ?codnbs).
- #3 NotaFiscalNegocioService pula o tipo 9; pagamento do serviço fica fora da nota pelo mesmo caminho do vale (pagamentosComVale); só serviço = exceção MENSAGEM_SO_SERVICO (com rollBack). TituloAgrupamentoService ignora essa exceção.
- #4/#10 NotaFiscalServicoNegocioService::gerar + POST v1/pdv/negocio/{cod}/nota-servico; negocios: botão Nova NFS-e, cards das notas de serviço na ListagemNotas, gera e envia. Autorizada pelo botão: Consumidor imprime o comprovante (ou abre, sem impressora), cliente abre o DANFSe A4 (o que o Fábio pediu em 21/11 para a nota gerada no negócio).
- #7 Negocio::creating/updating preenche o codsetor do PDV; segue o PDV enquanto o negócio está aberto e congela ao fechar. NegocioResource devolve setor e notasServico.
- #8 NFePHPService::criar recusa filial com emitenfe desligado antes do montarXml (onde numera).
- #9 NfseComprovanteService + view nfse/comprovante (Dompdf 80 mm, QR da consulta pública), GET nota-fiscal-servico/{id}/comprovante (assinado ou logado) e POST .../comprovante/imprimir; botão no MgNotaFiscalServicoAcoes (vale em todas as telas).
- #11 NotaFiscalServicoNegocioService::consolidado/gerarConsolidado + GET/POST v1/nota-fiscal-servico/consolidado; notas: página Fechamento do Movimento (/nota-servico/consolidado, menu Serviços). Filiais = as que emitem NFS-e. A diferença é refeita no servidor ao gerar.
- #12 ProcessarVendaService lê $negocio->codsetor.
- #13 PdvService não recusa mais gaveta de outra filial; DialogDispositivo agrupa 'Desta filial'/'Mais opções' e avisa; detalhe do dispositivo avisa; PdvResource portadorcodfilial/portadorfilial.
- #14 portadorDaMaquineta e o filtro de portador da lista de pagamentos: adquirente da filial da maquineta antes da sem filial.
- #16 negociosSemNfce ignora o tipo 9. #17 PdvNegocioService::cancelar chama NotaFiscalServicoNegocioService::validarCancelamento. #18 IndexPage::soServico (marca 'servico' no catálogo do PDV, só nos produtos de serviço para não virar diff do catálogo inteiro).
- #19 SetorService::filial, NegocioService::filialGerencial, PdvService::filialGerencial: reabertura, conferência, anexos e PDV (lista, detalhe, registros, editar).
- Nota de serviço gerada numa filial sem NFS-e: o formulário mostra a filial dela marcada '(não emite NFS-e)' até trocar. Detalhe da nota de serviço mostra o negócio.

Ajuste (26/11/2026, teste do Fábio): o botão Nova NFS-e do negócio só cria a nota em digitação, sem enviar, como os botões Nova NFCe/NFe do cabeçalho (que chamam ListagemNotas.nova sem enviar). O envio é pelo botão da nota; autorizada, Consumidor leva o comprovante e cliente o DANFSe A4.

Ajuste (26/11/2026, teste do Fábio): na nota do botão do negócio, a descrição leva só os itens; o 'Referente ao Negócio #00000000' vai nas observações (xInfComp, informações complementares), como na NF-e.

Setor escolhido no PDV (#21, 26/11/2026), sem commit: GET v1/pdv/setor (PdvService::setor, todos com o inativo, o select só oferece os ativos); negocios: tabela setor no IndexedDB (Dexie v12), passo na etapa Configurações da sincronização e SelectSetor (sincroniza sozinho se a tabela estiver vazia); negócio novo nasce com o sSinc.pdv.codsetor, select Setor no diálogo do local/natureza, nome do setor embaixo do local no painel. API: Negocio::creating/updating só põe o setor do PDV quando o negócio está sem (aparelho com o front antigo); saiu o 'segue o PDV' no Apropriar; codsetor entra na auditoria de troca depois de fechado (TASK-29).

Decisão (26/11/2026): a descrição da nota do botão do negócio fica com os itens, como está. No DANFSe, até 3 itens saem um por linha; com mais, o texto fica corrido com ' | ' (limite da caixa 'Descrição do Serviço' do sped-da, regra do NfseService::xmlParaDanfse da TASK-279).

Ajuste (26/11/2026, teste do Fábio): no negócio, enviada e autorizada a nota de serviço, abre sozinha a janela com o DANFSe (A4), para qualquer tomador (abrirDanfseAposEnviar do MgNotaFiscalServicoAcoes). Saiu a regra Consumidor = comprovante térmico automático: o comprovante continua no botão da nota.

Ajuste (26/11/2026, teste do Fábio): nota de serviço cancelada não mostra mais os botões de DANFSe e comprovante na lista do notas nem no card do negócio; só no detalhe da nota (MgNotaFiscalServicoAcoes: CAN só com showExtras).

Ajuste (26/11/2026, pedido do Fábio): o botão Consultar da nota de serviço aparece também na cancelada, em todas as telas (o backend já consultava: busca de novo a NFS-e e o evento de cancelamento).

Correção (26/11/2026): a tela Fechamento do Movimento dava timeout de 15 s ('Erro ao carregar o consolidado'). Na consulta dos negócios em NotaFiscalServicoNegocioService::consolidado, o banco começava pelos produtos de serviço (codtipoproduto = 9) e varria todos os itens já vendidos do xerox (1,4 milhão de tblnegocioprodutobarra no dev) antes de filtrar a filial e o período: passava de 60 s. Agora os itens saem primeiro dos negócios da filial no período, numa CTE materializada, e só depois se filtra o tipo do produto. FDF em novembro: 5 ms; filial 102 com um ano (303 mil itens): 250 ms.

Decisão (26/11/2026): no Fechamento do Movimento, Gerar NFS-e cria a nota em digitação e fica na tela (não abre mais a nota: perdia a navegação, porque a seta da nota volta para a lista de notas). A lista recarrega e cada linha mostra as notas daquele serviço ainda em digitação, como link para a tela da nota (Ctrl+clique abre em outra aba), porque elas já contam em Notas mas falta enviar. A lista também ganhou a linha Total.

Decisão (26/11/2026): os links na linha do Fechamento do Movimento mostram também as notas Não Autorizadas (status ERR), além das em digitação: as duas já contam em Notas sem ter saído. Cor do link = cor do status (azul em digitação, laranja não autorizada); sem sublinhado (q-link).

Decisões de 26/11/2026 (mercadoria, comanda, orçamento), implementadas sem commit; detalhes no doc-8:
- Mercadoria (tbltipoproduto.estoque) em negócio de local sem controlaestoque (o Fdf) é recusada só no fechamento do PDV: PdvNegocioService::validarMercadoriaSemEstoque. Serviço entra em qualquer negócio. O nfse_xerox_produtos.sql (conversão) põe o 201001 com controlaestoque=false; no dev já está.
- Comanda: NegocioComandaService::unificar recusa unidade de negócio diferente (SetorService::unidade, pelo setor de cada negócio; sem setor, a regra antiga de mesma filial e mesmo local). No negócio vazio, a comanda vira o negócio do caixa e passa para o local e a filial dele; o setor fica o da comanda. Motivo: o xerox não tem gaveta, quem paga em dinheiro leva a comanda ao caixa, e o que o caixa recebe é da Migliorini (em 2026, 28% do volume do xerox passou por comanda).
- Orçamento A4 e térmico: unidade · setor no lugar do local, telefone fixo e celular do setor (tblsetor.telefone/celular, DDL no nfse_negocio.sql, já no dev; cadastro em pessoas unidade-negocio). Sai o bloco de nome, razão social e CNPJ da filial.
- Fica como está: PIX e maquineta da FDF cobrando negócio da loja no xerox; vale ou crédito da Migliorini pagando serviço; nota de serviço de negócio da loja (emitida no fim do mês).
- A prazo no xerox: fatura da FDF separada; falta conta de boleto da FDF (pendência externa).

Ajuste (27/11/2026, pedido do Fábio): a nota consolidada do Fechamento do Movimento leva nas observações (xInfComp) 'Serviços executados no período entre 01/11/2026 e 27/11/2026', com o período da nota (o do mês, se o período cruzar meses; o fim nunca passa de hoje).

Ajuste (27/11/2026, pedido do Fábio): no Fechamento do Movimento, o Gerar NFS-e abre uma janela com o valor da nota, que nasce com a diferença e o usuário pode trocar. O botão fica sempre habilitado, mesmo com a diferença zerada ou negativa (só a linha sem NBS/código no cadastro continua sem gerar). O servidor não refaz mais a diferença: gera pelo valor informado (POST v1/nota-fiscal-servico/consolidado com valor > 0).

Ajuste (27/11/2026, pedido do Fábio): a tela Fechamento do Movimento passa a se chamar Nota de Serviços do Período (menu, título da barra e cabeçalho). A rota continua /nota-servico/consolidado.

Pedido do Fábio (28/11/2026): o cadastro de produto do MGLara (produto/form) ganhou NBS e Tributação Nacional, com a mesma regra do estoque: só no tipo Serviços, código filtrado pelo NBS (limpa se não vale mais, escolhe sozinho quando há um só) e par fora da tblnbsitem recusado ao salvar. Aparecem também na aba fiscal do produto (show-ncm). Código no repositório MGLara, sem commit.

Decisão (30/11/2026): os 63 produtos do xerox levam o mesmo par, NBS 1.1806.51.00 + código 13.04.01 (reprografia), para o negócio e o consolidado saírem numa nota só e evitar confusão na operação. Não vai para a contabilidade aprovar. Antes eram 6 pares, mais o acesso à internet sem par (o Nova NFS-e recusava o negócio inteiro). Pesou: 83% da venda já é 13.04; em jul/2026, 14,9% dos negócios com xerox gerariam 2 ou 3 notas; encadernação (14.08) e plastificação (14.05) têm item próprio na lista, mas sem cópia junto e com nota modelo 55 são 158 de 66.783 negócios em jan–jul/2026 (0,24%, R$ 7.119 de R$ 854 mil). Descartados: 13.05.01 (gráfica; a regra geral da Cosit 68/2013 é Anexo II) e 17.02.02 (pode se misturar com as notas administrativas da FDF no consolidado). Referência: consulta SP RC 31972/2025 (papelaria do Simples: cópia + encadernação só no 13.04, sujeito só ao ISS). api/database/nfse_xerox_produtos.sql e doc-8 atualizados; rodado no dev. Nenhum código mudou: o sistema já agrupa pelo par.

Teste e correção (30/11/2026, pedido do Fábio), com o par único: API em transação com rollback (38 verificações: 63 produtos num negócio = uma nota, acesso à internet, mercadoria junto, desconto, devolução, filial sem NFS-e, cancelamento, consolidado, XML da DPS nos dois leiautes com o par certo, cadastro do produto), nfse_xerox_produtos.sql partindo do produto ainda mercadoria e rodado duas vezes, e a tela Nota de Serviços do Período no Chrome sem tela. Corrigido: negócio com 100% de desconto no serviço gerava nota de valor líquido zero, que o formulário recusa e o Enviar numeraria; agora o Nova NFS-e recusa com mensagem (NotaFiscalServicoNegocioService::gerar). Em julho/2026 não houve nenhum caso. Não testado: envio à Sefin (o 13.04.01 já foi autorizado em homologação) e o botão na tela do negocios.

17/12/2026: cliente reclamou que a IE não aparece na nota de serviço. O XSD da DPS (TCInfoPessoa, 1.01 e restrita) só tem CPF/CNPJ, NIF, CAEPF, IM, nome, endereço, telefone e e-mail: não tem IE. Decisão do Fábio: a IE vai nas observações (xInfComp, "Informações complementares" do DANFSe), só na nota gerada pelo botão do negócio, não na digitada no notas. NotaFiscalServicoNegocioService::gerar monta as observações: "Referente ao Negócio #N", "Inscrição Estadual do Tomador: <ie>" (como está no cadastro, sem máscara: o formataInscricaoEstadual corta quando o tamanho não bate) e as observações do negócio, uma por linha (na DPS a quebra vira " | "; no DANFSe volta a ser quebra de linha).

17/12/2026: critérios conferidos no código e com o Fábio (#5, #6, #20 e #27 feitos e em produção). O #26 (fatura da FDF separada, com boleto da FDF) foi para a TASK-300. Task fechada.
<!-- SECTION:NOTES:END -->
