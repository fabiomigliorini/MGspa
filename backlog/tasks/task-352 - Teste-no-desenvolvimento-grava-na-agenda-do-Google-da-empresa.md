---
id: TASK-352
title: Teste no desenvolvimento grava na agenda do Google da empresa
status: To Do
assignee: []
created_date: '2026-12-21 01:40'
labels:
  - api
dependencies: []
priority: low
type: chore
ordinal: 358000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Salvar um colaborador, um dependente ou férias gera eventos de calendário (aniversário, aniversário de empresa, fim da experiência, férias) que sobem na hora para o Google Agenda. O servidor de desenvolvimento tem a credencial do Google (storage/app/google/credentials.json) e as duas agendas no .env (GOOGLE_CALENDAR_ID_ANIVERSARIOS e GOOGLE_CALENDAR_ID_EVENTOS_RH, em config/services.php). Então um teste no dev que salva colaborador pode criar, mudar ou apagar evento na agenda de verdade, e desfazer o banco depois não desfaz a chamada ao Google.

Origem: teste da TASK-337 (acordo 5x2) em 20/12/2026. O acordo assinado liga o banco de horas do colaborador; o observer do colaborador sincroniza os eventos e, se algum não estiver SINC com a data certa, chama o Google. No teste não chegou a chamar (os eventos já estavam sincronizados), mas foi por conferência à mão antes de cada teste.

Solução pedida: uma agenda à parte para o ambiente de desenvolvimento.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Duas agendas do Google só do desenvolvimento (aniversários e eventos do RH), compartilhadas com a conta de serviço do credentials.json do dev
- [ ] #2 O .env do dev aponta GOOGLE_CALENDAR_ID_ANIVERSARIOS e GOOGLE_CALENDAR_ID_EVENTOS_RH para elas (backup como .env.backup.<data>)
- [ ] #3 Salvar um colaborador no dev cria o evento na agenda do dev e nenhum na agenda da empresa
<!-- AC:END -->
