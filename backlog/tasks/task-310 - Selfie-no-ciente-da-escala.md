---
id: TASK-310
title: Selfie no ciente da escala
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-11 03:06'
updated_date: '2026-12-11 13:55'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 321000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Segunda etapa da assinatura do ciente da escala de folgas (doc-10). Hoje o colaborador dá o ciente com a assinatura desenhada; a selfie reforça a prova de quem assinou, já que a senha inicial (duas letras do nome + 6 dígitos do CPF) é fácil de deduzir. Validação própria, sem serviço de fora: foto de referência tirada pelo RH, consentimento da LGPD e prova de vida simples, com biblioteca aberta.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Foto de referência do colaborador tirada pelo RH, com o consentimento da LGPD
- [ ] #2 Selfie no ciente, comparada com a foto de referência, com prova de vida simples
- [x] #3 Nome da pessoa nas visões mês, semana e dia da escala abre o cadastro da pessoa
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
AC #3 (11/12/2026, pedido no chat da TASK-309): o nome da pessoa vira link para o cadastro (pessoaView) na escala do mês, da semana (colaborador e diária) e do dia (quem trabalha e diária); a API das três visões passou a mandar o codpessoa. No dia, o clique no nome abre o cadastro e o resto da linha continua abrindo a janela do dia. Os nomes da linha Folgam continuam abrindo a janela da folga (Tirou / Não tirou). Testado no Playwright: links com o código certo nas três visões, clique no nome sem abrir a janela, barra e célula da semana abrindo a janela.
<!-- SECTION:NOTES:END -->
