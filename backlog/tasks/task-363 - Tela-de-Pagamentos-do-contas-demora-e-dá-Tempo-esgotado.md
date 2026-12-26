---
id: TASK-363
title: Tela de Pagamentos do contas demora e dá Tempo esgotado
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 16:42'
updated_date: '2026-12-26 22:23'
labels:
  - contas
dependencies: []
priority: medium
type: bug
ordinal: 369000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Achado nos testes da TASK-21 (24/12/2026), sem relação com a limpeza. No contas, a lista de Pagamentos (GET v1/pagamento) leva de 4 a 11 segundos por página no dev: filial 103 11,5 s, sem filtro 7,5 s, filial 101 4,1 s, medidos direto no kernel da api. O front do contas corta em 15 s; com o banco ocupado a primeira página passa disso e aparece 'Tempo esgotado. Tente novamente.' seguido de 'Erro inesperado'. Falta investigar a consulta da listagem (PagamentoService) e o plano no Postgres.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 A lista de Pagamentos não conta mais o total: o rodapé mostra só as linhas carregadas e a próxima página se descobre buscando uma linha a mais (decisão de 24/12)
- [x] #2 A página da lista sai pelo índice, sem ler a tabela inteira: índices (codfilial, transacao, codpagamento) e (transacao, codpagamento) na tblpagamento, em .sql de api/database/ (decisão de 24/12)
- [x] #3 Lista (contas e PDV) e relatório PDF com a consulta escrita à mão em SQL (DB::select), estado só quando escolhido; cada filtro medido no dev antes e depois (decisão de 24/12)
- [x] #4 Filtro Documento acha o título pelo que contém (numero ilike '%doc%'), sem ler a tbltitulo inteira: índice de trigrama (pg_trgm) em tbltitulo.numero, no mesmo .sql (decisão de 24/12)
- [x] #5 A tblpagamento tem um portador só (codportador) no lugar de origem e destino, obrigatório em todo pagamento efetivado, e os valores com sinal (positivo entrou, negativo saiu); os antigos com o portador que o contexto de cada um indicar, o que não der para identificar no portador Legado
- [x] #6 Portadores novos para as adquirentes Brasil Card, Mult Vale, Le Card e Cielo, o Vale Compras e o Legado, inativo depois da carga
- [x] #7 codpessoa do pagamento é sempre quem pagou ou recebeu: na venda, o cliente da venda; os antigos corrigidos
- [x] #8 Pagamento só de venda ou de título: saem a origem Avulso, a coluna motivo e o lançamento de taxa, tarifa e rendimento no período do portador
- [x] #9 PDV, baixa de títulos e integrações (PIX, Stone, Saurus, PagarMe) gravam o portador e o cliente; a razão do portador lê o portador do pagamento
- [x] #10 Saem as funções que deduzem o portador (portadorDoPagamento, entrada, codportadorDoPagamento)
- [x] #11 Views tblnegocioformapagamento, vwnegocioformapagamentototais e tblliquidacaotitulo refeitas sobre a tabela nova
- [x] #12 A lista de Pagamentos filtra só colunas da tblpagamento: portador, pessoa e origem sem subconsulta
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Investigação (24/12, dev, usuário 1, script no kernel com DB::listen):

- Tempo todo nas 2 consultas da tblpagamento; o Resource leva 0,02–0,04 s. Filial 103: count 6,7 s + página 4,8 s; sem filtro: 2,8 + 3,1 s; filial 101: 7,0 + 2,4 s.
- Página (PagamentoListaService::listar): ORDER BY transacao desc, codpagamento desc sem período. Nenhum índice dá essa ordem; o idx_tblpagamento_estado_transacao só ajuda com período (o estado in (P,E,C) do filtrar() vale todos os três estados, então não filtra nada). EXPLAIN ANALYZE: Parallel Seq Scan na tabela inteira (4,98 milhões de linhas, 824 MB, 104 mil páginas lidas do disco) + top-N sort para devolver 50. ~4 s.
- Contagem: o paginate() faz count(*) de tudo o que casa (1,72 milhão na 103) para o meta.total/last_page. Outra varredura completa, ~4 s no EXPLAIN. O front usa o total no rodapé ("50 de N", MgPagamentoLista.vue:128) e o last_page para o temMais (pagamentoListaStore.js).
- As duas varreduras se repetem a cada página do scroll infinito (count de novo + OFFSET).
- O período padrão (mês) saiu de propósito na TASK-232 #11 (datas vazias por padrão); com período o índice resolve: 7 meses na filial 103 = count 0,3 s e página 24 ms.
- Produção (claude_ro, só EXPLAIN): os mesmos 19 índices e o mesmo plano, com as duas varreduras completas (5,13 milhões de linhas, 5 workers). Tempo não medido para não varrer a tabela em horário de loja.
- Dev: tblpagamento sem VACUUM/ANALYZE desde o reset de estatísticas de 30/10 (relallvisible 0, cache frio): piora a leitura do disco, mas não muda o plano.
- Menor: a lista carrega Maquineta sem codfilial; PagamentoTituloService::portadorDaMaquineta busca o codfilial uma vez por linha de cartão (0,6 ms cada, desprezível).

Antes (24/12, dev, filtros um a um pelo PagamentoListaService::listar, tabela já em cache: segundos de count + página = total):
filial 103 0,79+0,48=1,44 | sem filtro 0,20+0,81=1,05 | filial+nov/2026 0,00 | filial+valor 100-200 0,53 | portador caixa 1,28 (sem filial 1,34) | portador Stone 1,80 | filial+meio 4 0,42 | filial+estado C 0,30 | filial+origem V 0,79, T 0,57, A 0,08 | filial+pessoa 20119 1,59 | pessoa 743 sem filial 1,45 | filial+usuário 0,50 | filial+documento título 10,98 | filial+documento venda 7,68.
- Cache: as primeiras medições (filial 103 11,6 s) foram com a tblpagamento lida do disco. O Postgres do dev tem shared_buffers 128 MB e a máquina ~3 GB livres, então os 824 MB entram e saem do cache do sistema; quente, a mesma lista leva 1,4 s. Na produção o shared_buffers é 6 GB. O índice tira a dependência do cache.
- Documento: o pior filtro mesmo quente. O EXISTS com t.numero ilike 'X%' roda por linha; resolvido antes, sobra a busca na tbltitulo (408 MB, sem índice em numero): 6,6 s lendo do disco. A página com a lista resolvida leva 0,2 ms.
- Portador caixa sem a subconsulta da adquirente: 30 ms (BitmapOr nos índices de destino e origem). Stone com as 97 maquinetas em lista fixa: 1,3 s (833 mil cartões).

Depois (24/12, dev, cache quente, segundos da página 1 / página 3; antigo = página 1 com o código anterior rodando lado a lado). Linhas iguais às do código antigo em todos os casos, menos o Documento, que agora procura 'contém' em vez de 'começa com':
filial 103 0,04/0,05 (antes 2,83) | sem filtro 0,02/0,03 (1,01) | filial+valor 0,04 (0,98) | portador caixa 0,15 (1,98), sem filial 0,08 (1,99) | Stone 0,03 (2,42) | SafraPay+filial 101 0,23 (0,38) | meio 0,03 (0,80) | estado C 0,06 (1,37) | estados E,C 0,03 (0,38) | origem V 0,04 (0,83), T 0,05 (0,37), T+A 0,11 (0,24) | pessoa Sicredi 743 0,18 (1,20) | usuário 0,02 (0,39) | filiais permitidas 101,103 0,03 (0,40) | documento venda 0,00 (0,80), documento '1809' 0,45 (0,83) | PDV 175 como o PDV chama 0,04 | HTTP v1/pagamento?codfilial=103: 0,23 s na página 1, 0,08 s nas outras | relatório 3 dias filial 101 0,22 s; mês inteiro continua recusado (422, mais de 5000).
Ficaram mais lentos: origem Avulso sozinha 0,96 (antes 0,12): só existem 9 avulsos no dev, e o índice ordenado leva o Postgres a percorrer a filial inteira atrás de 50; isolar o conjunto (semi-join, offset 0) ficou pior (2,3 a 16 s). Pessoa Banco Safra (20119, 212 mil pagamentos, a adquirente) com filial 1,75/1,02 (antes 0,91), metade é JIT do Postgres.
Teste: contas (8086) /pagamento abre na filial do usuário e rola o scroll infinito; o rodapé mostra 'N carregados', sem o 'de N'. Trocar filial, limpar a filial, filtrar portador (caixa e Stone), pessoa, documento (parte do número de um título), origem e estado. No PDV, negocios /pagamento. Relatório PDF com período.

Normalização da tblpagamento (pedido do Fábio, 24–26/12; a lista só fica simples se cada coluna tiver um sentido). Causa: a conversão do M4 trouxe da tblnegocioformapagamento o codpessoa = parceiro (adquirente/banco) e o cartão sem portador; o PDV continua gravando assim, e funções (portadorDoPagamento, entrada) deduzem o portador pela maquineta. A baixa de títulos (M6) grava portador e codpessoa = cliente. Produção, 30 dias: 29.288 pagamentos de venda com codpessoa = Banco Safra, Stone, Sicredi ou BB, nenhum igual ao cliente da venda; 21.578 cartões sem portador e 55 com. Nenhum pagamento com origem e destino ao mesmo tempo (5,1 milhões).
Decidido:
1. codpessoa = quem pagou ou recebeu; na venda, o cliente da venda gravado também no pagamento (cópia consciente da tblnegocio.codpessoa); o parceiro sai de codpessoa.
2. Um portador só: codportadororigem e codportadordestino viram codportador.
3. Sentido pelo sinal, como no título: total e principal positivos = entrou, negativos = saiu; juros, multa e desconto positivos.

4. Portador obrigatório em todo pagamento, um portador para cada caso (Fábio, 26/12): cartão na adquirente (portador novo para Brasil Card, Mult Vale, Le Card e Cielo); o que não move dinheiro no seu portador, reaproveitando os da produção: compensação 202016 Encontro de Contas, permuta 202065, barter 202007, perda 202035 Perda por Prazo (inativo desde 12/10), folha 202083 Acerto Folha (ativo, tipo E, filial 101) ou 202018 Acerto Folha Salarial (inativo) a decidir; vale compras ganha portador novo. Desde 11/10 ficaram sem portador 45.789 cartões, 233 vales, 112 compensações, 45 de folha e 2 de dinheiro de venda.

5. Pagamento só existe para baixar título ou amarrar venda (Fábio, 26/12): origem = Venda (codnegocio) ou Títulos (o resto). Avulso e a coluna motivo saem; taxa, tarifa e rendimento são do extrato do banco, não pagamento (sai o PortadorPeriodoService::lancar, que criava pagamento com motivo; 0 na produção). Achado fora do pagamento: o AcertoService::criarPagamento do RH ainda cria pagamento (22 na produção em 30 dias, meio 91, sem baixa de título), contra a decisão de 11/10 de que acerto de RH não é pagamento.
Tamanho: portador e as funções de dedução aparecem em 25 arquivos da api (93 linhas) e 2 de components (11 linhas); na produção, as views tblnegocioformapagamento, vwnegocioformapagamentototais e tblliquidacaotitulo dependem da tblpagamento.

6. Folha (meio 92) no 202018 Acerto Folha Salarial, que volta a ficar ativo (3.708 pagamentos até 06/2026, 66 títulos); os 45 pagamentos de folha sem portador e os 2 do 202083 Acerto Folha (criado em 21/11, tipo E, filial 101) passam para ele, e o 202083 é inativado (Fábio, 26/12).

7. Histórico sem portador (Fábio, 26/12): o razão de caixa e bancos só existe a partir da data de corte (CONFERENCIA_INICIO); preencher o histórico não gera movimento; não há movimento antes do corte para excluir (dev começa em 02/10, produção em 12/10). Regras: cartão com maquineta → adquirente da maquineta; PIX → banco da cobrança (tblpixcob.codportador, os 257.868 de venda têm cobrança); dinheiro de venda → gaveta do PDV (tblpdv.codportador), sem PDV → Caixa Central da filial, filial sem caixa → Histórico; vale → Vale Compras; compensação → Encontro de Contas; cheque → Carteira; folha → Acerto Folha Salarial; o resto (outros sem maquineta, dinheiro sem venda) → portador novo Histórico (tipo Outros).

8. Revisão do plano (Fábio, 26/12), substitui o portador Histórico do item 7 e a parte do item 4/6 sobre portador para o que não move dinheiro:
- Histórico: cada pagamento recebe o portador que o contexto dele indicar, o que era usado na época: cartão → adquirente da maquineta; PIX → banco da cobrança; dinheiro → gaveta do PDV, senão Caixa Central da filial; cheque → Carteira; compensação → 202016 Encontro de Contas; folha → 202018 Acerto Folha Salarial; permuta → 202065; perda → 202035. Só o que não der para identificar (vale, cartão sem maquineta, dinheiro sem filial…) vai para um portador novo Legado, desativado depois da carga. Os portadores reaproveitados ficam inativos: só seguram o histórico.
- Daqui para frente, pagamento que não move dinheiro (vale, compensação, folha) fica sem portador; CHECK no banco: meio que move dinheiro exige portador. Sai o portador novo Vale Compras do item 4.
- Acerto de RH (fora do escopo, RH): o AcertoService continua criando o pagamento do evento; só passa a gravar o codportador com sinal no lugar de origem e destino.

9. PIX (Fábio, 26/12): a ligação fica só no pagamento. Sai tblpix.codpagamento; o PIX da cobrança da venda se acha pelo codpixcob do pagamento, o PIX recebido usado (baixa, adiantamento, boleto) fica em tblpagamento.codpix, com índice. O filtro Sem uso continua pela tblpix.utilizacao (medido no dev: 1,3 ms hoje, 1,0 ms com o pagamento pelo índice). No dev, 238.719 das 238.737 tblpix.codpagamento repetiam o pagamento da cobrança.

10. Revisão das outras colunas, conferidas no código (26/12): ficam.
- tblpagamento.codtitulo do vale: na venda aberta é o que diz qual vale foi escolhido; a baixa (tblmovimentotitulo) só nasce no fechamento e é estornada ao reabrir (PdvNegocioPrazoService::baixarVales).
- cmc7, chequevencimento, chequecnpj, chequeemitente: o mesmo, o cheque da venda aberta; a tblcheque nasce no fechamento (PdvNegocioChequeService::gerar, PagamentoTituloService::gerarCheque).
- juros, multa e desconto: na venda é o acréscimo do cartão parcelado cobrado do cliente (dev: 28 pagamentos de crédito, R$ 7 mil de juros); no título, a soma das baixas. Com o sinal, seguem o movimento: juros, multa e desconto positivos e total com o sinal do principal (CHECK total = sinal(principal) × (|principal| + juros + multa − desconto)).
- conferencia e codusuarioconferencia: reservadas para a conferência de cheque e vale do PDV, que ainda não tem tela (PainelService deixa de fora até ter); na produção 231 vales do PDV desde 12/10 esperando.
- total como coluna calculada: não vale a troca, o CHECK já garante a conta.

11. Segunda revisão (Fábio, 26/12):
- Conciliação (TASK-301): o lançamento de tarifa, taxa e rendimento como pagamento avulso sai, desligado e limpo, na conciliação, no cofrinho do investimento e no período do portador; volta a ser pensado quando a conciliação for retomada. Ajuste e transferência do razão ficam. Com isso não sobra exceção: pagamento é só de venda ou de título.
- O portador é obrigatório só no pagamento efetivado (E) com meio que move dinheiro (1, 2, 3, 4, 15, 16, 17, 18, 99): o rascunho da venda aberta ganha a gaveta no fechamento (dev: 24 rascunhos sem portador). 99 Outros é o Mercos Pay na produção (108 desde 12/10). Não movem dinheiro: 12, 91, 92, 93, 94.
- O cliente entra no pagamento da venda no fechamento, junto com o título a prazo.
- As três views devolvem o mesmo de hoje (o Totais de Caixa do MGLara soma valorpagamento e débito/crédito): a conferência compara a saída delas antes e depois.
- Os 2 dinheiros de venda sem portador depois do corte ganham a gaveta sem entrar no razão (períodos fechados não mudam).

12. Tudo tem portador (Fábio, 26/12), substitui a regra do item 8 e do item 11 para o que não move dinheiro: todo pagamento efetivado tem portador, qualquer que seja o meio. O meio que não mexe com dinheiro vai no portador dele, com o mesmo código no dev e na produção: vale → 998 Vale Compras (novo, ativo; antes ia para o Legado), compensação → 202016 Encontro de Contas, folha → 202018 Acerto Folha Salarial e perda → 202035 Perda por Prazo (os dois reativados), permuta → 202065 Permuta (no dev era 202063 e passou para 202065). Ficam fora do razão. Só o dinheiro do rascunho (pendente) fica sem portador até o fechamento. CHECK no banco: efetivado exige portador.

Normalização feita no dev (26/12), api/database/pagamento_portador.sql (uma transação; trava tblpagamento e tblpix no começo; tira os índices durante o update e remonta: de 3 a 8 min no dev, contra 30 min do update com os índices, que terminou em deadlock com um insert de PIX e voltou atrás inteiro). Com a decisão 12 o dev voltou ao estado de antes pela foto (conferido: 0 diferenças) e o arquivo rodou de novo do começo.
- Conferido contra a foto de antes (tabelas zz_task363_* no dev, apagadas depois da validação): 4.979.112 linhas, módulo de principal/total/juros/multa/desconto/troco igual em todas; portador gravado mantido; origem virou negativo e destino positivo; pago de cada venda (4,6 milhões) igual ao da fórmula antiga; os 238.737 PIX ligados continuam achados pelo pagamento (4 ganharam tblpagamento.codpix; na produção, 60).
- Views: tblnegocioformapagamento e vwnegocioformapagamentototais iguais, menos o codpessoa da primeira, que era vazio e agora traz a credenciadora/banco em 437 mil linhas (Stone 257 mil, BB 169 mil, Cielo 10 mil). tblliquidacaotitulo: codportador novo em 9.264 linhas (9.259 compensações no Encontro de Contas, 5 cartões na adquirente) e o valor de 1 estorno de cartão (80246678), que a view antiga contava com o sinal de entrada.
- Portador do histórico: dinheiro sem PDV das filiais 301, 201, 202, 199 e 906 (sem caixa central) no Legado (601 mil); Outros (99) sem maquineta no Legado (477 mil); cartão sem maquineta 1.354 e PIX 5 no Legado; vale no Vale Compras (16.890); cheque na Carteira (1.420, todos de venda). Sem portador só 7 rascunhos (5 de dinheiro, 2 de cartão sem maquineta). Novos: Vale Compras (998), Legado (inativo) e as adquirentes BRASIL CARD, LE CARD, Cielo e Mult Vale (ativas: cada uma tem maquineta ativa).
- Regra no código: efetivado sem portador é recusado em qualquer meio; o meio que não move dinheiro, sem portador informado, ganha o dele (PagamentoService::PORTADOR_DO_MEIO, no preencher); o contrário sai sempre no portador do original. Lista e detalhe de Pagamentos mandam o valor sem sinal com a operação (CR/DB), como antes; o PDV também. Cheque gerado e texto da ocorrência de estorno sem sinal.
- Contabilidade (PDF): os mesmos pagamentos; o valor do comprovante de folha e compensação agora segue o sinal das linhas (3.295 no dev mudam de + para −; antes ficavam sempre +). No resumo por portador, compensação e folha aparecem com o nome do portador (Encontro de Contas, Acerto Folha Salarial), em ordem alfabética com os outros.
- Testes (dev, transação desfeita): venda no PDV 514 com crédito (PUT e fechar; portador da adquirente, cliente no pagamento, views, conferência, NF-e, payload), contrário, regras do validar, compensação antiga, lista com filtros (filial, portador, origem, valor, pessoa), detalhe, recibo, relatório, contabilidade, PIX (lista, pagar, usado, desmarcar recusa, cancelar libera), baixa de título a pagar em dinheiro (−100; tblliquidacaotitulo +100), razão (desejadas), originais do PDV, lote da maquineta, caixa (dinheiro, informativo, borderô), tela do período de 4 portadores, acerto do RH. Repetidos depois da decisão 12, mais o portador de cada meio que não mexe com dinheiro (efetivado e rascunho de vale) e o contrário da compensação no mesmo portador; venda no PDV paga com vale (rascunho e efetivado no Vale Compras, baixa do vale, reaberta e fechada de novo) e em dinheiro (gaveta e razão); acerto do RH de folha e de compensação; encontro de contas na baixa de títulos e o cancelamento dele; lista e detalhe por portador; contabilidade de jun–jul/2026 (2.383 linhas, nenhuma sem portador); CHECK do banco. Build do contas e do negocios; telas de Pagamentos do contas (lista e detalhe de vale, compensação e folha) no navegador, sem erro.
- Segunda bateria de testes e revisão (26/12), corrigido depois do ff7f6bb93: (a) o pagamento_portador.sql gravava com o sinal trocado 19 compensações com valor (out–dez/2026, 13 efetivadas e 6 canceladas) que estavam no destino com o dinheiro saindo: desde 09/10 a compensação grava sempre o destino, para qualquer sentido; agora vale o movimento dos títulos (fora do acerto do RH). Na produção, simulado: só essas 19 mudam e nenhum pagamento com baixa discorda do movimento. (b) Cheque do PDV: o rascunho já nasce na Carteira (antes o fechamento recusava por falta de portador) e cheque na devolução é recusado ("Cheque da empresa não é emitido no PDV!"); no .sql o cheque pendente também vai para a Carteira. (c) Parceiro do pagamento (PDV e PagamentoResource): o nome da credenciadora/banco, como antes, e não o nome do portador (o dinheiro mostrava a gaveta, o vale "Vale Compras"). (d) Valores sem sinal na conferência da venda (o principal travava o Corrigir da devolução no mínimo 0,01), no romaneio, nos registros do PDV e no subtítulo do vale/cheque do painel; na conferência da venda só o contrário entra negativo (a devolução aparecia toda negativa). Testes: PDV com cheque (rascunho, fechar, Carteira), cheque na devolução, parceiro do cartão e do dinheiro, devolução na conferência/registros/romaneio, contrário na conferência; as baterias anteriores de novo, sem falha nova.
- Decisões do Fábio na revisão (26/12): (e) o Vale Compras (998) e a Permuta (202065) recebem no .sql os mesmos papéis do Encontro de Contas (na produção, os 16 gestores, os mesmos do Acerto Folha e da Perda por Prazo), para quem cancela e corrige o pagamento em vale e em permuta não perder o que faz hoje; no dev já aplicado. (f) O cadastro da maquineta recusa a adquirente sem portador (criar, editar e ativar: "A adquirente da maquineta X não está cadastrada como portador!"), para o PDV não recusar o cartão na hora da venda. Testado no dev: cria e edita com adquirente cadastrada, recusa sem portador, ativar recusa com o portador da adquirente inativo.
<!-- SECTION:NOTES:END -->
