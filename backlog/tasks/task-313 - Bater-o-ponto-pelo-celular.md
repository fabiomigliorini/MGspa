---
id: TASK-313
title: Bater o ponto pelo celular
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-11 13:11'
updated_date: '2026-12-11 14:11'
labels:
  - pessoas
dependencies: []
priority: high
type: feature
ordinal: 324000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Centro e André Maggi não têm relógio: batem ponto no celular, pelo app da Secullum (o relógio deu problema e ficou o celular até mudar de loja; confirmado pelo TI em 11/12/2026). Desligar o Secullum (TASK-312 Controlar o ponto) desliga também esse app, e a TASK-312 conta só com as batidas dos relógios (TASK-307, TASK-309). Sem um jeito nosso de bater ponto, essas duas lojas ficam sem ponto; por isso High.

Pedido em 11/12/2026: um app para bater o ponto, talvez com reconhecimento facial. Tratado num chat separado.

Para decidir antes de codar (pesquisar como outros sistemas fazem e trazer prévia da tela):
- Portaria 671: app de ponto próprio é REP-P. Gera o AFD, entrega ao trabalhador o comprovante da batida assinado (PAdES) e pede o Atestado Técnico e Termo de Responsabilidade em PDF assinado. Conferir no texto da portaria se exige o programa registrado no INPI.
- Reconhecimento facial é dado biométrico, dado sensível na LGPD; selfie com localização é o caminho mais leve, sem comparar rosto.
- A selfie é a mesma peça da TASK-310 (Selfie no ciente da escala).
- Alternativa sem desenvolver: relógio Henry nas duas lojas, que o sistema já lê.
- As batidas do app precisam chegar onde a escala (folga confirmada pela batida, TASK-309) e o ponto (TASK-312) já leem.
<!-- SECTION:DESCRIPTION:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Portaria 671, conferida em 11/12/2026 na FAQ do MTE (Perguntas e Respostas REP; o texto da portaria no DOU não abriu): app próprio é REP-P. O programa precisa de registro no INPI (art. 91, pergunta 12), sem homologação nem certificação do Ministério. O AFD vai assinado em CAdES (.p7s) e o comprovante da batida é um PDF assinado em PAdES com o certificado da desenvolvedora (perguntas 30 e 44). O comprovante não precisa sair na hora: basta o trabalhador acessar sozinho os das últimas 48 h (pergunta 40). Batida offline não é obrigatória (pergunta 52). A FAQ não fala em foto, localização nem reconhecimento facial.

Decidido em 11/12/2026: app nosso (REP-P), não o relógio Henry nas duas lojas. Programa registrado no INPI em nome da FDF; comprovante assinado com o A1 dela.

Decidido em 11/12/2026: o ponto se bate num aparelho fixo da loja (modo quiosque), não no celular de cada um. A batida guarda a geolocalização do aparelho.

Decidido em 11/12/2026: identificação por reconhecimento facial, comparando com a foto de referência do RH (a mesma peça da TASK-310). Biometria é dado sensível na LGPD: precisa do consentimento de cada colaborador.

Decidido em 11/12/2026: reconhecimento facial com a biblioteca Human (github.com/vladmandic/human, MIT), rodando no navegador do aparelho: acha o rosto, reconhece e faz a prova de vida. Ficaram de fora: OpenCV YuNet + SFace (prova de vida à parte), CompreFace (servidor em Docker, manutenção incerta), DeepFace (cada modelo com uma licença), face-api.js (parada desde 2020) e InsightFace (modelos só para uso não comercial).
<!-- SECTION:NOTES:END -->
