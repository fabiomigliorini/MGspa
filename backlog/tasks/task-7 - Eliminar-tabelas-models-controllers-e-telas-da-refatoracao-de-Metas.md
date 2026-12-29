---
id: TASK-7
title: Aposentar as Metas antigas preservando o historico
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-09-12 15:53'
updated_date: '2026-12-29 16:29'
labels:
  - pessoas
  - api
dependencies: []
priority: medium
type: chore
ordinal: 9000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: pessoas/todo — "Eliminar todas as tabelas, models, controllers, telas da refatoracao de Metas."

Hoje existem DUAS telas de meta vivas no app pessoas:

- ANTIGA: menu "Metas" -> /meta (pages/meta/Index.vue, MetaDashboard.vue, MetaColaboradorDashboard.vue, MetaUnidadeDashboard.vue), backend app/Mg/Meta/.
- NOVA: menu "Metas RH" -> /rh e "Meu Painel" -> /rh/meu-painel, backend app/Mg/Rh/ (Periodo, PeriodoColaborador, Indicador, IndicadorLancamento, Rubrica).

A antiga deve sair, mas o HISTORICO NAO PODE SER PERDIDO. A ideia e recriar os
registros dentro da estrutura nova (tblperiodo / tblperiodocolaborador /
tblindicador / tblindicadorlancamento) antes de derrubar as tabelas velhas.

Situacao dos dados (contagem em 2026-09-12):

- tblmeta: 112, tblmetafilial: 386, tblmetafilialpessoa: 2812 -> ESTE e o historico a migrar.
- tblmetaunidadenegocio, tblmetaunidadenegociopessoa, tblmetaunidadenegociopessoafixo,
  tblmetavendedor, tblbonificacaoevento: 0 registros -> podem ser dropadas direto.

Codigo a remover depois da migracao:

- Backend: app/Mg/Meta/ inteiro (Meta, MetaFilial, MetaFilialPessoa, MetaUnidadeNegocio*,
  MetaVendedor, BonificacaoEvento, MetaController, MetaDashboardController, MetaService,
  MetaResource, MetaListagemResource, Services/{Bonificacao,MetaAggregate,MetaProjecao,MetaReconstrucao}Service).
- Requests: app/Http/Requests/Mg/Meta/{CriarMetaRequest,AtualizarMetaRequest}.php.
- Commands/agendamentos: CriarNovaMetaCommand, FinalizaMetaCommand, ReprocessaMetaCommand
  (conferir o schedule em app/Console/Kernel.php e a fila).
- Rotas: bloco de meta em routes/api.php.
- Relacoes residuais nos models de outros dominios: Filial, UnidadeNegocio, Pessoa,
  Negocio, NegocioProdutoBarra, Cargo.
- Frontend: pages/meta/, rotas /meta em src/router/routes.js, item "Metas" do menu e o
  que sobrar de store/componentes so dela.

Fazer em ordem: (1) mapear de-para dos campos, (2) migrar/recriar o historico e conferir,
(3) so entao remover codigo e dropar tabelas.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 De-para documentado entre as tabelas antigas (tblmeta/tblmetafilial/tblmetafilialpessoa) e as novas (tblperiodo/tblperiodocolaborador/tblindicador/tblindicadorlancamento)
- [x] #2 Metas ate nov/25 recriadas na estrutura nova, com conferencia de totais antes e depois; dez/25, jan/26 e fev/26 ja existem no RH novo (periodos 2, 3 e 1) e so se conferem (jan/26 esta sem colaboradores)
- [x] #3 Telas /meta e o item Metas do menu removidos; ninguem perde acesso ao historico, que passa a ser consultado pelas telas de RH
- [x] #4 Backend app/Mg/Meta, requests, commands, agendamentos e rotas removidos; sem referencia orfa em Filial, UnidadeNegocio, Pessoa, Negocio, NegocioProdutoBarra e Cargo
- [x] #5 Tabelas antigas dropadas (as vazias direto; as com dados so depois da migracao conferida), com script DDL versionado para rodar em producao
- [ ] #6 Movimentação (vendido e comissão) gerada nos períodos do histórico
- [x] #7 Programação de férias do ano lista só quem teve contrato ativo em algum dia do ano (o filtro da rescisão estava com o sinal trocado e, com o histórico, passou a listar mais 150 contratos)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
A DEFINIR ANTES DE COMECAR — o de-para nao e 1:1.

A estrutura antiga era meta por filial e por pessoa (tblmeta -> tblmetafilial ->
tblmetafilialpessoa). A nova e por rubrica/indicador (tblperiodo ->
tblperiodocolaborador -> tblindicador -> tblindicadorlancamento). Nao ha
equivalencia direta, entao precisa ser decidido como o historico entra:

a) cada meta antiga vira um tblperiodo + um tblindicador sintetico ("Meta legado"),
   com um lancamento por pessoa; ou
b) o historico entra so como lancamento consolidado, sem recriar a hierarquia.

Levantar os campos das duas estruturas e propor o de-para antes de escrever
qualquer script de migracao.

Revisão do backlog com o Fábio (10/10/2026, 2ª varredura): AC #2 ajustado: tblmeta 136 (dez/25) = tblperiodo 2 (76 colaboradores), 137 (jan/26) = tblperiodo 3 (62 indicadores, 0 colaboradores), 138 (fev/26) = tblperiodo 1 (81 colaboradores); os três períodos foram criados em 20/02/2026 para comparar com o legado. Sobram 109 metas a migrar.

29/12/2026: a TASK-21 tirou o codigo da meta antiga e o api/database/meta_legado_drop.sql apagou as tabelas no dev e na producao (conferido na prod com o claude_ro: tblmeta nao existe mais). O historico (tblmeta, tblmetafilial, tblmetafilialpessoa) so existe nos backups do mercurio, que nao alcanco daqui. Fabio decidiu recuperar do backup e recriar o historico na producao pelas tabelas do RH.

29/12/2026: historico recuperado do backup do mercurio Backup20261221_214501.gz (ultimo antes do drop) e carregado no dev no schema meta_legado (tblmeta 112, tblmetafilial 386, tblmetafilialpessoa 2812). Decisao do Fabio: as 141 pessoas sem contrato no RH ganham um contrato do primeiro ao ultimo mes em que aparecem na meta.

29/12/2026: decisao do Fabio: primeiro trazer os dados (periodos, metas e rubricas); a movimentacao (vendido e comissao) se gera depois para todos os periodos. Achado para essa etapa: as vendas de 2015 a 2023 nao tem tblnegocio.codsetor (so desde 2024), e o ProcessarVendaService ignora venda sem setor.

29/12/2026: decisao do Fabio sobre os erros de digitacao da meta antiga: a meta 7 (copia da 6 com valores x100) nao entra; a meta 108 (criada 06/12/2023 com periodo de dez/2022) entra como dez/2023.

29/12/2026: decisao do Fabio: dez/2025 e jan/2026, que ja existem no RH sem meta nem rubrica, sao completados com a meta antiga (metas, rubricas e, em jan/2026, os colaboradores); o vendido que ja esta la fica. Fev/2026 fica como esta.

29/12/2026: decisao do Fabio: a meta 116 (criada 01/07/2024 com periodo de fev/2015, mesmas metas da 118 e 3 pessoas a mais) entra como jul/2024; a 118 nao entra. Com isso o historico vai de 26/12/2016 a jan/2026.

29/12/2026: quem ja tem contrato mas nao naquele mes da meta (10 pessoas, 174 linhas, ex-funcionarios recontratados depois) segue a mesma regra: ganha um contrato para os meses que faltam, sem encostar no contrato que ja existe.

29/12/2026: decisao do Fabio: a 'Sinopel (Equipe Site/OnLine)' (codpessoa 10000051, vendedora do Botanico de dez/2023 a fev/2026) nao vira contrato: a meta de vendedora dela vira a meta da unidade Sinopel, e a do Botanico fica a meta da filial menos a da Sinopel, como hoje.

29/12/2026: conversão rodada no dev por um SQL de uma vez só, fora do repositório (decisão do Fábio: não entra na base de código; ele roda no servidor pelos comandos passados no chat). O cabeçalho do SQL tem o de-para e como carregar o meta_legado.sql.gz. 109 meses (107 períodos novos + dez/2025 e jan/2026 completados), 150 contratos novos (140 pessoas sem contrato + 10 com o mês fora do contrato), 2.709 pessoas-mês, 2.734 indicadores, 7.287 rubricas. Conferência: metas das filiais R$ 144.140.000 antes e depois; metas de vendedor R$ 138.844.356 antes e depois. Telas conferidas no pessoas: /rh/542 (dez/2023), colaborador, extrato da unidade Sinopel, dez/2025 com meta sobre o vendido que já existia, contrato na tela da pessoa.

Para a movimentação (AC #6), achados no código: (1) as vendas de antes de 2024 não têm tblnegocio.codsetor e o ProcessarVendaService ignora venda sem setor; (2) o ProcessarVendaService::resolverPeriodo só usa período aberto: venda de período fechado cai no próximo período aberto; (3) o resolverColaboradorPorPessoa não olha a contratação e pega o menor codcolaborador com rescisão nula ou depois da venda: para quem tem contrato do histórico e contrato novo, uma venda antiga cai no contrato novo.

29/12/2026: o Fábio rodou a conversão na produção pelos comandos do chat (saída igual à do dev: 109 metas, 107 períodos novos, 150 contratos, 2.709 pessoas-mês, 2.734 indicadores, 7.287 rubricas). Conferido com o claude_ro: metas R$ 144.140.000 (unidades) e R$ 138.844.356 (vendedores), nenhum contrato novo ativo, dez/2023 com Botânico R$ 485 mil e Sinopel R$ 65 mil, schema meta_legado apagado.

29/12/2026: AC #7: FeriasService::programacaoFerias filtrava rescisão até o ano (<=) em vez de a partir do ano (>=). No dev, 2026 foi de 443 para 139 contratos (nenhum do histórico, nenhum encerrado antes do ano); 2020 lista 55, 33 do histórico.
<!-- SECTION:NOTES:END -->
