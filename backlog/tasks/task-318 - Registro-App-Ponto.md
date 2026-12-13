---
id: TASK-318
title: Registro App Ponto
status: To Do
assignee: []
created_date: '2026-12-13 01:22'
updated_date: '2026-12-13 02:05'
labels:
  - pessoas
dependencies: []
priority: medium
type: task
ordinal: 329000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Tudo o que for da legalização do app de bater o ponto, o REP-P da Portaria 671 feito na TASK-313 (Bater o ponto pelo celular), fica nesta task. Decidido pelo Fábio em 12/12/2026: o desenvolvimento, o deploy e o go-live seguem em paralelo, sem esperar a legalização.

O que entra aqui:
- O registro do programa no INPI (art. 91; FAQ do MTE, pergunta 12), em nome da FDF, a desenvolvedora. É só o registro: o REP-P não tem homologação nem certificação do Ministério. O número vai no AFD e no comprovante da batida, pelo REPP_INPI do .env; enquanto estiver vazio, o comprovante diz "em andamento".
- O Atestado Técnico e Termo de Responsabilidade do REP-P (art. 89, modelo do Anexo VII): um PDF com assinatura qualificada de pessoa física, do responsável técnico e do representante legal da desenvolvedora. Leva o número do INPI. Fica fora do sistema: o PDF é gerado no chat e o Fábio assina com o e-CPF, como os três PDFs da TASK-312, que foram feitos para o programa de tratamento do ponto.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Programa registrado no INPI em nome da FDF, pelo e-Software (código 730, R$ 210,00, pago uma vez só), com o hash do código-fonte e os dados do programa (título, linguagem, data de criação e autores)
- [ ] #2 Número do INPI no REPP_INPI do .env, para sair no AFD e no comprovante da batida
- [ ] #3 Atestado Técnico e Termo de Responsabilidade do REP-P (art. 89, Anexo VII), com o número do INPI, gerado no chat e assinado pelo Fábio com o e-CPF
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
12/12/2026: a TASK-315 (Registrar o programa de ponto no INPI) entrou nesta task e foi arquivada, por decisão do Fábio. Ela dizia: o REP-P precisa do programa registrado no INPI (art. 91; FAQ do MTE, pergunta 12), e o número vai no AFD e no comprovante da batida. O pedido de 11/12/2026 era fazer o registro depois do go-live, em nome da FDF, pelo e-Software (código 730, R$ 210,00, pago uma vez só), levando o hash do código-fonte e os dados do programa (título, linguagem, data de criação e autores).

12/12/2026: até o número do INPI ser informado (REPP_INPI no .env), o AFD e o AEJ saem com o número em branco e o comprovante da batida diz "em andamento". Com o número informado, os três passam a levá-lo sozinhos, sem mexer no sistema.
<!-- SECTION:NOTES:END -->
