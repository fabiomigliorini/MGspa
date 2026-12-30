---
id: TASK-332
title: Imprimir a senha do totem no PDA
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-18 22:58'
updated_date: '2026-12-29 15:48'
labels:
  - negocios
dependencies: []
priority: low
type: feature
ordinal: 343000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: conversa de 18/12/2026. O Fábio quer usar um PDA Android com impressora embutida como totem de senhas do xerox (TASK-323).

Aparelho do teste: Gertec TSG810 (TS-G810), chegou em 29/12/2026: Android 11, com Play Store, térmica de 58 mm, bobina de até 40 mm.

Hoje a senha sai pela API → Ably → MGprint num computador com a térmica (PDF de 80 mm). O MGprint não alcança a impressora embutida do PDA.

Decisão de 29/12/2026: nem RawBT nem o /totem no Chrome ou dentro de um app. O totem é reescrito como um app Android nativo, leve e simples, que usa só o backend que já existe (as rotas v1/atendimento/totem* e o cadastro do dispositivo em v1/pdv/dispositivo, com o uuid no X-Pdv) e imprime a senha direto na impressora do aparelho pelo kit da Gertec.

O kit e os exemplos da Gertec saíram do GitHub (gertecdeveloper/Projetos-Gertec) e ficam no portal da Gertec no Jira (gertec.atlassian.net), com login.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 A senha tocada no totem do PDA sai na impressora dele, sem a janela de impressão do Android
- [x] #2 A senha impressa cabe nos 58 mm, com o número, a fila e o QR
- [x] #3 O totem roda no Gertec como app Android nativo, com as telas do /totem e a mesma API
- [x] #4 Totem do tablet (Negócios /totem) com a mesma tela do Gertec: cabeçalho só com o setor, textos dos cards, card Ganhe tempo e desconto e a tela dos passos com o QR
- [x] #5 Setor com fila de atendimento marcado na janela Editar Setor (Pessoas > Empresas), com o selo Fila no card do setor
- [ ] #6 Ao ligar o Gertec antes do Wi-Fi subir, o totem tenta falar com o servidor de novo sozinho, contando no botão Tentar de novo
- [x] #7 O app de registro por QR que vem no Gertec (Pulsus) não abre mais por cima do totem
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
29/12: aparelho no USB do computador do Fábio (adb do platform-tools do Google, sem instalar nada). Confirmado: TS-G810, Android 11, NFC (android.hardware.nfc e hce), tela de 720x1280 em pé. Por dentro é um Feitian F100 (ro.ft.product.model). A loja de apps que vem nele é a Aurora Store. A impressora não usa GEDI (GPOS800) nem a EasyLayer do TSG820 (Urovo, pública no GitHub da Gander-Ltd): ela atende pelo serviço com.ftpos.apiservice (ação com.pos.aidl.remote.service, interfaces IServiceManagerF100 e IPrinterF100, 384 pontos de largura). Não há documentação pública dessa interface: foi lida no APK do próprio aparelho. A trava do serviço é uma licença do aparelho (/mnt/vendor/nvcfg/FTLicense/result.txt), não do app que chama. Portal da Gertec: o Fábio não conseguiu se cadastrar.

29/12: o app se chama MGpos e mora em /opt/www/MGpos (projeto próprio, fora do MGspa; br.com.mgpapelaria.mgpos, Java, sem AndroidX). FtPrinter.java fala com o serviço pelos códigos do IPrinterF100. Compila em container descartável: docker run --rm --user 1000:1000 -v mg-android-sdk:/sdk -v mg-android-gradle:/gh -e GRADLE_USER_HOME=/gh -e ANDROID_USER_HOME=/gh/android -e ANDROID_HOME=/sdk -v /opt/www/MGpos:/proj -w /proj gradle:8.10-jdk17 gradle assembleDebug

29/12 (tarde): o totem está no MGpos (as telas do /totem: filas, senha com QR, Vim buscar com os 4 dígitos do celular e o QR do pedido). Sem login: o app se cadastra sozinho em v1/pdv/dispositivo, com a localização, e nasce inativo até o Administrador ativar no Negócios. A rota saiu do auth:api em api/routes/api.php, com throttle de 10 por minuto. No dev o aparelho é o #00000526 (Gertec Copias Botanico, setor Cópias Botânico), e o Botânico ganhou indicadorfila para o teste. A tela Servidor (Produção, Dev ou Personalizado) abre pelas telas de erro ou segurando o cabeçalho das filas por 5 s. O certificado do api-dev vai fixado no app. O MGpos é a tela inicial do Gertec: abre ao ligar e o Android reabre se fechar.

29/12 (tarde): impressão afinada com o Fábio. O engasgo da térmica era no QR: o QR do papel passou a 3 pontos por quadradinho (1,4 cm) e a escuridão a 2 (de 0 a 6), o que deixou um bloco de teste de 2,1 s em 1,5 s no USB do computador; no carregador ele já engasga menos. Os pontinhos no QR não ganharam tempo nenhum e foram descartados. O texto do papel sai todo em negrito, sem suavizar e a 3 mm da borda, porque a letra fina pequena saía falhada. O convite virou 'GANHE TEMPO E DESCONTO' e 'Leia o QR, adiante seu pedido e ainda pague menos!', também no papel de 80 mm do MGprint (senha-termica.blade.php); a retirada segue 'Acompanhe sua vez pelo celular'.

29/12 (tarde): o papel do Gertec ficou sem a unidade e sem 'Sua senha', com o setor maior, linhas em branco entre o QR, o convite e a data, o setor maior e a data sem negrito; o QR do papel foi para 4 pontos por quadradinho (1,85 cm). O 'i' da letra pequena em negrito parece 'l': nenhuma fonte resolveu (a tira com Roboto Bold, Roboto Medium, Atkinson Hyperlegible, DejaVu e Droid Sans no tamanho 24 saiu ruim em todas) e a letra de 30 ficou feia; ficou a de 24. O papel de 80 mm (senha-termica.blade.php) recebeu o mesmo layout. Um PDF só para os dois foi testado e descartado: o PDF do backend convertido em imagem no Gertec imprime no mesmo ritmo por linha, mas a letra engorda (mais engasgo), o papel sai mais comprido e o QR, com quadradinhos desiguais, não lê. Os dois papéis ficam desenhados cada um no seu lugar.

29/12: Vim buscar testado no Gertec depois da correção (o URLEncoder.encode com Charset só existe a partir do Android 13 e derrubava o app): 3659 sem serviço pronto deu a senha de retirada T006, impressa, sem travar.

29/12: tela do Gertec refeita (commit e127677 no MGpos): cabeçalho só com o setor, título maior, cards com texto curto e iguais na altura (12dp nas laterais, entre eles e embaixo), o card Ganhe tempo e desconto (ícone de celular) no lugar do QR, e a explicação com as etiquetas Menos espera e Com desconto, os 4 passos para imprimir PDFs e fotos, o QR e o Voltar contando 15 s. O tablet (negocios/src/pages/TotemPage.vue) ficou com os mesmos textos e etapas, no arranjo dele: os 3 cards lado a lado e, numa linha inteira embaixo, o Ganhe tempo e desconto com as etiquetas, que abre a explicação em duas colunas (passos à esquerda, QR e Voltar à direita). O 2x2 dividindo a tela foi testado e descartado (feio na tela grande). A grade ganhou um div de fora com a largura: o full-width na própria grade anulava o recuo do q-col-gutter e deslocava os cards para a direita. O papel de 80 mm já estava igual ao do Gertec desde o 0ff7f209b.

29/12: AC #5. A janela Editar Setor do Pessoas (Empresas) ganhou a chave 'Fila de atendimento' (tblsetor.indicadorfila, que já existia desde o setor_fila.sql e só se marcava à mão); SetorStoreRequest e SetorUpdateRequest aceitam o indicadorfila; o card do setor mostra o selo Fila.

29/12: ao ligar, o Wi-Fi sobe depois do app e o totem dava Não consegui falar com o servidor. Agora, quando o erro é de comunicação (Api.Erro status 0: sem rede, sem resposta ou resposta inesperada), o Tentar de novo conta 10 s e tenta sozinho até conseguir; os avisos que dependem do Administrador (inativo, não habilitado, setor sem fila) continuam esperando o toque, e abrir o Servidor para a contagem. Testado no Gertec com o Wi-Fi desligado e religado: entrou sozinho.

29/12: o app que pedia registro lendo um QR e abria de vez em quando por cima do totem é o Pulsus (mobi.pulsus, AgentProd.apk em /system/app), gerenciador de aparelhos para empresas que vem de fábrica no Gertec; sem conta na Pulsus ele não se cadastra e cai na tela de erro. Abre ao ligar, ao entrar ou sair do carregador e quando o Wi-Fi muda, e volta a tentar de tempos em tempos (11:20 e 11:22 no mesmo boot). Não é administrador do aparelho. Desligado com adb shell pm disable-user --user 0 mobi.pulsus (religa com pm enable mobi.pulsus; um reset de fábrica o traz de volta); o comando entrou nos passos de instalação do README do MGpos. Impressora (com.ftpos.apiservice) e atualização do sistema (com.ft.remotesystemupdate) são outros apps e seguem ligados.
<!-- SECTION:NOTES:END -->
