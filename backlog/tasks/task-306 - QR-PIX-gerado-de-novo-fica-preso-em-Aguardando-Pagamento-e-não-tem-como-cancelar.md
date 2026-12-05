---
id: TASK-306
title: >-
  QR PIX gerado de novo fica preso em Aguardando Pagamento e não tem como
  cancelar
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-04 16:09'
updated_date: '2026-12-05 20:01'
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
- [x] #1 Botão Cancelar na janela do QR Code do PIX no PDV (negocios)
- [x] #2 Cancelamento manda o PATCH direto ao banco (BB, Sicredi, Safra) e grava o status devolvido; erro do banco é repassado; qualquer usuário logado pode
- [x] #3 Depois de cancelar a janela fecha com o aviso Cobrança cancelada; cobrança cancelada não consulta sozinha nem mostra Transmitir, Mensagem e Imprimir
- [x] #4 Cobrança nova vale 12 horas (era 3 dias) e o texto do Mensagem/WhatsApp diz até quando o PIX vale
- [x] #5 txid novo de 35 dígitos: codpixcob(8) + codnegocio(8) + valor em centavos(14) + aleatório(5), sem colidir dev com produção
- [x] #6 Padrão novo do txid revisado com o Fábio
- [x] #7 Testado no dev com cobrança de verdade: criar e cancelar um PIX em cada banco (BB, Sicredi e Safra)
- [x] #8 Banco que responde sem JSON (BB e Sicredi) mostra Erro N na API Pix do banco, como o Safra
- [x] #9 Fechar ou cancelar o negócio cancela sozinho as cobranças PIX ativas dele
- [x] #10 Janela do QR com o canto direito arredondado: título e botões fixos, só o meio rola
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

Testes (05/12/2026): servidor contra banco falso local (BB, Sicredi, Safra): PATCH /cob/{txid} com status REMOVIDA_PELO_USUARIO_RECEBEDOR e token certo; sucesso grava REMOVIDA; erro padrão Bacen, erro do BB e 502 HTML repassam o erro e mantêm ATIVA. Bug achado e corrigido: resposta sem JSON do Sicredi/BB era gravada como cancelada; agora só grava o status que o banco devolveu, e status diferente de REMOVIDA (ex.: CONCLUIDA) é gravado e avisado como erro. Tela (Playwright, API simulada): botão só com ATIVA sem pagamento, confirmação, erro mantém a janela, sucesso fecha/avisa o negócio/para de consultar, cancelada sem Transmitir/Mensagem/Imprimir, Mensagem com 'O PIX vale até 04/12/2026 às 23:29'. Falta o teste real no banco, no dev, com cobrança de txid novo.

Barra da janela do QR quebrava em duas linhas com o botão novo: rótulos encurtados a pedido do Fábio (Transmitir→Enviar, Mensagem→Copiar, Cancelar cobrança→Cancelar), cada um com tooltip explicando.

Revisão local (04/12/2026): o cancelamento passou a seguir o mesmo caminho do transmitir e do consultar. Cada banco (PixBbService, PixSicrediService, PixSafraService) grava o status que o banco devolveu e devolve a cobrança; o PixService::cancelarPixCob, ao lado do consultarPixCob, só confere ATIVA, escolhe o banco e avisa erro se o status gravado não for REMOVIDA_PELO_USUARIO_RECEBEDOR. Resposta sem JSON continua sem gravar nada (erro como no transmitir/consultar).

Padrão do txid revisado com o Fábio (04/12/2026): fica como está. O negócio e o valor estão no txid para rastrear em caso de erro; marca de ambiente (dev x produção) dispensada, porque com o valor e o aleatório a colisão é praticamente impossível.

Resposta sem JSON (05/12/2026, decidido com o Fábio): BB e Sicredi ganharam a função requisicao igual à do PixSafraApiService. Transmitir, consultar, cancelar e PIX recebidos passam por ela; resposta que não é JSON vira 'Erro {código HTTP} na API Pix do BB/Sicredi: <o que veio>' em vez do erro do PHP. O token do Sicredi ficou como estava (já trata o código HTTP).

Teste do Fábio (05/12/2026): a janela do QR mostrava o status cru REMOVIDA_PELO_USUARIO_RECEBEDOR; agora mostra CANCELADA (textoStatus no PixCobDialog).

Mudança de decisão (05/12/2026, pedido do Fábio): além do botão manual, fechar ou cancelar o negócio passa a cancelar sozinho as cobranças PIX ATIVAS dele (antes estava decidido só manual). Precedente: SaurusService::cancelarPedidosAbertosNegocio (SafraPay, TASK-233), chamado no início do PdvNegocioService::fechar e no cancelar.

Automação (05/12/2026): NegocioService::cancelarCobrancasAbertas roda no começo do PdvNegocioService::fechar e no cancelar (no lugar da chamada só do SafraPay). Decidido com o Fábio que fica no começo: consulta tudo antes, o pago vira pagamento e os totais do fechamento acusam se sobrar; só o resto é cancelado. Cada integração: SaurusService::cancelarPedidosAbertosNegocio (já existia), PagarMeService::cancelarPedidosAbertosNegocio (Stone: consulta e cancela o pendente) e PixService::cancelarPixCobAtivasNegocio (consulta e cancela a ATIVA). Falha de integração só vai para o log. Stone pago sem o cartão (TASK-228): o consultarPedido agora grava o valorpago, e o pedido com valor pago não é cancelado. Efeito conhecido: F3 apertado antes do cliente pagar cancela o QR/pedido no banco mesmo se o fechamento for recusado.

F3 parecia travado enquanto o servidor consulta e cancela no banco: o IndexPage do negocios abre a janela 'Aguarde, finalizando…' com spinner enquanto espera o fechar (pedido do Fábio, 05/12/2026).

Depois do commit (05/12/2026): a janela do QR rolava o card inteiro, o título sumia e a barra de rolagem deixava o canto direito quadrado. PixCobDialog no padrão da casa (TransferirCaixaDialog, MgCobrancaDialog): q-card column no-wrap e o corpo col scroll.
<!-- SECTION:NOTES:END -->
