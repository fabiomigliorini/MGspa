---
id: TASK-308
title: 'Escala de folgas 5x2, ciente e diárias'
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-11 02:19'
updated_date: '2026-12-11 02:57'
labels:
  - pessoas
dependencies: []
priority: medium
type: feature
ordinal: 319000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Escala de folgas 5x2 do app pessoas: rodízio por grupo, horário padrão, escala da semana montada e publicada, ciente assinado pelo colaborador, Minha escala no Meu Painel e diárias com título no contas a pagar. Spec e estado no doc-10. Fases 1, 2, 3 e 5 codadas e testadas em 10/12/2026 e commitadas junto com a TASK-307 (0d2290cba), porque a escala ainda não tinha task. A fase 4 (relógios de ponto) é a TASK-307; a 6 (ponto completo) fica para depois.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Fase 1: grupos de rodízio, horário padrão e escala da semana
- [x] #2 Fase 2: publicação da escala e ciente do colaborador
- [x] #3 Fase 3: Minha escala no Meu Painel
- [x] #4 Fase 5: diárias, com título no contas a pagar e recibo
- [x] #5 Usuário para cada colaborador sem usuário, com a senha inicial: duas primeiras letras do primeiro nome + 6 primeiros dígitos do CPF
- [x] #6 Destacar na tela o diarista sem vínculo que passar de 8 diárias no mês
- [x] #7 Montar rascunho do mês pede o dia de início (padrão hoje) e monta da semana desse dia até o fim do mês, sem tocar nas semanas anteriores
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
10/12/2026, os três critérios das decisões:
- Usuários: comando `php artisan escala:usuarios` (`--simular` só lista), em `Mg\Escala\EscalaUsuariosCommand`; substitui o `escala_usuarios.sql`, porque o bcrypt sai do PHP. Login como no doc-10; senha = 2 primeiras letras do primeiro nome + 6 primeiros dígitos do CPF (zeros à esquerda contam). Quem já tem usuário não é tocado; sem CPF fica de fora e é listado. Rodou no dev: 31 criados, rodar de novo cria 0.
- Diarista acima de 8 diárias no mês: `EscalaService::diarias` traz `diariasmes` (só do diarista sem vínculo, mês do calendário) e o `diariaJson` devolve `avisos`. A tela mostra o ⚠ na linha da diária na semana e no dia, e o aviso no topo da janela da diária.
- Montar rascunho do mês: janela `DialogMontarMes` com o dia de início (padrão hoje); `POST escala/mes/{ano}/{mes}/montar` exige `inicio` e monta da semana desse dia até o fim do mês.
Teste: API numa transação desfeita (43 ok, 0 falhas) e as telas no navegador (sem erro no console nem na API). Os dados de teste foram apagados do dev.

10/12/2026, segunda rodada de teste:
- Login de um usuário novo (sem grupo) pelo SSO com a senha inicial: entra, o menu mostra Minha Escala e Meu Painel, a Minha Escala abre sem erro; a escala da equipe por endereço direto é recusada (403), como deve.
- Corrigido: o cabeçalho da Minha Escala repetia o nome quando setor e unidade se chamam igual ("Renascer · Renascer").
- Montar rascunho: pelo teclado (digitar a data e Enter) monta só da semana do dia em diante; no celular o calendário abre por cima e fecha ao escolher o dia (comportamento do MgInputData).
- Bateria antiga da API refeita com o dia de início: 140 ok, 0 falhas (a parte do relógio fica de fora sem a senha dele; o relógio não mudou).
<!-- SECTION:NOTES:END -->
