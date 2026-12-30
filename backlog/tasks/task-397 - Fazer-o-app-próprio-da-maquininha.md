---
id: TASK-397
title: Fazer o app próprio da maquininha
status: To Do
assignee: []
created_date: '2026-12-30 16:49'
labels:
  - negocios
dependencies: []
priority: high
type: feature
ordinal: 403000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: conversas de 12/12/2026 e 30/12/2026. A integração com a SafraPay pela Saurus para toda semana: o app da Saurus trava na maquininha, e em 30/12 caiu a API deles. O contorno é passar o cartão direto no app da Safrapay e lançar à mão. Decisão do Fábio (30/12/2026): fazer o nosso app na maquininha.

Desenho: cada maquineta tem uma fila de cobranças. O PDV põe uma (modo pinpad); o escritório põe várias (modo entregador, sem roteirização). Com uma, o app vai direto para a forma de pagamento; com várias, mostra a lista. PIX não entra: é cobrado no sistema. O servidor não sabe qual é a adquirente; o app tem uma ponte por adquirente (cobrar, cancelar, consultar pelo nosso id, imprimir), começando pela Safra. Cielo, Stone etc. depois são outra versão do mesmo app.

O app é o MGpos (/opt/www/MGpos, Java puro, o do totem do Gertec, TASK-332), com duas versões no mesmo projeto: gertec e safra. Não dá para ser o mesmo APK: o MGpos é minSdk 30 e se declara tela inicial; a Safra exige minSdk 22, proíbe a tela inicial e pede a category "safra"; na maquininha Safra a instalação é pela loja dela (função 9998), depois de ela assinar o APK.

SDK da Safra (v2.5.9, jun/2025): https://drive.google.com/drive/folders/1_pofB-Xba9CJZh5H7SjoUvj3cRQ3qOCa (.aar, Javadoc, INSTRUCOES.pdf e app de exemplo com o fonte). O repositório do MGpos é público: o .aar fica fora do git.
- Cobrança: Gerenciador.realizaTransacao (valor em centavos; débito, crédito à vista ou parcelado; parcelas; nosso id de até 36 caracteres) devolve NSU, autorização, bandeira, cartão mascarado e os comprovantes. findTransactionFromId consulta pelo nosso id.
- Cancelamento: CANCELAMENTO_VIA_NSU, só no mesmo dia, com a senha de cancelamento do lojista (o app pode mandar pronta ou a Safrapay pede na tela).
- O SDK não lista transações nem devolve totais: RELATORIO só abre a tela de relatório da Safrapay.
- requestExclusiveSale: com o nosso app como "Aplicativo padrão" na Safrapay, a venda iniciada na Safrapay cai no nosso app.
- Sem WebView e sem Google Play Services. O chip da Safra não tem internet liberada: as URLs se pedem a sustentacao.pos@safra.com.br, com prazo de até 14 dias.
- Terminal de teste (HML) pela área de produtos da Safrapay. A maquininha da loja (Sunmi P2-B, Android 7.1.1, 887 MB de RAM) não aceita APK de fora.

Fica para decidir quando a fase chegar: a senha de cancelamento (o app manda ou o operador digita); se a avulsa vira pagamento ou só registro (pela TASK-220, hoje só registro); o que a entrega cobrada faz com o negócio; o juro do parcelado escolhido na maquininha.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Servidor: fila de cobranças por maquineta (tblmaquinetacobranca) e o que a maquininha fez (tblmaquinetatransacao); a maquininha se identifica como dispositivo (v1/pdv/dispositivo, X-Pdv), ligada à maquineta
- [ ] #2 MGpos com a versão safra, em Java: ponte da Safra e simulador para testar sem maquininha
- [ ] #3 App cobra a fila: uma cobrança vai direto para a forma, várias viram lista; guarda e reenvia o resultado e consulta a Safra pelo id se cair no meio
- [ ] #4 PDV recebe no cartão pela fila da maquineta, no lugar da Saurus
- [ ] #5 Tela Hoje no app: transações do dia, total por forma, reimpressão e cancelamento no mesmo dia
- [ ] #6 Cobrança avulsa no app, com a venda exclusiva ligada
- [ ] #7 Entregas mandadas para a maquineta (modo entregador)
<!-- AC:END -->
