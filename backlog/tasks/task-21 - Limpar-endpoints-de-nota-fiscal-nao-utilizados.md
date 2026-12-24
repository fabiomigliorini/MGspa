---
id: TASK-21
title: 'Limpar código, endpoints e scripts sem uso'
status: Done
assignee:
  - '@fabio'
created_date: '2026-09-12 15:53'
updated_date: '2026-12-24 12:56'
labels:
  - api
  - components
  - notas
dependencies: []
priority: low
type: chore
ordinal: 7000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: notas/todo.md — bloco pendente (endpoints de nota-fiscal sem uso). Ampliada em 22/12/2026 a pedido do Fábio: tudo o que é inútil no código — comandos artisan avulsos, classes e componentes que ninguém usa ou duplicados, scripts e documentos velhos e endpoints obsoletos. Fica a documentação do backlog. Feito por partes: cada parte testada, corrigida até rodar liso e commitada com push separado, para dar rollback fácil. Fora: o quasar/ (v1), que ainda roda em produção, e o copiar-imagens, que traz as fotos da produção para o dev.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Scripts e documentos velhos da raiz e da api
- [x] #2 Comandos artisan avulsos (migração já rodada e sem uso)
- [x] #3 Classes PHP sem uso ou duplicadas
- [x] #4 Endpoints obsoletos (rota sem uso no front), a começar pelas 6 de transferência da nota-fiscal
- [x] #5 Componentes e arquivos do front sem uso
- [x] #6 Componentes duplicados entre os apps passam para @components
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Conferido 15/09/2026: NAO feita. Levantamento: 6 rotas do NotaFiscalTransferenciaController sem NENHUMA referencia no repo (notas, contas, negocios, pessoas, quasar): dashboard-transferencia, gera-transferencias/{codfilial}, notas-por-emitir, notas-nao-autorizadas, notas-emitidas, notas-lancadas — e ainda declaradas 2x (api.php:688-693 e 1120-1125). As demais rotas nota-fiscal tem uso no front.

Parte 1 (22/12/2026): saíram da raiz o build-all.sh e o reinicia-fila.sh (o deploy.sh faz os dois), o permissoes (apontava para laravel/, shell, start e stop, que não existem mais), o copiar-json-lio, o copiar-json-stone, o Install.md (Laravel 5.5), o README.md (MGsis, MGLara e quasar-v1) e o package-lock.json vazio. Também saíram o api/MIGRAR-CONTROLLER.md (guia da migração terminada em maio) e os README de modelo do Quasar do negocios, pessoas, contas e notas. Os 4 documentos da TASK-94 foram para backlog/docs (doc-14 a doc-17). Ficaram o Readme_docker.md (montar máquina de dev), o copiar-imagens (traz as fotos da produção), os .claude/*.md (citados pela TASK-38, TASK-185 e doc-2) e o api/scripts/smoke-*, que fica para a parte dos endpoints.

Parte 2 (22/12/2026): saíram os comandos de migração já rodada nfe-php:corrigir-xml-cancelado, calendario:inicializar, rh:carga-inicial (a tela do período já inclui os colaboradores) e estoque:baixar-embalagens, além do inspire de exemplo do Laravel. Saíram também os de go-live recente, impressora:importar-json (com o ImpressoraService::importarJson e o tipoPeloNome, que só ele usava), escala:usuarios e ponto:converter-decisoes, e os meta:reprocessar, meta:finalizar e meta:criar-nova, da meta antiga. Ficaram os que repetem o que a tela faz: produto:unifica-*, estoque:distribuir-saldo-deposito, extrato-bb:consultar-api, rh:reprocessar-periodo, pagar-me:processar-arquivo e woo:*. Testado no mgspa-api: artisan list, schedule:list (os 19 agendados), route:list e o ImpressoraService no tinker.

Parte 3 (22/12/2026): saíram o Mg\Permissao\Autorizador\Autorizador (cópia antiga do Mg\Usuario\Autorizador, sem uso), o LioController, o LioService e o LioJsonService (os models da Lio ficam, o Pagamento e a Filial usam), o NFePHPConsultaCadService e o NFePHPDownloadService (só código comentado) e o CaixaMercadoriaService (vazio). Saíram também os models sem uso Codigo, Menu, ParametrosGerais, PrefixoGs1 (duplicava o Mg\Produto\PrefixoGS1, que é o usado) e Bit, com as entradas deles no IndiceModels.json, para o gerador:model --all não recriar. O OfxParser/Fix fica: é biblioteca de terceiro e se mexe inteira. Testado no mgspa-api: todas as 1259 classes de app/ carregam pelo autoload, mais route:list, artisan list e o Autorizador no tinker.

Parte 4a (22/12/2026), a meta antiga inteira (Mg\Meta, tblmeta; o último período terminou em 25/02/2026; as metas de hoje são as do RH). No api saíram o Mg\Meta (models, controllers, resources e services), os requests de Http/Requests/Mg/Meta, as 23 rotas v1/meta/*, as relações BonificacaoEventoS e Meta*S de Filial, UnidadeNegocio, Negocio, NegocioProdutoBarra, Pessoa e Cargo, a trava 'unidade vinculada a meta' do UnidadeNegocioController e as 8 tabelas no IndiceModels.json (com 13 relações de outras tabelas para elas). No pessoas saíram o item Metas do menu, as 4 rotas, as telas pages/meta, o CardUnidadeMeta, a store meta, o config/bonificacaoTipos.js e o Metas.md. No MGLara saíram o MetaController, as views/meta, os models Meta, MetaFilial e MetaFilialPessoa e as relações em Usuario, Pessoa e Cargo; o redirecionamento meta/* para o rh/meu-painel ficou. O api/database/meta_legado_drop.sql apaga as 8 tabelas (tblmeta, tblmetafilial, tblmetafilialpessoa, tblmetaunidadenegocio, tblmetaunidadenegociopessoa, tblmetaunidadenegociopessoafixo, tblmetavendedor e tblbonificacaoevento); nenhuma tabela de fora aponta para elas, e já rodou no dev. Testado: as 1240 classes do api carregam, route:list sem v1/meta, cargo, filial, pessoa, negócio e unidade de negócio respondem 200 e v1/meta dá 404; build do pessoas numa worktree só com estas mudanças; no MGLara, route:list e os models Usuario, Pessoa e Cargo lendo do banco.

Parte 4b (endpoints obsoletos, 22/12): cada rota conferida pelo último trecho do endereço em todos os apps, @components, quasar v1, MGLara e MGsis. Saíram: cheque-motivo-devolucao/autocompletar, tipo-produto/autocompletar, grupo-usuario/{id}/autor, caixa-mercadoria (apiResource, CaixaMercadoriaController; os models ficam), as 12 rotas de transferência da nota-fiscal (NotaFiscalTransferenciaController inteiro e os ListarNotas* do service; geraTransferencias e a entrada de transferência ficam), pix/cob/{id}/brcode (e o BrCodeService, que só ele usava), pix/consultar, nfe-php consultar-recibo, imprimir, carta-correcao, mail-cancelamento, resolver-pendentes, sefaz-status e csc-consulta (os do quasar v1 ficam), titulo/relatorio (o relatorio-pdf fica), pdv/impressora, pessoa/aniversario-colaboradores, mdfe/criar-da-nota-fiscal (o criar-da-nfechave fica), portador/intervalo-saldos, portador/{id}/saldos-portador e conferencia/pagamento/{id}/conferir (POST e DELETE). Ficaram de propósito: caixa-item/{id}/conta/titulo|ajuste|corte (usados pelo caixaItemStore do contas), dimp/conciliacao (TASK-185), webhooks do pagar-me e do pix, rotas assinadas e as chamadas montadas dinamicamente. Testado: php -l, todas as classes carregam (1237), route:list sem as rotas, schedule:list com os 19 agendamentos e smoke HTTP 200 nas rotas vizinhas (cheque-motivo-devolucao, tipo-produto, grupo-usuario, nota-fiscal, pix/cob, nfe-php/pendentes, portador, painel, extratos, aniversarios).

Parte 5 (front sem uso, 22/12): saíram o MgSelectTipoMovimentoTitulo (com o select/tipo-movimento-titulo e o SelectTipoMovimentoTituloController, que só ele chamava), o SelectPortador antigo do negocios (o MgSelectPortador é o usado), NotaFiscalItemNav e NotaFiscalItemTributoDialog do notas, o useDrawers e o dashboardService do notas (o painel usa o stores/dashboard.js), os example-store do notas e do pessoas, os store-flag.d.ts do negocios e do pessoas (só servem a TypeScript), o BarFerias do pessoas e a cópia velha do Slim em negocios/src/utils/pqina (3 MB; o usado é o components/anexo/slim), com o ignore dela no eslint do negocios. Ficaram de propósito: ContratoNotas.vue do agro (card do Plano de NF desligado a pedido, para religar na TASK-133) e MgSelectVeiculo e MgSelectEstoqueMovimentoTipo (previstos na TASK-26). Testado: eslint limpo e build pwa do negocios, notas e pessoas numa cópia só com estas mudanças, todas as classes da api carregam (1236) e smoke 200 em select/grupo-cliente, select/setor, select/portador, tipo-movimento-titulo e nota-fiscal/dashboard/kpis/gerais (o dashboardService chamava nota-fiscal/dashboard, rota que nem existe).

Parte 6a (duplicados, 22/12): o FilterDrawerShell (cópia em agro, negocios, contas e estoque) virou @components/MgFilterDrawerShell.vue, na versão do negocios/agro, que tem o no-wrap (sem ele, filtro mais alto que a tela quebrava numa segunda coluna escondida no contas e no estoque); a SemPermissaoPage (igual no agro, contas e estoque) virou @components/MgSemPermissaoPage.vue, e cada app continua usando o próprio stores/auth e utils/goBack. Testado: eslint e prettier limpos e build pwa do agro, negocios, contas e estoque numa cópia só com estas mudanças. Falta decidir o FilterGroup (contas/estoque têm separador entre os grupos, negocios/agro não) e o ErrorNotFound (5 versões diferentes de texto e visual).

Parte 6b (23/12): o FilterGroup virou @components/MgFilterGroup.vue, sem a linha entre os grupos (padrão do Vale, TASK-176), a pedido. O contas e o estoque perdem a linha; a prop first, que só servia à linha, saiu do componente e dos 31 painéis. De quebra, o prettier no AtendimentoLeftDrawer do negocios, que a troca de nome da 6a deixou com mais de 100 colunas. Testado: eslint e prettier limpos e build pwa do agro, negocios, contas e estoque numa cópia só com estas mudanças.

Correção da parte 4b (23/12): o PessoaService::aniversariosColaboradores saiu junto com a rota pessoa/aniversario-colaboradores, mas o enviaEmailGeral (comando aniversariantes:geral, o e-mail da relação de aniversariantes) também usa. Voltou. A conferência dos métodos tirados agora olha também self::, static:: e $this-> no próprio arquivo, e não sobrou outro caso. Testado: aniversariosColaboradores devolve as linhas e enviaEmailGeral roda com o Mail falso; smoke 200 em 60 GETs de leitura dos controllers mexidos (cargo, cheque-motivo-devolucao, grupo-usuario, mdfe, nfe-php/pendentes, controle, pdv no 514, pessoa, pix, portador, selects, tipo-produto, titulo/relatorio-pdf, unidade-negocio); nenhuma rota aponta para método que eu tirei; nenhum endereço chamado pelos apps ficou sem rota.

Correção da parte 6b (23/12): no painel de filtros das Marcas do estoque, os marcadores 0 e 3 da Curva ABC (q-range com label-always) cobriam o título do grupo, porque o MgFilterGroup deixa menos espaço embaixo do título que o FilterGroup antigo do estoque. O controle ganhou um respiro em cima (q-pt-md). É o único painel com marcador por cima. Testado no navegador (headless, dev): contas (pix, titulo, cheque, pagamento, agrupamento/pendentes, boleto/baixados, banco), estoque (marca, produto, unidade-medida, estoque-saldo), agro (cargas) e negocios (atendimento, dispositivo, requisicao, listagem, vale-modelo, vale-modelo/emitidos, no PDV 514) abrem o painel com os grupos e sem erro no console; sem-permissao do agro, contas e estoque mostra a página com cadeado, Voltar e Sair.

Complemento da parte 4b (24/12, a pedido): 10 rotas que apontavam para método inexistente (erro 500 em qualquer chamada, desde a migração de maio) saíram. permissao fica só com index, store e destroy; estoque-estatistica só com show; imagem só com store e update, e sai o DELETE imagem/{id}/inativo (ativar não existe; o POST inativar fica). O que o quasar v1 usa continua: POST imagem, PUT imagem/{id}, POST imagem/{id}/inativo e GET estoque-estatistica/{id}. Testado: nenhuma rota aponta para método inexistente (1494 rotas), as que ficaram respondem (permissao, estoque-estatistica/{id}) e as tiradas dão 404/405; nenhuma chamada dos apps perdeu a rota.

Complemento da parte 1 (24/12, a pedido): saíram api/scripts/smoke-test.sh e smoke-token.php, da migração de maio (chamavam todas as rotas GET sem parâmetro; o smoke-token criava um token de acesso novo a cada rodada). Ninguém referencia os dois.

Parte 6c (24/12): a página 404 (ErrorNotFound, 5 versões nos 7 apps) virou @components/MgErrorNotFound.vue na versão do atendimento, escolhida pelo Fábio: fundo cinza, 'Página não encontrada.' e o botão Início. Os 7 routes.js apontam para ela. A validação do MgFilterGroup ficou com os meus testes (pedido dele, no celular). Testado: eslint e prettier limpos, build pwa dos 7 apps numa cópia só com estas mudanças, e no navegador (dev) a 404 de cada app mostra o texto novo, sem erro no console, e o Início leva à home do app.
<!-- SECTION:NOTES:END -->
