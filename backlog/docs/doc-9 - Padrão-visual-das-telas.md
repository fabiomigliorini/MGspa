---
id: doc-9
title: Padrão visual das telas
type: guide
created_date: '2026-11-21 23:26'
---

# Padrão visual das telas

O jeito de montar cada tipo de tela nos apps Quasar (agro, contas, estoque, negocios, notas,
pessoas). Nasceu na TASK-294 (21/11/2026), decidido em rodadas de prévia com o Fábio na NFS-e, na
NF-e e na tela da pessoa. Tela nova nasce assim; tela velha passa para cá quando receber
manutenção. O que ainda não foi decidido está marcado como **a definir** — não inventar.

Telas modelo, para copiar:

- Detalhe: `notas/src/pages/NotaFiscalServicoViewPage.vue`, `notas/src/pages/NotaFiscalViewPage.vue`
- Detalhe com cards em componentes e janelas: `pessoas/src/pages/pessoa/PessoaView.vue` e
  `pessoas/src/components/pessoa/Card*.vue`

Os componentes de campo (`MgInput`, `MgInputValor`, `MgInputData`, `MgSelect`,
`MgInputProdutoBarras`…), o axios e as datas estão no `CLAUDE.md`. Aqui é só o visual.

## Regras que valem em toda tela

- **Só componente e classe do Quasar.** Nada de `<style>` nem CSS próprio. `style=""` só onde o
  Quasar não tem classe: `max-width` da página, `font-family: monospace` (chave, protocolo),
  `white-space: pre-line` (texto com quebra de linha) e `text-decoration: none` (link).
- **Fundo cinza vem do layout** (`q-page-container class="bg-grey-2"`). A página não pinta fundo;
  conteúdo fica em `q-card flat bordered`, que é branco.
- **Largura:** `<q-page>` > `<div class="q-pa-md" style="max-width: 1086px; margin: auto">`.
  Formulário fica numa coluna de 700px (ver Formulário).
- **Espaçamento:** `q-mb-md` entre blocos irmãos; grade de cards com `row q-col-gutter-md` (os
  cards dentro dela não levam margem).
- **Escrever no template, campo por campo.** Nada de montar no script uma lista de campos
  (`[{ label, valor, icone }]`) para percorrer com `v-for`. `v-for` só para registros de verdade
  (itens, pagamentos, telefones). Cada campo é um bloco no template, com o `v-if` dele ali.
- **Texto em letra normal.** Título de card, de janela e de seção nunca em MAIÚSCULAS.
- **Campo vazio não aparece** (`v-if`). Valor zerado também não, menos o total.

## Botões

- Botão redondo de ícone é sempre `flat dense round size="sm"` com `q-tooltip`. Sem `dense` os
  botões de linha não cabem nos cards estreitos.
- Cor: `grey-7` em todos (editar, excluir, inativar, imprimir…). O `+` (adicionar) é `primary` e
  fica por último no grupo. Nada de vermelho no excluir nem verde no ativar.
- Ativar/inativar: ícones `play_arrow` / `pause`.
- Auditoria (criado/alterado por): `<MgInfoCriacao :registro="registro" />`, no cabeçalho do
  detalhe ou na linha do registro. Nunca dentro de janela de edição.
- Grupo de botões: `<div class="row items-center no-wrap">`, sem `q-gutter`.
- Nunca menu `more_vert`: cada ação é um botão.
- Filtro "só ativos / todos" no título do card: um botão de ícone, nunca o `q-btn-toggle`
  Ativos/Todos. Mostrando só os ativos: `visibility_off` cinza; mostrando todos: `visibility`
  azul (`primary`). O tooltip diz o que o clique faz ("Mostrar inativos" / "Mostrar só os
  ativos"; "Mostrar a lixeira", "Mostrar os baixados", "Mostrar as vencidas"…). Modelo: os cards
  da tela da pessoa.

  ```vue
  <q-btn
    flat dense round size="sm"
    :color="filtro === 'todos' ? 'primary' : 'grey-7'"
    :icon="filtro === 'todos' ? 'visibility' : 'visibility_off'"
    @click="filtro = filtro === 'todos' ? 'ativos' : 'todos'"
  >
    <q-tooltip>{{ filtro === 'todos' ? 'Mostrar só os ativos' : 'Mostrar inativos' }}</q-tooltip>
  </q-btn>
  ```

## Seta de voltar

Fica na **barra azul do layout**, à esquerda do logo, nunca na página. **Volta pelo histórico**
(TASK-383): é o `MgBotaoVoltar` de `@components`, que volta para a página anterior do app; sem
página anterior do app (link direto, aba nova, app recém-aberto), vai para o destino padrão da
tela. Ctrl+clique e o botão do meio abrem o destino padrão em outra aba.

- A rota leva o destino padrão em `meta.voltar` — texto (`'/nota'`) ou função da rota
  (`(r) => \`/nota/${r.params.codnotafiscal}\``) — e o `MainLayout` mostra a seta quando tem:

  ```vue
  <MgBotaoVoltar v-if="voltar" :para="voltar" />
  ```

- pessoas: o `MGLayout` com `back-button` e, no slot `#botaoVoltar`, o
  `<MgBotaoVoltar :para="…" />`.
- Depois de salvar, o formulário de **alterar** volta pelo histórico
  (`goBack(router, detalhe)`, de `@components/goBack`), para a tela de antes dele; o de **criar**
  troca o formulário pelo registro novo (`router.replace(detalhe)`), para a seta do registro não
  voltar ao formulário. Cancelar é `goBack(router, destino)`.
- Seta com `q-btn icon="arrow_back"` e destino fixo (`:to`) ou `router.back()` solto é regressão.

## Tela de detalhe

### Cabeçalho

Fora de card. Bolinha com o ícone da situação (ou a inicial), título `text-h5`, embaixo em
`text-caption text-grey-7` o selo da situação e o resumo (pessoa · valor). As ações do registro
inteiro à direita; no celular descem para a linha de baixo.

```vue
<div class="row items-center q-mb-md">
  <div class="col-12 col-sm row items-center no-wrap">
    <q-avatar :icon="getStatusIcon(nota.status)" :color="getStatusColor(nota.status)" text-color="white" />
    <div class="col q-ml-md overflow-hidden">
      <div class="text-h5 ellipsis">NFS-e {{ nota.nfsenumero }}</div>
      <div class="text-caption text-grey-7 ellipsis">
        <q-badge :color="getStatusColor(nota.status)" :label="getStatusLabel(nota.status)" />
        · {{ nota.pessoa.fantasia }} · R$ {{ formataNumero(nota.valorliquido) }}
      </div>
    </div>
  </div>
  <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
    <MgInfoCriacao :registro="nota" />
    <q-btn flat dense round size="sm" color="grey-7" icon="edit" :to="...">
      <q-tooltip>Editar</q-tooltip>
    </q-btn>
  </div>
</div>
```

### Resumo

Logo abaixo do cabeçalho, o que importa da tela em cards: situação, datas-chave, valores,
quantidades. É o principal destaque da tela — o Fábio quer **mais** informação assim, não menos.
Modelo: `contas/src/pages/titulo/Detalhe.vue` (e o resumo da NF-e e da NFS-e).

- Linha `row q-col-gutter-md q-mb-md`, 4 cards por linha (`col-xs-6 col-sm-3`; 2 no celular).
- Cada card: nome em `text-caption text-grey-7`, valor em `text-h6` (com a cor que informa:
  vencido, fiscal/gerencial, valor final em `text-primary text-weight-bold`) e um complemento em
  `text-caption text-grey-7`.
- O que está no resumo **não se repete** nos cards de baixo. Com resumo, a legenda do cabeçalho
  fica só com a identificação (pessoa · filial).
- **Zero aparece** no resumo e em painel de números: é informação. O "zerado some" vale só para a
  lista de campos (impostos de uma nota).
- Converter uma tela para o padrão **nunca** funde nem remove card de resumo ou painel de números.

```vue
<div class="row q-col-gutter-md q-mb-md">
  <div class="col-xs-6 col-sm-3">
    <q-card bordered flat class="q-py-sm text-center full-height">
      <div class="text-caption text-grey-7">Vencimento</div>
      <div class="text-h6" :class="classeVencimento">{{ formataData(titulo.vencimento) }}</div>
      <div class="text-caption text-grey-7">Original {{ formataData(titulo.vencimentooriginal) }}</div>
    </q-card>
  </div>
  …
</div>
```

### Card

`q-card flat bordered` (dentro de `row q-col-gutter-md`, em `col-12 col-md-6` quando cabem dois
lado a lado, com `full-height`). O título é o cabeçalho de lista do Quasar, discreto, sem faixa
nem separador:

```vue
<q-card flat bordered class="full-height">
  <q-item-label header>Nota</q-item-label>
  <q-list>…</q-list>
</q-card>
```

Com botões ou contador, a mesma linha vira flex e os botões vão para a direita:

```vue
<q-item-label header class="row items-center no-wrap">
  Formas de Pagamento
  <q-badge rounded color="grey-6" :label="pagamentos.length" class="q-ml-xs" />
  <q-space />
  <q-btn flat dense round size="sm" color="primary" icon="add" @click="novoPagamento">
    <q-tooltip>Adicionar Forma de Pagamento</q-tooltip>
  </q-btn>
</q-item-label>
```

### Campos

Lista de duas linhas do Quasar: ícone cinza à esquerda, **o valor em cima e o nome do campo
embaixo** (`caption`). O olho bate primeiro na informação.

```vue
<q-list>
  <q-item>
    <q-item-section avatar>
      <q-icon name="store" color="grey-6" />
    </q-item-section>
    <q-item-section>
      <q-item-label>{{ nota.filial?.filial }}</q-item-label>
      <q-item-label caption>Filial</q-item-label>
    </q-item-section>
  </q-item>
  <q-item v-if="nota.justificativa">…</q-item>
</q-list>
```

Card largo com muitos campos (detalhes da pessoa, dados do cliente): duas colunas, com
`<q-list class="row">` e `<q-item class="col-12 col-sm-6">`.

Botão que pertence ao campo (copiar a chave): `<q-item-section side>` no fim do item.

### Pessoa

Um item só: o nome é a linha principal, com link para o cadastro no Pessoas, e o resto vem
embaixo em `caption`, uma informação por linha:

```vue
<q-item>
  <q-item-section avatar>
    <q-icon :name="pessoa.fisica ? 'person' : 'business'" color="grey-6" />
  </q-item-section>
  <q-item-section>
    <q-item-label class="text-h6">
      <a :href="`${pessoasUrl}/pessoa/${pessoa.codpessoa}`" target="_blank"
         class="text-primary" style="text-decoration: none">{{ pessoa.fantasia }}</a>
    </q-item-label>
    <q-item-label caption>{{ pessoa.pessoa }}</q-item-label>
    <q-item-label caption>CNPJ · IE</q-item-label>
    <q-item-label caption>e-mail · telefone</q-item-label>
    <q-item-label caption>endereço, número · bairro</q-item-label>
    <q-item-label caption>cidade / UF · CEP</q-item-label>
  </q-item-section>
</q-item>
```

### Destaques

O lugar do destaque é o **resumo**. Nos cards de baixo, destaque só a pessoa principal
(`text-h6`, com link) e, quando não houver resumo, o valor final (`text-h6 text-primary`, com
"R$"). Cor só no que informa: selo de situação, link, vencido, valor final.

### Registros filhos

Pagamentos, duplicatas, telefones, e-mails…: linhas de `<q-list separator>` dentro do card do
assunto, com editar/excluir na ponta (`q-item-section side`). Nunca card dentro de card, nunca
`q-separator` escrito à mão antes de cada linha (sobra uma linha embaixo do título). Lista vazia:
um `<q-card-section class="text-grey-7">` com o texto, ou `MgEmptyState`.

## Janela (q-dialog)

- `<q-card flat style="width: 600px; max-width: 90vw">` (400 ou 700 conforme o conteúdo).
- Título: o mesmo cabeçalho discreto dos cards, maior, para equilibrar com a faixa dos botões:
  `<q-item-label header class="text-h6">Editar E-mail</q-item-label>`.
- `<q-separator inset />` logo abaixo do título e logo acima dos botões.
- Explicação, quando houver, é o primeiro texto do corpo:
  `<q-card-section class="text-caption text-grey-7 q-pb-none">`.
- Botões `flat`; Cancelar `color="grey-8"` com `tabindex="-1"`; nunca `persistent`.
- Form: `<q-form @submit.prevent="…">` com validação em `:rules`.
- Sem `MgInfoCriacao` dentro da janela.
- **Quem rola é o corpo, nunca o card.** O Quasar limita a janela à altura da tela (menos 48px)
  e põe `overflow: auto` no card. Se o conteúdo passa da tela, é o card inteiro que rola: título
  e botões somem na rolagem e a barra come o canto arredondado da direita. Por isso o `q-card` é
  `column no-wrap` e o corpo é `col scroll` (o `q-card-section`, ou uma `div` quando o corpo já
  traz o próprio espaçamento, como uma `q-list`). Título, linhas e botões ficam fora dele. Com
  formulário, o `q-form` fica no meio com `col column no-wrap`. Não precisa de `max-height`. Toda
  janela nova nasce assim, curta ou comprida: a janela curta fica igual (TASK-199, 19/12/2026).

```vue
<q-dialog v-model="dialogEmail">
  <q-card flat class="column no-wrap" style="width: 600px; max-width: 90vw">
    <q-form class="col column no-wrap" @submit.prevent="submit">
      <q-item-label header class="text-h6">
        <template v-if="emailNovo">Novo E-mail</template>
        <template v-else>Editar E-mail</template>
      </q-item-label>
      <q-separator inset />
      <q-card-section class="col scroll">…campos…</q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
        <q-btn flat label="Salvar" color="primary" type="submit" />
      </q-card-actions>
    </q-form>
  </q-card>
</q-dialog>
```

## Formulário (página)

**A definir** (task própria). Por enquanto, o que já vale:

- Coluna de 700px: `<div style="max-width: 700px; margin: 0 auto">`; título `text-h5`; seta na
  barra.
- Campos agrupados em cards `flat bordered` com o mesmo título discreto
  (`<q-item-label header>`) e o conteúdo num `<q-card-section class="q-pt-none">`.
- Campos em uma `row q-col-gutter-md`, cada um num `col-…`; o primeiro com `autofocus`.
- Salvar num FAB (`q-page-sticky` embaixo à direita) e um `<div class="q-py-xl" />` no fim para
  ele não cobrir o último campo.
- Criar e editar usam o mesmo formulário.

## Listagem

**A definir** (task própria). Por enquanto, o que já vale (TASK-177):

- Lista em `q-card flat bordered` > `q-list separator`, no centro da página, com largura máxima.
- A linha só navega para o detalhe (`:to`, `chevron_right`); as ações ficam no detalhe.
- Filtros no painel lateral; vazio com `MgEmptyState`.
- Sem total de registros ("100 de 2.934"), nem na tela nem no servidor: `simplePaginate()` na api e
  `temMais(data)` de `@components/utils/paginacao.js` na tela (TASK-398; a regra está no CLAUDE.md).
- FABs em `q-page-sticky`, com espaço no fim da lista para não cobrir o último registro.
