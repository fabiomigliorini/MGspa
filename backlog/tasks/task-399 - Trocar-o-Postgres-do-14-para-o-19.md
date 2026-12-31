---
id: TASK-399
title: Trocar o Postgres do 14 para o 19
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-30 22:10'
updated_date: '2026-12-31 18:07'
labels:
  - api
dependencies: []
priority: high
type: feature
ordinal: 405000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 30/12/2026: trocar o Postgres 14.25 (sem suporte desde 12/11/2026) pelo 19.0 no sábado 02/01/2027, no fim do dia. Caminho: backup e volta em paralelo num banco novo, com o 14 guardado intacto. Se o ensaio ou as consultas derem problema, a troca não sai no sábado. Levantamento anterior nas notas da TASK-395.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 MGsis abre no 14 e no 19 (contype::char no CPgsqlSchema.php:234)
- [x] #2 Backup e volta ensaiados no dev num 19 separado, com o tempo cronometrado e as contagens iguais
- [x] #3 Consultas da produção conferidas no 19, e api, MGLara e MGsis abrindo nele
- [x] #4 Conferidos o pg_dump do mercurio e quem usa Access/Excel por ODBC
- [x] #5 Comandos do sábado escritos passo a passo, com o de voltar atrás
- [x] #6 Senhas de mgsis, mgsis_yii e agroproject regravadas em scram
- [x] #7 Banco da produção só aceita conexão dos sistemas do servidor e dos computadores liberados
- [x] #8 Tabelas no schema public (cópia direta do 14 para o 19 por script)
<!-- AC:END -->

## Implementation Plan

<!-- SECTION:PLAN:BEGIN -->
Sábado 02/01/2027, depois do backup das 18:45. Os comandos vão um passo por vez, na hora.

**Antes de parar**
1. Commit e push: MGsis (linha 234 do CPgsqlSchema.php) e MGdb (docker-compose.yml no 19, pg_hba.prod.conf). Não subir o compose do MGdb antes de sábado: `start-prod` com ele já sobe o 19 vazio.
2. IP fixo do Windows 10 do Access e IP do computador do Fábio (192.168.1.199) no pg_hba.prod.conf.
3. git pull do MGsis na produção, ainda no 14, e abrir uma tela.
4. Baixar a imagem postgres:19.0-alpine no servidor.

**Senhas**
5. Regravar em scram as MESMAS senhas de mgsis, mgsis_yii e agroproject, ainda no 14.
6. Abrir api, MGLara e MGsis. Se um não entrar, regravar a senha antes de seguir.

**Parada**
7. Parar o cron (backup, schedule:run, mercos), os mglara do supervisor e os containers da api, do agendador, da fila, do MGLara e do MGsis.
8. Conferir que não ficou ninguém conectado no banco.
9. Contar as linhas de todas as tabelas no 14.
10. Backup final pelo backup-postgres.sh, conferido (nome Backup..., não FALHOU_). Uns 7 min.
11. Parar o 14. Os dados ficam em .db/data, sem mexer.

**Postgres 19**
12. git pull do MGdb e subir o 19 (dados novos em .db/19).
13. Copiar postgresql.prod.conf e pg_hba.prod.conf para .db/19/19/docker e reiniciar. O pg_hba fecha a rede: só containers do servidor e computadores da lista.
14. Voltar o backup. Uns 12 min. Erros esperados: adminpack (2) e role "postgres" already exists.
15. Atualizar as estatísticas (vacuumdb -a -Z).
16. Contar as linhas no 19 e comparar com o 14.

**Religar**
17. Subir MGLara, MGsis, api, agendador e fila; supervisorctl start 'mglara:*'; cron.

**Testes de acesso**
18. PDV: venda em dinheiro e em cartão, com nota. PIX.
19. contas, notas, pessoas, estoque, MGLara, MGsis, loja e ponto: abrir uma tela de cada.
20. Fila andando (tbljobs e fila da api) e estoque da venda de teste gerado.
21. Computador fora da lista não entra no banco; o do Fábio entra.
22. Consulta do Access no Windows 10. Se não entrar por causa da senha, atualizar o driver psqlODBC.
23. Procurar "no pg_hba.conf entry" no log do banco: é quem ficou de fora da lista.
24. Backup das 21:45 saiu normal, já do 19.

**Voltar atrás** (só antes de a loja vender no 19): parar o 19, voltar o docker-compose.yml anterior e subir. O 14 está intacto em .db/data.

**Depois**
25. Dev no 19 (o backup da produção passa a sair do 19) e vulcano, que usa o mesmo compose.
26. TASK-260: tirar do copiar-base-producao o passo do md5.
27. Apagar .db/data do 14 quando não precisar mais, e os restos do ensaio.
<!-- SECTION:PLAN:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
## Ensaio de 30/12/2026

Backup das 16:45 da produção (3,98 GB, texto em .gz) voltado em dois containers separados na máquina do Fábio, um 19.0 e um 14.25, com as mesmas configurações (1 GB de shared_buffers, 5 GB de memória, 10 processadores).

- **Tempo da volta no 19:** 11min15s, mais 6 s de estatísticas, em fila única (`zcat | psql`), sem paralelo. No 14.25 levou 13min15s.
- **Dados:** 436 tabelas e 107.436.001 linhas, contadas no arquivo e no 19, sem diferença. Nenhum índice inválido.
- **Erros da volta:** só `adminpack` (não existe desde o 17 e ninguém usa) e `role "postgres" already exists`. Esperados.
- **Telas:** as rotas GET da api (632) e do MGLara (288) e 151 telas de consulta do MGsis, nos dois bancos, em somente leitura e sem internet. Nenhuma falha só no 19.
- **Conteúdo:** as respostas em JSON da api têm os mesmos valores nos dois. Em algumas listas sem desempate na ordenação, linhas empatadas mudam de posição. O conteúdo das telas do MGLara não foi comparado, só se abrem.
- **Velocidade (segunda rodada, soma das telas):** api 66,8 s no 14 e 64,6 s no 19; MGLara 35,5 e 30,5; MGsis 78,0 e 48,5. A pior diferença foi `pagamento/divergencia`, de 10,4 s para 12,2 s.
- **MGsis:** linha 234 do CPgsqlSchema.php trocada na árvore, sem commit; abre no 14 e no 19.

Não coberto: gravação, e as consultas que só rodam ao gravar. Falta analisar no 19, sem executar, o texto das consultas do pg_stat_statements da produção (o Fábio exporta) e fazer uma venda e uma nota no dev apontado para o 19.

## Gravação no 19 (30/12/2026)

Pela API do PDV e pelo job de estoque do MGLara, no banco do ensaio, sem nota e sem internet: venda em dinheiro (8 itens) e venda a prazo (7 itens), copiadas de vendas reais; retransmissão, fechamento, título, movimento de estoque, devolução de 1 item (gerou o crédito), reabertura, novo fechamento e cancelamento (estornou o pagamento e o estoque). Tudo passou, sem erro de SQL no log do Postgres. Não testados: cartão, PIX, nota fiscal e fechamento de caixa.

## Access por ODBC (30/12/2026)

O Fábio confirmou um uso só: uma consulta em Access num Windows 10. No sábado o pg_hba.conf do 19 tem que aceitar md5, como na cópia da base para o dev (TASK-260): o padrão da imagem é scram-sha-256, que recusa os usuários com senha guardada em md5 (mgsis, mgsis_yii, agroproject). As senhas ficam como estão; regravar em scram pode barrar driver ODBC antigo. Falta: versão do driver psqlODBC e abrir a consulta contra o 19 do ensaio.

## Mudança de plano (31/12/2026)

O Fábio antecipou para 31/12 à tarde, com as lojas fechadas, e incluiu a mudança do schema mgsis para o public. No lugar de backup e volta, cópia direta do 14 para o 19 por script (MGdb/tmp/copia/copia.py, fora do git), com as tabelas já nascendo no public. O script não foi testado até o fim: a rodada na máquina do Fábio foi interrompida. O schema public foi testado no ensaio: api com respostas iguais nos dois schemas, MGLara e MGsis abrindo.
O que muda nos sistemas: MGsis sem o prefixo mgsis., MGLara com DB_SCHEMA (padrão public), api com DB_SCHEMA=public no .env.
Voltar atrás: religar o 14 em .db/data, voltar o MGsis para o commit anterior e pôr DB_SCHEMA=mgsis na api e no MGLara.

## Troca feita na produção (31/12/2026)

Parada às 12:33, cópia direta das 12:46 às 12:57 (11min23s), telas no ar por volta das 13:05 e filas e cron em seguida. Linhas conferidas iguais no 14 e no 19: agroproject 18.171, mgmkt 105.576, mgsis 105.428.179. Sequências comparadas nos dois: nenhuma atrasada no 19. Nenhum índice inválido.

- Tabelas no schema public; api e MGLara com DB_SCHEMA=public no .env; MGsis sem o prefixo mgsis.
- Senhas novas (não as mesmas) e em scram para mgsis e mgsis_yii. No servidor, main.php e console.php do MGsis ficam alterados fora do git, com a senha. O agroproject segue em md5 e não entra no 19 até a senha ser regravada.
- pg_hba: por decisão do Fábio, no lugar da lista por computador, entram com senha os containers (172.16.0.0/12) e a rede interna 192.168.1.0/24. Outras redes são recusadas.
- Access: usuário novo access_consulta, só leitura, só em vwnotafiscalprodutobarra e vwnotafiscal. Funcionando.
- Testado na produção: telas sem erro no log do banco e NFC-e 976898 autorizada às 13:24. Cartão, PIX e fechamento de caixa não foram conferidos um a um.
- Primeiro backup do 19: Backup20261231_131052.gz, 3,7 GB, uns 7 min. O rsync do 10.4.3.8 e o do netuno passaram a pular os FAZENDO_.
- O 14 fica no container pg14, sem porta, com os dados em .db/data. Voltar para ele agora perde o que foi gravado no 19.

agroproject aposentado (Fábio, 31/12/2026): a senha fica como está, sem regravar.

MGsis a0f0265 (31/12/2026): a senha do banco saiu do main.php e do console.php e passou para o protected/.env.php (DB_PASSWORD), fora do git. Servidor limpo e MGsis funcionando.
<!-- SECTION:NOTES:END -->
