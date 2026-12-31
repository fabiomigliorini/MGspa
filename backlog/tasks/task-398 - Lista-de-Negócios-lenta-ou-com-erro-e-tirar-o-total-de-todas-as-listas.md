---
id: TASK-398
title: 'Lista de Negócios lenta ou com erro, e tirar o total de todas as listas'
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-30 19:51'
updated_date: '2026-12-31 15:55'
labels:
  - negocios
  - api
dependencies: []
priority: medium
type: bug
ordinal: 404000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Na produção a Lista de Negócios do PDV (/listagem) caiu em 04/12 e 08/12/2026 com "could not resize shared memory segment", filtrando por forma de pagamento com o período vazio. Desde a TASK-395 (30/12) não falha mais, mas as consultas continuam iguais.

Decisão do Fábio (30/12/2026): nenhuma lista mostra nem conta o total de registros. Para saber se tem mais, compara o que veio com o que foi pedido: pediu 50 e vieram 50, tem mais; vieram menos, acabou.

Causas, medidas em 30/12/2026:
1. O count(*) da paginação lê a tblpagamento inteira só para mostrar o total: 1,5 s na produção em Dinheiro sem período; a busca da página leva 1 ms.
2. Filtros com OR ou UNION leem a tblpagamento inteira mesmo com período. Dev, 7 dias, contagem: À Vista + Dinheiro passou de 120 s (com exists, 5 ms); Dinheiro + Crediário 5,9 s (17 ms); Integração Manual 3,6 s (13 ms).
3. O NegocioListagemResource busca os cadastros linha a linha: 1.035 consultas para 100 negócios.
4. A paginação por offset pode repetir negócio quando entra venda nova durante a rolagem (visto no código, não reproduzido).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Lista de Negócios sem total na tela e sem count(*) no servidor
- [x] #2 Filtros de forma, integração e maquineta com exists por negócio, trazendo os mesmos negócios de hoje, na tela e no relatório em PDF
- [x] #3 Página da Lista de Negócios sem consulta por linha e sem aumentar a resposta
- [x] #4 Lista de Negócios não repete negócio quando entra venda nova durante a rolagem
- [x] #5 Nenhuma outra lista dos seis apps mostra o total de registros
- [x] #6 As outras listas param comparando o que veio com o que foi pedido, e o servidor não conta mais
- [x] #7 Conferir ocorrências (contas e ponto) e continuar rolando não pula nenhuma
- [x] #8 Cadastros do agro e locais de estoque carregam ao rolar, sem parar nos 50 primeiros
- [x] #9 Lista de Negócios: a venda cancelada aparece no filtro de forma, integração e maquineta
- [x] #10 Lista de Negócios: filtro de forma com Vale da Devolução e Outros
- [x] #11 Divergências abre desde 30 dias atrás, sem estourar o tempo
- [x] #12 Notas Fiscais filtradas por data de emissão antiga abrem sem estourar o tempo
- [x] #13 DF-e monta a página com 7 consultas em vez de 250, com a mesma resposta
- [x] #14 Tributações Fiscais busca a primeira página uma vez só ao abrir
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Código: api/app/Mg/Pdv/PdvController.php (getNegocios), PdvNegocioListagemService.php, PdvNegocioPagamentoService.php (filtroForma, filtroIntegracao), api/app/Mg/Negocio/NegocioListagemResource.php, negocios/src/stores/listagem.js e pages/ListagemPage.vue.

A versão com exists foi comparada com a atual no dev em 15 filtros, 90 dias: mesmos negócios. Carregar os cadastros com with() e manter o parent::toArray leva a resposta de 115 KB para 438 KB: os cadastros não podem ir junto.

O relatório em PDF conta para recusar acima do limite; essa contagem não é total de lista.

Nas outras listas são uns 65 paginate() na api. Mostram o total, pelo menos: Títulos, Agrupamentos e Ocorrências (contas), Unidade de Medida e Tipo de Produto (estoque). Várias stores usam meta.total ou last_page: conferir uma a uma.

Sem período, filtro raro (Cheque, Manual) segue em uns 2 s no dev, mesmo com exists.
<!-- SECTION:NOTES:END -->
