---
id: TASK-395
title: Banco de produção recusa consulta com erro de memória compartilhada
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 23:59'
updated_date: '2026-12-30 15:52'
labels:
  - api
dependencies: []
priority: critical
type: bug
ordinal: 401000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Em 29/12/2026, por volta das 19:33 (Cuiabá), uma consulta só de leitura no banco de produção (mgsis em 10.2.3.203, usuário claude_ro) foi recusada pelo Postgres com:

    ERROR:  could not resize shared memory segment "/PostgreSQL.561666896" to 16777216 bytes: No space left on device

Apareceu durante a conferência das maquinetas, numa busca de pagamentos e vendas do Centro de 09/12. Consultas menores passaram.

Critical: é o banco que todos os apps usam. Se o mesmo erro pegar uma consulta de tela ou de relatório, ela falha para quem está usando agora.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Container do Postgres com /dev/shm do tamanho que a consulta paralela pede (hoje é o padrão do Docker, 64 MB)
- [x] #2 Parâmetros do Postgres da produção revistos para a máquina do servidor (memória, processos, disco)
- [x] #3 Postgres na 14.25, com os índices criados com CONCURRENTLY refeitos depois de atualizar
- [x] #4 Índices nas chaves consultadas o tempo todo: pedido e pagamento da maquineta, pagamentos da nota e contatos da pessoa
- [x] #5 A consulta da contingência da SEFAZ, que roda a cada nota, usa o índice em vez de ler a tabela inteira
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
## Causa do erro (30/12/2026)

O Postgres roda em Docker sem `shm_size`, então o /dev/shm do container é o padrão do Docker, 64 MB (confirmado na produção com `df` e `docker inspect`). É ali que ficam os dados que os processos de uma consulta paralela dividem. Com `work_mem` 48 MB e até 6 processos auxiliares (MGdb/postgresql.prod.conf), uma junção paralela sozinha pode pedir 48 × 7 = 336 MB, e os 64 MB são de todas as consultas ao mesmo tempo.

Reproduzido no dev: `SET work_mem='48MB'; SET max_parallel_workers_per_gather=6; SET enable_mergejoin=off; SET enable_nestloop=off;` e `EXPLAIN ANALYZE select count(*) from tblpagamento p join tblnegocio n on n.codnegocio = p.codnegocio` dá o mesmo erro; com `enable_parallel_hash=off` passa. No log do dev, uma tela de verdade já falhou assim: relatório físico x fiscal do MGLara, 28/12 às 15:56, marca 30000166.

Na produção, pelo log do Postgres (`~/mgdb_log.txt` no mercurio, desde 03/12; visto só até 08/12):
- **Lista de Negócios do PDV** falhou em 04/12 às 12:20 e em 08/12 às 17:07. É o filtro de forma de pagamento com o período vazio (PdvNegocioListagemService::filtrarForma): sem data, o banco cruza todos os negócios com todos os pagamentos em paralelo. Com o período preenchido usa índice e não falha. O filtro de integração, sem período, cai no mesmo caminho.
- **`VACUUM (VERBOSE, ANALYZE) tblestoquemovimento`**, todo dia às 02:00, de um cron do mercurio que não está em nenhum repo. Pede 745 MB (aqui o limite é o `maintenance_work_mem`, 1 GB). Não terminou nenhuma vez desde 14/08: `vacuum_count` = 0. Sem estrago, porque o autovacuum passou 51 vezes e a tabela tem 0,7% de linhas mortas.
- Os logs do Laravel não mostravam porque só guardam 14 dias.

Os dois casos cabem nos 2 GB. O problema já tinha aparecido em 12/10 e foi contornado com `PARALLEL 0` no titulo_valor.sql.

## O que foi decidido e por quê

Medido na produção em 30/12 com a loja aberta (7 min) e no acumulado desde 14/08. A carga é baixa (0,1 a 0,3 sessão ativa em média), então memória, paralelismo, autovacuum, WAL e custos de disco ficam como estão.

1. **Versão 14.1 → 14.25, dev e produção.** A linha 14 saiu de suporte em 12/11/2026 e a 14.25 é a última. Antes da 14.4, `CREATE INDEX CONCURRENTLY` pode criar índice faltando linhas, sem erro, e temos 9 criados assim (pdv_configuracao.sql, negocio_entrega.sql, pagamento_lista_indices.sql). Conferidos 8 na produção, índice contra tabela (contagem e soma): inteiros. O GIN `idx_tbltitulo_numero_trgm` não dá para conferir assim. Mesmos dados, sem dump. A ordenação de texto é igual nas duas imagens (o strcoll do musl 1.2.2 e do 1.2.6 é o mesmo strcmp), então os índices de texto continuam válidos. Dev e produção na mesma versão porque o pg_dump desde a 14.19 escreve `\restrict`, que o psql da 14.1 não conhece.
   **Por que não direto para o 19** (pergunta do Fábio, 30/12): a 19.0 saiu em 19/11/2026 e ainda não teve versão de correção (a 19.1 está marcada para 11/02/2027); trocar de linha exige converter os 34 GB com o sistema parado e não tem volta simples; e o MGsis não abre. Conferido num Postgres 19.0 descartável com a estrutura do dev: o MGLara conecta e lê os 79 models sem erro; o MGsis conecta, mas o Yii 1.1.14 lê o catálogo com uma consulta que o Postgres recusa desde o 15 (`UNION types "char" and text cannot be matched`, CPgsqlSchema.php:234). Com `contype::char`, a mesma correção do Yii oficial, ele lê as 301 tabelas igual no 14 e no 19. Não foi rodada nenhuma tela nem relatório no 19. A correção não foi aplicada no MGsis.
2. **Compose:** `shm_size: 2gb` (dev e produção), `stop_grace_period: 2m` (o Docker mata em 10 s) e log do container limitado a 5 × 50 MB.
3. **Índices que faltavam** (api/database/indices_consultas_frequentes.sql, já rodado no dev): tblsauruspedido, tblsauruspagamento, tblpagarmepagamento, tblnotafiscalpagamento e telefone, e-mail e endereço da pessoa. Sem CONCURRENTLY de propósito.
4. **Consulta da contingência da SEFAZ** (ContingenciaService::janela), que roda a cada nota: lia a tblsefazcomunicacao inteira com 5 processos (89 ms); com lateral por filial usa o índice que já existia (0,3 ms). Mesmas linhas em 12 casos comparados na produção. Os itens 3 e 4 somam uns 85% das linhas lidas em varredura na medição.
5. **Parâmetros** (MGdb/postgresql.prod.conf): `jit = off` (o PG 19 passou a vir desligado porque a estimativa de custo dele não é confiável); `pg_stat_statements.max` 5000 → 20000 (o histórico descartou consultas 649 vezes e explica só 50 dos 474 GB de temporários); consulta acima de 2 s, espera por trava e temporário acima de 64 MB no log; `track_io_timing`; usuário e banco em cada linha do log. O fuso do arquivo do repo estava em UTC e a produção roda em America/Cuiaba: igualado, senão copiar o arquivo por cima atrasaria a hora do banco.

Avaliado e descartado: bgwriter (bateu no limite em 0,04% das rodadas), huge pages, mais `shared_buffers`, `hash_mem_multiplier` e apagar índice sem uso (a estatística só cobre desde 14/08).

## Na troca de versão

Feita no dev em 30/12 às 11:47: 1 s fora do ar, contagens iguais antes e depois, os 10 índices refeitos em 38 s. MGsis, MGLara e api conectam, e a consulta que dava o erro roda com 6 processos em 2,5 s.

No servidor, logo depois de um backup:

    cd /opt/www/MGdb && git pull
    docker pull postgres:14.25-alpine
    docker logs mgdb-mgdb-1 > ~/mgdb_log_14.1.txt 2>&1
    sudo diff postgresql.prod.conf .db/data/postgresql.conf
    sudo cp -p .db/data/postgresql.conf .db/data/postgresql.conf.backup.20261230
    sudo cp postgresql.prod.conf .db/data/postgresql.conf
    docker exec mgdb-mgdb-1 psql -U mgsis -d mgsis -c checkpoint
    docker stop -t 120 mgdb-mgdb-1
    ./start-prod
    docker exec mgdb-mgdb-1 reindexdb -U mgsis -d mgsis -i idx_tblnegocio_codpdv_lancamento -i idx_tblnegocio_entrega_pendente_origem -i idx_tblnegocio_entrega_pendente_destino -i idx_tblpagamento_codpdv_transacao -i idx_tblpagamento_codfilial_transacao -i idx_tblpagamento_transacao -i idx_tblpagamento_codpessoa -i idx_tblocorrencia_codpdv_criacao -i idx_tbltitulo_numero_trgm -i exc_tblperiodo_sobreposicao
    docker exec -i mgdb-mgdb-1 psql -U mgsis -d mgsis < /opt/www/MGspa/api/database/indices_consultas_frequentes.sql

- O `docker logs` some quando o container é recriado; é onde estão os erros de memória e os deadlocks desde 03/12.
- O `-t 120` é só na primeira vez: o container atual foi criado sem o `stop_grace_period`, e aí o Docker mata o banco em 10 s.
- Enquanto refaz um índice, a tabela dele não aceita gravação (no dev, até 9 s cada).
- O `exc_tblperiodo_sobreposicao` entra porque a 14.10 recomenda refazer índice GiST. Lidas as instruções de todas as versões da 14.2 à 14.25; as outras não se aplicam: não temos BRIN, tabela particionada nem índice em `interval` ou em `char` sem tamanho.
- O vulcano usa o mesmo docker-compose.yml: `git pull` lá também, porque o backup da 14.25 traz `\restrict`, que o psql da 14.1 não conhece.

## Como testar no dev

O banco do dev já está na 14.25 com 2 GB. Abrir o relatório físico x fiscal do MGLara com a marca 30000166 e a lista de Negócios do PDV sem período e com uma forma de pagamento (as duas davam o erro); depois uma venda com maquineta, uma NFC-e e uma pessoa.
<!-- SECTION:NOTES:END -->
