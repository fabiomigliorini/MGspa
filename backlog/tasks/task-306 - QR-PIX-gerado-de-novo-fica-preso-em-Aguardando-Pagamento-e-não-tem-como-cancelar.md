---
id: TASK-306
title: >-
  QR PIX gerado de novo fica preso em Aguardando Pagamento e não tem como
  cancelar
status: To Do
assignee: []
created_date: '2026-12-04 16:09'
updated_date: '2026-12-04 16:23'
labels:
  - contas
dependencies: []
priority: medium
type: bug
ordinal: 317000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Caso real (04/12/2026, negócio #04700308): o caixa gerou o PIX de 43,19, aplicou o desconto e gerou outro de 41,03, que o cliente pagou. A primeira cobrança fica ATIVA e aparece em Aguardando pagamento (Contas → PIX e no negócio) até vencer, 3 dias depois (expiracao 259200, PixService.php:44/:116). O sistema só cria e consulta cobrança no banco; não cancela.

Cancelar = PATCH /cob/{txid} com status REMOVIDA_PELO_USUARIO_RECEBEDOR (API PIX padrão do Bacen, BB/Sicredi/Safra). Banco recusa se já paga. O negocios já trata REMOVIDA_PELO_USUARIO_RECEBEDOR como cancelada (TotalNegocio.vue CANCELADAS_PIX). Cancelamento só manual, um por vez (sem cancelar sozinho ao gerar outro ou fechar o negócio).

Junto, decidido no mesmo chat: o txid é PIXCOB + codpixcob com zeros (PixService.php:94/:181). Dev e produção usam a mesma conta de produção no banco e numeram o codpixcob cada um do seu lado: o txid gerado no dev colide com o da produção (o banco recusa ou o dev regrava a cobrança real). Nada no sistema extrai o codpixcob do txid; o vínculo PIX↔cobrança é pelo txid gravado.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Botão Cancelar na janela do QR Code do PIX no PDV (negocios)
- [ ] #2 Cancelamento manda o PATCH direto ao banco (BB, Sicredi, Safra) e grava o status devolvido; erro do banco é repassado; qualquer usuário logado pode
- [ ] #3 Depois de cancelar a janela fecha com o aviso Cobrança cancelada; cobrança cancelada não consulta sozinha nem mostra Transmitir, Mensagem e Imprimir
- [ ] #4 Cobrança nova vale 12 horas (era 3 dias) e o texto do Mensagem/WhatsApp diz até quando o PIX vale
- [ ] #5 txid novo de 35 dígitos: codpixcob(8) + codnegocio(8) + valor em centavos(14) + aleatório(5), sem colidir dev com produção
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Plano validado com o Fábio em 04/12/2026, item por item:
1. Botão Cancelar cobrança em vermelho na barra do PixCobDialog (components/cobranca), antes de Consultar; só com a cobrança ATIVA e sem pagamento. Vale para PDV, Pagamentos do Contas e baixa de títulos.
2. Janela de detalhe do Contas (PixDetalheDialog) NÃO ganha botão.
3. Confirmação simples, sem motivo.
4. Qualquer usuário logado (como transmitir/consultar).
5. Servidor cancela direto (PATCH /cob/{txid} status REMOVIDA_PELO_USUARIO_RECEBEDOR), sem consultar antes; repassa o erro do banco.
6. Depois de cancelar: fecha a janela e avisa.
7. txid = codpixcob(8) + codnegocio(8, zeros sem negócio) + valor em centavos(14) + aleatório(5) = 35 dígitos.
8. Validade 12 horas (43200 s) e o texto da mensagem diz até quando vale.
Gaps revisados com o Fábio em 04/12/2026:
- Teste no dev: o dev e a produção usam a mesma conta no banco. Cancelar no dev uma cobrança com txid antigo (PIXCOB+número) pode cancelar a real da produção. Decisão: sem trava no código; no dev só se testa o cancelamento em cobrança criada já com o txid novo.
- Cobrança NOVA (nunca transmitida): fica como está, sem botão.
- As cobranças antigas da coluna Aguardando pagamento vencem sozinhas em até 3 dias; nada a fazer.
- Mensagem: o horário de validade é criacao + expiracao do sistema (pode dar segundos antes do banco).
- O cancelamento atualiza a cobrança guardada no negócio (atualizarPixCobNegocio), senão ela continua em Aguardando Pagamento no PDV.
<!-- SECTION:NOTES:END -->
