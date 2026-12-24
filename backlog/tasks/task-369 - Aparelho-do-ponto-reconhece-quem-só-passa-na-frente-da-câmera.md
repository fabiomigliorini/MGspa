---
id: TASK-369
title: Aparelho do ponto reconhece quem só passa na frente da câmera
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 21:00'
updated_date: '2026-12-24 22:05'
labels:
  - negocios
dependencies: []
priority: medium
type: feature
ordinal: 375000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Relatado pelo Fábio em 24/12/2026: no aparelho do ponto (/ponto do Negócios) a câmera fica ligada o tempo todo procurando rosto, e reconhece quem só passa na frente sem querer bater. Na mesma conversa: a confirmação do nome não tem como cancelar, a foto é pequena, a tela de ponto registrado fica travada tempo demais, e a mesma batida aparece de novo com o mesmo NSR quando a pessoa toca duas vezes.

Decidido em 24/12/2026: a câmera só liga quando a pessoa toca na tela de espera. Revisto no mesmo dia, depois de ver a câmera demorar para abrir no toque: ela fica ligada desde a entrada na tela, escondida atrás da espera e sem ler rosto; só o toque mostra e lê.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Tela de espera com a câmera ligada mas escondida, sem ler rosto, e o cartão inteiro tocável ("Toque para bater o ponto"); ao tocar, a câmera aparece na hora e procura o rosto por até 20 s, com um Cancelar; sem reconhecer, volta para a espera
- [x] #2 Confirmação do nome só com o Bater o ponto e um Cancelar vermelho, que volta para a espera sem bater (o "Não sou eu" saiu: quem vê outro nome cancela e bate com usuário e senha); a foto passa a ter 320 px de altura
- [x] #3 Ponto registrado com um botão Continuar, que volta na hora para a espera; sem toque, volta sozinho em 3 s
- [x] #4 "Bater com usuário e senha" tira a foto da câmera ligada, sem ler rosto, para a foto continuar indo para o RH
- [x] #5 Batida repetida em menos de 30 s (o servidor devolve a anterior, com o mesmo NSR) mostra "Esse ponto já estava registrado" no lugar de "Ponto registrado"
- [x] #6 Sem os modelos do reconhecimento (o site deles fora do ar), a tela avisa "Não consegui carregar o reconhecimento" com o Tentar de novo, em vez de mostrar o Toque e nunca achar o rosto
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Feito em 24/12/2026, só na tela /ponto do Negócios (negocios/src/pages/PontoPage.vue), sem mexer no servidor:
- espera: o estado novo 'espera' é o cartão branco inteiro tocável, com a câmera desligada; a Human carrega ao abrir a tela, para o toque não esperar o modelo; sem a Human, o cartão mostra o erro e o Tentar de novo, sem abrir a câmera;
- o toque liga a câmera e procura o rosto por TEMPO_LEITURA (20 s); o Cancelar da barra e o fim do tempo desligam a câmera e voltam para a espera; o Cancelar durante a abertura da câmera descarta o que chegar depois (querCamera);
- confirmação: só o Bater o ponto e o Cancelar vermelho (o Não sou eu saiu, pedido do Fábio em 24/12/2026); o MgAvatar retrato com 320px (240 x 320);
- ponto registrado: botão Continuar; TEMPO_FEITO de 6 s para 3 s; a câmera desliga assim que a batida volta;
- a batida repetida (o servidor devolve a anterior em menos de SEGUNDOS_REPETIDA, 30 s, com repetida: true) mostra 'Esse ponto já estava registrado';
- usuário e senha: a câmera liga com a janela, sem ler rosto, e desliga ao fechar; o Bater espera a câmera terminar de abrir antes de tirar a foto. No stores/ponto.js, sem foto (câmera que não abriu) a batida vai sem ela, como a API já aceita: antes o FormData quebrava.

Teste em 24/12/2026: Chrome sem tela no dev server (negocios-dev:9900/ponto), com a câmera falsa na foto de rosto do colaborador 37 e as chamadas do ponto simuladas no navegador (nada chegou à API, nenhuma batida gravada). Passou: espera com a câmera desligada; toque liga; Cancelar desliga; sem reconhecer, volta em 20 s com a câmera desligada; confirmação com a foto de 240 x 320 e o Cancelar; batida mostra o Continuar com a câmera já desligada e volta sozinha em 3 s; repetida mostra o aviso e o Continuar volta na hora; a janela de senha liga a câmera e desliga ao fechar; batida com senha logo depois de abrir a janela vai com a foto.

Testes de borda em 24/12/2026 (pedido do Fábio, depois do commit 885031b1a), no mesmo Chrome sem tela, com a API do ponto simulada. Três bugs achados e corrigidos na PontoPage.vue:
- tocar, cancelar e tocar de novo com a câmera ainda abrindo (o play() pendente) deixava a tela em 'Abrindo a câmera…' até os 20 s: o ligarCamera agora espera a abertura em curso e abre de novo se ela foi cancelada;
- fechar a janela da senha antes de a Human carregar mostrava o 'Toque para bater o ponto' e o toque não fazia nada: a espera mostra 'Preparando o reconhecimento…' até a Human estar pronta;
- o reconhecimento lento de uma leitura cancelada podia cair na leitura seguinte: cada volta à espera muda a rodada, e a resposta de outra rodada é descartada.
Passaram também: câmera negada (o aviso na barra, o Cancelar, e a batida com senha vai sem foto e registra); celular 390x844 e tablet 800x1280 de pé, com o Cancelar à vista sem rolar; e o roteiro principal de novo.
Sem bug, só anotado: com os modelos da Human fora do ar (CDN bloqueado), o human.load() não dá erro, a tela fica no 'Toque' e a câmera não acha rosto; é do components/midia/rosto.js, de antes desta task.

Câmera escondida e modelos fora do ar, 24/12/2026 (pedido do Fábio ao ver a câmera demorar para abrir no toque):
- a câmera liga ao entrar na tela (em paralelo com a Human) e só desliga ao sair dela; a espera e o ponto registrado a cobrem com o cartão branco, e a leitura só roda depois do toque (o ler() exige o estado 'procurando'). Se ela não abriu na entrada, o toque e a janela da senha tentam de novo;
- components/midia/rosto.js: o carregarHuman confere human.models.stats() depois do load() e dá erro quando falta modelo (sem os modelos, o load() não dava erro e a Human ficava como pronta). Vale também para as selfies e a leitura da foto do termo, que já tratavam o erro da carga;
- o Tentar de novo do aviso recarrega a tela: a Human guarda no próprio módulo o modelo que não baixou e não baixa de novo numa instância nova.
Teste (Chrome sem tela, API do ponto simulada, nada gravado): com o rosto na frente da espera por 4 s, nenhum reconhecimento e a câmera ligada; o toque mostra a câmera em 52 ms; depois do Cancelar, câmera ligada e sem ler; sem reconhecer, volta em 20 s e para de ler; registrado volta em 3 s; senha com foto; modelos fora: o aviso sem o Toque, e com eles de volta o Tentar de novo carrega e reconhece; câmera lenta na entrada: o toque espera e reconhece; câmera negada: aviso no toque e senha sem foto; leitura lenta cancelada não cai na seguinte.
<!-- SECTION:NOTES:END -->
