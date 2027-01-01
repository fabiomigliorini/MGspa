---
id: TASK-402
title: Ter réplica do banco de produção em outros servidores
status: To Do
assignee: []
created_date: '2027-01-01 20:54'
labels: []
dependencies: []
priority: low
type: feature
ordinal: 408000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Hoje, se o mercurio morrer, o que entrou desde o último pg_dump se perde (são 9 por dia) e não há outro servidor pronto para assumir. Com a réplica do Postgres a perda cai para segundos. Discutido com o Fábio em 01/01/2027.

**Desenho**

- **mercurio:** produção; continua gerando os pg_dump.
- **netuno:** réplica do banco e cópia do /opt/www; é o primeiro a assumir. Só o Postgres fica ligado, os outros containers ficam parados.
- **Servidor novo, em outra loja:** segunda réplica, cópia do /opt/www e os dumps de 45 dias. Substitui o slapnr01, que é aposentado.
- **pg_dump continua:** a réplica não protege de UPDATE ou DELETE errado, que chega nela em segundos.

Backup incremental (pg_basebackup --incremental) foi avaliado e deixado de lado: a réplica com os dumps é mais simples.

**Medido**

- Banco: 31 GB na produção (no dev, 17 GB de tabelas e 14 GB de índices). Cópia completa no dev: 8,1 GB em zstd 3 (1min08) e 7,3 GB em zstd 9 (3min16).
- Tráfego da réplica: estimativa de 2 a 5 GB por dia, menos de 0,5 Mbps em média. Amostra de 8 min na madrugada de 01/01: cerca de 1 Mbps. Falta medir um dia útil: pg_current_wal_lsn() em dois momentos, com 24 h entre eles.

**Cuidados**

- O max_slot_wal_keep_size da produção está em -1 (sem limite): réplica fora do ar encheria o disco do mercurio. Sugestão de 50 GB, conferindo a folga do disco.
- Cada réplica com o seu slot, na mesma versão e imagem do Postgres, pela rede interna ou VPN.
- Containers com restart: unless-stopped. Com always, os parados sobem sozinhos quando o Docker reinicia, e fila e agendamento rodariam em dobro. Criar no netuno com docker compose create, não com up -d.
- A cópia do /opt/www pula vendor e node_modules: deixar instalados no netuno. O /etc/cron.d/mg fica fora do /opt/www: levar uma cópia, sem ativar.
- Os certificados ficam em /opt/www/MGweb/data/certbot/conf e vão na cópia: conferir se as chaves chegaram. O certbot do netuno fica parado.
- Não está conferido se o netuno tem disco interno (SSD) e memória para o banco; o HD de backup dele é USB. Nobreak nele: a queda de energia já corrompeu o HD de backup.
- Se o servidor novo fizer o dump a partir da réplica: ajustar max_standby_streaming_delay e conferir antes se ela está em dia.

**Para assumir:** garantir o mercurio desligado, SELECT pg_promote(), docker compose up -d, ativar o cron, virar o DNS.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Netuno conferido (disco, memória) e com a réplica do banco em dia
- [ ] #2 Limite de WAL guardado definido na produção e aviso quando uma réplica parar ou atrasar
- [ ] #3 Netuno pronto para assumir: /opt/www, dependências, certificados e cron, com os containers parados
- [ ] #4 Roteiro para o netuno assumir escrito e ensaiado uma vez
- [ ] #5 Segunda réplica no servidor novo, em outra loja, com os dumps de 45 dias
- [ ] #6 Dump do servidor novo restaurado para conferir e slapnr01 aposentado
<!-- AC:END -->
