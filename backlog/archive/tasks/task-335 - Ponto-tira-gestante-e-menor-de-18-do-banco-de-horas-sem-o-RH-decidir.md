---
id: TASK-335
title: Ponto tira gestante e menor de 18 do banco de horas sem o RH decidir
status: To Do
assignee: []
created_date: '2026-12-19 21:21'
labels:
  - pessoas
dependencies: []
priority: low
type: bug
ordinal: 346000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
O ponto tira sozinho do banco de horas o menor de 18 anos (pela data de nascimento) e a gestante, do início da gestação até 5 meses após o parto (pela tblgestacao), regra da cláusula 24ª, H, da CCT 2025/2027 (api/app/Mg/Ponto/PontoApuracaoService.php, perto da linha 605, e fimImpedimentoGestacao). Isso entrou como 'decidido em 11/12' nas notas da TASK-311, mas o Fábio nunca pediu. Em 19/12/2026 ele decidiu: o RH é soberano e decide quem tem banco pela marcação 'Tem acordo de banco de horas'; o sistema só avisa.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O ponto deixa de tirar do banco de horas sozinho o menor de 18 anos e a gestante: vale a marcação do RH
- [ ] #2 O ponto mostra ao RH um aviso quando o colaborador com banco de horas é menor de 18 anos ou está gestante
<!-- AC:END -->
