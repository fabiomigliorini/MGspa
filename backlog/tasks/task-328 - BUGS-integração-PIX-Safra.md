---
id: TASK-328
title: BUGS integração PIX Safra
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-17 16:59'
updated_date: '2026-12-17 19:13'
labels:
  - negocios
dependencies: []
priority: critical
type: bug
ordinal: 339000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Cobrança PIX do Safra paga pelo cliente some do negócio e a venda fica sem o pagamento (negócio #04717403, cobrança 303655, 16/12/2026). A janela do QR fecha sozinha enquanto o cliente paga.

Critical: o cliente paga, a venda continua aberta sem o pagamento e o caixa pode cobrar de novo; a consulta automática que corrigiria sozinha está parada no Safra desde 07/12.

Regra decidida com o Fábio: no nosso banco de dados só entra o que a gente conferiu, nunca o status que o banco manda. Paga = tem PIX gravado em tblpix; sem PIX é pendente. Se o sistema do banco falhar, não repetimos o erro aqui.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Consulta da cobrança (BB, Sicredi e Safra) não grava o status que o banco manda: só importa o PIX
- [x] #2 Cobrança só fica CONCLUIDA quando um PIX dela é gravado em tblpix, venha da janela, da consulta automática ou do webhook
- [x] #3 Envio ao banco só marca ATIVA quando volta com o QR (copia-e-cola)
- [x] #4 Cobrança sem PIX e com o prazo vencido (criação + expiração) fica EXPIRADO pelo nosso relógio
- [x] #5 Cobrança só fica cancelada quando o nosso pedido de cancelar é aceito
- [x] #6 Janela do QR não fecha nem para de consultar enquanto a cobrança não tem PIX
- [x] #7 SQL em api/database acerta as cobranças já gravadas: com PIX = CONCLUIDA; CONCLUIDA sem PIX volta a ATIVA ou EXPIRADO pelo relógio (rodado no dev)
- [x] #8 Consulta de PIX recebidos do Safra funciona apesar da resposta acima de ~1 KB vir quebrada (no máximo 3 PIX por página; se mesmo os 3 quebram, busca um por um)
- [x] #9 Consulta de PIX recebidos (automática, nos três bancos) começa de onde a última consulta completa chegou (o fim dela) menos 1 hora; portador sem horário gravado consulta as últimas 36 horas
- [x] #10 Janela Consultar PIX do Contas não consulta sozinha: abre com cada portador marcado e o horário de início sugerido, e só consulta quando o usuário confirma
- [x] #11 Filtro de horário do GET /pix do Safra, 3 horas fora, tratado no código do Safra com o porquê comentado
- [x] #12 Resposta do Safra fora do padrão na consulta de PIX recebidos mostra na janela o que veio e não conta a consulta como completa
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Investigação (17/12/2026):
- Corrida: o PDV consultou a cobrança 303655 às 14:14:33, no mesmo segundo do pagamento (PIX E26555235202612161814216OavEgFt3, R$ 6,00, 2026-12-16T18:14:33.366Z). O Safra respondeu CONCLUIDA sem a lista pix; o consultarPixCob gravou o status do banco e não importou PIX nenhum, então não criou o pagamento. Hoje o GET /cob/{txid} traz o PIX.
- Janela do QR (components/cobranca/PixCobDialog.vue verificarConcluida) fecha ao ver CONCLUIDA e para de consultar.
- Lista do negócio (negocios/src/components/offline/TotalNegocio.vue) esconde a cobrança CONCLUIDA supondo que ela já virou pagamento (filtro do commit a5891b24a, TASK-100/TASK-43, sem ninguém pedir). Com a regra nova, CONCLUIDA = tem PIX = já aparece como pagamento.
- Os três bancos (PixBbService, PixSicrediService, PixSafraService) copiam o status do banco em transmitir, consultar e cancelar; importarPix nunca marca a cobrança como paga. Dev: 1.614 ATIVA e 1.427 EXPIRADO com PIX.
- GET /pix do Safra, desde 07/12: resposta acima de ~1 KB (4 PIX ou mais por página) vem com o corpo gzip corrompido (bytes trocados por EF BF BD, curl: incorrect header check); sem gzip volta 500 do Akamai (referência #112.43fbd217.1797525473.92d95171). Até 3 por página funciona. Para o chamado no Safra.
- O filtro inicio/fim do GET /pix do Safra está 3 horas fora: pedindo 18:00–18:01Z veio o PIX de 21:00:16Z (horário confirmado pela cobrança, criada 20:59:47Z). 176 PIX na conta da FDF em 36 horas.

Implementação (17/12/2026):
- PixService::conferirStatus é a regra num lugar só: tem PIX = CONCLUIDA; CONCLUIDA sem PIX volta a ATIVA; ATIVA sem PIX vencida pelo relógio (criacao + expiracao) = EXPIRADO. Roda no fim de consultarPixCob e no importarPix quando o PIX é de uma cobrança (consulta da janela, consulta automática, consulta manual).
- Os serviços dos bancos (PixBbService, PixSicrediService, PixSafraService) não gravam mais status: transmitir e consultar só gravam location/qrcode/txid; cancelar devolve o status que o banco respondeu e o PixService só grava REMOVIDA_PELO_USUARIO_RECEBEDOR quando é ele. ATIVA só quando a transmissão volta com o qrcode (NOVA → ATIVA).
- Janela do QR (PixCobDialog) e lista do negócio (TotalNegocio) sem mudança: leem o status do nosso banco, que agora é conferido.
- tblportador.pixconsultadoate: até onde a consulta dos PIX recebidos veio completa. PixService::inicioConsulta = pixconsultadoate - 1 hora (sem ele, 36 horas); PixService::consultaCompleta só anda para frente. pix:consultar começa dali e marca no fim, se todas as páginas vieram; a consulta manual marca na última página.
- pix:consultar: o BB sem PIX na janela volta sem paginacao e quebrava com Undefined array key paginacao (30 vezes no BB Centro em 17/12 no dev); agora conta como completa.
- Safra: 3 PIX por página (PixSafraApiService::consultarPix) e início recuado 3 horas (PixSafraService::consultarPix), com o porquê comentado.
- Contas, tela PIX: o botão abre a janela Consultar PIX com cada portador marcado e o início sugerido (MgInputData timestamp); só consulta em Consultar. GET v1/pix/portadores devolve o inicio; POST v1/pix/{codportador}/consultar recebe inicio e fim (o mesmo fim em todas as páginas).
- api/database/pix_cobranca_conferida.sql (rodado no dev): coluna nova e acerto das cobranças. Dev: 3.041 com PIX viraram CONCLUIDA (1.614 ATIVA e 1.427 EXPIRADO); 16.142 ATIVA sem PIX vencidas viraram EXPIRADO; nenhuma CONCLUIDA sem PIX.

Como testar (dev):
1. Contas, https://contas-dev.mgpapelaria.com.br:8086/pix, botão de atualizar: a janela abre sem consultar, todos marcados, com o início de cada banco; Consultar importa, o Safra sem erro. Abrir de novo: o início sugerido passa a ser o fim da consulta anterior menos 1 hora.
2. Negócios, PDV de teste com o PIX padrão do Safra: gerar o QR e pagar; a janela continua no QR consultando até o PIX chegar, fecha sozinha e o pagamento aparece.
3. Cancelar um QR não pago: a cobrança fica cancelada.

Testes (17/12/2026, dev):
- Regra do status (PixService::conferirStatus) em 9 cobranças de teste, sem banco: CONCLUIDA sem PIX no prazo = ATIVA; vencida = EXPIRADO; ATIVA sem PIX vencida = EXPIRADO; NOVA vencida e REMOVIDA sem PIX ficam; ATIVA/EXPIRADO/REMOVIDA com PIX = CONCLUIDA. Apagadas no fim.
- Caso real: cobrança de teste com o txid da 303655, gravada CONCLUIDA sem PIX; a consulta ao Safra (só leitura) importou o PIX e ficou CONCLUIDA com ele. PIX devolvido como estava e cobrança apagada.
- Ciclo com cobrança de verdade de R$ 1,00 no Safra, no BB Matriz e no Sicredi: NOVA → transmitida ATIVA com QR → consultada ATIVA → cancelada REMOVIDA → consultada REMOVIDA; cancelar de novo recusa. Cobranças apagadas do dev.
- pix:consultar no agendador do dev: primeira passada de 36 horas no Safra com 210 PIX em 2 min 14 s, sem erro; a seguinte desde o horário gravado menos 1 hora, 18 PIX em 12 s. BB Imperial e Andre Maggi sem PIX não quebram mais. --pagina não avança o horário; a consulta completa avança.
- Janela Consultar PIX (headless no contas-dev): abrir não consulta; início vazio recusa com Informe o início; desmarcado fica só leitura e não é consultado; nenhum marcado desabilita Consultar; Cancelar fecha sem consultar; Consultar usa o mesmo fim em todas as páginas e fecha sozinha sem erro; ao reabrir, o início é o fim da consulta menos 1 hora.
- Não testado: pagar um QR de verdade pelo Negócios (precisa de alguém pagando).

Página de 3 que quebra (17/12/2026, achado na consulta manual desde 01/12 no contas-dev):
- Safra FDF, página 9 de 3 (1.326 PIX desde 01/12): os 3 PIX trazem a mensagem do pagador (infoPagador) e a página passa de 1 KB; veio quebrada (190 bytes EF BF BD, Error while processing content unencoding: incorrect header check). Os mesmos 3, um por página, vêm certos (426, 491 e 493 bytes).
- PixSafraApiService::consultarPix: se a página de 3 quebra (curl 61, CURLE_BAD_CONTENT_ENCODING), busca os mesmos 3 com 1 por página e devolve como a página de 3 (paginacao refeita). Se um PIX quebra sozinho, o erro diz qual da consulta.
- Teste (dev, só a chamada ao Safra, sem gravar): páginas 8, 9, 10, 441 e 442 com a paginação de 3 certa; a 9 voltou com os 3 PIX.

Janela Consultar PIX refeita (17/12/2026, a pedido): lista estreita (320 px, altura fixa, só a lista rola), cada banco com o logo; clicar na linha marca/desmarca (marcada com fundo azul claro); marcada mostra o campo A partir de embaixo do nome, desmarcada mostra não consultar. GET v1/pix/portadores devolve também o codbanco, para o logo.

Resposta fora do padrão (17/12/2026, produção, Contas, Consultar PIX do Safra FDF desde 01/12, página 76): Undefined array key parametros em PixController::consultarPix. O Safra respondeu um json sem parametros e sem detail/title, o verificarErro deixou passar; o controller tomou a falta de paginacao como última página (regra do BB sem PIX) e marcou pixconsultadoate antes de quebrar. PixSafraService::consultarPix agora recusa a resposta sem parametros com o que veio (até 300 caracteres), e nem a janela nem o pix:consultar contam a consulta como completa.
<!-- SECTION:NOTES:END -->
