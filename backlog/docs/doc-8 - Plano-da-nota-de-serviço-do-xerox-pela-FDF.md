---
id: doc-8
title: Plano da nota de serviço do xerox pela FDF
type: specification
created_date: '2026-11-21 21:22'
---

# Nota de serviço do xerox pela FDF (TASK-292)

Especificação fechada com o Fábio em 21/11/2026. A implementação roda **quando chegarem as POS
Safra da FDF**. O histórico das decisões (inclusive as revistas) está nas notas da TASK-292; este
documento é a versão final.

## Contexto

- Cada filial da Migliorini (empresa 1) tem um departamento de cópias. Cópia, encadernação,
  plastificação etc. são produtos (tipo Mercadoria) vendidos no PDV e saem em NFC-e.
- Passam a ser **serviço**, com a nota de serviço (NFS-e, TASK-279) emitida pela **FDF** (filial
  201, empresa 2, Simples, já emite NFS-e).
- **Filial = separação fiscal; setor = separação gerencial.** O xerox da Centro vende pela FDF,
  mas continua sendo o setor "Xerox Centro" nos relatórios e nas comissões.
- A loja passa a cobrar a cópia no xerox, sem juntar com mercadoria (regra de operação, sem trava
  no sistema). Cópia no caixa da loja e mercadoria no xerox viram exceção.

Números (banco de dev, jan–jul/2026; o dev não tem ago–set): cópia nos PDVs de xerox R$ 35–52
mil/mês; nos caixas das lojas R$ 69–92 mil/mês. Mercadoria nos PDVs de xerox: 17 negócios em
maio–julho.

## 1. Produto

- Os **63 produtos ativos com setor Xerox** (`tblproduto.codtiposetor = 2`) passam a
  `codtipoproduto = 9` (Servicos). O tipo 9 não movimenta estoque (`tbltipoproduto.estoque =
  false`; o MGLara só movimenta quando é true) e esses produtos não têm saldo.
- Produto de serviço guarda **NBS** e **código de tributação nacional**. O NBS não define o código
  sozinho (380 dos 676 NBS ligam a mais de um; ex.: 1.2101.22.00 = 13.05.01 ou 14.08.01). No
  cadastro: escolhe o NBS e o código vem filtrado pelos ligados a ele (`tblnbsitem.item =
  tbltributacaonacional.item`), preenchido quando só há um.
- Os 63 levam **o mesmo par: NBS 1.1806.51.00 + código 13.04.01** (reprografia; decisão do Fábio,
  30/11/2026), para o negócio e o consolidado saírem numa nota só. Entra por SQL na conversão. O
  motivo e os números estão nas notas da TASK-292.
- O resto da nota não vem do produto: % do Simples da filial (TASK-280), retenção do ISS do
  cliente (TASK-282).

## 2. Negócio

- `tblnegocio.codsetor`: o negócio nasce com o setor do PDV e o setor muda no diálogo do negócio, como
  o local de estoque. Não segue o PDV no Apropriar (26/11/2026). No deploy, preencher os antigos com
  o setor atual do PDV deles (aproximação; negócio sem PDV fica sem setor).
- **Comanda** (26/11/2026): só passa entre negócios da mesma **unidade de negócio** (setor de cada
  um → `tblsetor.codunidadenegocio`; sem setor, a regra antiga de mesma filial e mesmo local). A
  comanda vai sempre para a filial e o local de quem lê: o caixa recebe no dinheiro, na maquineta e
  no PIX dele, então a venda é dele. Isso vale também quando o negócio do caixa está vazio e a
  comanda vira o negócio; o setor fica o da comanda.
- **Comissões** (`Mg\Rh\ProcessarVendaService`) leem o setor do negócio, não mais o do PDV. A troca
  por item para o setor do tipo do produto, na mesma unidade, continua.
- **Permissões** do negócio e do PDV (reabrir, conferir, anexos, gerenciar o PDV) conferidas pela
  filial da **unidade de negócio do setor** (`tblsetor → tblunidadenegocio.codfilial`), não pela
  filial fiscal. O cadastro de permissões continua por filial. Xerox Centro → Centro 103: o
  gerente da Centro segue mandando no xerox da Centro.

## 3. Fechamento do negócio e nota de produto

- NF-e/NFC-e **não levam item de serviço**. A regra fica em
  `NotaFiscalNegocioService::gerarNotaFiscalDoNegocio`, que cobre todos os caminhos (fechamento do
  PDV, NFC-e faltantes, agrupamento de títulos, devolução).
- Negócio **só de serviço**, ao fechar, imprime o **romaneio** (como a venda em dinheiro), mesmo pago
  no cartão/PIX.
- A lista **Negócios sem NFC-e** (`ControleController::negociosSemNfce`) ignora item de serviço.
- **Mercadoria não fecha em local sem controle de estoque** (26/11/2026): item de tipo que movimenta
  estoque (`tbltipoproduto.estoque`, hoje só o 0 Mercadoria) em negócio de local com
  `controlaestoque = false` (o Fdf) é recusado no fechamento do PDV, com a mensagem para trocar o
  local ou levar pela comanda ao caixa. Só no fechamento: o PDV lança e transmite livre, para não
  perder o que foi feito offline. Serviço entra em qualquer negócio, inclusive junto com produto na
  loja; a nota de serviço desse negócio não nasce sozinha.
- Nota de produto em filial que não emite NF-e (`emitenfe = false`, ex.: FDF) **nasce em
  digitação e é recusada só no envio**, no começo do `NFePHPService::criar`, **antes de numerar**
  (a numeração está no `NFePHPMakeService::montarXml`). Hoje não há conferência nenhuma. Para o
  caso raro, o usuário troca a filial na nota.

## 4. Nota de serviço pelo botão do negócio

- Botão **Nova NFS-e (Nota de Serviço)** no negócio fechado, ao lado de Nova NFCe e Nova NFe
  (`negocios/src/pages/IndexPage.vue`). A nota aparece na lista do negócio com o
  `MgNotaFiscalServicoAcoes`.
- Uma nota por par **NBS + código** dos itens de serviço do negócio.
- **Filial** = a do negócio (a do PDV). Filial sem NFS-e (ex.: 103): a nota nasce em digitação
  mesmo assim (o `NotaFiscalServicoService::criar` hoje recusa; série cai em 1 porque `serie` é
  NOT NULL) e a recusa fica no **Enviar** (`NfseService` já chama `verificarFilial`). O usuário
  abre a nota, troca para a FDF (o `alterar` já confere e põe a série) e emite.
- **Tomador** = pessoa do negócio. Consumidor, ou só CPF digitado sem cadastro → sem tomador.
- **Competência = hoje** (emissão e número são sempre do envio; o próximo consolidado compensa).
- **Descrição** = itens do negócio daquele NBS com quantidade e valor + "Referente ao Negócio
  #00123456".
- Liga ao negócio por `tblnotafiscalservico.codnegocio`.
- **Cancelar o negócio** recusa com nota de serviço ativa e exclui a em digitação, como já faz com
  NF-e/NFC-e (`PdvNegocioService::cancelar`).
- Não gera automaticamente no fechamento.

## 5. Consolidado (Nota de Serviços do Período)

Nota sem tomador pelo que faltou emitir; uma nota compensa a outra, sem marcar qual negócio entrou
em qual nota.

```
Filial [FDF]   Período [01/11/2026] a [21/11/2026]

NBS           | Negócios | Notas | Diferença | Ação
Reprografia   |   150,00 | 10,00 |    140,00 | [Gerar NFS-e]
Encadernação  |    50,00 | 50,00 |      0,00 | [Gerar NFS-e]
```

- Tela no app notas. **Filial** e **período** no cabeçalho; período livre, padrão do início do mês
  corrente até hoje (ex.: em 02/11 fecha outubro com 01/10 a 31/10).
- Linha por par NBS + código. Período que cruza meses: uma linha (e uma nota) por mês e NBS.
- **Negócios** = vendas − devoluções de serviço da filial no período.
- **Notas** = notas de serviço da filial com competência no período, **menos as canceladas** (DIG,
  ERR e AUT contam: gerou, a diferença zera).
- **Gerar NFS-e** abre uma janela com o **valor** da nota, que nasce com a diferença; o usuário
  confirma ou troca. Cria a nota em digitação, sem tomador, e fica na tela: a nota aparece na linha
  como link (Enviar, DANFSe e comprovante ficam na tela dela). O botão fica sempre habilitado, mesmo
  com a diferença zerada ou negativa; só o valor tem que ser maior que zero. Linha sem NBS ou
  código no cadastro do produto não gera.
- **Competência** = último dia do período (ou do mês, se cruzar).
- **Descrição** = serviço + período (ex.: "Serviços de fotocópias prestados a consumidores de
  01/11/2026 a 21/11/2026").
- **Observações** (informações complementares) = "Serviços executados no período entre 01/11/2026
  e 21/11/2026" (o período da nota: o do mês, se cruzar).
- Volume em lote parecido com o "Negócios sem NFC-e" do notas.

## 6. Impressão

- Não existe DANFSe térmico: NT SE/CGNFS-e 008/2026, item 2.2.1, exige A4 retrato, em uma página.
- Tela da nota de serviço com dois botões: **DANFSe A4** e **comprovante térmico** (documento nosso,
  não é DANFSe: número, chave e QR Code de consulta no portal nacional).
- Os PDVs de xerox estão sem impressora no cadastro: configurar a térmica de cada um.
- **Orçamento** (A4 e térmico, 26/11/2026): mostra a unidade de negócio e o setor (ex.: "Centro ·
  Xerox Centro"), com o telefone fixo e o celular do setor (`tblsetor.telefone`/`celular`, no
  cadastro de setores do pessoas), no lugar do local. Saem o nome, a razão social e o CNPJ da
  filial: orçamento não é documento fiscal, e a empresa só se sabe no pagamento. Negócio sem setor
  continua como antes.

## 7. Operação da FDF

- **Local de estoque**: os PDVs de xerox vão para o **201001 "Fdf"**, que existe e está inativo
  desde 2016. Antes de reativar, limpar os saldos antigos (TASK-293).
- **Dinheiro**: o xerox não tem gaveta (26/11/2026). Quem paga em dinheiro leva a comanda ao caixa
  da loja, paga lá, volta com o comprovante e o atendente libera o serviço; a comanda vira venda da
  loja (seção 2). O PDV aceita gaveta de outra filial, com aviso no cadastro, para o caso de um
  xerox ganhar gaveta.
- **A prazo** (26/11/2026): o título nasce na FDF e o cliente recebe a fatura da FDF separada da
  fatura da Migliorini. Falta uma conta da FDF que emita boleto (pendência externa).
- **Fica como está** (26/11/2026): negócio da loja cobrado no xerox (local trocado para um orçamento)
  cai no PIX e na maquineta da FDF, e vale ou crédito da Migliorini pagando serviço da FDF. Regra de
  operação: mercadoria, vale e crédito se pagam no caixa, pela comanda.
- **Cartão**: POS Safra próprias da FDF, num **portador adquirente SafraPay da FDF** separado. Hoje
  `PagamentoTituloService::portadorDaMaquineta` acha a adquirente só pela pessoa da maquineta:
  passa a considerar também a filial. A Saurus registra o PDV com o CNPJ da filial da maquineta
  (`SaurusService::registrarPdv`): a FDF precisa estar habilitada na Saurus/Safra.
- **Conta da FDF no Safra** (decisão de 26/11/2026): recebe os PIX e o repasse dos cartões do
  SafraPay FDF. Portador novo, banco 422.
- **PIX**: cai na conta Safra da FDF. A integração do PIX pelo Safra é a **TASK-296**, à parte
  (hoje o `PixService` só fala com BB e Sicredi). Os PDVs da FDF levam o portador PIX do Safra no
  `tblpdv.codportadorpix`.

## Tabelas

Nenhuma tabela nova.

| Tabela | Coluna | Para quê |
|---|---|---|
| `tblproduto` | `codnbs` (FK `tblnbs`) | NBS do produto de serviço |
| `tblproduto` | `codtributacaonacional` (FK `tbltributacaonacional`) | Código de tributação nacional |
| `tblnegocio` | `codsetor` (FK `tblsetor`, índice) | Setor gravado na venda |
| `tblnotafiscalservico` | `codnegocio` (FK `tblnegocio`, índice, opcional) | Nota do botão do negócio |
| `tblsetor` | `telefone`, `celular` | Telefones do setor no orçamento |

## Go-live

**Deploy** (código + DDL): nada muda para o usuário enquanto não houver produto de serviço nem PDV
na FDF.

1. DDL das colunas e preenchimento do `tblnegocio.codsetor` dos negócios antigos
   (`api/database/nfse_negocio.sql`).
2. Deploy do api, negocios, notas e do app do cadastro de produto.
3. Conferir: a permissão pela unidade do setor muda quem manda em ~6 PDVs em que a unidade do setor
   aponta para outra filial que não a do local (Administrativo, Caixa André Maggi, Centro Geral,
   Renascer, um Vendas Centro com local 101).

**Conversão** (quando chegarem as POS Safra da FDF):

1. Pendências externas resolvidas: contabilidade aprovou o consolidado; conta Safra da FDF aberta,
   com chave PIX e API; Saurus/Safra com a FDF habilitada. TASK-296 (PIX pelo Safra) no ar.
2. TASK-293 (limpar o estoque antigo da FDF) e reativar o 201001.
3. Portadores da FDF: conta Safra (banco 422, chave PIX) e adquirente SafraPay FDF; as maquinetas
   novas.
4. Os 10 PDVs de xerox: local 201001, sem gaveta, maquineta da FDF, portador PIX do Safra,
   impressora térmica.
5. SQL dos 63 produtos (`api/database/nfse_xerox_produtos.sql`): tipo 9 + NBS + código, e o 201001
   com `controlaestoque = false`.
6. Conferir o telefone fixo e o celular dos setores no cadastro de setores do pessoas: o deploy
   (`nfse_negocio.sql`) preenche os vazios com o primeiro fixo e o primeiro celular da filial da
   unidade.

## Fora do escopo, por ora

- Exportação do Domínio: notas de serviço continuam fora (a contabilidade pega pelo ADN).
- Nota sem tomador não cancela em Sinop (E0824). Não existe NFS-e de devolução. Se aparecer o caso,
  testar na homologação a solicitação de análise fiscal (evento e101103) para nota sem tomador.
- Trava de produto/serviço por filial: não. Serviço entra em qualquer negócio; só a mercadoria é
  recusada, no fechamento, em local sem controle de estoque (seção 3).
- Cadastro de permissão por setor: não; só a conferência pela unidade do setor.

## Pendências externas

- Contabilidade/prefeitura: confirmar a nota consolidada pelo total do período.
- Safra: conta da FDF, chave PIX, credenciais e documentação da API Pix (para a TASK-296).
- Safra/Saurus: POS da FDF e o CNPJ da FDF habilitado.
- Conta da FDF que emita boleto (o BB 12.329-3 está sem convênio; o Bradesco 105-8 está abandonado).
