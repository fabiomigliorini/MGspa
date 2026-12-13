# SPEC — Motor de imagens (midia)

Task-mãe: **TASK-82**. Absorve a TASK-64 (URL única) e a TASK-208 (foto da categoria da prancheta).
Primeiras decisões em 25/10/2026; refeito em 12/12/2026, quando o motor passou a nascer à parte da
`tblimagem`, com o nome midia, começando pelas fotos da pessoa (a TASK-313, do ponto pelo celular,
depende dele). As decisões, item a item e com a data, estão nas notas da TASK-82, e mandam sobre este
documento.

## Contexto

As fotos de produto, marca e usuário vivem numa pasta única com 94 mil `{codimagem}.jpg`, servidas
por symlink público e com a URL montada à mão em 14 pontos do backend e 2 do front, com dois hosts
diferentes (MGLara e API). O domínio `api/app/Mg/Imagem` está quebrado: o `ImagemService` instancia
`ProdutoImagemService`, que não existe, e o `SlimAdapter` chama `read()`/`toJpeg()`, que não existem
no Intervention 4.1.2. Não há lixeira usável, nem tamanho de listagem, nem controle de quem pode mexer.

Números em 25/10/2026: 94.402 imagens, 9.149 inativas, 8.283 órfãs (848 ativas), 48.469 produtos com
imagem, 162 marcas, 85 registros com `arquivo` nulo.

## Decisões (resumo; o detalhe está nas notas da TASK-82)

| Tema | Decisão |
|---|---|
| Estrutura | Motor novo à parte: `tblmidia`, `tblpessoamidia`, `tblpessoa.codpessoamidia` e a pasta `/opt/www/Arquivos/Midia`. A `tblimagem` só é convertida depois (TASK-319). |
| Primeira fase | Tipos `pessoa` (foto da pessoa física, privada), `logotipo` (pessoa jurídica, pública) e `batida` (foto da batida com senha, privada; TASK-313). |
| Lista de tipos | Enum `Mg\Midia\MidiaTipo`: diz se é público e o teto do lado maior (pessoa 2048, logotipo 1024, batida 1024; produto 2048 quando migrar). |
| Original | É a foto já cortada pelo editor: guardada no formato em que veio (jpg, png ou webp), na posição certa, sem EXIF, reduzida só se passar do teto. Nunca muda: girar ou cortar de novo cria outra imagem. |
| Tamanhos | Lista fixa: `thumb` 160, `card` 400, `detalhe` 1024, `full` = o original. Só webp por enquanto; jpg quando uma integração pedir. Nunca aumentam. |
| Geração | Na primeira vez que alguém pede, com trava; todo dia o agendamento apaga os tamanhos sem uso há 30 dias (pela data de acesso do arquivo). O original nunca é apagado por isso. |
| Endereço | Mesmo domínio da API. `/midia/publico/{uuid}/{tamanho}.webp` e `/midia/privado/{uuid}/{tamanho}.webp?expires=…&signature=…`. A palavra que não bate com o tipo e o tamanho fora da lista dão 404. |
| Pública | O nginx entrega do disco; se o arquivo ainda não existe, o Laravel gera, grava e responde. Cache de 1 ano, imutável. |
| Privada | Sempre pelo Laravel, com link assinado que vence à meia-noite do dia seguinte (a URL se repete o dia inteiro e o navegador usa o cache). |
| URL pronta | A API manda a URL pronta em toda resposta. O front nunca monta endereço de imagem. |
| Permissão | Grupo no código (`Autorizador::autoriza`). Galeria: RH se a pessoa tem colaborador, senão Financeiro. Ver: todo usuário logado. Lixeira: só Administrador. |
| Lixeira | Excluir = `tblmidia.inativo` (os tamanhos gerados saem na hora). Fica 30 dias e o agendamento apaga de vez. Restaura na tela de lixeira do Pessoas. |
| Principal | A primeira foto que sobe vira a principal (o avatar). Excluída a principal, passa para a primeira da ordem. A ordem é manual, de arrastar; a foto nova entra no fim e a reeditada fica no lugar da velha. |
| Pessoa excluída | As fotos nunca impedem a exclusão: vão para a lixeira, a ligação sai com a pessoa e a lixeira mostra o Restaurar desabilitado com o motivo. |
| Foto nova | O Adicionar foto abre a câmera (com Carregar foto para escolher arquivo); sem câmera, vai direto para o arquivo. Tudo passa pelo editor (Cropper.js v2: cortar, girar, zoom, quadrada ou livre). |
| Avatar | Uma chamada própria por pessoa (`GET v1/pessoa/{codpessoa}/avatar`), guardada até o link vencer. As outras respostas não carregam o avatar. |
| Escopo | A TASK-82 entrega motor, galeria da pessoa, avatar, editor, lixeira, o rosto marcado com a Human e o termo da LGPD. O reconhecimento no ponto e a foto da batida são da TASK-313. |

## Disco

```
/opt/www/Arquivos/Midia/                     (env MIDIA_PATH; disk 'midia' em config/filesystems.php)
  original/ab/cd/{uuid}.{jpg|png|webp}
  publico/ab/cd/{uuid}/{tamanho}.webp          ← o nginx serve direto
  privado/ab/cd/{uuid}/{tamanho}.webp          ← só pelo Laravel
```

`ab/cd` são os 4 primeiros caracteres do uuid, só no disco; a URL mostra só o uuid e o nginx monta o
caminho. Pastas 0775 e arquivos 0664, do usuário do php-fpm (uid 82). Gravação por `.tmp` + `rename`.

## Banco — `api/database/midia.sql`

- `tblmidia`: `codmidia`, `uuid` (único), `tipo`, `extensao`, `largura`, `altura`, `bytes`, `inativo`
  e a auditoria.
- `tblpessoamidia`: `codpessoamidia`, `codpessoa`, `codmidia` (único: cada imagem é de uma pessoa só),
  `ordem` e a auditoria. FK para a `tblmidia` com ON DELETE CASCADE.
- `tblpessoa.codpessoamidia`: a principal (o avatar), ON DELETE SET NULL.
- Sai a `tblusuario.codimagem` (nunca usada): o ícone do usuário é o avatar da pessoa dele.
- `tblpessoamidia.assinaturarosto real[]` + `modelorosto varchar(30)`: a foto marcada como rosto
  guarda a assinatura da Human (1024 números de norma 1) e o modelo. Nula = não é rosto. Na lixeira
  continua com ela, mas não autentica (o reconhecer da TASK-313 filtra `tblmidia.inativo`).
- `tblpessoaconsentimento`: o termo da LGPD do rosto (versão, filial da empresa, o texto como foi
  assinado, a assinatura em SVG). Retirado = `retirada` preenchida; um ativo por pessoa (unique
  parcial).

## API

**Motor — `api/app/Mg/Midia/`**

- `MidiaTipo` (enum): `publico()`, `palavra()` (publico/privado), `teto()`.
- `MidiaTamanho` (enum): `lado()`, `regexArquivo()` para as rotas.
- `Midia` (model da `tblmidia`).
- `MidiaService` (estático): `criar(arquivo, tipo)`, `arquivoTamanho(midia, tamanho)` (gera com
  `Cache::lock`), `thumbLixeira`, `url`/`urls`, `expiracao`, `excluir`, `restaurar`, `apagar`,
  `esvaziarLixeira`, `limparTamanhos`. Intervention 4.1.2 com GD (a imagem Docker da API tem
  `--with-webp`).
- `MidiaController`: entrega a pública (o fallback do nginx) e a privada (confere a assinatura).
- `MidiaLixeiraController`: lista (filtro de tipo e de pessoa, 48 por página), a imagem num tamanho
  gerado em memória (a excluída não volta para o disco público), restaurar e eliminar (apaga de vez
  na hora, sem esperar os 30 dias).

**Galeria da pessoa — `api/app/Mg/Pessoa/PessoaMidia*`**

- `PessoaMidiaService`: `grupos`/`pode`/`autoriza`, `galeria`, `incluir`, `substituir`, `principal`,
  `excluir`, `restaurar`, `ordenar`, `desligar` (excluir a pessoa) e `avatar`.
- `PessoaMidiaController` + `PessoaMidiaResource` + `PessoaMidiaStoreRequest` (jpg, png ou webp, até
  20 MB). Toda ação devolve a galeria inteira, com `pode`, `fisica` e `codpessoaconsentimento`.
  `marcarRosto`/`desmarcarRosto`: só pessoa física com o termo assinado; a assinatura vem do
  navegador e é recusada se não tiver 1024 números de norma 1. No `substituir`, a foto de rosto
  manda `rosto` ({assinatura, modelo}) da foto nova; sem ele, a nova não fica rosto.
- `PessoaConsentimentoService` + `PessoaConsentimentoController` + a view `pessoa/consentimento`
  (o PDF, mPDF): o texto da versão 1, aprovado pelo Fábio, preenchido com nome, CPF, a razão social
  da filial (a do colaborador ativo; senão a do usuário que cadastra) e a data. Recusa pessoa
  jurídica e pessoa física sem CPF. Retirar zera o rosto de todas as fotos da pessoa, inclusive as
  da lixeira. Assinar e retirar seguem a regra da galeria; ver, todo logado.

**Rotas**

```
GET    v1/pessoa/{codpessoa}/avatar
GET    v1/pessoa/{codpessoa}/midia
POST   v1/pessoa/{codpessoa}/midia                                  (imagem)
PUT    v1/pessoa/{codpessoa}/midia/ordem                            (codpessoamidia[])
POST   v1/pessoa/{codpessoa}/midia/{codpessoamidia}/principal
POST   v1/pessoa/{codpessoa}/midia/{codpessoamidia}/substituir      (imagem)
POST   v1/pessoa/{codpessoa}/midia/{codpessoamidia}/inativo         (excluir = lixeira)
POST   v1/pessoa/{codpessoa}/midia/{codpessoamidia}/rosto           (assinatura[1024], modelo)
DELETE v1/pessoa/{codpessoa}/midia/{codpessoamidia}/rosto
GET    v1/pessoa/{codpessoa}/consentimento                          (ativo, ou o texto para assinar)
POST   v1/pessoa/{codpessoa}/consentimento                          (assinatura SVG)
POST   v1/pessoa/{codpessoa}/consentimento/{cod}/retirada
GET    v1/pessoa/{codpessoa}/consentimento/{cod}/pdf
GET    v1/midia/lixeira                                             (Administrador)
GET    v1/midia/{codmidia}/lixeira/{tamanho}                        (Administrador)
DELETE v1/midia/{codmidia}/inativo                                  (restaurar; Administrador)
DELETE v1/midia/{codmidia}                                          (eliminar; Administrador)
GET    /midia/publico/{uuid}/{tamanho}.webp                         (web.php, sem middleware)
GET    /midia/privado/{uuid}/{tamanho}.webp?expires&signature       (web.php, sem middleware)
```

**Agendamentos** (`routes/console.php`): `midia:esvaziar-lixeira` às 03:40 e `midia:limpar-tamanhos`
às 03:50.

**nginx** (`api.conf` no repositório MGweb, dev e produção): a `location` de `/midia/publico/` monta o
caminho `ab/cd` a partir do uuid, `try_files` no disco e, se não achar, o `index.php`.

## Front — `components/midia/` (`@components/midia`)

Os da base não sabem de API nem de permissão; os de contexto têm vida própria, como o
`MgSelectPessoa`: recebem só o código e buscam sozinhos.

- `MgAvatar`: foto redonda; sem foto, o slot padrão ou a inicial.
- `MgUpload`: o editor (Cropper.js v2), devolve a foto cortada em `salvar(blob)`.
- `MgCamera`: a janela da câmera, com Tirar, Trocar de câmera e Carregar foto; `camera.js` diz se o
  aparelho tem câmera.
- `MgGaleria`: o card com a grade de arrastar (SortableJS), a janela da foto (principal, girar ou
  cortar, excluir) e o editor. Slots `marca` e `acoes` (o rosto) e `cabecalho` (o termo).
- `MgAvatarPessoa :codpessoa`: o avatar, pelo `@components/stores/avatarPessoaStore` (uma chamada
  por pessoa, até o link vencer; quem mexe na galeria chama `recarregar`).
- `MgGaleriaPessoa :codpessoa`: a galeria da pessoa inteira pela API. Na pessoa física, o botão de
  rosto na janela da foto (marca ou desmarca; sem o termo, o termo abre antes e, assinado, marca) e o
  botão do termo no título do card.
- `MgTermoRosto :codpessoa`: a janela do termo: o texto preenchido e o quadro de assinar com o dedo
  (`@components/MgQuadroAssinatura`, o mesmo dos cientes); assinado, o texto, a assinatura, o PDF e
  o Retirar.
- `rosto.js`: a Human (`@vladmandic/human` 3.3.6, modelos do jsdelivr na mesma versão), carregada só
  no primeiro uso. `MODELO` (`human-faceres-3.3.6`), `carregarHuman()` e `assinaturaDoRosto(entrada)`
  → `{ rostos, assinatura, real, vivo, caixa }`. Marcar exige um rosto só na foto. O aparelho do
  ponto (TASK-313, no Negócios) usa o mesmo arquivo.

O app que usa o editor ou a galeria precisa de `cropperjs` e `sortablejs` no `package.json` e do alias
no `quasar.config.js` (o `components/` não tem `node_modules`); hoje só o Pessoas. O `rosto.js` pede o
`@vladmandic/human` do mesmo jeito: Pessoas e Negócios.

Onde aparece:

- Pessoas, tela da pessoa: avatar grande no cabeçalho (abre a principal) e o card Fotos abaixo dos
  Detalhes.
- Todos os apps: avatar nas opções do `MgSelectPessoa` (sem foto, o ícone de física ou jurídica), no
  ícone do usuário (`MgUserMenu`) e no autor do `MgInfoCriacao` (o `v1/usuario/{id}/autor` devolve o
  `codpessoa`).
- Pessoas, Administração > Lixeira de Fotos (`/midia/lixeira`): só o Administrador. Grade de cards;
  a foto abre numa janela com os detalhes, Ir para a pessoa, Restaurar e Eliminar.

## Depois: produto, marca, hierarquia e prancheta (TASK-319)

Migram da `tblimagem` para a midia, com as mesmas regras (uuid, tamanhos, URL pronta, lixeira).
Vira um `MgGaleriaProduto` sobre o `MgGaleria`, e o jpg entra quando a primeira integração pedir (o
Woo baixa a URL, e ela precisa ser pública). Consumidores que montam URL de imagem hoje, para não
sobrar nenhum fora do motor (ex-TASK-64): `SelectProdutoBarraController`, `vwprodutobarra`,
`ValeModeloProdutoBarraResource`, `NotaFiscalProdutoBarraResource`, `NegocioProdutoBarraResource`,
`ProdutoService::detalhe`, `EstoqueSaldoConferenciaService`, `EtiquetaResource`, `PdvCatalogoService`,
`PdvPranchetaService`; no negocios, `produtoStore.urlImagem` e `SEM_IMAGEM`; Mercos lê o arquivo do
disco. No fim saem a pasta e o symlink velhos e o `SlimAdapter`. O desenho dessa fase se decide quando
ela começar.

## Verificação

- API: `php -l`; `php artisan route:list --path=midia` e `--path=pessoa/{codpessoa}`;
  `gd_info()["WebP Support"]`; `curl -I` numa pública duas vezes (a primeira gera, a segunda sai do
  nginx); uma privada com a assinatura alterada dá 403.
- Front: prettier e eslint; telas: a da pessoa (incluir pela câmera e pelo arquivo, girar ou cortar,
  principal, arrastar, excluir), o select de pessoa, o ícone do usuário, o autor do `MgInfoCriacao` e a
  lixeira (restaurar, eliminar, e o restaurar desabilitado de pessoa excluída).
