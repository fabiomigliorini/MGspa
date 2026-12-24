---
id: TASK-368
title: Aparelho do ponto mostra o nome de outra pessoa
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 19:19'
updated_date: '2026-12-24 19:49'
labels:
  - negocios
dependencies: []
priority: high
type: bug
ordinal: 374000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Relatado em 24/12/2026: no aparelho do ponto da André Maggi, a Tatiane (pessoa 26095) olha para a câmera e aparece o nome da Emilly (pessoa 13769). Ninguém bateu errado (a pessoa confirma o nome antes, e na produção ainda não há batida do aparelho); hoje quem vê outro nome toca em "Não sou eu" e bate com usuário e senha.

Causa (produção, 24/12/2026): o aparelho compara o rosto da câmera com a foto de rosto de cada colaborador que bate ponto (54) e fica com o mais parecido acima de 0,55. Com o modelo da Human (faceres), pessoas diferentes se parecem demais:
- fotos de pessoas diferentes, duas a duas (1540 pares): média 0,42, máximo 0,707; 133 pares acima de 0,55;
- a mais parecida de cada pessoa, entre os outros: 0,60 na mediana, 0,645 no p90; o segundo colocado fica a 0,025 dela na mediana;
- a mesma pessoa, selfie x foto, nas 59 confirmações do celular (TASK-320): mínimo 0,568, p10 0,645, mediana 0,77; abaixo de 0,60, 4 delas;
- foto da Emilly x foto da Tatiane: 0,46; a selfie da Tatiane em 22/12 com a foto dela: 0,70.

Decidido em 24/12/2026: para dizer quem é, o mais parecido precisa passar de um mínimo mais alto e ficar bem à frente do segundo colocado; na dúvida, "Não reconheci" e a pessoa bate com usuário e senha. A conferência de uma pessoa já sabida (a batida do rosto reconhecido e a selfie da TASK-320) continua em 0,55.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Reconhecer o rosto no aparelho exige que o mais parecido passe de 0,60 e fique 0,08 acima do segundo colocado; senão, a tela diz "Não reconheci" e oferece usuário e senha
- [x] #2 A selfie (TASK-320) e a batida do rosto já reconhecido continuam conferindo com 0,55
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Feito em 24/12/2026, só no servidor: PontoAparelhoService::reconhecer exige SEMELHANCA_RECONHECER (0,60) e DISTANCIA_SEGUNDO (0,08) sobre o segundo colocado (o comparar já devolve um por pessoa, o mais parecido primeiro). O SEMELHANCA_MINIMA (0,55) fica para conferir uma pessoa já sabida: o bater do rosto reconhecido e o RostoConfirmacaoService. A tela /ponto do Negócios não muda: o 404 já mostra "Não reconheci. Tente de novo ou bata com usuário e senha.".

Os dois números são estimativa com as fotos da galeria e as selfies da TASK-320 (a selfie fica guardada só na produção). A calibrar com o uso no aparelho.

Teste: no aparelho do ponto (/ponto do Negócios, dispositivo com o ponto habilitado), a pessoa que antes aparecia com o nome de outra agora vê "Não reconheci" ou o próprio nome; quem tem a foto boa continua sendo reconhecido.

Teste em 24/12/2026 (pedido do Fábio): a Human 3.3.6 do components/midia/rosto.js num Chrome sem tela gerou a assinatura da foto da Emilly e das duas fotos da Tatiane (a antiga, que foi para a lixeira às 15h15, e a nova, marcada às 15h21), cada uma em 12 variações que imitam a câmera (quadro 640x480 perto e longe, escuro, estourado, desfocado, amarelado, cinza, girado, baixa resolução, JPEG ruim). Cada assinatura passou pelo PontoAparelhoService::reconhecer de verdade, contra a galeria da produção (claude_ro, só leitura). A conta do Chrome reproduz a do navegador: a foto da Emilly deu 1,000 com a assinatura guardada.
- 36 variações: nenhum nome errado; 35 reconhecidas certo e 1 "não reconheci" (Tatiane em cinza: 0,697, a 0,075 do segundo).
- Mesma pessoa em fotos diferentes (a foto nova da Tatiane como câmera, contra a galeria de 15h11 com a antiga): Tatiane 0,765, segundo colocado 0,628 (distância 0,137), Emilly em 5º com 0,569. Reconhece certo nas duas regras.
- O nome errado da manhã não se reproduz com foto: o quadro da câmera do aparelho não fica guardado (a foto do rosto reconhecido é descartada e ninguém bateu).
<!-- SECTION:NOTES:END -->
