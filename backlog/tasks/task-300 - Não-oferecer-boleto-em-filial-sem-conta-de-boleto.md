---
id: TASK-300
title: Não oferecer boleto em filial sem conta de boleto
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-11-28 13:11'
updated_date: '2026-12-17 17:33'
labels:
  - negocios
dependencies: []
priority: medium
type: feature
ordinal: 311000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Na venda a prazo, a condição Boleto aparece mesmo quando a filial do negócio não tem nenhum portador ativo que emita boleto. É o caso da FDF (filial 201), que vai vender o xerox (TASK-292): a conta Bb Fdf 12.329-3 está sem convênio e o Bradesco 105-8 foi abandonado. O atendente escolhe Boleto e o título nasce sem boleto.

Pedido do Fábio (27/11/2026, planejamento do treinamento do xerox na FDF): esconder a condição Boleto quando a filial não tem portador com emissão de boleto. O atendente oferece Fechamento Mensal ou PIX / Depósito a Receber, que já existem.

Onde mexer: a condição a prazo é escolhida no @components/cobranca/FormaPrazo.vue (CONDICOES em components/cobranca/pagamento.js), que vale em todas as telas que o usam. Portador que emite boleto = tblportador.emiteboleto (BoletoService já filtra por ele). O PDV funciona offline: a informação de quais filiais emitem boleto precisa vir na sincronização. Vale para qualquer filial, não só para a FDF.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 A condição Boleto aparece desabilitada na venda a prazo, com 'Filial sem conta de boleto' embaixo, quando a filial do negócio não tem portador ativo que emita boleto
- [ ] #2 Emite Boleto marcado no cadastro só nas contas que emitem boleto (BB com convênio)
- [ ] #3 Fechar o negócio recusa Boleto em filial sem conta de boleto (lançado antes de trocar o local ou em PDV que ainda não sincronizou)
- [ ] #4 Fatura da FDF separada da fatura da Migliorini, com boleto da FDF
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Levantado (28/11/2026): o tblportador.emiteboleto só estava marcado nos Bradesco (CNAB, abandonado); as contas do BB com convênio, que registram o boleto pela API, estavam desmarcadas. O BoletoBbService::registrar procurava a conta do BB com convênio da filial sem olhar o emiteboleto e, sem conta, dava 'Nenhum portador disponível para a filial', engolido pelo fechamento do PDV (PdvNegocioService, try/catch): o título ficava sem boleto, sem aviso. Seguir o emiteboleto como estava tiraria o Boleto do Depósito (101) e da André Maggi (105).

Decisão (28/11/2026, Fábio): corrigir o emiteboleto e passar a usá-lo, em vez de repetir a regra BB + convênio.

Implementação (28/11/2026), sem commit:
- api/database/portador_emiteboleto.sql (go-live, ANTES do deploy; já rodado no dev): marca emiteboleto nas contas do BB com convênio (5 no dev: 101 a 105) e desmarca nas dos outros bancos (os 6 Bradesco). Antes do deploy é seguro: o código antigo não lê a coluna para o BB. No MGsis o emiteboleto só vale para o Bradesco (Titulo/TituloAgrupamento::validaBoleto).
- BoletoBbService::portadorDaFilial(codfilial): conta do BB ativa, emiteboleto, com convênio; da filial, senão uma sem filial. O registrar usa ela.
- PdvService::estoqueLocal (GET v1/pdv/estoque-local) devolve boleto por local, pela mesma função: o PDV guarda no IndexedDB e funciona offline.
- negocios contextoCobranca passa contexto.boleto (local sincronizado antes do deploy, sem o campo, continua oferecendo). FormaPrazo esconde a condição Boleto quando contexto.boleto === false e renumera as teclas (Fechamento 1, Crediário 2), como o MgCobrancaDialog faz com as formas.

Testes (28/11/2026, a pedido do Fábio), sem bug encontrado:
- API (script dentro de transação desfeita no fim): GET v1/pdv/estoque-local com o X-Pdv do PDV 511 devolve boleto=true em 101001 a 105001 e false em 199001, 201001, 402001; todo local com boleto booleano. registrar num título da FDF recusa ('Nenhum portador disponível para a filial') antes de chamar o BB. portadorDaFilial: conta do BB desmarcada, inativa ou sem convênio não vale; Bradesco marcado não vale; conta do BB sem filial vale para qualquer filial.
- Tela (Chrome headless no negocios-dev:9900, PDV 511, cliente Wb Lubrificantes, envio do negócio ao servidor bloqueado): Centro oferece Fechamento Mensal (1), Boleto (2), Crediário (3); tecla 2 abre os planos do Boleto e lança parcela B. Fdf oferece Fechamento Mensal (1) e Crediário (2); tecla 2 abre os planos do Crediário e lança parcela P. Local gravado no aparelho sem o campo (antes do deploy) continua oferecendo Boleto. A etapa Configurações, que traz os locais, roda na completa e na incremental.
- Só a venda do PDV abre o passo Prazo (baixa de títulos e adiantamento não têm a forma prazo); o orçamento só lista o que já foi lançado; a consulta de liquidados escolhe portador pelo bbdevappkey, não muda.

Sincronização real (28/11/2026, a pedido do Fábio), Chrome headless no negocios-dev:9900, PDV 511, aparelho zerado: a completa abriu sozinha ao entrar (27.600 pessoas, 191.609 produtos, ~15 s) e trouxe boleto certo em cada local (101001 a 105001 true; 199001, 201001, 402001, 701001, 702001 false). Apagado o campo dos locais no aparelho (como antes do deploy), a incremental pelo botão (pessoas e produtos sem diff) devolveu o campo. Venda com produto e cliente do catálogo: Centro Fechamento 1, Boleto 2, Crediário 3; Fdf Fechamento 1, Crediário 2; Renascer sem Boleto. 4 rodadas: 3 inteiras; na 1ª, a cobrança aberta logo depois de trocar o local para a Fdf não mostrou a lista das formas em 5 s, sem se repetir nas seguintes (sem foto daquela vez).

Ajuste (28/11/2026, pedido do Fábio): a condição Boleto não some mais; aparece desabilitada com 'Filial sem conta de boleto' embaixo, como o Dinheiro no PDV sem gaveta. As teclas voltam a ser fixas (Fechamento 1, Boleto 2, Crediário 3) e a tecla 2 não escolhe nada nessa filial. O critério #1 mudou de texto.

Decisão (28/11/2026, Fábio): o servidor também recusa no fechamento. PdvNegocioService::fechar, no laço das parcelas, ao lado da recusa de Boleto para Consumidor: parcela de Boleto que ainda vai virar título (sem título vivo; a venda reaberta com título vivo passa) em filial sem BoletoBbService::portadorDaFilial → 'A filial X não tem conta de boleto! Troque a condição do prazo.'

17/12/2026: veio da TASK-292 (critério #26), a pedido do Fábio: a fatura da FDF esbarra na mesma falta de conta de boleto da FDF. Contexto no doc-8 (A prazo, 26/11/2026): o título do xerox a prazo nasce na FDF e o cliente recebe a fatura da FDF separada da da Migliorini; falta uma conta da FDF que emita boleto (o BB 12.329-3 está sem convênio).
<!-- SECTION:NOTES:END -->
