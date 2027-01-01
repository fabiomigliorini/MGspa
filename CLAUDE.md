# MGspa

## Lei do projeto

> **"PIOR COISA DO MUNDO É UM IGNORANTE COM INICIATIVA"** (Fábio)

Faça só o que foi pedido. Se o pedido for amplo ("faz tudo", "todo o resto") e houver dúvida sobre
o que entra, **pergunte antes**: não deduza o escopo, não puxe trabalho de outra task nem de outro chat.

## Commits — sempre esperar autorização

**Nunca commitar sem o OK explícito de quem pediu.** Ao terminar uma alteração:

1. Deixe o trabalho pronto na árvore de trabalho — **sem** `git add`, **sem** `git commit`.
2. Diga o que mudou e **como testar**: a tela, a URL, o comando a rodar.
3. Espere a validação. Só commite depois de um "pode commitar" claro.

Vale para **qualquer** alteração, inclusive as que parecem triviais, as de documentação e as
do próprio `backlog/`. "Terminei a implementação" não é autorização para commitar — quem
testa é quem autoriza.

**Instrução sobre _como_ commitar não é permissão para commitar.** "Faça commits separados",
"um commit por task", "vai fazendo", "resolve tudo" dizem o formato e o ritmo do trabalho,
para quando a autorização vier. Continue deixando na árvore e perguntando.

Só faça o commit se for escrito explicitamente para fazer.

Se a validação apontar problema, corrija e volte ao passo 2: a correção também não vai
commitada sozinha.

## Go-live — é sempre do Fábio

**Produção não é assunto de quem desenvolve.** Rodar `.sql`, DDL, deploy e mexer no `.env` de
produção é do Fábio, no go-live dele. O trabalho termina quando funciona no dev: o `.sql` fica em
`api/database/` e já rodou no dev, e pronto.

Não listar "rodar em produção" ou "go-live" como pendência, passo que falta ou lembrete ao fechar
um trabalho. Não perguntar se já rodou nem sugerir a ordem. Ele já sabe.

## Gestão de tarefas — Backlog.md

As tarefas do projeto vivem em `backlog/` como arquivos markdown, versionadas junto com o
código. **Não usar GitHub Issues, Trello nem arquivos `todo`** — foram abandonados justamente
por virarem um segundo lugar pra manter.

Nada precisa ser instalado. O wrapper `./backlog.sh` roda a ferramenta num container
descartável (`docker run --rm node:22-slim`), porque os containers do projeto são Alpine/musl
e o binário do Backlog.md é glibc.

    ./backlog.sh task list -s "To Do"
    ./backlog.sh task list --priority high --plain
    ./backlog.sh board
    ./backlog.sh task view TASK-42

Atalho sugerido no seu shell: `alias backlog=/opt/www/MGspa/backlog.sh`

### Regras de trabalho

**0. O Backlog.md é o controle de tarefas do projeto — use sempre, do começo ao fim.**
Antes de começar qualquer trabalho, procure no backlog se já existe task para aquilo; se
existir, trabalhe nela em vez de abrir outra. Durante o trabalho, mantenha o estado da task
em dia: a task é a fonte de verdade do que está sendo feito, não a conversa do chat. Ao
concluir, feche-a. Nenhum trabalho de projeto deve acontecer fora de uma task.

    ./backlog.sh search "banco"
    ./backlog.sh task list -s "To Do"
    ./backlog.sh task list -s "In Progress"

**1. Task só nasce a pedido de quem prioriza — nunca por iniciativa própria.** Achou um bug,
um TODO no fonte, uma ideia, um efeito colateral de outra correção? **Conte no chat e espere.**
Quem decide se aquilo merece existir no backlog é quem vai priorizar e testar. Sem um "pode
criar" explícito, não existe `task create` — vale inclusive para o que parece obviamente um
bug, e vale para task de documentação e do próprio `backlog/`.

Pendência descoberta não fica esquecida em comentário no fonte: ela é relatada. Mas o destino
dela não é `task create` automático — é critério de aceite numa task que já existe (regra 3),
ou task nova depois do OK.

**Revisar o próprio trabalho não abre task.** Se a revisão do que você acabou de escrever
achou problema, conserte antes de pedir validação — não abra task para o efeito colateral do
seu próprio fix.

**Não proponha task que você não consiga explicar em uma frase a quem não leu o código.** Se o
único jeito de justificar é citar nome de função ou flag, o item é critério de aceite de algo
maior — ou não existe.

**2. Antes de criar uma task autorizada, procurar sinergia e consolidar.** O achado quase
sempre tem casa numa task que já existe:

    ./backlog.sh search "nota fiscal"
    ./backlog.sh task list --search "transmissao" --plain
    ./backlog.sh task list -s "To Do" -l negocios --plain

`--search` varre título, descrição, notas e comentários. Se existe task aberta do mesmo
sintoma, da mesma tela ou do mesmo mecanismo, o achado entra **nela** como critério de aceite
(regra 3) — não vira arquivo novo. Arquivo novo só quando a busca não achou nenhuma casa. Na
dúvida entre duas casas, perguntar em vez de duplicar.

    ./backlog.sh task create "Título curto" --type bug -l negocios -d "contexto e origem"

**Type** = a natureza do trabalho: `bug` ou `feature` (o Backlog.md também aceita
`enhancement`, `task`, `chore`, `docs`, `spike`). **Label** = só o app de origem —
`pessoas`, `notas`, `negocios`, `contas`, `estoque`, `agro`, `api`, `components`.
Não repita a natureza como label; para filtrar use `--type`:

    ./backlog.sh task list --type bug --plain
    ./backlog.sh task list -l negocios --plain

**Prioridade é obrigatória — toda task nasce com uma.** São quatro níveis, definidos por
**impacto**, nunca pela natureza do trabalho (essa já é o `type`). Bug não é automaticamente
urgente e feature pode ser: o que decide é o quanto dói.

- `Critical` — gente parada, dinheiro saindo errado ou dado exposto **agora**. Larga o que
  está fazendo. Exige justificar o porquê na descrição. Se tiver mais de 2 ou 3 no backlog,
  alguma não é Critical.
- `High` — dói toda semana, tem workaround manual, ou tem prazo externo (fiscal/legal).
- `Medium` — melhora real de rotina, sem workaround doendo.
- `Low` — quando sobrar tempo; não morre se ficar um ano. **É o default**: na dúvida, entra
  `Low`. Errar pra baixo é barato de promover; `high` inflado não ordena nada.

    ./backlog.sh task list --sort priority --plain
    ./backlog.sh task list --priority critical --plain

Nunca atribuir responsável a outra pessoa; cada um pega a sua.

**3. Uma task por problema vivido — não uma task por causa encontrada.** O título é o
**sintoma, na língua de quem usa o sistema**: "Emissão de nota enrosca e não sai a impressão
automática". Não é a causa técnica: "Guard de resposta atrasada não protegia o IndexedDB". Se
o título só faz sentido depois de ler o código, está errado — quem abre o board tem que
reconhecer o problema porque viveu.

Investigar um sintoma acha várias causas. Elas **não** viram tasks: viram critérios de aceite
dentro da task-mãe, um por causa.

    ./backlog.sh task edit TASK-42 --ac "achado novo da investigação"
    ./backlog.sh task edit TASK-42 --check-ac 1

A task fecha quando todos os critérios estão marcados. Causa raiz, arquivo, linha e roteiro de
teste ficam na descrição e nas notas da task-mãe — ali pode ser técnico quanto precisar.

**Task separada — quando autorizada — só se o trabalho for de OUTRA funcionalidade**: outra
tela, outro app, outro domínio. Bug no quiosque achado enquanto se conserta a nota: candidato
a task nova, porque quem testa é outra pessoa em outro lugar. Terceira causa do mesmo sintoma
na mesma tela: critério de aceite, sem perguntar nada.

**4. Ao começar uma task:** marcar em andamento e atribuir a si.

    ./backlog.sh task edit TASK-42 -s "In Progress" -a @fabio

**5. Ao terminar:** marcar concluída.

    ./backlog.sh task edit TASK-42 -s Done

**6. Commits de correção citam o id da task**, seguindo a convenção do repo:

    [FIX] TASK-42 Corrige rateio de xerox quando não fecha 100%

O arquivo `.md` da task entra no mesmo commit do código — e o commit só acontece depois da
autorização, conforme a seção **Commits** acima.

## Cada botão faz uma coisa só — filosofia Unix

**Cada botão, rota e ação faz uma coisa só, e bem feita.** Fechar fecha; contar conta; abrir
abre. Nada de botão que conta e fecha, de fechar que lança ajuste, de abrir que copia a contagem
do dia anterior. Se falta um pré-requisito, a ação **recusa** com a mensagem dizendo o que falta
— não faz o pré-requisito sozinha nem abre outro formulário no caminho.

**Automação de evento só a pedido.** Uma ação disparar outra por conta própria (gerar lançamento,
fechar o que ficou para trás, criar registro "de apoio") só existe quando quem prioriza pede.
Não inventar; na dúvida, perguntar. Exemplo do que não fazer: o ajuste automático na abertura e no
fechamento do caixa (TASK-39), inventado e depois removido.

## Visual das telas — o padrão está no doc-9

**Antes de montar ou mexer numa tela, leia `backlog/docs/doc-9 - Padrão-visual-das-telas.md`.**
Ali estão o detalhe, a janela, os botões e a seta de voltar, com trechos de código copiados das
telas modelo (`notas/src/pages/NotaFiscalServicoViewPage.vue`, `NotaFiscalViewPage.vue` e os
cards da tela da pessoa). Formulário e listagem ainda estão marcados como "a definir": não invente.

O resumo, para não errar o básico:

- Título de card é `<q-item-label header>`, discreto e em letra normal; o da janela é o mesmo com
  `class="text-h6"`. Nada de faixa azul (`bg-primary`) nem `text-overline` em maiúsculas.
- Detalhe abre com o **resumo em cards** logo abaixo do cabeçalho (situação, datas, valores — modelo:
  título do contas). Converter tela nunca funde nem remove card de resumo ou painel de números.
- Campo de detalhe é um `q-item`: ícone `grey-6`, **o valor em cima e o nome embaixo**
  (`q-item-label caption`).
- Cada campo é escrito no template. Lista de campos montada no script e percorrida com `v-for` é
  regressão; `v-for` é só para registros.
- Botão redondo de ícone: `flat dense round size="sm" color="grey-7"` com tooltip; o `+` é
  `primary` e vem por último.
- Seta de voltar na barra azul do layout, nunca na página: o `MgBotaoVoltar`, que volta pelo
  histórico; o `meta.voltar` da rota é o destino quando não há página anterior do app (TASK-383).

## Ícone e nome dos apps — o padrão está no doc-18

**Ícone de app não se desenha à mão: sai do `icones/gerar.py`.** Leia
`backlog/docs/doc-18 - Padrão-de-ícone-e-nome-dos-apps.md` antes de mexer em favicon, manifest,
splash ou título da aba. O resumo: quadrado amarelo com o MG reto e o nome do app embaixo (o loja e
a barra azul das telas ficam com o MG inclinado do logotipo); as tags de ícone escritas no
`index.html`, iguais nos 6 apps, com `injectPwaMetaTags: false`; título da aba "Nome do app —
página"; splash no azul do login, com o Selo e o nome do app. App novo entra na lista `APPS` do
script. É assim desde a **TASK-376** (26/12/2026): ícone feito à mão, `favicon.svg` de outro desenho
ou `injectPwaMetaTags: true` que aparecer num diff é regressão.

## Campos de formulário — os componentes da casa, nunca o Quasar cru

**Campo de texto é `@components/MgInput.vue`, não `<q-input>`.** É o mesmo q-input, com as
duas regras que a gente vinha repetindo à mão em cada tela: o X de limpar (`clearable`) e o
campo `readonly` ficam **fora da ordem do Tab**, para quem preenche no teclado andar campo a
campo sem parar no botão de limpar. O X do `clearable` do Quasar tem `tabindex="0"` fixo no
fonte e não tem prop para desligar — por isso o componente.

A troca é 1:1: o `MgInput` repassa os atributos (`label`, `type`, `mask`, `maxlength`,
`rules`, `autofocus`…), os slots `prepend`/`append`/`before`/`after`/`hint` e expõe
`focus`/`blur`/`select`/`validate`/`resetValidation`/`nativeEl`. `outlined` já vem ligado.

Cada tipo de campo tem o seu: valor/número é `MgInputValor`, data/timestamp é `MgInputData`,
seleção é o `MgSelectXxx` do domínio — ou, quando não há um, o `MgSelect`. Componente do Quasar
cru só quando nenhum deles cobre.

**Campo novo nasce em `MgInput`.** A varredura terminou na **TASK-174** (28/09/2026): não sobrou
`q-input` cru nos apps nem em `@components` — os únicos são os que servem de base ao próprio
`MgInput`, `MgInputValor` e `MgInputData`. `<q-input>` que aparecer num diff é regressão.

**Select é `@components/MgSelect.vue`, não `<q-select>`.** As mesmas duas regras do `MgInput`:
o X do `clearable` e o `readonly` fora do Tab. Os `MgSelectXxx` montam em cima dele, e o select
sem `MgSelectXxx` de domínio (status, tipo, opções fixas de filtro) usa o `MgSelect` direto.
Troca 1:1: repassa os atributos e **todos** os slots (`option`, `selected-item`, `no-option`,
`prepend`…) e expõe `focus`/`blur`/`showPopup`/`hidePopup`/`updateInputValue`/`validate`/
`resetValidation`. `outlined` já vem ligado. Desde a TASK-174 (10/10/2026) não sobrou `q-select`
cru com `clearable`; o cru sem `clearable` passa para `MgSelect` quando a tela receber
manutenção. Select novo nasce em `MgSelect`.

**Produto se escolhe pelo `@components/MgInputProdutoBarras.vue`, com a pesquisa F1.** É o campo
de bipar (aceita `5*` para a quantidade) com a lupa e o F1 que abrem a pesquisa em grade
(`MgDialogPesquisaProduto` + `MgGradeProduto`, a mesma do PDV): um card por produto, a variação e
a embalagem escolhidas numa janela de duas colunas. Filtra como o PDV: todas as palavras digitadas
têm que estar na descrição, a primeira começando uma palavra (`GET v1/produto-barra/pesquisa`), e
acha também pela referência do produto, da variação e da barra. Esse filtro é um motor só,
`ProdutoBarraService::sqlBusca`, que o gerador de requisição também usa (TASK-258): pesquisa de
produto nova no servidor monta em volta dele, não copia o filtro. O código bipado se resolve em
`GET v1/produto-barra/barras/{barras}`, no mesmo shape da linha da pesquisa. O `MgSelectProdutoBarra` está saindo (TASK-250): escolha de produto nova que nascer nele
é regressão.

O card traz o estoque físico do produto, somado nas variações, de todos os locais ou do local do
select Saldo da pesquisa (`GET v1/produto/{codproduto}/saldo[/{codestoquelocal}]`, 5 minutos no
`@components/stores/saldoEstoqueStore`); sem estoque, a foto fica cinza. A tela que tem um local
de contexto passa `:codestoquelocal` ao `MgInputProdutoBarras` e o select começa nele (na
requisição, a loja requisitada). O select só mostra: não filtra a lista (TASK-254).

**Quantidade respeita as casas decimais da unidade de medida.** `tblunidademedida.decimais` diz
quantas casas a quantidade aceita: 0 é só inteiro (UN, PT, RL…), MT tem 2, KG tem 3. O catálogo do
PDV, a pesquisa em grade e o código bipado trazem `decimais` junto da `sigla`, e no negocios quem
confere é o `fracaoRecusada` de `negocios/src/utils/quantidade.js`: no `N*` recusa e avisa, no campo
vira `:rules`. Fração errada é recusada, nunca arredondada. No servidor a recusa é só do item novo
na transmissão do negócio do PDV (`UnidadeMedidaService::fracaoRecusada`): o que vem de fora (NF de
terceiro, pedido do Mercos) entra com a quantidade que veio (TASK-53).

## Listagem — nunca contar nem mostrar o total

**Nenhuma lista mostra "100 de 2.934.112", e o servidor não conta registros.** No Laravel é
`simplePaginate()`, nunca `paginate()`: o `paginate()` faz um `count(*)` a cada página, e foi ele que
derrubou a Lista de Negócios em dezembro. `->count()` só para mostrar quantos registros tem, também não.

**Para saber se tem mais, compara o que veio com o que foi pedido:** pediu 50 e vieram 50, tem mais;
vieram menos, acabou. É o `temMais(data)` de `@components/utils/paginacao.js`, que lê o `per_page` da
resposta. O `last_page` que ainda vem no `meta` é só para aba aberta com a versão antiga: não usar.

**A ordem da lista termina na chave primária** (`orderBy('vencimento')->orderBy('codtitulo')`): com
empate, o banco pode repetir ou pular registro entre uma página e outra. **Filtro por tabela filha é
`whereExists`**, nunca `whereIn` com subquery nem `union`, que leem a tabela filha inteira. É assim
desde a **TASK-398** (30/12/2026): `paginate(`, `meta.total` ou `last_page` num diff é regressão.

## Axios — a instância mora em `src/services/api.js`, nunca no boot

**Quem precisa do axios importa de `src/services/api`.** Ali nasce a instância de cada app:
`baseURL`, timeout de 15 s e o dedup de double-submit. O arquivo é JavaScript puro, sem Vue,
Quasar nem store. O `src/boot/axios.js` importa dali, instala os interceptors (token e erros)
dentro do `defineBoot` e registra `$axios`/`$api` — e não exporta nada.

**Por que não importar do boot.** O Quasar carrega cada boot com `import()` dinâmico, para ele
virar um chunk próprio. Store ou página que importa o boot faz o build avisar
`INEFFECTIVE_DYNAMIC_IMPORT`, e já derrubou o negocios ao puxar o boot antes do Pinia existir
(TASK-207). A doc oficial do Quasar ainda ensina exportar o axios do boot; aqui não. Os seis apps
estão nesse formato desde a **TASK-237** (18/10/2026): `import … from 'boot/axios'` que aparecer
num diff é regressão.

**Boot, router e store usam `#q-app/wrappers`** (`defineBoot`, `defineRouter`, `defineStore`).
Os de `quasar/wrappers` são descontinuados desde o app-vite 2.

## Datas — conta em `@components/utils/datas.js`, tela em `@components/formatters`

**Conta com data é `@components/utils/datas.js`; mostrar data é o `@components/formatters`.**
As funções recebem `'YYYY-MM-DD'`, `'YYYY-MM-DD HH:mm:ss'` (o formato da API e do `MgInputData`)
ou `Date`, e devolvem `'YYYY-MM-DD'` no horário local: `hoje`, `agora`, `somaDias`, `somaMeses`,
`somaAnos`, `inicioMes`, `fimMes`, `inicioAno`, `diasEntre`, `duracao`, `paraDate`, `lerDataBr`
(o `'DD/MM/YYYY'` que as `:rules` recebem do `MgInputData`), `verificaIdade` e
`verificaPassadoFuturo` ("já venceu?"). Texto `'YYYY-MM-DD'` se compara com
`<` e `>`. Conta de uma linha (ano atual, "faz mais de 4 horas?") fica em JavaScript puro.

**Por que não `new Date(texto)`, `toISOString()` nem o `date` do Quasar.** Data sem hora
(`'2026-10-18'`) é lida como meia-noite UTC — em Cuiabá, o dia 17 às 20h — e o `toISOString()`
depois das 20h já é amanhã; o `date` do Quasar faz `new Date(texto)` por dentro e herda as duas.
Por dentro o `datas.js` é `Date` puro, sem biblioteca: quando o Safari tiver o Temporal, troca o
miolo dele e as telas nem percebem. O moment saiu do Negócios e do Pessoas na **TASK-243**
(18/10/2026), e as cópias de "hoje", "agora", início/fim de mês e dias entre datas dos seis apps
foram para o `datas.js`: `moment`, `date` do Quasar ou `toISOString().slice(0, 10)` que aparecer
num diff é regressão.

## Dispositivo e perfil — o uuid é a senha do perfil e vai só no cabeçalho `X-Pdv`

**Dispositivo é o computador (`tbldispositivo`), com as funções e a configuração; perfil é o Chrome
dele (`tbldispositivoperfil`, o antigo `tblpdv`), com o uuid.** Um dispositivo tem vários perfis, e
negócio, pagamento, ocorrência e ponto guardam o `coddispositivoperfil`. Só entra o perfil ativo de um
dispositivo ativo. Nas telas e mensagens só existem esses dois nomes: "navegador" ou "PDV" para dizer
um deles é regressão ("PDV" é só o nome da função). Em SQL, o nome sai do
`DispositivoPerfil::sqlJoin` com o `SQL_NOME`. O filtro das listas são dois selects,
`MgSelectDispositivo` e `MgSelectDispositivoPerfil`. É assim desde a **TASK-401** (31/12/2026):
`codpdv` ou `tblpdv` que aparecer num diff é regressão.

**O perfil se identifica pelo uuid no cabeçalho `X-Pdv`, nunca no endereço nem no corpo.**
O interceptor do `negocios/src/boot/axios.js` põe o cabeçalho em toda chamada; o que sai fora do
axios (o `fetch` do catálogo) põe à mão. No backend, a rota que exige o dispositivo leva o
middleware `pdv`, que exige o perfil e o dispositivo ativos e entrega o `DispositivoPerfil` em
`$request->attributes->get('pdv')`. Quem autoriza ora pelo dispositivo, ora pelo usuário (anexos
do negócio, página do dispositivo) usa `PdvService::uuid($request)` e `PdvService::autoriza($request)`.

**O uuid não aparece em lugar nenhum:** tela, lista, resposta da API (o model `DispositivoPerfil` esconde em
`$hidden`), mensagem da cobrança PIX, nem copiado para dentro de outro registro. Para mostrar o
perfil a uma pessoa, use o apelido (`nome()`) e o código (`formataCodigo(coddispositivoperfil)`). É assim desde a
**TASK-197** (19/10/2026): `pdv: sSinc.pdv.uuid` em parâmetro ou corpo, ou o uuid do PDV num
template, que aparecer num diff é regressão.

**A filial do dispositivo é a do local de estoque.** Ele não tem filial própria: a coluna saiu na
**TASK-257** (24/10/2026). Quem precisa dela usa `$pdv->Dispositivo->EstoqueLocal->codfilial` (em SQL,
o `join tblestoquelocal` pelo `codestoquelocal`); o `DispositivoResource` e o `select/dispositivo`
devolvem `codfilial`/`filial` calculados (`Dispositivo::filialDispositivo`). Filial gravada no
dispositivo ou no perfil que aparecer num diff é regressão.

## `.env` — backup sempre como `.env.backup.<algo>`

**Antes de mexer num `.env` (no servidor ou em dev), o backup se chama `.env.backup` ou
`.env.backup.<algo>`**: `cp .env .env.backup.20261128`. O `.gitignore` da raiz ignora
`.env.backup*` em todos os apps; qualquer outro nome (`.env.bak`, `.env.old`, `.env-copia`)
aparece no `git status` e sobe com as senhas num `git add -A`. Se já existir um `.env.backup` que
precisa ficar, use o sufixo com a data. É assim desde 28/11/2026 (TASK-296).
