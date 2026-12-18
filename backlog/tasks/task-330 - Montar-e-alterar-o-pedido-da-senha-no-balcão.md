---
id: TASK-330
title: Montar e alterar o pedido da senha no balcão
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-17 19:49'
updated_date: '2026-12-18 03:21'
labels:
  - negocios
dependencies:
  - TASK-324
priority: low
type: feature
ordinal: 341000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
O colaborador do balcão de cópias abre, a partir da senha no PDV, o mesmo passo a passo do pedido pelo celular (app atendimento) para montar o pedido do zero ou alterar o que o cliente mandou, inclusive reabrindo a montagem de fotos já enviada.

Decisões (17/12/2026, com o Fábio):
- Pela senha (não pela comanda): senha do papel do totem sem pedido, pedido do WhatsApp sem arquivo, ou senha com pedido.
- O botão fica junto dos trabalhos no atendimento da senha: Alterar pedido (ícone em cima dos cards) ou, na senha vazia, Montar pedido no aviso de vazio. Abre numa aba nova; ao salvar, a aba fecha e o card da senha mostra o pedido novo.
- Permissão: o botão do PDV (rota com X-Pdv) pede ao servidor uma chave da senha que vale 4 horas; o app atendimento manda a chave e o login. O uuid do PDV não sai do negocios.
- Reabrir a montagem já enviada, também a do cliente: o servidor passa a guardar as fotos (a maior que o necessário para um A3 inteiro a 300 dpi sobe reduzida, ~5000 px; as outras como vieram), o estado das folhas e o PDF inteiro do Só algumas. As fotos sobem em segundo plano enquanto o cliente monta.
- Senha com negócio não cancelado recusa a alteração do pedido; só senha em aberto (Pronta e Atendida passam antes pelo Desfazer pronto e pelo Reabrir).
- O colaborador não preenche nada no passo a passo: nome, celular, CPF/CNPJ e observação do atendimento ficam no card do cliente no PDV (uma tela só), alteráveis enquanto a senha não for cancelada, sem mexer no negócio.
- Limites iguais aos do cliente: até 100 cópias e 16 MB por arquivo.
- Atender sem senha: o colaborador cria no balcão uma senha da fila normal já em atendimento, sem papel.
- Observações: a do cliente (Confira o pedido) e a do atendimento (interna, só no PDV e na listagem).
- O pedido vazio criado no PDV recebe os arquivos que o cliente manda pelo QR do papel.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 No atendimento da senha do PDV, junto dos trabalhos: Alterar pedido em cima dos cards e, na senha vazia (papel do totem ou WhatsApp), Montar pedido no aviso de vazio; abre o mesmo passo a passo do app atendimento numa aba nova e, ao salvar, a aba fecha e o card mostra o pedido novo
- [x] #2 Na senha vazia o passo a passo começa do zero (Fotos ou PDFs); no pedido que existe abre no Confira o pedido, e o Alterar de cada card refaz as etapas dele
- [x] #3 A montagem já enviada, também a do cliente, reabre como estava (folhas, layouts, enquadramento) e o PDF do Só algumas reabre com as páginas marcadas
- [x] #4 O celular do cliente sobe as fotos da montagem em segundo plano enquanto monta (a maior que o necessário para um A3 a 300 dpi sobe reduzida, já de pé); o Enviar espera o que faltar, com o progresso; a rotina diária apaga as fotos junto com os arquivos
- [x] #5 Montagem enviada antes desta mudança ou de outra versão não reabre: o Alterar dela fica desabilitado com o motivo; as opções e o tirar continuam
- [x] #6 Só entra quem saiu do PDV de cópias e está logado: o PDV pede ao servidor uma chave da senha que vale 4 horas
- [x] #7 Senha com negócio não cancelado, pronta, atendida, cancelada ou de retirada não altera o pedido: o botão fica desabilitado com o motivo
- [x] #8 Limites iguais aos do cliente (100 cópias, 16 MB); a fila e o preferencial são os da senha
- [x] #9 No passo a passo do colaborador não há dados do cliente: não lembra nome e celular, não guarda Meus pedidos no computador e o rascunho é por senha
- [x] #10 Atender sem senha: na fila, o colaborador cria uma senha da fila normal já em atendimento com ele, sem papel, com nome, celular, CPF/CNPJ e observação opcionais
- [x] #11 Observação do cliente no Confira o pedido: aparece na página do pedido dele, no PDV e na listagem
- [x] #12 Observação do atendimento: só o colaborador escreve, no PDV; aparece no PDV e na listagem, nunca para o cliente
- [x] #13 Nome, celular, CPF/CNPJ e observação do atendimento se alteram no card do cliente da senha enquanto ela não for cancelada, sem mexer no negócio; na senha sem pedido, salvar cria o pedido vazio
- [x] #14 O Mandar os arquivos do papel enche o pedido vazio: arquivos e observação do cliente entram, nome e celular só onde estavam em branco; pedido com arquivo continua recusando
- [x] #15 As fotos têm um limite próprio de envios por minuto, que aguenta vários clientes montando no wi-fi da loja
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementado em 17/12/2026.

**Banco** — `api/database/atendimento_balcao.sql` (já rodou no dev):
- `tblatendimentopedido`: `nome` e `celular` opcionais; `observacoes` (do cliente) e `observacoesatendimento` (da loja).
- `tblatendimentopedidoarquivo`: `codatendimentopedidoarquivooriginal` + `selecao` (o PDF inteiro do Só algumas), `montagem` (jsonb: versão, folha e estado das folhas) e `ordem`. Sem a ordem, um arquivo que o balcão subiu de novo no meio da lista ia para o fim.
- `tblatendimentopedidofoto` (nova): as fotos da montagem, com a chave do estado e a ordem.

**API** (`Mg\Atendimento`):
- Rotas `POST publico/setor/{codsetor}/foto` (throttle próprio de 600 por minuto, `atendimento-foto`); `POST balcao` (Atender sem senha); `PUT senha/{cod}/cliente`; `POST senha/{cod}/balcao` (a chave de 4 horas, assinada com o app.key).
- No app Atendimento, com login e o cabeçalho `X-Atendimento-Chave`: `GET`/`PUT balcao/{cod}` e `POST balcao/{cod}/orcamento`; a foto se baixa pela rota assinada `pedido/foto/{cod}`.
- O PUT confere a versão dos arquivos (md5 de cod@alteracao): se mudou desde que abriu, devolve 409.
- O pedido vazio (sem arquivo) não aparece na página pública da senha, e o Mandar os arquivos enche ele.
- O detalhe ganhou `senha.motivopedido` e `pedido.balcao`: o pedido aberto pelo PDV nasce com usuário, e o histórico mostra "Pedido aberto no balcão".
- A rotina diária apaga a foto que ficou sem montagem há 24 h e a da montagem apagada; o PDF inteiro fica enquanto algum arquivo de pedido usa ele.

**Front:**
- No atendimento, `SetorPage` responde também em `/balcao/:codatendimentosenha`. A chave vem no `#` e fica no sessionStorage, e o rascunho é por senha (`b{cod}`).
- `reduzirFoto` (`@components/montagem/imagens.js`) leva a foto ao A3 a 300 dpi.
- No negocios: `AtendimentoPage` (Alterar pedido e Montar pedido, card do cliente, observações), `DialogClienteBalcao` (criar e editar), o `person_add` do `FilaRightDrawer` e a linha de observações na listagem.

**AC #5:** o Alterar da montagem antiga não fica desabilitado. Ele abre só as opções, com o aviso "Estas folhas foram montadas antes: dá para mudar só as opções…", porque é por ele que se chega às opções. O tirar continua.

**Testes (17/12):**
- Roteiro de API ponta a ponta: 97 verificações, numa transação desfeita, com o disco do atendimento falso.
- Navegador headless, com fabio e o PDV 514 posto no setor 2 só durante o teste:
  - o cliente monta 3 fotos (uma de 24 MP subiu reduzida) e manda um PDF em Só algumas pela senha do papel;
  - o balcão reabre a montagem e o Só algumas, põe uma foto na vaga vazia, troca as páginas e salva;
  - recarregar a aba volta ao rascunho;
  - o PDV abre a aba, que fecha sozinha ao salvar e o card mostra o valor novo;
  - card do cliente, Atender sem senha, Montar pedido na senha nova, montagem antiga (só opções);
  - sem login, sem chave e com token vencido mostram o aviso.
- Achado e corrigido no teste: a conta do passo a passo do balcão usava a rota pública, que recusa os arquivos que já são do pedido. Agora ela usa a rota própria `balcao/{cod}/orcamento`.
- Os dados de teste foram apagados no fim.

No redesenho da tela da TASK-331 (17/12), o Alterar pedido saiu de cima dos cards e foi para o card do Cliente, ao lado do lápis.
<!-- SECTION:NOTES:END -->
