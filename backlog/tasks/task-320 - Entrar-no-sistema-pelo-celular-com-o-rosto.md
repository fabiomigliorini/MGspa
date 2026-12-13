---
id: TASK-320
title: Entrar no sistema pelo celular com o rosto
status: To Do
assignee: []
created_date: '2026-12-13 03:04'
labels:
  - api
dependencies: []
priority: low
type: feature
ordinal: 331000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 12/12/2026: a pessoa entra no sistema pelo celular olhando para a câmera, e o sistema confere que é ela mesma pelo rosto do cadastro (a foto marcada como rosto na galeria, tblpessoamidia.assinaturarosto, com o termo da LGPD), ligado ao usuário pelo tblusuario.codpessoa.

Por que não a biometria do próprio celular (passkey/WebAuthn): ela prova quem desbloqueia o aparelho, não quem é a pessoa do cadastro. O Fábio já viu gente cadastrar no celular um rosto e dizer que é outra pessoa.

Por que o desafio não pode ficar só no celular: a Human roda no navegador e o servidor recebe só a assinatura ou uma foto. Quem quer fraudar chama a API direto com uma foto da pessoa (a do WhatsApp serve) e diz que cumpriu o desafio; a foto bate com o cadastro porque é mesmo a pessoa.

Como fecha: o desafio continua no celular (a pessoa vê na hora "agora pisque"), mas o servidor sorteia a ordem e refaz a conferência nos quadros de cada passo. A Human já traz a versão para Node no mesmo pacote; no servidor ela roda num serviço ao lado da API, que é PHP. A versão normal depende do binário do TensorFlow, que não roda no Alpine dos containers; a versão WASM (dist/human.node-wasm.js) roda. Mesma VERSAO nos dois lados (components/midia/rosto.js): trocar a versão troca o modelo e as fotos de rosto precisam ser marcadas de novo.

Limite conhecido: deepfake ao vivo por câmera virtual, obedecendo aos comandos, passa. No navegador não dá para provar que a imagem veio da câmera de verdade; só um serviço pago com prova de vida certificada (unico check, AWS Rekognition Face Liveness) fecha essa porta.

Prioridade baixa por decisão do Fábio em 12/12/2026: a solução ficou complexa (serviço novo no servidor).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O servidor sorteia o desafio (a ordem dos movimentos: virar para um lado, piscar, levantar o rosto), com validade curta
- [ ] #2 O celular faz o desafio com a Human, mostrando cada passo na hora, e manda um quadro de cada passo, não os números
- [ ] #3 Um serviço Node com a Human, ao lado da API, refaz a conferência nos quadros: os movimentos na ordem sorteada, o mesmo rosto em todos e o rosto igual ao do cadastro
- [ ] #4 O login só entra com a conferência do servidor aprovada
<!-- AC:END -->
