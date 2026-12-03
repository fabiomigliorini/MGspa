---
id: TASK-304
title: Trocar as senhas que vazaram pelo .env do MGLara e do MGUplon
status: To Do
assignee: []
created_date: '2026-12-03 21:36'
updated_date: '2026-12-03 22:21'
labels: []
dependencies: []
priority: low
type: bug
ordinal: 315000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Até 03/12/2026 o nginx de produção (MGweb/data/nginx/default.conf) entregava pela internet os arquivos das pastas do MGsis, MGLara e MGUplon: o deny de arquivo com ponto vinha depois das regex dessas pastas, e o nginx usa a primeira regex que casa. O log de acesso (desde 16/04/2026) mostra robôs baixando /MGLara/.env e /MGUplon/.env (22 vezes cada, IPs diferentes, de 15/08 a 07/09/2026) e o .git/config dos três (nenhum objeto do .git: código e histórico não saíram). Cópia do log e da conf anterior em ~/incidente no mercurio.

Já feito em 03/12/2026 (Fábio, em produção):
- Bloqueio no nginx antes das regex: location ~ /\.(?!well-known) e ^/(MGsis|MGLara|MGUplon)/((protected|storage|vendor|database|tests|sql|app|config|resources|bootstrap)/|phpinfo) com deny all. Conferido: 403 no .env, .git, logs, certificados e phpinfo; MGLara/ segue 302.
- APP_KEY do MGLara trocada (Laravel 5.1 com APP_KEY conhecida permite executar código, CVE-2018-15133).
- MGUplon parado (docker compose stop; container guardado para a verificação de invasão).
- Links .pfx quebrados do MGsis apagados (commit 483429a no MGsis).
- Banco: porta 5432 não passa pelo NAT do Mikrotik (só 80, 443 e 22).

Relacionada: TASK-253 (falha do PHP; critérios #1 verificação de invasão e #9 troca de segredos).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Tokens do Mercos (MERCOS_APPLICATION_TOKEN, MERCOS_COMPANY_TOKEN) trocados no painel e no .env do MGLara
- [ ] #2 Usuário/senha do Magazord trocados no painel e no .env do MGLara
- [ ] #3 SSO_CLIENT_SECRET do client do MGLara regenerado na API e trocado no .env
- [ ] #4 Senha do usuário do banco do .env do MGLara trocada ao mesmo tempo em todos os sistemas que a usam (MGLara, MGsis, API se for o mesmo usuário)
- [ ] #5 Segredos do .env do MGUplon trocados onde ainda valerem (ou confirmado que nenhum vale mais)
- [x] #6 Verificado se houve execução de código no MGLara e no MGUplon de agosto até 03/12/2026 (docker diff, .php novos fora de vendor, logs), junto com o critério #1 da TASK-253
- [x] #7 Bloqueio do nginx levado para o repositório MGweb (conf de produção e de dev), para o git pull de produção não conflitar
- [ ] #8 SSH do mercurio (porta 22 aberta no NAT) aceitando só chave, sem senha nem root
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Fábio (03/12/2026): o Magazord não é mais usado e o Mercos está na fila para ser abandonado. O usuário do Magazord pode ser só desativado no painel (se a conta ainda existir), e o token do Mercos perde o sentido quando a integração sair.

03/12/2026: bloqueio commitado na conf de produção (MGweb 7f4c3b0, Fábio). No dev: git pull no MGweb e o mesmo bloqueio em data/nginx-dev/default.conf, recarregado e conferido (403 no .env, .git, log e phpinfo; MGLara/ 302). Falta o commit do dev para marcar o critério.

Verificação de invasão (03/12/2026), sem sinal de execução de código: nenhum .php/.phtml/.phar/.htaccess gravado desde 15/08 por dono diferente de super (os 56 novos são deploys); git status limpo no MGLara, MGUplon e MGsis; nenhum web shell no log (só phpinfo.php, já bloqueado); os 22 IPs que baixaram o .env só fizeram varredura (404) e nenhum POST; docker diff do MGLara e MGUplon sem arquivo novo, processos só php-fpm e filas; cron (mg, rsnapshot) e authorized_keys (jan/2026) conhecidos; nenhuma conexão estranha para fora. Ressalvas: os POST que chegam pela Cloudflare não têm o IP real no log; o journal do sshd só guarda desde 23/10/2026; logins SSH aceitos só de 10.x e 192.168.x. Achado à parte: algum cliente tenta SSH de hora em hora com chave ssh-rsa e é recusado (PubkeyAcceptedAlgorithms). Saída completa em ~/incidente/verificacao.txt no mercurio.

Bloqueio do dev commitado (MGweb d59526d). Busca da origem do ssh-rsa recusado de hora em hora: o sshd não registra o IP nessas linhas (03/12).
<!-- SECTION:NOTES:END -->
