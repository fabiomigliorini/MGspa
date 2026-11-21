---
id: TASK-294
title: Padronizar o visual das telas de detalhe
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-11-21 21:44'
updated_date: '2026-11-21 22:58'
labels:
  - components
dependencies: []
priority: low
type: chore
ordinal: 305000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: o Fábio notou (21/11/2026) que as telas de NF-e, NFS-e e MDF-e não seguem o padrão visual. O levantamento das 37 telas de detalhe dos seis apps achou três jeitos: card com faixa azul (todo o notas), card branco com título em text-overline (contas, pessoas, estoque, requisição do negocios) e card com avatar colorido + título (agro e dispositivo do negocios).

O padrão foi decidido em cinco rodadas de prévia na NFS-e e na NF-e (ver notas). Modelo: notas/src/pages/NotaFiscalServicoViewPage.vue e notas/src/pages/NotaFiscalViewPage.vue.

Padrão:
- q-page > div q-pa-md com max-width 1086px e margin auto.
- Seta de voltar na barra azul do layout, à esquerda do logo: a rota leva meta.voltar com o destino fixo da tela; a página não tem seta.
- Cabeçalho fora de card: q-avatar colorido com o ícone da situação + título text-h5 + caption text-grey-7 com o selo da situação e o resumo (pessoa · valor). À direita, as ações do registro inteiro (flat round size="sm" color="grey-7", com tooltip) e o MgInfoCriacao; no celular as ações descem para a linha de baixo.
- Card: q-card flat bordered, dentro de row q-col-gutter-md. Título = q-item class="text-grey-7 bg-grey-3" com q-item-label "text-subtitle1 text-weight-medium", depois q-separator. Botões do card no q-item-section side do título (o add em primary e por último, os outros grey-7). Contador de registros em q-badge rounded grey-6 ao lado do título.
- Campos: q-list com um q-item por campo: q-icon grey-6 no avatar, o valor em cima (q-item-label) e o nome do campo embaixo (q-item-label caption). Campo vazio não aparece (v-if); valor zerado não aparece, menos o total.
- Pessoa: um q-item só, com o nome em text-h6 e link para o cadastro no Pessoas, e o resto em caption (razão social, documento · IE, e-mail · telefone, endereço · bairro, cidade · CEP).
- Destaques: no máximo dois por tela, a pessoa principal (text-h6) e o valor final (text-h6 text-primary).
- Registros filhos (pagamentos, duplicatas, referenciadas, cartas): linhas de q-list dentro do card, com editar/excluir na ponta, nunca card dentro de card.
- Links sem sublinhado (style="text-decoration: none"; o Quasar não tem classe).
- Cada campo escrito direto no template, com o v-if dele; v-for só para registros. Nada de lista de campos montada no script.
- Sem dense.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 notas · NFS-e (NotaFiscalServicoViewPage.vue) — modelo
- [x] #2 notas · NF-e e NFC-e (NotaFiscalViewPage.vue)
- [ ] #3 notas · MDF-e (MdfeViewPage.vue)
- [ ] #4 notas · NF-e de terceiro (NfeTerceiroViewPage.vue)
- [ ] #5 notas · Item da NF-e de terceiro (NfeTerceiroItemViewPage.vue)
- [ ] #6 notas · Natureza de operação (NaturezaOperacaoViewPage.vue)
- [ ] #7 notas · Tributação da natureza de operação (TributacaoNaturezaOperacaoViewPage.vue)
- [ ] #8 contas · Título (titulo/Detalhe.vue)
- [ ] #9 contas · Agrupamento de títulos (tituloAgrupamento/Detalhe.vue)
- [ ] #10 contas · Pagamento (pagamento/Detalhe.vue)
- [ ] #11 contas · Cheque (cheque/Detalhe.vue)
- [ ] #12 contas · Repasse de cheque (chequeRepasse/Detalhe.vue)
- [ ] #13 contas · Portador (portador/Detalhe.vue)
- [ ] #14 contas · Item do caixa (caixaItem/Detalhe.vue)
- [ ] #15 contas · Maquineta (maquineta/Detalhe.vue)
- [ ] #16 contas · Ocorrência (ocorrencia/Detalhe.vue)
- [ ] #17 contas · Unidade de referência (unidadeReferencia/Detalhe.vue)
- [ ] #18 pessoas · Pessoa (pessoa/PessoaView.vue)
- [ ] #19 pessoas · Empresa (empresa/EmpresaView.vue)
- [ ] #20 pessoas · Filial (empresa/FilialView.vue)
- [ ] #21 pessoas · Grupo econômico (GrupoEconomico/GrupoEconomicoView.vue)
- [ ] #22 pessoas · Usuário (usuarios/usuariosview.vue)
- [ ] #23 pessoas · Grupo de usuários (grupo-usuario/grupoUsuarioView.vue)
- [ ] #24 pessoas · Cargo (Cargos/cargoView.vue)
- [ ] #25 pessoas · Colaborador no período do RH (rh/ColaboradorDetalhe.vue)
- [ ] #26 estoque · Produto (produto/Detalhe.vue)
- [ ] #27 estoque · Marca (marca/Detalhe.vue)
- [ ] #28 estoque · Local de estoque (estoque-local/Detalhe.vue)
- [ ] #29 negocios · Requisição (RequisicaoDetalhePage.vue)
- [ ] #30 negocios · Pagamento (PagamentoDetalhePage.vue)
- [ ] #31 negocios · Dispositivo (DispositivoDetalhePage.vue)
- [ ] #32 agro · Fazenda (FazendaDetailPage.vue)
- [ ] #33 agro · Cultura (CulturaDetailPage.vue)
- [ ] #34 agro · Safra (SafraDetailPage.vue)
- [ ] #35 agro · Plantio (PlantioDetailPage.vue)
- [ ] #36 agro · Contrato (ContratoDetailPage.vue)
- [ ] #37 agro · Carga (CargaDetailPage.vue)
- [ ] #38 Padrão descrito no CLAUDE.md, para tela nova já nascer nele
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
21/11/2026 — Prévia da NFS-e (NotaFiscalServicoViewPage.vue) convertida na árvore, sem commit: cabeçalho fora de card (voltar, título text-h5, MgInfoCriacao + editar + MgNotaFiscalServicoAcoes compact à direita, descendo no celular), cards flat bordered com título overline em maiúsculas, campos em row q-col-gutter-md. Duas versões de rótulo mostradas ao Fábio: A text-overline (como título/filial; no celular o rótulo comprido quebra em duas linhas altas) e B text-caption. Aguardando a escolha; a árvore está na A.

21/11/2026 (2ª rodada) — O Fábio achou a versão com título overline espaçada, confusa e poluída. Duas propostas novas, as duas com uma folha só (um q-card com seções separadas por q-separator, título text-subtitle1 text-weight-medium, rótulo text-caption text-grey-7, campos montados de listas computed no script): C com cards de resumo no topo (status, emissão, ISS, valor líquido) e D com o resumo na linha do título (status, tomador, valor líquido). A árvore está na D. Ele mostrou também a maquineta (contas) e o dispositivo (negocios) como telas fora do padrão: já estão nos ACs #15 e #31.

21/11/2026 (3ª rodada) — Folha única (C/D) recusada: 'fica muito poluído'. Duas novas com um card por assunto: E (card com título text-subtitle1 text-weight-medium, rótulo text-caption em grade, resumo embaixo do título) e F (estilo do DispositivoDetalhePage/agro: cabeçalho em card com avatar da situação, card com q-item de avatar colorido + título + legenda, q-list com ícone cinza em cada campo). A árvore está na F. Variantes guardadas no scratchpad da sessão.

21/11/2026 (4ª rodada) — O Fábio escolheu a F e pediu dois ajustes: título do card só com o nome (sem avatar e sem legenda, para sobrar espaço para botões à direita) e cabeçalho sem card. Feito na árvore (versão H): cabeçalho em div row (voltar, avatar da situação, título text-h6, badge + resumo em caption, ações à direita); card = q-item com q-item-label text-subtitle1 text-weight-medium + q-separator + q-list com ícone cinza por campo.

21/11/2026 (5ª rodada) — NF-e (NotaFiscalViewPage.vue) convertida na árvore para ver os cards com botões: botões no q-item-section side do título (add primary por último, os outros grey-7, flat round size sm); filhos (pagamentos, duplicatas, referenciadas, cartas) viraram linhas de q-list em vez de cards dentro do card; ações da nota no cabeçalho, ações da SEFAZ (MgNotaFiscalAcoes, sem compact porque compact muda o comportamento: não abre a DANFE e não checa envio em andamento) no título do card NF-e; max-width 1086px. O Fábio perguntou por que o nome do campo fica em cima: trocado nas duas telas para valor em cima e nome embaixo (q-item-label caption depois do valor), como a lista do Quasar. Totais vazios como 0,00; linha de CPF some quando o consumidor não tem.

21/11/2026 — Ajustes do Fábio na NF-e: links sem sublinhado (style text-decoration none, o Quasar não tem classe); itens 4 por linha no computador (NotaFiscalItemCard col-md-3 sem col-lg-2; itensPorPagina 1/3/4); Destinatário/Remetente num item só: nome (link) como linha principal e o resto em caption (razão social, CNPJ · IE, e-mail · telefone, endereço · bairro, cidade · CEP); Totais só com o que tem valor (Produtos e Total sempre).

21/11/2026 — O Fábio recusou os campos montados em computed no script e percorridos com v-for ('código lixo'): NF-e e NFS-e reescritas com cada campo escrito direto no template (q-item por campo, v-if ali mesmo); v-for só para registros (itens, pagamentos, duplicatas, referenciadas, SEFAZ, cartas, negócios, NFe de terceiro). Regra para as outras telas da task. Prévia do fundo cinza no título do card (grey-1/2/3) publicada; aguardando a escolha. A árvore está sem fundo.

21/11/2026 — O Fábio ajustou a NFS-e à mão (título do card com faixa bg-grey-3 text-grey-7, destaques text-h6 text-primary no nome do tomador e no valor líquido, valores zerados escondidos, descrição do serviço primeiro). Por sugestão minha, aprovada: título do card text-subtitle1 text-weight-medium e título da página text-h5. A seta de voltar foi para a barra azul, à esquerda do logo, como no MGLayout do pessoas: MainLayout do notas mostra o botão quando a rota tem meta.voltar (destino fixo da tela); por enquanto só na rota nota-servico-view.

21/11/2026 — Tomador da NFS-e condensado como o Remetente da NF-e (nome text-h6 text-primary e o resto em caption: razão social, CPF/CNPJ · IE, e-mail de NF-e · telefone, endereço · bairro, cidade · CEP). O NotaFiscalServicoResource::formatPessoa passou a devolver ie, endereco, numero, bairro, cep e telefone1.

21/11/2026 — Layout da NFS-e levado para a NF-e: seta de voltar na barra azul (meta.voltar '/nota' na rota nota-fiscal-view), título da página text-h5, faixa text-grey-7 bg-grey-3 nos 12 títulos de card, destaques text-h6 no nome do remetente/destinatário (link) e text-h6 text-primary no total.
<!-- SECTION:NOTES:END -->
