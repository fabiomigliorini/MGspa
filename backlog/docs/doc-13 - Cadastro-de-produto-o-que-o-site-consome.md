---
id: doc-13
title: 'Cadastro de produto: o que o site consome'
type: specification
created_date: '2026-12-20 23:10'
---


# Cadastro de produto: o que o site consome

Contrato entre o refatorar do cadastro de produtos (app estoque) e o site de pedidos que substitui o
Mercos e o WooCommerce. Escrito em 20/12/2026, no fim do planejamento com o Fábio. O site é outro
chat; aqui fica só o que o cadastro entrega.

O que está **decidido** vale desde já. O que está **a definir** se fecha na fase indicada, e este
doc é atualizado junto.

## Fases

| Fase | Task | O que entrega ao site |
|---|---|---|
| 1 | TASK-348 (Refazer a marca com foto) | foto da marca na midia |
| 2 | TASK-349 (Criar a hierarquia nova com foto) | árvore de categorias, foto do nó, categoria do Google |
| 3 | TASK-350 (Passar os produtos para a hierarquia nova) | todo produto ativo com nó principal |
| 4 | TASK-351 (Refazer o detalhe do produto) | cadastro do produto consertado |
| 5 | TASK-319 (Fotos de produto e prancheta sem lixeira e sem tamanho para listagem) | galeria do produto na midia, foto por variação |
| 6 | TASK-347 (Fazer os painéis de indicadores do cadastro de produto) | nada direto; painéis do tipo, da marca, do nó e do produto |

Em 21/12/2026 o Fábio decidiu fazer o cadastro simples primeiro: os painéis saíram das fases 1 a 4
e ficaram todos na fase 6.

## Hierarquia (TASK-349, TASK-350)

Decidido:

- Uma tabela só, com níveis recursivos: cada nó aponta para o pai. Profundidade livre. Substitui
  `tblsecaoproduto`, `tblfamiliaproduto`, `tblgrupoproduto` e `tblsubgrupoproduto`.
- O produto tem **um nó principal** em `tblproduto.codcategoria` (obrigatório). É o que o painel
  soma e o que vai para o Google.
- E **nós secundários** em `tblprodutocategoria`, só para o menu e os filtros do site. O principal
  não se repete ali.
- O principal pode ser **qualquer nó**, não só a ponta. Produto ainda sem detalhe fica no pai, em
  vez de num "Classificar".
- Cada nó tem uma foto na midia (o atalho de categoria do site) e a sua categoria do Google.

Para o site:

- Menu = a árvore, sem os nós inativos.
- A página de um nó lista os produtos da subárvore inteira, pelo principal ou pelo secundário.
- O feed do Google usa a categoria do Google do nó principal do produto.

A definir na TASK-349:

- Os nomes da tabela e das colunas. Proposta: `tblcategoria` com `codcategoria`, `codcategoriapai`,
  `categoria`, `codmidia`, `codgooglecategoria`, `inativo` e auditoria.
- A árvore inicial (nomes e níveis), com mockup antes de cadastrar.
- Se o nó sem categoria do Google herda a do pai.

## Foto (motor midia, TASK-82)

Decidido, porque o motor já existe (`api/app/Mg/Midia`, notas da TASK-82):

- `tblmidia`: `uuid`, `tipo`, `extensao`, `largura`, `altura`, `bytes` e `inativo` (= lixeira).
- Tamanhos em webp, gerados sob demanda e guardados em disco:

  | tamanho | lado máximo | uso no site |
  |---|---|---|
  | `thumb` | 160 px | bolinha da variação, miniatura da galeria |
  | `card` | 400 px | card da listagem |
  | `detalhe` | 1024 px | foto grande da página do produto |
  | `full` | original, reduzido ao teto do tipo | zoom |

- Foto de produto, marca e nó é **pública**: `/midia/publico/{uuid}/{tamanho}.webp`, que o nginx
  entrega direto, sem assinatura. Só a foto de pessoa e a batida do ponto são privadas, com link
  assinado.
- A api devolve o `uuid` e as URLs prontas (`MidiaService::urls`: `thumb`, `card`, `detalhe`,
  `full`). O front, o site inclusive, não monta caminho de imagem.
- O original fica guardado (jpg, png ou webp). O jpg só se gera quando uma integração pedir.

A definir nas fases 1, 2 e 5: os tipos novos no `MidiaTipo` (produto, marca, categoria).

## Foto × produto × variação (TASK-319)

Decidido:

- Galeria do produto: várias fotos em ordem, ligadas ao produto como a `tblpessoamidia` faz com a
  pessoa. A primeira, ou a marcada como principal, é a capa do card.
- Cada foto se liga a uma ou mais variações. Hoje isso é a `tblprodutoimagemprodutovariacao`
  (12.319 linhas), mais a foto principal da variação (`tblprodutovariacao.codprodutoimagem`).
- Ao escolher a cor no site, a galeria troca para as fotos daquela variação.
- A bolinha de cor do site é o `thumb` da foto principal da variação. Não existe campo de cor.

A definir na TASK-319:

- O nome da tabela de vínculo (proposta: `tblprodutomidia`, com `ordem`) e como se guarda "foto ×
  variação" nela.
- A foto da embalagem (`tblprodutoembalagem.codprodutoimagem`, 177 linhas): continua ou sai.
- Como as fotos da `tblimagem` migram sem quebrar o Woo e o Mercos, que continuam no ar até o
  site entrar.

## Marca (TASK-348)

- A foto da marca vai para a midia.
- Os campos que o site já usa continuam na `tblmarca`: `marca`, `site` e `descricaosite`.

## Produto

O site usa os campos que já existem na `tblproduto`:

- `site` e `vendesite` (vai para o site);
- `titulosite`, `descricaosite`, `metakeywordsite` e `metadescriptionsite`;
- `peso`, `altura`, `largura` e `profundidade`.

Também usa variações, embalagens com preço próprio e o preço da loja (decisões do site:
preço do site = preço da loja, 7% de desconto no PIX).

Código de barras para o Google (decidido em 21/12/2026): só vai como GTIN o EAN com o dígito
verificador certo e que não começa com 2 (os que começam com 2 são os códigos internos). O cadastro
da barra avisa quando o dígito está errado, mas grava assim mesmo (TASK-351): fornecedor às vezes
imprime o código errado, e o caixa precisa bipar. É para isso que a variação pode ter mais de uma
barra (a errada que o fornecedor imprimiu e a certa): para o Google vai a certa. Números do dev em
21/12: 690 barras de produtos ativos com o dígito errado; 806 dos 6.568 produtos do site sem EAN de
fábrica.

A definir: os endpoints de leitura do site. A pesquisa do site é o Meilisearch (decisão de
18/12/2026), então o índice dele é que recebe produto, variações, nós e o `thumb`. O detalhe do
produto e a árvore saem da api. Desenhar junto com o chat do site, quando as fases 2 e 5 estiverem
prontas.
