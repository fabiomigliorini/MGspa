---
id: TASK-320
title: Confirmar com selfie as operações delicadas
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-13 03:04'
updated_date: '2026-12-22 20:28'
labels:
  - api
dependencies: []
priority: low
type: feature
ordinal: 331000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Decisão do Fábio em 14/12/2026 (no chat da TASK-310): o login continua com usuário e senha, e o rosto vira uma confirmação com selfie para as operações delicadas (cancelar negócio, estornar pagamento, ciente da escala, ciente do ponto). No computador, a tela mostra um QR code e a selfie é tirada no celular. O processo é genérico, feito uma vez só; os primeiros a usar são o ciente da escala (veio do AC #2 da TASK-310, fechada em 14/12/2026) e, junto, o ciente do espelho do ponto (decidido em 14/12/2026). A discussão fechou em 14/12/2026; os critérios de aceite saem das decisões abaixo.

Prova de vida (14/12/2026): o servidor sorteia 2 gestos, em ordem, entre piscar, virar para a esquerda, virar para a direita e levantar a cabeça, a tela mostra um passo de cada vez e a Human confere cada um no celular; o servidor compara a assinatura do rosto com a da galeria. Segura foto e vídeo na frente da câmera, sem serviço novo. Não segura quem chama a API direto dizendo que cumpriu: para isso, o celular mandaria um quadro de cada passo e um serviço Node com a Human refaria a conferência (plano original abaixo). A tela é a mesma nas duas; fica para depois, se for preciso.

Validade (14/12/2026): depois da selfie, as operações da mesma pessoa não pedem outra por 10 minutos, só no aparelho que pediu a confirmação (o login daquele aparelho). Valer em qualquer aparelho deixaria quem tem a senha aproveitar a selfie que a pessoa tirou em outro lugar.

Quem confirma é sempre o usuário logado (14/12/2026): o ciente só se assina no login do próprio colaborador, no celular dele ou num computador da loja lendo o QR code com qualquer celular. Sai a assinatura do colaborador no aparelho do gerente (doc-10, Publicação e ciente): a lista de cientes pendentes do gerente fica só para ver quem falta; o doc-10 muda junto.

O que fica guardado (14/12/2026): só o resultado de cada confirmação (quem, quando, a operação e a semelhança), sem a foto. No ciente assinado e no PDF do espelho, embaixo do desenho, vem "Confirmado pelo rosto em dd/mm/aaaa hh:mm" ou "Sem selfie: sem rosto marcado"; a semelhança fica guardada, mas não aparece.

QR code (14/12/2026): o celular não precisa estar logado. O código vale uma vez só, por uns 2 minutos, e só serve para a selfie daquela pessoa naquela operação; qualquer celular serve, e quem confirma é o rosto. O computador espera e segue quando o celular confirmar. A janela abre a câmera do próprio aparelho (celular ou computador com webcam); sem câmera, mostra o QR code direto, e sempre há um botão para passar ao QR.

Termo da LGPD (14/12/2026): versão 2, com a finalidade das operações delicadas, e todo mundo assina de novo. A versão 1 deixa de valer até para o ponto: quem não assinar a 2 passa a bater o ponto com usuário e senha. A versão 2 entra no lugar da 1, sem prazo de transição: quem já assinou a 1 assina a 2 com o RH e, até lá, bate o ponto com usuário e senha. Hoje PessoaConsentimentoService::assinar recusa quem já tem termo ativo; com a versão 2, recusa só quem já tem a versão atual. A versão 2 se assina só com o RH, na tela dele, como a 1; as fotos já marcadas continuam marcadas e voltam a valer quando a pessoa assina a versão 2, sem tirar foto de novo.

Sem rosto (14/12/2026): quem não tem rosto marcado ou não assinou a versão 2 segue o caminho que cada operação decidir quando for ligada. No ciente da escala, assina só com o desenho.

Selfie que falha (14/12/2026): no ciente, quem tem rosto marcado não assina sem a selfie. Se a câmera não abre, o rosto não confere ou o celular não roda a Human, tenta de novo, no celular dele ou num computador da loja lendo o QR code com qualquer celular. Sem esse bloqueio, quem quer fraudar diria "não consegui" e o desenho sozinho resolveria. Quem nunca confere (foto de referência ruim, mudou muito, não consegue os gestos): depois de algumas tentativas, a janela diz "Seu rosto não conferiu. Peça ao RH para tirar a foto de novo." Não existe exceção; o caminho é sempre o RH arrumar a foto.

Abaixo, o plano original do login pelo rosto. O desenho da conferência no servidor continua valendo para a confirmação.

Pedido do Fábio em 12/12/2026: a pessoa entra no sistema pelo celular olhando para a câmera, e o sistema confere que é ela mesma pelo rosto do cadastro (a foto marcada como rosto na galeria, tblpessoamidia.assinaturarosto, com o termo da LGPD), ligado ao usuário pelo tblusuario.codpessoa.

Por que não a biometria do próprio celular (passkey/WebAuthn): ela prova quem desbloqueia o aparelho, não quem é a pessoa do cadastro. O Fábio já viu gente cadastrar no celular um rosto e dizer que é outra pessoa.

Por que o desafio não pode ficar só no celular: a Human roda no navegador e o servidor recebe só a assinatura ou uma foto. Quem quer fraudar chama a API direto com uma foto da pessoa (a do WhatsApp serve) e diz que cumpriu o desafio; a foto bate com o cadastro porque é mesmo a pessoa.

Como fecha: o desafio continua no celular (a pessoa vê na hora "agora pisque"), mas o servidor sorteia a ordem e refaz a conferência nos quadros de cada passo. A Human já traz a versão para Node no mesmo pacote; no servidor ela roda num serviço ao lado da API, que é PHP. A versão normal depende do binário do TensorFlow, que não roda no Alpine dos containers; a versão WASM (dist/human.node-wasm.js) roda. Mesma VERSAO nos dois lados (components/midia/rosto.js): trocar a versão troca o modelo e as fotos de rosto precisam ser marcadas de novo.

Limite conhecido: deepfake ao vivo por câmera virtual, obedecendo aos comandos, passa. No navegador não dá para provar que a imagem veio da câmera de verdade; só um serviço pago com prova de vida certificada (unico check, AWS Rekognition Face Liveness) fecha essa porta.

Prioridade baixa por decisão do Fábio em 12/12/2026: a solução ficou complexa (serviço novo no servidor).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Termo da LGPD versão 2, com o texto aprovado pelo Fábio, no lugar da 1: quem só tem a 1 assina a 2 com o RH, as fotos já marcadas voltam a valer, e até lá a pessoa bate o ponto com usuário e senha
- [x] #2 Janela de confirmação com selfie: abre a câmera do aparelho; sem câmera, mostra o QR code direto, e sempre há um botão para passar ao QR
- [x] #3 O servidor sorteia 2 gestos em ordem (piscar, virar para a esquerda, virar para a direita, levantar a cabeça); a tela mostra um de cada vez e a Human confere cada um no celular
- [x] #4 O servidor compara o rosto com o da galeria do usuário logado e guarda o resultado (quem, quando, a operação e a semelhança), sem a foto
- [x] #5 QR code vale uma vez só, por uns 2 minutos, abre em qualquer celular sem login, e o computador segue quando o celular confirma
- [x] #6 A confirmação vale 10 minutos para o mesmo usuário, só no aparelho que pediu
- [x] #7 Depois de algumas tentativas sem conferir, a janela diz: Seu rosto não conferiu. Peça ao RH para tirar a foto de novo.
- [x] #8 Ciente da escala confirmado com selfie (era o AC #2 da TASK-310): quem tem rosto marcado não assina sem a selfie; quem não tem assina só com o desenho
- [x] #9 Ciente do espelho do ponto confirmado com selfie, igual ao da escala
- [x] #10 Ciente só se assina no login do próprio colaborador: sai a assinatura no aparelho do gerente, a lista de pendentes fica só para ver quem falta, e o doc-10 muda junto
- [x] #11 Ciente assinado e PDF do espelho mostram, embaixo do desenho, Confirmado pelo rosto em dd/mm/aaaa hh:mm ou Sem selfie: sem rosto marcado
- [x] #12 O piscar é percebido no celular: no passo do piscar, a Human lê os olhos com o modelo dos olhos
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Texto do termo da LGPD versão 2, aprovado pelo Fábio em 14/12/2026, já reformulado para servir ao cliente e ao colaborador (TASK-326). Vai para PessoaConsentimentoService::TEXTO[2]; {nome}, {cpf}, {empresa} e {data} como na versão 1:

Termo de consentimento — uso da imagem do rosto

Eu, {nome}, CPF {cpf}, autorizo {empresa} a usar as fotos do meu rosto tiradas neste cadastro para:

1. Confirmar a minha identidade:
- se eu for cliente, quando eu comprar ou autorizar uma compra no meu nome, ou quando comprar no nome de um cliente que me autorizou;
- se eu for colaborador, quando eu bater o ponto, der ciente da minha escala de folgas ou do espelho do meu ponto, cancelar uma venda ou estornar um pagamento no sistema.

Para isso, o sistema transforma a foto numa assinatura numérica do rosto (dado biométrico) e compara com o rosto que aparece na câmera naquela hora. Para mostrar que é uma pessoa de verdade, e não uma foto, o sistema pode pedir que eu faça alguns gestos na frente da câmera, como piscar ou virar o rosto.

2. Me identificar no sistema, mostrando a foto no meu cadastro para quem me atende.

As fotos e a assinatura do rosto ficam no sistema da empresa. Só usuários logados podem vê-las, e elas não são repassadas a ninguém de fora. Quando confirmo a minha identidade pela câmera, a imagem não é guardada: fica registrado só que confirmei, quando, para qual operação e o quanto o rosto conferiu.

Posso retirar este consentimento quando quiser, pedindo ao RH ou ao Financeiro. A partir daí, a assinatura do meu rosto é apagada e as fotos deixam de confirmar a minha identidade, mas podem continuar no meu cadastro para me identificar. Se eu for cliente, a loja passa a confirmar a minha identidade nas compras de outra forma. Se eu for colaborador, passo a bater o ponto com usuário e senha e a dar o ciente só com a assinatura desenhada.

Se eu for colaborador, as fotos tiradas na batida do ponto não dependem deste consentimento. Quando o meu rosto é reconhecido, a foto serve só para isso e é descartada. Quando bato o ponto com usuário e senha, a foto fica guardada até 60 dias depois de o RH conferir a batida.

Este termo substitui o que eu tiver assinado antes sobre o uso do meu rosto.

Sinop, {data}

As operações estão listadas uma a uma porque a LGPD anula autorização genérica (art. 8º, § 4º): operação nova que passar a pedir a selfie pede uma versão 3.

Testes de 15/12/2026 (dev, dados apagados no fim):
- API, num script com rollback: pedir, desafio sem login, rosto que não confere, rosto da galeria, código usado de novo (409), vencido (410), 3 tentativas (recusado com a mensagem do RH), 10 minutos, outro usuário (404/403), ciente da escala e do ponto com e sem rosto, texto embaixo da assinatura e no PDF do espelho. Tudo OK.
- Navegador (headless, câmera falsa): Minha escala > Conferir e assinar > janela da selfie com a câmera > Usar o celular (QR) > a página /rosto/{codigo} sem login > o celular confere > o computador fecha a janela e assina o ciente com a selfie. Termo do rosto da galeria com o aviso da versão 1.
- Corrigido no caminho: o ciente do espelho do ponto não assinava para ninguém desde a TASK-312 (a rota validava com o request da escala, que exige a lista de cientes: 422 The cientes field is required); o contador do QR mostrava frações de segundo; o texto do termo sumia quando aparecia o aviso da versão antiga.
- Falta conferir num celular de verdade: os gestos (piscar, virar para cada lado, levantar) com a Human e a janela sem câmera indo direto para o QR (#2 e #3).

Piscar que não passava (22/12/2026): em produção, de 55 desafios dos documentos, os com piscar confirmaram 56% (15 de 27) e os sem piscar 82% (23 de 28); por gesto, o piscar falhou 12 de 27. Causa: a abertura dos olhos saía só da malha do rosto, com o modelo dos olhos da Human desligado, e a malha quase não mexe a pálpebra. Na foto 9 do Fábio com os olhos pintados de fechados, a malha leu 94% da abertura de olhos abertos (o desafio pedia menos de 60%); com o modelo dos olhos, 40%. Decisão do Fábio (22/12/2026): melhorar a leitura, sem tirar o piscar do sorteio.
- components/midia/rosto.js: o modelo dos olhos (iris, 2,6 MB) liga só no detect do piscar (medirRosto com olhos); a assinatura (galeria, ponto, frente e fim do desafio) continua sem ele, e o modelo baixa só quando o desafio abre (carregarOlhos), não para quem só lê a assinatura.
- MgDesafioRosto.vue: a régua do piscar é a maior abertura vista no próprio passo, medida com o modelo dos olhos (a do quadro de frente sai sem ele); fechado abaixo de 70% dela (era 60% da do quadro de frente) e aberto de novo acima de 80%.
- Teste (dev, headless, câmera falsa com a foto 9 piscando por meio segundo): o desafio só com piscar confirmou 1,6 s depois de pedir o gesto; com a câmera parada, sem piscar, não passou (Não percebi o gesto, nos 20 s). No headless, cada quadro com o modelo dos olhos levou uns 30% a mais (de 200 para 260 ms). As confirmações de teste 27 e 28 foram apagadas.
- Falta o teste num celular de verdade, principalmente nos mais simples.

Teste do Fábio no celular (22/12/2026), no dev, com desafios só de piscar: funcionou.

Fechada em 22/12/2026 por decisão do Fábio: #3 provado nos desafios dos documentos em produção (virar e levantar) e no teste dele do piscar novo; #2 está no código (sem câmera, a janela vai direto ao QR; com câmera, o botão Usar o celular) e fica valendo sem o teste num computador sem câmera.
<!-- SECTION:NOTES:END -->
