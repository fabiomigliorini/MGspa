---
id: TASK-331
title: Linha do tempo do atendimento da senha
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-18 00:21'
updated_date: '2026-12-18 03:21'
labels:
  - negocios
dependencies: []
priority: low
type: feature
ordinal: 342000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
A tela do atendimento da senha no PDV (negocios/src/pages/AtendimentoPage.vue) junta o status, o card Histórico e a barra de botões numa linha do tempo clicável: Na fila → Em atendimento → Pago → Serviço pronto → Entregue. Clicar na etapa muda o status. O cliente vê a mesma linha do tempo no app Atendimento, só para ler.

O histórico vai para uma tabela à parte (tblatendimentoevento), gravado na ordem em que acontece; as colunas da senha continuam sendo o estado atual, que a fila e as metas leem. A senha pode ter vários negócios (o cancelado, o duplicado): tblatendimentosenhanegocio no lugar de tblatendimentosenha.codnegocio.

A senha de retirada (R) tem linha do tempo própria e se liga à do serviço por codatendimentosenhaorigem: no totem pelo final do celular, no PDV pelo atendente ao chamar, e no celular pelo "Já estou na loja", que já existe.

Plano discutido com o Fábio em 17/12/2026; esboço em imagens no chat.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 A tela do atendimento no PDV mostra a linha do tempo Na fila → Em atendimento → Pago → Serviço pronto → Entregue no lugar do card Histórico e da barra de botões; os cards de resumo e o do Cliente continuam
- [x] #2 Clicar na etapa muda o status: avançar é direto, voltar pede confirmação, e a hora da etapa é a do clique, nunca editada à mão
- [x] #3 Clicar em Na fila abre a escolha entre Não veio (pega a fila de novo, a espera recomeça) e Devolver (volta para o topo da fila)
- [x] #4 Pago mostra os negócios ligados com o link (o cancelado riscado); sem negócio, clicar na etapa cria o negócio
- [x] #5 Entregue só com pelo menos um negócio fechado e nenhum aberto; senão fica desabilitado com o motivo Feche ou cancele o negócio #…
- [x] #6 Cancelar continua como botão avulso, no cabeçalho
- [x] #7 A senha pode ter vários negócios (tblatendimentosenhanegocio no lugar de tblatendimentosenha.codnegocio) e duplicar o negócio leva a ligação junto
- [x] #8 O histórico grava em tblatendimentoevento os status e as alterações (pedido alterado no balcão, arquivos do cliente, dados do cliente) na ordem em que acontecem, com hora, usuário, PDV e negócio; gerar, fechar e cancelar o negócio também gravam
- [x] #9 O .sql cria os eventos dos atendimentos que já existem a partir das colunas da senha e do negócio
- [x] #10 Atendida vira Entregue em todo lugar da tela: fila, listagem, filtro, mensagens e página do cliente
- [x] #11 O cliente vê a mesma linha do tempo, só para ler, na página da senha e na do pedido, sem quem fez e sem o número do negócio
- [x] #12 A senha de retirada tem linha do tempo própria (Na fila → Em atendimento → Entregue) com Veio buscar: senha N012, onde o atendente liga a R que nasceu solta a um serviço pronto do setor
- [x] #13 O Entregue da retirada entrega as duas senhas juntas, desde que o negócio do serviço esteja fechado; na linha do serviço o Entregue mostra pela R015
- [x] #14 No totem, a retirada pede o final do celular e mostra os serviços prontos com nome e valor para o cliente escolher; sem resultado a R nasce solta
- [x] #15 O pedido feito fora da loja mostra o evento Pedido enviado, e tocar em Em atendimento é o Adiantar, com confirmação
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementado em 17/12/2026.

Banco: api/database/atendimento_linha_do_tempo.sql (já rodou no dev). Cria tblatendimentosenhanegocio (N:N, migra e derruba tblatendimentosenha.codnegocio) e tblatendimentoevento (evento, senha e/ou pedido, PDV, negócio; criacao/codusuariocriacao = hora e quem fez). Preenche os eventos dos atendimentos que já existem a partir das colunas.

API:
- AtendimentoEventoService: registrar(), negocioMudou() (chamado no updated do Negocio: fechar, cancelar, reabrir) e linha() (as etapas com os eventos encaixados; versão do cliente sem quem fez e sem número do negócio).
- AtendimentoSenhaService: cada ação grava o evento; exigirCobrada pela N:N; ligarNegocio aceita codnegocioorigem (duplicado); ligarOrigem (PUT senha/{id}/origem); prontosPeloCelular (GET totem/prontos, 4 dígitos, nome abreviado + valor).
- Detalhe da listagem e páginas públicas da senha e do pedido devolvem a linha.

Front:
- negocios/AtendimentoPage: LinhaDoTempo no lugar do Histórico e da barra; dialogs Volta (Não veio / Devolver) e Veio buscar (retirada).
- negocios/IndexPage: Duplicar liga a cópia às senhas do original.
- negocios/TotemPage: Vim buscar com teclado dos 4 últimos números do celular; lista sempre, mesmo com um; sem resultado, "Não deixei celular" ou "O meu não está aqui", a T sai solta.
- atendimento/LinhaDoTempo (q-timeline) na SenhaPage e na PedidoPage.

Como testar:
1. Totem (PDV do xerox, /totem): pegar senha Normal; no PDV, tocar Em atendimento, depois Pago (gera o negócio), fechar o negócio, Serviço pronto, Entregue. Conferir horas e eventos.
2. Na fila com a senha em atendimento: Não veio e Devolver.
3. Entregue com negócio aberto: desabilitado com "Feche ou cancele o negócio #…". Duplicar um negócio da senha: a cópia aparece em Pago.
4. Pedido pelo celular com celular; marcar pronto; no totem, Vim buscar com os 4 últimos números, escolher o nome. No PDV, a T mostra Veio buscar; o Entregue da T entrega as duas.
5. Página da senha/pedido no celular: a mesma linha do tempo, só leitura.

Testes de 17/12/2026 (a pedido do Fábio):
- API, numa transação desfeita: 64 verificações (eventos de cada ação, cobrança, duplicado, Vim buscar, T ligada e solta, Entregue pela T, linha do PDV e do cliente, páginas públicas, adiantar/voltar, WhatsApp). A única "falha" foi do próprio teste (formato da listagem).
- Telas no dev (PDV 514 no setor 2 e totem ligado só durante o teste, depois voltou a 1/false): 29 prints do PDV, totem e celular do cliente. Dados de teste apagados no fim.
- Bugs achados e corrigidos: pedido sem senha (fora da loja, ou adiantado e devolvido) ficava com a linha do tempo vazia; o "pela T" do Entregue podia apontar a T de uma entrega anterior; a linha entre as etapas passava por cima do círculo; card Cliente vazio ("No balcão") na retirada solta; no celular, as etapas que faltam agora ficam cinza.

Redesenho de 17/12/2026, depois do mockup aprovado pelo Fábio:
- O passado é dinâmico: cada evento vira um ponto, na ordem em que aconteceu, e o status pode repetir (Na fila → Em atendimento → Na fila → Em atendimento…). Só as etapas que faltam ficam fixas, em cinza, no fim.
- O ponto de status mostra o nome em negrito e, embaixo, a hora, o que houve e quem fez (o PDV no tooltip). Alteração (pedido, cliente, arquivos) é um ponto pequeno, uma linha só.
- A etapa que falta traz o botão do próximo passo (Chamar, Adiantar, Gerar negócio, Abrir negócio #…, Marcar pronto, Entregar) ou o motivo em cinza; o mesmo motivo não se repete na etapa de baixo.
- Desfazer fica no último status: Voltar para a fila (abre Não veio / Devolver), Assumir, Desfazer pronto, Reabrir.
- API: AtendimentoEventoService::linha() devolve os pontos (situacao, evento, falta) em vez das etapas fixas; pedido fora da loja começa em Fora da loja ("Pedido enviado" para o cliente). As etapas que faltam são as do caminho fixo, da etapa atual até o fim; no pedido pelo celular, Fora da loja ocupa o lugar do Na fila.
- Tela do PDV: a linha do tempo numa coluna (col-md-4) e, ao lado (col-md-8), o card do Cliente com o Alterar pedido junto do lápis e os trabalhos 2 por linha.
- Card do trabalho no estilo do card do Quasar: a prévia em cima, o botão redondo com o número de cópias (1 cópia azul, mais de uma vermelho) que abre o arquivo para imprimir, nome, páginas, papel e cor, a conta, e no rodapé a troca de página e o total.
- No celular do cliente, a mesma linha: hora à esquerda, os pontos e as etapas que faltam em cinza.
<!-- SECTION:NOTES:END -->
