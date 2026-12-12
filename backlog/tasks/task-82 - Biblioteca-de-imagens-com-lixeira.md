---
id: TASK-82
title: >-
  Fotos numa pasta só, sem lixeira, sem tamanho pra listagem e sem controle de
  quem mexe
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-09-12 15:56'
updated_date: '2026-12-12 23:38'
labels:
  - estoque
  - api
dependencies: []
priority: high
type: feature
ordinal: 85000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
As fotos de produto, marca e usuário vivem numa pasta única com 94 mil arquivos (trava um ls), servidas por symlink público, com a URL montada à mão em 14 pontos do backend e 2 do front e dois hosts diferentes (MGLara e API). Não há lixeira usável (só inativar, e com bug), nem tamanho reduzido pra listagem (a lista carrega a foto inteira), nem controle de quem pode subir ou excluir. O upload do produto no estoque está quebrado por código (ImagemService chama ProdutoImagemService, que não existe; SlimAdapter chama read()/toJpeg(), que não existem no Intervention 4.1.2).

Task-mãe do motor de imagens. Absorve a TASK-64 (URL única num service) e a TASK-208 (foto da categoria da prancheta). Especificação completa, com as decisões, a arquitetura, os arquivos e os milestones: specs/SPEC-IMAGENS.md.

Origem: estoque/docs/BLUEPRINT_MIGRACAO_MGLARA.md — Fase C.7; levantamento e decisões com o Fábio em 25/10/2026.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Infra da midia em dev: GD com WebP na imagem da API, script api/database/midia.sql (tblmidia, tblpessoamidia, tblpessoa.codpessoamidia, sai a tblusuario.codimagem), pasta /opt/www/Arquivos/Midia e o nginx de dev servindo /midia/publico/ do disco
- [x] #2 Motor na API: recebe a foto cortada, guarda o original sem EXIF, na posição certa e com o teto do tipo (pessoa 2048, logotipo 1024, batida 1024); gera thumb, card, detalhe e full em webp no primeiro pedido, com trava; pública sai do nginx, privada pelo link assinado que vence à meia-noite do dia seguinte; palavra que não bate com o tipo e tamanho fora da lista dão 404
- [x] #3 Galeria da pessoa na API: listar, subir, ordenar, marcar a principal, girar ou cortar (imagem nova, a velha para a lixeira) e excluir (lixeira); permissão do RH ou do Financeiro e ver para todo logado; primeira foto vira a principal; principal excluída passa para a primeira da ordem; excluir a pessoa manda as fotos para a lixeira; avatar da pessoa numa chamada própria
- [x] #4 Agendamentos: a lixeira apaga de vez depois de 30 dias e os tamanhos gerados sem uso há 30 dias são apagados todo dia
- [x] #5 Componentes em @components/midia: MgGaleria, MgUpload (Cropper.js v2) e MgAvatar na base; MgGaleriaPessoa e MgAvatarPessoa com vida própria, recebendo só o codpessoa
- [x] #6 Tela da pessoa no Pessoas como a prévia aprovada: avatar grande no cabeçalho e card Fotos abaixo dos Detalhes
- [x] #7 Avatar da pessoa no select de pessoa e no ícone do usuário
- [x] #8 Lixeira da midia no Pessoas, só para o Administrador: fotos excluídas com filtro e Restaurar (desabilitado, com o motivo, quando a pessoa foi excluída)
- [ ] #9 Produto, marca, hierarquia e prancheta migram da tblimagem para a midia (MgGaleriaProduto; jpg quando uma integração pedir), sem URL de imagem montada fora do motor (ex-TASK-64) e sem a pasta e o symlink velhos
- [x] #10 Rosto e termo da LGPD na galeria da pessoa física: botão de rosto na janela da foto (a Human confere um rosto só e gera a assinatura; sem o termo, o termo abre antes), termo assinado com o dedo, PDF e Retirar (as fotos deixam de ser rosto); girar ou cortar recalcula o rosto; components/midia/rosto.js compartilhado com a TASK-313
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Revisão do backlog com o Fábio (10/10/2026, 2ª varredura): mandar para a lixeira já existe (POST imagem/{id}/inativo; 9.149 imagens inativas). Faltam listagem, restaurar, esvaziar e telas. O apiResource('imagem') e o DELETE imagem/{id}/inativo apontam para index/show/destroy/ativar, que não existem no ImagemController (só store, update e inativar): dão erro se chamados.

Decisões fechadas com o Fábio em 25/10/2026 (item a item; detalhe em specs/SPEC-IMAGENS.md):
1. Vínculo: as FKs existentes ficam; um ImagemVinculoService conhece a lista e responde "onde está amarrada" e "órfãs".
2. Tipo: coluna `tipo` em tblimagem, lista fixa em PHP (produto, marca, secaoproduto, familiaproduto, grupoproduto, subgrupoproduto, prancheta, usuario).
3. Arquivo: nome = uuid v4, subpastas 2+2 (ab/cd/{uuid}.{ext}).
4. Original: formato mantido (jpeg/png/webp), EXIF aplicado e removido, lado maior até 2048 px.
5. Presets fixos (thumb 160, card 400, detalhe 1024, full) e formato pela extensão da URL (.webp apps, .jpg integrações).
6. Entrega: nginx serve do cache público (symlink api/public/imagem + try_files que já existe); no miss o Laravel gera, grava e responde.
7. URL imutável (original novo = uuid novo), Cache-Control immutable 1 ano.
8. Tipo decide público/privado: produto/marca/hierarquia/prancheta públicos; usuario e futuros de pessoa privados (auth_or_signed).
9. Permissão herdada do dono, lida de tblpermissao pelo Autorizador por string (ProdutoPolicy.update, MarcaPolicy.update, …PranchetaPolicy.update); biblioteca/lixeira = ImagemPolicy.listing/update/delete.
10. Lixeira = coluna inativo: Excluir marca inativo (continua amarrada, some das telas); Restaurar limpa; Esvaziar apaga de vez, manual, com filtro "há mais de N dias".
11. Editor: MgImagemUpload em @components com Cropper.js v2 (cortar, girar, zoom, proporção); o MgSlim fica nas 5 telas atuais.
12. Migração: comando move de vez {cod}.jpg para original/ab/cd/{uuid}.jpg, sem redirect; MGLara perde as fotos.
13. Front recebe `imagem` = uuid; helper único urlImagem(uuid, preset) em @components/utils/imagem.js.

Números em 25/10/2026: 94.402 imagens, 9.149 inativas, 8.283 órfãs (848 ativas), 48.469 produtos com imagem, 162 marcas, 85 com arquivo nulo. Dev não tem os arquivos (copiar-imagens traz de prod).

Decidido em 12/12/2026: o motor nasce só com as imagens da pessoa (rosto privado, usado na autenticação do ponto da TASK-313, e logotipo público da pessoa jurídica). Produto, marca, hierarquia e o resto migram depois, nesta mesma task. Subiu de Low para High porque a TASK-313 (Bater o ponto pelo celular) depende dela.

Imagens da pessoa, decidido em 12/12/2026:
- Relação N:1: a pessoa tem várias imagens, e cada imagem é de uma pessoa só.
- Uma imagem é marcada como principal e é o avatar da pessoa em todo lugar: no select de pessoa (ao lado do nome), no ícone do usuário (pela pessoa do usuário) e no cabeçalho do cadastro, grande, como o perfil no Instagram. Na pessoa jurídica, a principal é o logotipo.
- Uma ou mais imagens são marcadas como rosto, para a autenticação (só pessoa física, com a assinatura do rosto e o termo da LGPD; TASK-313). A principal e o rosto podem ser a mesma imagem ou imagens diferentes.
- O termo da LGPD cobre os dois usos: autenticar e identificar a pessoa no sistema.

Decidido em 12/12/2026: a galeria inteira da pessoa segue uma regra só de permissão, a mesma do rosto. Se a pessoa tem colaborador vinculado, só o grupo Recursos Humanos inclui, troca a principal, marca o rosto ou exclui; senão, o grupo Financeiro.

Termo da LGPD, decidido em 12/12/2026: a pessoa assina com o dedo na tela do celular ou tablet de quem está cadastrando (RH ou Financeiro, logado), na hora da foto, sem precisar de usuário. Fica guardado na pessoa: o texto do termo naquela versão, a assinatura em SVG (como no ciente da escala), a data e o usuário logado. O PDF do termo assinado é gerado quando precisar; não se guarda papel. O texto é redigido aqui no chat e aprovado pelo Fábio.

Retirada do consentimento, decidido em 12/12/2026: só tira a marca de rosto e apaga a assinatura do rosto. A foto deixa de autenticar e continua na galeria como foto comum (pode ser o avatar). O colaborador passa a bater o ponto com usuário e senha.

Texto do termo aprovado pelo Fábio em 12/12/2026 (versão 1). O sistema preenche os campos entre chaves; {empresa} é a razão social da filial onde o colaborador está registrado e, para quem não é colaborador, a da filial de quem está cadastrando.

> **Termo de consentimento — uso da imagem do rosto**
>
> Eu, **{nome}**, CPF **{cpf}**, autorizo **{empresa}** a usar as fotos do meu rosto tiradas neste cadastro para:
>
> 1. **Confirmar a minha identidade** quando eu bater o ponto ou, se eu for autorizado a comprar em nome de um cliente, quando eu comprar. Para isso, o sistema transforma a foto numa assinatura numérica do rosto (dado biométrico) e compara com o rosto que aparece na câmera naquela hora.
> 2. **Me identificar no sistema**, mostrando a foto no meu cadastro para quem me atende.
>
> As fotos e a assinatura do rosto ficam no sistema da empresa. Só usuários logados podem vê-las, e elas não são repassadas a ninguém de fora.
>
> Posso retirar este consentimento quando quiser, pedindo ao RH ou ao Financeiro. A partir daí, a assinatura do meu rosto é apagada e as fotos deixam de confirmar a minha identidade, mas podem continuar no meu cadastro para me identificar. Se eu for colaborador, passo a bater o ponto com usuário e senha.
>
> As fotos tiradas na batida do ponto não dependem deste consentimento. Quando o meu rosto é reconhecido, a foto serve só para isso e é descartada. Quando bato o ponto com usuário e senha, a foto fica guardada até 60 dias depois de o RH conferir a batida.
>
> Sinop, {data}
>
> {assinatura desenhada}

Decidido em 12/12/2026 (muda o spec): o motor novo nasce numa estrutura à parte, com tabelas e pasta próprias, sem mexer na tblimagem. A tblimagem (produto, marca, hierarquia, usuário) é convertida para o motor novo depois.

Decidido em 12/12/2026: o motor novo se chama midia (tblmidia, tblpessoamidia, tblpessoa.codpessoamidia, pasta /opt/www/Arquivos/Midia) e fica no mesmo domínio da API, sem domínio próprio de CDN. O endereço da pública e o da privada só diferem pela palavra no caminho (/midia/publico/… e /midia/privado/…, este com a assinatura e o prazo). O Laravel recusa a palavra que não bate com o tipo da imagem.

Decidido em 12/12/2026:
- Arquivos em duas subpastas tiradas dos 4 primeiros caracteres do uuid (3f/9a/…), só no disco. A URL mostra só o uuid, e o nginx monta o caminho da pasta: /midia/publico/{uuid}/{tamanho}.webp e /midia/privado/{uuid}/{tamanho}.webp?expires=…&signature=…
- O tamanho vai na URL pelo nome, numa lista fixa: thumb (160 px), card (400 px), detalhe (1024 px) e full (o original). Nome fora da lista devolve 404.

Decidido em 12/12/2026: a primeira fase da midia tem os tipos pessoa (foto da galeria da pessoa física, privada), logotipo (imagem da galeria da pessoa jurídica) e batida (só a foto da batida feita com senha, sem reconhecimento; TASK-313).

Decidido em 12/12/2026: a foto do tipo batida fica guardada até 60 dias depois de o RH conferir a ocorrência; depois, um agendamento apaga (TASK-313).

Ajustado em 12/12/2026, ainda na versão 1 (ninguém assinou): o parágrafo das fotos da batida no termo passou a dizer que a foto reconhecida é descartada e a da batida com senha fica até 60 dias depois da conferência do RH.

Decidido em 12/12/2026: o tipo logotipo é público, porque logotipo de empresa não é dado pessoal. Os tipos pessoa e batida são privados.

Decidido em 12/12/2026: o link assinado das imagens privadas vale 24 horas.

Decidido em 12/12/2026: na primeira fase as imagens saem só em webp. O jpg entra quando a primeira integração pedir (por exemplo, o Woo quando o produto migrar).

Decidido em 12/12/2026: o Excluir na galeria da pessoa manda a imagem para a lixeira (inativo), de onde ela pode ser restaurada. Um agendamento apaga de vez depois de N dias.

Decidido em 12/12/2026: a imagem excluída fica 30 dias na lixeira antes de o agendamento apagar de vez.

Decidido em 12/12/2026: as imagens excluídas se restauram numa tela de lixeira da midia, que mostra as excluídas de todas as pessoas, com filtro e Restaurar. A galeria da pessoa não mostra as excluídas.

Decidido em 12/12/2026: só o grupo Administrador vê a lixeira da midia e restaura imagens. Quem excluiu por engano pede ao administrador.

Decidido em 12/12/2026: a tela de lixeira da midia fica no app Pessoas. Depois ela mostra também as imagens de produto, marca e dos outros tipos que migrarem.

Decidido em 12/12/2026 (muda o item 4 do spec): o original continua guardado no formato em que veio, na posição certa e sem EXIF. O teto do lado maior passa a ser por tipo, na mesma lista do código que diz se o tipo é público ou privado: produto 2048 px (quando migrar), pessoa 2048, logotipo 1024 e batida 1024. Os tamanhos thumb, card e detalhe nunca são aumentados.

Decidido em 12/12/2026: subir imagem na galeria da pessoa abre um editor para cortar, girar, dar zoom e escolher a proporção. É o componente MgMidiaUpload em @components, com o Cropper.js v2, que serve depois ao produto e à marca. A foto do rosto, tirada pela câmera com a Human, tem fluxo próprio.

Decidido em 12/12/2026: uma imagem salva pode ser girada ou cortada de novo. O editor salva uma imagem nova (uuid novo) no lugar da velha, que vai para a lixeira. A imagem salva nunca muda, e a URL continua imutável, com cache de 1 ano. A marca de principal passa para a nova; se a velha era rosto, a assinatura do rosto é recalculada na nova.

Decidido em 12/12/2026 (muda o item 13 do spec): a API manda a URL pronta em toda resposta, pública ou privada. O front nunca monta endereço de imagem.

Decidido em 12/12/2026: o prazo do link assinado é arredondado pelo dia. O link vence à meia-noite do dia seguinte, então vale entre 24 e 48 horas, e a URL se repete o dia inteiro, o que deixa o navegador usar a foto do cache.

Decidido em 12/12/2026 (muda o item 9 do spec): a permissão da midia pergunta pelo grupo no código, como o resto do sistema (Autorizador::autoriza): Recursos Humanos ou Financeiro na galeria e Administrador na lixeira. Não usa a tblpermissao.

Decidido em 12/12/2026: os tamanhos (thumb, card, detalhe e o full em webp) são gerados na primeira vez que alguém pede, como no spec antigo, com trava para não gerar duas vezes. Todo dia um agendamento apaga os tamanhos gerados que não são usados há mais de 30 dias; o original nunca é apagado por isso. Técnico: o último uso é a data de acesso do arquivo (atime), que o relatime, padrão do ext4, atualiza uma vez por dia; com noatime não funciona.

Decidido em 12/12/2026: a tblusuario.codimagem é lixo, nunca foi usada (vazia nos 432 usuários) e sai junto com a midia. O ícone do usuário usa o avatar da pessoa do usuário.

Decidido em 12/12/2026: a foto da batida feita com senha fica ligada pela tblbatida.codmidia. A ocorrência aponta para a batida, e o agendamento apaga a foto 60 dias depois de a ocorrência ser conferida.

Decidido em 12/12/2026: a imagem de rosto excluída vai para a lixeira com a assinatura do rosto, que não autentica enquanto a imagem está excluída. Ao restaurar, volta como rosto. Depois dos 30 dias, a assinatura é apagada junto com a imagem.

Decidido em 12/12/2026: quando a imagem principal é excluída, a imagem mais recente da galeria passa a ser a principal (o avatar).

Decidido em 12/12/2026: quando a pessoa não tem avatar, a imagem que sobe na galeria vira a principal sozinha.

Decidido em 12/12/2026: a galeria da pessoa segue uma ordem manual, de arrastar, como a do produto (coluna ordem na tblpessoamidia).

Decidido em 12/12/2026 (muda a decisão anterior do avatar): quando a principal é excluída, o avatar passa para a primeira imagem da ordem da galeria, e não para a mais recente.

Decidido em 12/12/2026: a imagem que sobe entra no fim da ordem da galeria. A reeditada fica na posição da velha.

Decidido em 12/12/2026 (escopo): a TASK-82 entrega o motor midia, a galeria da pessoa, o avatar, o editor e a lixeira. Marcar o rosto com a Human, o termo da LGPD (tblpessoaconsentimento) e a foto da batida ficam na TASK-313.

Decidido em 12/12/2026: qualquer usuário logado vê o avatar e a galeria inteira da pessoa, como diz o termo ("Só usuários logados podem vê-las"). Incluir, trocar a principal, reordenar e excluir seguem a regra do RH ou do Financeiro.

Decidido em 12/12/2026 (muda o nome MgMidiaUpload): os componentes da midia ficam na pasta components/midia/ (@components/midia). Os da base não sabem de API nem de permissão: MgGaleria (grade, arrastar, janela da foto, principal, girar ou cortar, excluir), MgUpload (o editor com o Cropper.js) e MgAvatar (foto redonda, ou a inicial quando não há foto). Em cima deles, um componente por contexto, como o MgSelect com o MgSelectPessoa: MgGaleriaPessoa, que conhece o endpoint da pessoa e a regra do RH ou do Financeiro e recebe o botão de rosto da TASK-313 por slot; depois o MgGaleriaProduto, quando o produto migrar.

Decidido em 12/12/2026: o MgAvatarPessoa (em @components/midia, sobre o MgAvatar) recebe só o codpessoa e busca a URL do avatar numa chamada própria da API, uma por pessoa, com cache até o link vencer (meia-noite). As outras respostas da API não carregam o avatar.

Decidido em 12/12/2026: os componentes de contexto da midia têm vida própria, como o MgSelectPessoa. Recebem só o código e buscam sozinhos o que precisam: MgAvatarPessoa :codpessoa e MgGaleriaPessoa :codpessoa (carrega a lista, sobe, ordena, marca a principal e exclui pela API, sem a tela preparar nada).

Aprovado em 12/12/2026: a prévia das fotos da pessoa (https://claude.ai/artifact/UCBkAcZnRJdUYw6Bp8sdHH). O avatar fica grande no cabeçalho e o card Fotos, abaixo dos Detalhes, mostra a grade de arrastar. A janela da foto tem a estrela da principal, o rosto (TASK-313), girar ou cortar e excluir; o editor tem girar, zoom e proporção quadrada ou livre.

Decidido em 12/12/2026: a API recebe e guarda só a foto já cortada pelo editor; o original da midia é essa foto. Para recuperar o que foi cortado, sobe a foto de novo.

Decidido em 12/12/2026: as fotos nunca impedem a exclusão da pessoa. Ao excluir, as fotos ativas vão para a lixeira e a pessoa é excluída. Consequência: a ligação (tblpessoamidia) sai com a pessoa, inclusive a assinatura do rosto, e a midia fica na lixeira sem dono até o agendamento apagar em 30 dias. Na lixeira ela aparece como de pessoa excluída, com o Restaurar desabilitado e o motivo.

Decidido em 12/12/2026: a tela de lixeira não precisa de prévia.

Decidido em 12/12/2026: o Adicionar foto abre direto a câmera (a webcam no computador; no celular, de preferência a de trás) numa janela com Tirar, Trocar de câmera quando houver mais de uma e o botão Carregar foto, que abre a escolha de arquivo. Sem câmera no aparelho (ou sem o navegador liberar), vai direto para o arquivo. A foto tirada ou carregada passa pelo mesmo editor de cortar e girar. É o MgCamera, em @components/midia, que a TASK-313 aproveita para o rosto.

Decidido em 12/12/2026: no editor, os botões de girar continuam virando 90° e uma barra de endireitar acerta o ângulo grau a grau, de -45° a +45°.

Decidido em 12/12/2026: a lixeira de fotos é uma grade de cards com as fotos. O clique abre uma janela com a foto maior, os detalhes (pessoa, tipo, tamanho, incluída e excluída em/por, quando apaga de vez) e as ações Ir para a pessoa, Restaurar e Eliminar. Eliminar apaga de vez na hora, sem esperar os 30 dias, com confirmação; só o Administrador.

Decidido em 12/12/2026 (muda o escopo): o rosto com a Human e o termo da LGPD passam da TASK-313 para esta task. A TASK-313 fica com o reconhecimento no ponto e a foto da batida, e usa o components/midia/rosto.js daqui. A AC #9 (produto, marca, hierarquia) fica para depois.

Feito em 12/12/2026, escolhas de implementação sem pergunta (o Fábio estava fora):
- O termo também abre pelo botão no título do card Fotos (ícone de política), para ver, tirar o PDF e retirar. Só aparece para pessoa física.
- Pessoa física sem CPF: o termo recusa com 'Cadastre o CPF da pessoa antes do termo.'
- Retirar o consentimento zera o rosto de todas as fotos da pessoa, inclusive as da lixeira, para nenhuma voltar como rosto ao ser restaurada.
- Girar ou cortar uma foto de rosto: se a foto nova não tem um rosto só (a Human não acha rosto de lado, por exemplo), ela é salva assim mesmo e deixa de ser rosto, com o aviso.
- Human 3.3.6, com os modelos do jsdelivr na mesma versão; o modelorosto gravado é human-faceres-3.3.6. Trocar a versão obriga a marcar os rostos de novo.
- O quadro de assinar dos cientes foi para @components (MgQuadroAssinatura) para servir ao termo.
- O texto do termo é guardado sem negrito e com a data por extenso; a primeira linha é o título.
<!-- SECTION:NOTES:END -->
