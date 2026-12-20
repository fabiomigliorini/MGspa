---
id: TASK-343
title: Juntar senha e pedido do atendimento numa tabela só
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-20 08:59'
updated_date: '2026-12-20 21:42'
labels:
  - negocios
dependencies: []
priority: low
type: chore
ordinal: 354000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
O atendimento do xerox está guardado em duas tabelas: a tblatendimentosenha (a vez na fila: fila, número, chamada, pronto, entregue, cancelada) e a tblatendimentopedido (o que o cliente pediu: nome, celular, arquivos, valor, observações), ligadas pela tblatendimentopedido.codatendimentosenha. Na tela o atendimento tem dois números (a senha e o nº do pedido), a listagem junta as duas tabelas com union, o cancelamento e o token estão nas duas e o tblatendimentoevento aponta para as duas.

Primeiro passo, antes de mexer em código: o modelo ER de como está e de como ficaria, os casos do atendimento conferidos no modelo novo e a avaliação se faz sentido juntar. Origem: conversa de 19/12/2026 sobre o filtro de cliente da listagem de atendimentos.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Modelo ER de como está e de como ficaria
- [x] #2 Cada caso do atendimento conferido no modelo novo
- [x] #3 Avaliação se faz sentido juntar, para o Fábio decidir
- [x] #4 Banco com a tabela única no dev (sql em api/database)
- [x] #5 api trabalhando na tabela única
- [x] #6 negocios mostrando o Atendimento # (fila, tela do atendimento, listagem e card do negócio)
- [x] #7 Página única do cliente no app atendimento, com o esboço aprovado antes de codar
- [x] #8 Pedido adiantado pela senha do papel vai para a fila rápida quando couber (até 50 páginas, sem acabamento), sem perder a espera
- [x] #9 Operador zera o contador de uma fila na tela da fila do PDV
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
## Análise (20/12/2026)

Diagramas em Mermaid abaixo. A senha e o pedido são 1 para 1: o índice único
`uk_tblatendimentopedido_codatendimentosenha` garante no máximo um pedido por senha, e o pedido
aponta uma senha por vez. Nos dados do dev (31 pares), o cancelamento e o preferencial batem
100% entre as duas tabelas (20 cancelados nas duas, 11 em nenhuma; `preferencial` = `fila =
'preferencial'` em todos). A `chegada` só difere da `emissao` no WhatsApp e no adiantado: ela fica.

### Como está

```mermaid
erDiagram
  tblatendimentosenha ||--o| tblatendimentopedido : "codatendimentosenha (0..1 : 0..1)"
  tblatendimentosenha ||--o{ tblatendimentosenha : "codatendimentosenhaorigem (retirada)"
  tblatendimentopedido ||--o{ tblatendimentopedidoarquivo : codatendimentopedido
  tblatendimentopedidoarquivo ||--o{ tblatendimentopedidofoto : codatendimentopedidoarquivo
  tblatendimentosenha ||--o{ tblatendimentosenhanegocio : codatendimentosenha
  tblnegocio ||--o{ tblatendimentosenhanegocio : codnegocio
  tblatendimentosenha ||--o{ tblatendimentoevento : codatendimentosenha
  tblatendimentopedido ||--o{ tblatendimentoevento : codatendimentopedido
  tblatendimentosenha {
    bigint codatendimentosenha PK
    bigint codsetor "repetido"
    varchar fila
    bigint numero
    uuid token "QR do papel"
    bigint codpdv "o totem"
    timestamp emissao
    timestamp retorno
    timestamp chamada
    timestamp pronto
    timestamp atendida
    timestamp cancelada "repetido"
    bigint codatendimentosenhaorigem
  }
  tblatendimentopedido {
    bigint codatendimentopedido PK
    bigint codatendimentosenha "vazio = fora da loja"
    bigint codsetor "repetido"
    uuid token "link do celular"
    varchar nome
    varchar celular
    varchar cnpj
    boolean fisica
    boolean preferencial "= fila preferencial"
    boolean indicadorwhatsapp
    integer paginas
    numeric valor
    timestamp chegada
    timestamp cancelado "repetido"
    varchar observacoes
    varchar observacoesatendimento
  }
```

### Como ficaria

```mermaid
erDiagram
  tblatendimento ||--o{ tblatendimento : "codatendimentoorigem (retirada)"
  tblatendimento ||--o{ tblatendimentoarquivo : codatendimento
  tblatendimentoarquivo ||--o{ tblatendimentofoto : codatendimentoarquivo
  tblatendimento ||--o{ tblatendimentonegocio : codatendimento
  tblnegocio ||--o{ tblatendimentonegocio : codnegocio
  tblatendimento ||--o{ tblatendimentoevento : codatendimento
  tblatendimento {
    bigint codatendimento PK
    bigint codsetor
    uuid token "um so: papel e celular"
    varchar fila "gravada no envio"
    bigint numero "vazio = fora da loja"
    bigint codpdv "o totem"
    timestamp emissao "entrou na fila"
    timestamp retorno
    timestamp chegada
    timestamp chamada
    timestamp pronto
    timestamp atendida
    timestamp cancelada "uma so"
    bigint codatendimentoorigem
    varchar nome
    varchar celular
    varchar cnpj
    boolean fisica
    boolean indicadorwhatsapp
    integer paginas
    numeric valor
    varchar observacoes
    varchar observacoesatendimento
  }
```

Saem: a `tblatendimentopedido` inteira, a ligação `tblatendimentopedido.codatendimentosenha`, o
segundo token, o segundo cancelamento, o `preferencial` (fica na `fila`, gravada no envio) e o
`tblatendimentoevento.codatendimentopedido`. As filhas trocam o nome e a chave
(`tblatendimentoarquivo`, `tblatendimentofoto`, `tblatendimentonegocio`), sem mudar colunas.

### Os casos

| # | Caso | Hoje | Numa tabela só |
|---|------|------|----------------|
| 1 | Totem: senha preferencial ou normal | senha sem pedido | linha com fila, número e emissão, sem nome |
| 2 | Totem: Vim buscar, ligada ao pronto | senha de retirada com origem | igual (codatendimentoorigem) |
| 3 | Retirada solta, ligada no Veio buscar | senha de retirada sem origem | igual |
| 4 | Pedido pelo celular, fora da loja | pedido sem senha | linha sem número |
| 5 | Pedido pelo QR do totem ou "estou na loja" no envio | pedido + senha criada na hora | uma linha já com número |
| 6 | Já estou na loja | cria a senha e liga no pedido | grava número, emissão e chegada |
| 7 | Cliente manda os arquivos pela página do papel | pedido novo ligado à senha, ou enche o "pedido vazio" | grava na mesma linha; o "pedido vazio" acaba |
| 8 | Card do cliente no PDV | senha sem pedido ganha o "pedido vazio" | grava na linha |
| 9 | Balcão monta ou altera o pedido | cria o pedido na senha ou altera | grava na linha |
| 10 | Atender sem senha | senha chamada + pedido vazio | uma linha já chamada |
| 11 | WhatsApp | pedido + senha normal | uma linha, normal, com número |
| 12 | Adiantar | cria senha chamada e liga | grava número e chamada |
| 13 | Devolver à fila do adiantado | apaga a senha; o evento perde a senha | limpa número, emissão e chamada; a história fica na linha |
| 14 | Chamar, Não veio, Devolver, Assumir, Pronto, Desfazer pronto, Entregue, Reabrir | só a senha | igual |
| 15 | Entregue pela retirada (entrega o pronto junto) | pela origem | igual |
| 16 | Cancelar (PDV ou cliente) | cancela as duas, em dois serviços | uma coluna |
| 17 | Desfazer cancelamento | dois caminhos (senha e pedido) | um |
| 18 | Gerar negócio, duplicado, cancelado | tblatendimentosenhanegocio | tblatendimentonegocio |
| 19 | Linha do tempo | eventos pela senha e pelo pedido | pela linha (a retirada, pela origem) |
| 20 | Listagem e filtros | union das duas; dois números (senha e pedido) | um select; um número |
| 21 | Página do cliente | duas: senha/{token} e pedido/{token} | uma |
| 22 | Vim buscar pelo final do celular | junta senha e pedido | uma tabela |
| 23 | Indicadores do dia (TASK-333) | senha + páginas do pedido | uma tabela |
| 24 | Rotina que apaga os arquivos | pela situação do pedido e da senha | pela linha |

Todos cabem. Nenhum caso tem senha com dois pedidos ao mesmo tempo, nem pedido com duas senhas.

### Pontos de atenção

- **fila do pedido fora da loja:** hoje sai na hora, do `preferencial` e do orçamento
  (`filaDoPedido`). Proposta: gravar a `fila` no envio e o `numero` só ao entrar na fila.
- **links já entregues:** o QR do papel abre pelo token da senha e o celular do cliente guarda o
  token do pedido. Na migração os dois têm que continuar abrindo.
- **número do pedido:** o cliente vê "Pedido #00000052". Mantendo o `codatendimentosenha` como
  `codatendimento`, o número dos pedidos antigos muda.
- **retirada:** continua uma linha própria (fila retirada, número T, origem), porque pode ser
  cancelada e tirada de novo.

### Custo

- api: o módulo `app/Mg/Atendimento` (13 arquivos, ~4.900 linhas), o `Negocio`, o
  `NegocioResource` e as rotas; os serviços da senha e do pedido chamam um ao outro (cancelar,
  desfazer cancelamento, situação, evento).
- negocios e atendimento: 41 usos de `codatendimentopedido` e 101 de `codatendimentosenha`.
- migração dos dados (juntar os pares, renumerar os pedidos sem senha, eventos e filhas).
- TASK-325 (Pedido do xerox pago por PIX antes de chegar) e TASK-327 (Pedido de foto revelada)
  são construídas em cima do pedido: juntar antes evita refazer.

### Avaliação

Faz sentido juntar. A separação não guarda nada que uma linha não guarde. Ela só produz cola: o
union da listagem, o "pedido vazio", o cancelamento duplo, o evento com duas chaves e a senha
apagada no Devolver do adiantado.

20/12/2026: o Fábio decidiu juntar as tabelas antes de seguir com a TASK-325.

Decisão (20/12): a fila do pedido de quem está fora da loja é gravada no envio; o número da senha só sai quando ele entra na fila. A coluna preferencial sai.

Decisão (20/12): onde hoje aparece 'Pedido #' passa a aparecer 'Atendimento #' com o código do atendimento (o mesmo da senha de hoje), no PDV, na listagem e na página do cliente. O filtro 'Nº do pedido' vira 'Nº do atendimento'.

Decisão (20/12): na migração, cada atendimento fica com o link que o cliente tem: a senha impressa no totem fica com o token do papel; pedido pelo celular, WhatsApp e adiantado ficam com o token do pedido. Só quebra o link do celular de quem tem o papel e mandou os arquivos pelo QR dele, que estiver aberto no dia; o papel continua abrindo.

Decisão (20/12): a página da senha e a do pedido viram uma página só do cliente, com a vez na fila, o pedido e a linha do tempo.

### Revisão do plano (20/12)

Furos achados na revisão, já resolvidos no plano:

- Chegada preenchida em tudo que nasce na loja (totem, sem senha, entrar na fila, retirada; na
  migração, `chegada = emissao` na senha sem pedido). Sem isso, o Devolver e o Desfazer chamada
  (`AtendimentoSenhaService` 340 e 369, `!chegada && !indicadorwhatsapp`) tratam a senha do totem
  como adiantado e apagam o número dela.
- Toda consulta da fila filtra `numero is not null`: aguardando, abertas, indicadores, contagem de
  atendidas, últimas e prontos pelo celular. Senão o pedido de quem está fora da loja aparece na
  fila sem número.
- "Pelo celular / no balcão" (`AtendimentoPedidoService` 1695) vinha do criador do pedido. Na linha
  única o criador da senha do totem é nulo; passa a vir do usuário do evento PEDIDO.
- Pedido antigo cuja senha foi cancelada e o pedido continuou valendo: migra como pedido fora da
  loja, e a senha cancelada vira uma linha própria.
- Negócio guardado no PDV (IndexedDB) traz os campos e o link antigos
  (`AtendimentoNegocio.vue`): o card aceita os dois até o cache renovar.
- Pedido guardado no celular do cliente (`localStorage`, `codatendimentopedido`): a página inicial
  aceita os dois.
- `/senha/{token}` e `/pedido/{token}` continuam abrindo, os dois na página única.
- Links assinados de download e da térmica: o caminho do arquivo não muda.
- `api/routes/api.php` e o banco do dev também estão sendo mexidos por outro chat (ponto e
  escala): conferir o git antes de cada passo e não encostar no que é dele.

Decisão (20/12): não existe indicador de "tem pedido". O atendimento mostra o que tem (arquivos,
páginas, nome, celular); se o cliente mandou os arquivos ou não, o atendente vê na hora de atender.
O card do negócio no PDV mostra "Atendimento #" e o nome quando houver, sem separar "pedido" de
"atendimento no balcão".

Linha do tempo: o "Fora da loja" deixa de vir do evento sem senha e passa a vir da ordem dos
eventos. O pedido enviado antes de o cliente ter chegado ou pego senha fica "Fora da loja", e o
Devolver do adiantado também ("Voltou para fora da loja"). A tela continua igual.

Decisão (20/12): esboço da página única aprovado. Em cima o setor e "Atendimento #… · desde …";
depois o cartão do momento (fora da loja com "Já estou na loja", a senha e a vez, ou cancelado), o
"Mandar os arquivos" de quem está na fila sem arquivos, a linha do tempo, o "Seu pedido" quando
tem arquivo, observação ou WhatsApp, e embaixo Cancelar, "Fazer outro pedido" e "Meus pedidos". O
Cancelar aparece para todo atendimento que ainda espera, inclusive a senha do papel do totem.

### Implementação (20/12)

- **Banco:** `api/database/atendimento_tabela_unica.sql`, já rodado no dev.
- **api:** `Atendimento`, `AtendimentoArquivo`, `AtendimentoFoto`, `AtendimentoNegocio` no lugar dos models da senha e do pedido. As rotas do PDV são `v1/atendimento/{codatendimento}/…`, e o cancelar e o desfazer cancelamento são um só. A página do cliente é `GET publico/atendimento/{token}`, com `…/arquivo/{cod}`, `POST …/chegada` e `POST …/cancelamento`. As rotas `publico/senha` e `publico/pedido` saíram.
- **negocios:**
  - A fila, a tela, a listagem e o card do negócio usam o `codatendimento`. O pedido de quem está fora da loja vem na fila sem `senha`.
  - `/atendimento/senha/{cod}` redireciona para `/atendimento/{cod}`. O card do negócio guardado no IndexedDB aceita o `codatendimentosenha` antigo.
- **atendimento:**
  - A página única é `pages/AtendimentoPage.vue` (`/atendimento/{token}`). As antigas `SenhaPage` e `PedidoPage` saíram, e `/senha/{token}` e `/pedido/{token}` redirecionam.
  - Todo atendimento aberto no celular entra em "Seus pedidos", com o rótulo "Atendimento #… · Desde …". O token que não existe mais sai da lista.
- **Mensagens:** "A senha X foi cancelada" e "O atendimento #… foi cancelado" agora concordam em gênero (`AtendimentoSenhaService::concorda`).

**Testes (20/12):**
- Smoke dos serviços e das rotas HTTP, numa transação desfeita no fim:
  - totem, papel com pedido, pedido fora da loja;
  - adiantar e desfazer, pronto, Já estou na loja com retirada, entregar pela retirada;
  - negócio, cancelar e desfazer, WhatsApp, sem senha, balcão (chave, abrir, salvar, versão velha);
  - outro setor e inexistente.
- Página do cliente no headless, em todas as situações.
- Fila, tela, listagem e totem do PDV no headless, só leitura.

Decisão (20/12): o botão do card da senha do papel passa a ser "Adiantar meu pedido". Quem tem a senha do papel e adianta o pedido pelo celular vai para a fila rápida se o pedido couber nela (até 50 páginas, sem acabamento): troca a senha N por uma R. Pedido grande ou com acabamento fica onde está, e o preferencial continua preferencial. O desconto para quem adianta entra no texto quando a precificação diferenciada existir.

Decisão (20/12): o texto do card da senha do papel é "Mande os arquivos agora e você pode entrar na fila rápida e ganhar descontos." (a senha preferencial e a já chamada ficam sem a fila rápida no texto). O número da senha nunca se repete: o contador é a tblatendimentonumero (no atendimento_tabela_unica.sql, já rodado no dev), porque a senha que passa para a fila rápida e o adiantado desfeito largam o número deles.

Decisão (20/12): o card da senha do papel fica com o título "Ganhe tempo e desconto", o texto "Adiante seu pedido daqui mesmo, enquanto espera. Pedido pequeno vai para a fila rápida e quem adianta paga menos." (na preferencial e na já chamada sai o trecho da fila rápida) e o botão "Adiantar meu pedido".

Decisão (20/12): a tela da fila do PDV tem o "Zerar contador" (o ícone ao lado do Atualizar), para qualquer operador da fila. A janela lista as quatro filas com a última senha de cada uma, e o operador zera uma fila por vez: a próxima senha dela volta para 001. Quem espera continua na fila, e o número dele é pulado. O índice único do número vale só entre os atendimentos em aberto (uk_tblatendimento_numero_aberto). Reabrir e Desfazer cancelamento recusam quando o número da senha já saiu de novo para outro cliente. Rotas: GET v1/atendimento/contador e DELETE v1/atendimento/contador/{fila}.

**Testes de ponta a ponta (20/12),** no headless, gravando no dev e apagando no fim:
- Senha do papel N012 → "Adiantar meu pedido" → PDF → enviar: virou R016 com a mesma emissão. O cliente cancelou pela página.
- No PDV, com a R016: Chamar, Voltar para a fila (Não veio), Cancelar e Desfazer cancelamento. A página do cliente acompanhou cada passo.
- Pedido de quem está fora da loja: Adiantar (R017), voltar para fora da loja, "Já estou na loja" (R018). Chegar com o pedido adiantado mantém a senha e marca a chegada (smoke).
- "Zerar contador" pela tela da fila, na Retirada.

Correção achada nos testes: o "Zerar contador" avisava sempre "a próxima é a 001". Se a 001 ainda está com alguém na fila, sai o primeiro número livre: agora a janela e o aviso mostram esse número (`AtendimentoSenhaService::primeiroLivre`).

Decisão (20/12): a senha do papel que passa para a fila rápida avisa o cliente. Na página do atendimento, embaixo da senha e enquanto ele espera, aparece "Sua senha mudou: era N012 no papel, agora é R016, na fila rápida." A senha impressa fica na coluna nova `tblatendimento.senhapapel`, que vem no atendimento_tabela_unica.sql (já rodado no dev) e só é preenchida quando a senha muda depois de impressa.

Decisão (20/12): o campo "Cliente (nome ou celular)" do painel de filtros da listagem de atendimentos do PDV sobe para o topo e entra nesta task.

Decisão (20/12): na janela do PDV que desfaz o Adiantar, a opção "Voltar para fora da loja" passa a se chamar "Não está na loja", como o "Não veio" ao lado.

Decisão (20/12, depois do commit): a tela do totem e o papel da senha usam o mesmo gancho do card da página do cliente. No totem: "Ganhe tempo e desconto: leia o QR com a câmera do celular e adiante seu pedido enquanto espera." No papel: "Ganhe tempo e desconto / Leia o QR e adiante seu pedido / e acompanhe sua vez pelo celular". Saem os "mande seus arquivos".

**Testes de ponta a ponta (20/12, depois do commit)**, gravando no dev e apagando no fim. Passaram sem bug:
- listagem com cada filtro;
- Atender sem senha → Montar pedido na aba nova → Salvar pedido;
- Gerar negócio → Marcar pronto → Já estou na loja (retirada T) → Veio buscar;
- totem emitindo, com o QR na página nova;
- papel térmico pela rota assinada;
- endereços antigos redirecionando;
- fotos pela senha do papel;
- Alterar pedido com as fotos pela rota assinada.
<!-- SECTION:NOTES:END -->
