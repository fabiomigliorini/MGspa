---
id: TASK-400
title: 'Tablet do ponto, das senhas e do pátio é cadastrado e sincronizado como PDV'
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-31 01:00'
updated_date: '2026-12-31 15:06'
labels:
  - negocios
dependencies: []
priority: low
type: feature
ordinal: 406000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Achado na TASK-383 (30/12/2026). Para ativar um aparelho, a tela Dispositivos do Negócios exige os campos do PDV (Local de Estoque e Natureza de Operação, PdvService::OBRIGATORIOS_ATIVAR), e a sincronização do aparelho baixa as tabelas de usuário, produto e cliente. O tablet que só tira as senhas (como o do xerox), o que só bate o ponto e o aparelho do pátio do Agro (Meu Dispositivo, TASK-383) não usam esses campos nem esses cadastros. Pedido do Fábio: separar os tipos de dispositivo.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 O Administrador marca uma ou mais funções por dispositivo: PDV, Consulta de Preços, Bater o Ponto, Senhas da Fila (PWA), Senhas da Fila (POS) e Pátio do Agro
- [x] #2 Dispositivo novo nasce sem função; Ativar recusa sem função e diz o que falta, exigindo só o que a função usa
- [x] #3 Só PDV e Consulta de Preços exigem local e natureza e sincronizam os cadastros
- [x] #4 Sem a função PDV, as telas do PDV vão para o Meu Dispositivo e o servidor recusa
- [x] #5 Senhas da Fila (POS) atende o Gertec sem mudar o MGpos; a tela de senhas do navegador só abre com a função PWA
- [x] #6 Sem a função Pátio do Agro, o pátio só abre com login
- [x] #7 Consulta de Preços faz orçamento com cliente, itens e comanda e cancela só o orçamento em aberto dela; não lança pagamento nem fecha, na tela e no servidor
- [x] #8 Importar comanda no PDV leva os vales compras dela junto, também com itens já lançados, e aceita comanda só com vale
<!-- AC:END -->
