---
id: TASK-394
title: Sócio do pró-labore só se cadastra como CLT
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 23:29'
updated_date: '2026-12-29 23:36'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 400000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 29/12/2026. O pró-labore dos sócios (Diogo, Fernanda e Fabio) vem no PDF dos holerites da FDF, e para entrarem no lote da folha (TASK-391) eles foram cadastrados como colaboradores CLT, por falta de outro vínculo.

No eSocial o sócio com pró-labore é contribuinte individual, categoria 723 (Empresário, sócio e membro de conselho de administração ou fiscal). O vínculo novo é "Sócio (pró-labore)", gravado com 723 em tblcolaborador.vinculo (smallint, sem restrição no banco nem no servidor), na mesma lógica do Estagiário (901, o código dele no eSocial).

Só tela (pessoas/src/components/pessoa/CardColaborador.vue): a experiência já fica desligada para quem não é CLT, e o acordo 5x2 já é só para o CLT. Os três cadastros da produção (37, 477, 478) o Fábio troca pela tela.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 O vínculo do cadastro de colaborador oferece Sócio (pró-labore), gravado como 723
- [x] #2 O card do colaborador mostra Sócio (pró-labore)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Testes (29/12, a pedido):
- Tela (headless, pessoas-dev, lápis do colaborador 37): o Vínculo oferece Sócio (pró-labore); ao escolher, Dias Exp. desliga e a experiência fica vazia; o Salvar manda vinculo 723 sem experiência; o card de um sócio mostra "Sócio (pró-labore) em FDF" e o lápis abre com o vínculo dele.
- API (transação desfeita): PUT colaborador com 723 grava e o GET devolve; colaborador novo já como sócio (POST) grava 723; o acordo 5x2 recusa o sócio ("só para o CLT") e a tela do acordo não o lista; o lote da folha continua listando o sócio.
<!-- SECTION:NOTES:END -->
