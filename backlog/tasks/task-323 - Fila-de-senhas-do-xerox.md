---
id: TASK-323
title: Fila de senhas do xerox
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-15 03:17'
updated_date: '2026-12-15 23:29'
labels:
  - negocios
dependencies: []
priority: medium
type: feature
ordinal: 334000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: discussão entre dois clientes no xerox pela ordem de atendimento (semana de 14/12/2026). Fase 1 de 3 das senhas do xerox.

Decisões (14/12/2026):
- Filas: preferencial, rápido, normal e retirada. O totem emite preferencial e normal, e a retirada pelo botão Vim buscar (15/12); o rápido nasce na fase 2 (só pelo QR).
- Ordem de chamada: cada fila tem uma meta de espera em minutos (ex.: preferencial 5, rápido 10, normal 20, retirada 2) e é chamada a que está mais perto de estourar a meta (espera ÷ meta). É como o Qmatic, que usa nível de serviço, e o balanceamento do Novo SGA (espera × peso).
- Totem: tablet na entrada com a página do totem em tela cheia; a senha sai na impressora térmica pelo MGprint.
- Chamada: sem TV; o atendente fala a senha.
- Atendente: tela própria da fila dentro do PDV do xerox, com a fila e o serviço, que facilite gerar o negócio.
- Cliente que não aparece: o botão Não veio devolve a senha chamada para a Fila, na mesma fila e com a espera contando de agora (15/12; antes ela ficava como chamada).
- Metas de espera no .env da API, as mesmas para os 4 xerox, sem tela de configuração.
- A senha não vence no fim do dia (15/12: o corte do dia veio embutido nas opções que o Claude ofereceu em 14/12, não foi pedido): fica na fila até ser atendida ou cancelada. A numeração é contínua e nunca recomeça (ex.: N1523), para não repetir número no histórico.
- Toda senha emitida aparece na tela do totem por alguns segundos, com um QR que abre a vez dela no celular, tenha saído o papel ou não. O MGprint não confirma a impressão (a API publica no Ably e não recebe retorno), então o sistema não sabe se acabou o papel ou se o computador está desligado.
- Fim da senha: o botão 'Atendida' encerra a senha. 'Gerar negócio' só gera o negócio amarrado à senha (cada botão faz uma coisa).
- Totem: segue o modelo do aparelho do Ponto (TASK-313). É um PDV cadastrado, em modo quiosque e sem ninguém logado; o setor dele diz de qual xerox é a fila, e a impressora dele é a térmica da senha.
- Página do cliente (QR): fica num app Quasar novo e público, num endereço próprio (ex.: xerox.mgpapelaria.com.br), separado do PDV, sem login e sem dispositivo. Nesta fase ele mostra a vez da senha; na TASK-324 recebe o passo a passo do pedido.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 O botão Pronto da senha no totem mostra os segundos que faltam para fechar sozinho
- [x] #2 O totem só abre em setor com fila: no setor sem fila a tela avisa e não emite senha nem mostra o QR do pedido
- [x] #3 A fila e o detalhe do atendimento são a mesma tela e o mesmo endereço. No painel da esquerda, o que está nas mãos da loja: Eu atendo, Outros atendem, Prontos (esperando o cliente buscar) e as Últimas (as 5 encerradas por último). No painel da direita, o cabeçalho (setor, listagem, atualizar, WhatsApp), quem espera por fila (com a meta, na ordem do peso; o ícone diz preferencial, normal, rápido ou retirada), os fora da loja e os números do dia. No meio, um atendimento por vez: o clicado no painel ou, sem clique, o meu mais antigo e depois a próxima da Fila
- [x] #4 Sem Chamar próxima: o clique na senha da Fila só mostra o serviço no meio, com Atender e Cancelar; Atender chama aquela; a primeira leva o selo próxima
- [x] #5 Listagem de atendimentos com os filtros no painel lateral (pedido ou senha, situação, fila, período, setor, atendente, cliente); cada linha é um atendimento: senha do balcão, senha do celular ou pedido que não chegou
- [x] #6 No detalhe do atendimento, Reabrir a senha atendida e Desfazer o cancelamento
- [x] #7 Senha pelo WhatsApp: o atendente guarda o lugar na fila só com nome e celular e copia a mensagem com o link para o cliente acompanhar
- [x] #8 Não veio: o atendente devolve para a Fila a senha chamada cujo cliente não apareceu; ela volta na mesma fila, com a espera contando de agora
- [x] #9 O totem ganha o botão Vim buscar, que emite senha da fila de retirada para quem vem buscar o pedido pronto
- [x] #10 A senha não vence no fim do dia: a fila e os Prontos mostram o que não foi atendido nem cancelado, de qualquer dia
- [x] #11 A senha da Fila tem o Cancelar na barra do atendimento (não na linha do painel), para a de quem foi embora e não volta
- [x] #12 Em Outros atendem, o clique mostra o card do colega no meio, com Assumir atendimento, que passa o atendimento para Eu atendo de quem clicou
- [x] #13 O clique duplo no painel faz a ação do grupo: Atender na Fila, Assumir atendimento em Outros atendem, Adiantar no fora da loja e Atendida nos Prontos
- [x] #14 A barra do atendimento tem sempre os mesmos sete botões, no tamanho padrão das telas do colaborador: Cancelar ou Desfazer cancelamento; Atender, Assumir atendimento ou Adiantar; Não veio; Devolver à fila; Gerar negócio; Pronto ou Desfazer pronto; Atendida ou Reabrir. O que não vale agora fica desabilitado, com o motivo ao passar o mouse
- [x] #15 Toda operação tem como ser desfeita: Devolver à fila (no mesmo lugar; o pedido adiantado volta para fora da loja), Desfazer pronto (recusa se o cliente já tirou a senha de retirada), Reabrir e Desfazer cancelamento
- [x] #16 Gerar negócio também no Pronto, e de novo quando o negócio gerado foi cancelado
- [x] #17 Cada trabalho do pedido num card, com a prévia do arquivo (o PDF página a página ou a imagem), o que fazer (papel, cor, frente e verso, cópias, acabamento) e a conta do preço item a item
- [x] #18 Nenhuma operação troca o atendimento do meio, nunca pula para a próxima senha: o mesmo segue na tela com o desfazer na barra (a atendida e a cancelada vão para as Últimas)
- [x] #19 Atendida só com o negócio da senha fechado (cobrado); a senha de retirada não tem negócio, e a que encerra junto o serviço pronto exige o negócio dele. Sem isso a Atendida fica desabilitada com o motivo
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementado em 15/12/2026 (na árvore, sem commit).

Banco: api/database/atendimento_senha.sql (já rodou no dev): tblpdv.totem e tblatendimentosenha (setor, fila, número contínuo por setor e fila, token do QR, emissão, chamada, atendida, negócio).

API (api/app/Mg/Atendimento): AtendimentoSenhaService (emitir com pg_advisory_xact_lock por setor, ordem espera ÷ meta, chamar, atender, ligar negócio, fila, página pública, PDF de 80 mm com QR) e AtendimentoController. Rotas em v1/atendimento: totem e totem/senha (middleware pdv, sem login), fila, fila/chamada, senha/{id}/atendida e senha/{id}/negocio (pdv + login), senha/{id}/termica (assinada, para o MGprint) e publico/senha/{token} (sem login, throttle). Metas no .env: ATENDIMENTO_META_PREFERENCIAL/RAPIDO/NORMAL/RETIRADA (5/10/20/2) e ATENDIMENTO_URL (config/mg.php). Só o Administrador liga o totem no dispositivo (como o ponto). A impressora do totem tem que ser térmica: etiqueta ou A5 não imprime e a senha sai só na tela.

Negócios: /totem (QuiosqueLayout, como o /ponto), /fila no menu Ponto de Venda (Fila de Senhas), store atendimento.js, toggle "Totem de senhas do atendimento" no diálogo do dispositivo (só Administrador). Gerar negócio reaproveita o negócio vazio do PDV, sincroniza para ter o código e amarra à senha.

App novo atendimento/ (público, porta 8089, container atendimento, .env symlink para o do negocios): /senha/:token mostra a vez, Sua vez, concluído, expirada e senha não encontrada; atualiza a cada 10 s. Entrou no build-all.sh e no deploy.sh.

Testes de 15/12 (dev): roteiro de API com rollback, 38 conferências ok. Tela no Chrome headless com o PDV 514 virando totem só durante o teste: totem emite N001/P001/N002 com senha e QR na tela e fecha sozinho em 20 s; fila lista na ordem, Chamar próxima, Gerar negócio abre o negócio e amarra, link do negócio na chamada, Atendida; página pública mostra a vez, Sua vez, concluído e não encontrada. Dados do teste apagados e o PDV 514 voltou a totem desligado.

Como testar: 1) no dispositivo que vai ser o totem, como Administrador, ligar "Totem de senhas do atendimento" no diálogo do dispositivo (setor = o xerox; impressora = a térmica); 2) abrir /totem nele e tocar Preferencial ou Normal; 3) no PDV do xerox (mesmo setor), menu Ponto de Venda > Fila de Senhas: Chamar próxima, Gerar negócio, Atendida; 4) ler o QR no celular. O endereço atendimento-dev.mgpapelaria.com.br precisa resolver para o servidor de dev (DNS interno).

Segunda rodada de testes (15/12), corrigido:
- O limite de consultas por IP (throttle) era um contador só para todas as rotas sem prefixo: os celulares acompanhando a senha no wi-fi da loja gastavam o limite do totem e o da batida do ponto. Cada grupo do atendimento tem o seu contador agora (atendimento-totem, atendimento-leitura, atendimento-escrita); a página da senha subiu de 60 para 120 por minuto, como as leituras do pedido.
- Atendida e Gerar negócio pegam a trava do setor e releem a senha (corrida com o cancelamento do pedido e com dois PDVs gerando o negócio da mesma senha); o negócio tem que ser do próprio PDV.
- Senha chamada num dia e não atendida aparecia como "Sua vez!" para sempre: de outro dia é expirada.
- Fila, totem e páginas do celular: a tela que sai no meio de uma consulta não agenda a próxima (o Gerar negócio navegava e a fila seguia consultando em segundo plano). A resposta velha da fila não cobre a de Atendida/Chamar.
- Totem em tablet de 7" deitado (1024 x 600): tudo menor em tela baixa, cabe sem rolar (testado 800x1280, 600x1024, 1280x800).
- Concorrência: 20 senhas pedidas ao mesmo tempo saíram numeradas sem repetir.
Testes: API 40 ok, tela 17 ok.

15/12 — Pronto do totem mostra a contagem (Pronto (20) … (1)) e fecha sozinho no zero; roteiro de tela da fase 1: 18 ok.

15/12 — a senha fica 5 s na tela (era 20 s), com a contagem no Pronto.

15/12 — exigirTotem recusa (422) o PDV cujo setor não tem tblsetor.indicadorfila; GET totem devolve fila=false e a TotemPage mostra 'O setor X não tem fila de senhas'. Roteiro de API: 43 ok.
<!-- SECTION:NOTES:END -->
