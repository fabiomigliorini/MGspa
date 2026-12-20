---
id: TASK-337
title: Centralizar a assinatura eletrônica de documentos
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-19 22:30'
updated_date: '2026-12-20 12:59'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 348000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Muita coisa vai ser assinada no sistema: o acordo de jornada 5x2 e banco de horas, os cientes da escala e do ponto, o termo da LGPD e, depois, a confissão de dívida de cliente. Em vez de uma assinatura por tela, um módulo só de Documentos: modelo, documento emitido com o texto congelado e o hash, assinatura no celular com desenho e selfie, PDF com evidências e lacre A1 da filial. Validade: cada colaborador assina à mão, uma vez, o termo de adesão à assinatura eletrônica (MP 2.200-2/2001, art. 10, § 2º); daí em diante tudo digital. Plano, decisões, textos e pontos em aberto no doc-11 (Plano da assinatura eletrônica de documentos). Esta task fica com o acoplamento com o RH; as fases que não são do RH estão à parte: autorizados de empresa de fora (fase 2) e confissão de dívida (fase 5) (Fábio, 20/12). Relacionadas: TASK-320 (selfie), TASK-334 (escolha do feriado trabalhado), TASK-336 (contas do ponto).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Fase 1 (MVP): modelo com texto e campos da pessoa e da filial, emitir com prévia, link e QR code, assinar no celular com desenho e selfie, cancelar com motivo, lista e detalhe no Pessoas
- [x] #2 PDF assinado leva a página de evidências e o lacre com o A1 da filial
- [ ] #3 Sistema gera em PDF o termo de adesão à assinatura eletrônica para o colaborador assinar à mão, e o papel digitalizado fica guardado
- [ ] #4 Fase 3: acordo de jornada 5x2 e banco de horas vira modelo, com os campos do RH (admissão, cargo) e o empregador do colaborador
- [ ] #5 Fase 4: cientes da escala e do ponto (TASK-341), o termo da LGPD e a escolha do feriado trabalhado (TASK-334) passam a ser documentos do módulo
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Fase 1, o MVP enxuto (20/12), testada e commitada (892c9d761):
- Banco: api/database/documento.sql (tbldocumentomodelo, tbldocumento, tbldocumentoassinatura; tblrostoconfirmacao sem usuário e com a foto), já rodado no dev.
- API em api/app/Mg/Documento: modelos (v1/documento-modelo), documentos (v1/documento: lista, prévia, emitir, cancelar com motivo, PDF, concluir de novo) e a página de assinar sem login (v1/documento/publico/{token}: ver, selfie, assinar, PDF). Permissão: Recursos Humanos, Gerente e Financeiro.
- A filial assina por último com o A1 dela (PontoAssinaturaService passou a receber a filial), logo depois da última pessoa; se o certificado der erro, a assinatura da pessoa fica gravada e o detalhe mostra o botão para a empresa assinar de novo.
- Selfie: RostoConfirmacaoService::pedirDocumento; sem rosto marcado na galeria, a foto do fim do desafio fica guardada (storage/app/rosto-confirmacao) e vai para a página de evidências.
- Pessoas: menu Documentos (Documentos e Modelos de documento), telas em pessoas/src/pages/documento.
- Atendimento: /documento/{token}, com o quadro de lado (MgQuadroAssinatura girado) e a selfie (MgDesafioRosto com foto); instalada a @vladmandic/human no atendimento.

Teste de ponta a ponta no dev (20/12), celular emulado (Pixel 7) e Pessoas: modelo, emitir com prévia, link/QR, página do celular, quadro deitado, selfie, A1 da FDF assinando sozinho (PAdES válido no pdfsig), PDF com a página de evidências, cancelar pendente e assinado, lista com filtros, A1 falhando (filial sem certificado) com o botão de a empresa assinar de novo, link inexistente. Corrigido no teste: o campo Endereço repetia a cidade; inserir campo no editor saía fora da linha (agora pela Range API); página de evidências com fonte grande e o bloco recuado; Emitido sem a hora; no cancelado, quem não assinou aparecia como "Falta assinar" (agora "Não assinou"); texto da janela de cancelar; o PDF público de documento cancelado dizia "fica pronto quando todos assinarem" (agora "O documento foi cancelado"). A selfie não passa a prova de vida na câmera falsa do headless: o teste confirmou o rosto pela API com a assinatura do rosto do cadastro.
<!-- SECTION:NOTES:END -->
