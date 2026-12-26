---
id: TASK-370
title: Colaborador sem Número Ponto
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 21:07'
updated_date: '2026-12-26 16:44'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 376000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 24/12/2026, com o Secullum sendo desligado: colaborador sem Número Ponto não tem como ir ao relógio (a Referência no Henry é o Número Ponto), e não há botão para resolver.

Desde a TASK-358 (Enviar colaborador novo ao relógio de ponto) o colaborador novo nasce com o Número Ponto padrão, o código do colaborador com 8 dígitos (o 290 vira 00000290, RelogioPontoCadastroService::numeroPadrao, chamado em ColaboradorService::create). Quem já existia ficou vazio: em 24/12 eram 23 ativos na produção, nenhum com batida em relógio e nenhum padrão repetindo o número de outro.

A base foi acertada em 24/12 pelo Fábio na produção, com o SQL:
UPDATE tblcolaborador SET numeroponto = lpad(codcolaborador::text, 8, '0'), alteracao = now() WHERE coalesce(trim(numeroponto), '') = '' AND (rescisao IS NULL OR rescisao >= current_date)
(UPDATE 23; os 29 desligados sem número ficaram como estavam.)

Falta o botão no formulário, para quando o número ficar vazio de novo.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Editar Colaborador: botão no campo Número Ponto que preenche o número padrão (o código do colaborador com 8 dígitos); o RH confere e salva
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
24/12/2026, implementado (sem commit, esperando o teste): pessoas/src/components/pessoa/CardColaborador.vue, no append do campo Número Ponto do Editar Colaborador, botão pin (flat dense round sm grey-7, fora do Tab) com o tooltip 'Gerar o número padrão (000000xx)'. Só aparece editando colaborador que já existe e com o campo vazio: o novo nasce com o padrão ao salvar, e o número que já está lá (a Referência do relógio) não se troca por engano. O clique só preenche o campo; grava no Salvar. O padrão é calculado na tela como no RelogioPontoCadastroService::numeroPadrao (código com 8 dígitos). Sem mudança no servidor.
<!-- SECTION:NOTES:END -->
