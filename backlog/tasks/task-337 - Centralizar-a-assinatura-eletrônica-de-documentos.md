---
id: TASK-337
title: Centralizar a assinatura eletrônica de documentos
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-19 22:30'
updated_date: '2026-12-20 17:11'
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
- [x] #3 Sistema gera em PDF o termo de adesão à assinatura eletrônica para o colaborador assinar à mão, e o papel digitalizado fica guardado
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

Termo de adesão (AC #3, 20/12), na estrutura nova, testado no dev, aguardando a validação para commitar:
- Banco: api/database/documento_termo.sql (já rodado no dev): tbldocumentomodelo.papel (como a pessoa assina), tbldocumentoassinatura.papel e codusuariopapel (quem anexou), tbldocumento.hasharquivo e integracao, e a tabela tbldocumentointegracao (o modelo de cada integração).
- Modelo: o campo "Como a pessoa assina" (no celular, com desenho e selfie; ou à mão, no papel). À mão: só a pessoa assina, sem link nem a filial; o RH imprime, colhe a assinatura e anexa o papel (JPG, PNG ou PDF, até 20 MB). Anexou, o documento conclui; grava quem anexou e quando e o hash do arquivo; o arquivo não se troca (errou, cancela e emite outro).
- Integrações dos documentos (menu Documentos, v1/documento-integracao): um card por integração com o modelo; agora só o termo de adesão, que exige modelo à mão (o modelo à mão não vira celular enquanto uma integração à mão usa ele).
- Tela da pessoa: o card Documentos, com os documentos que a pessoa assina, o aviso de quem não assinou o termo e o botão de emitir (POST v1/documento/termo-adesao, pela FDF, filial 201). Um termo por pessoa: com um pendente ou assinado, recusa o segundo (também pelo Emitir).
- Emitir: no celular, sem o termo assinado, avisa em vermelho e emite.
Teste no dev (20/12): modelo 11 virou à mão, integração salva (o recibo aparece desabilitado com o motivo), aviso no Emitir, termo emitido pela tela da pessoa (documento 14), PDF de uma página para imprimir, papel anexado (hash na tela igual ao do arquivo), papel abrindo como imagem, card da pessoa e Emitir sem o aviso depois do termo. Recusas conferidas: segundo termo, anexar de novo, anexar em documento do celular ou cancelado, modelo do termo virando celular, integração com modelo do celular. Corrigido no teste: o anexo saía como JSON (faltava o multipart) e a mensagem de arquivo inválido estava em inglês.
<!-- SECTION:NOTES:END -->
