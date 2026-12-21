---
id: TASK-337
title: Centralizar a assinatura eletrônica de documentos
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-19 22:30'
updated_date: '2026-12-21 16:13'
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
- [x] #4 Fase 3: acordo de jornada 5x2 e banco de horas vira modelo, com os campos do RH (admissão, cargo) e o empregador do colaborador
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

Termo de adesão (AC #3, 20/12), na estrutura nova, testado e commitado (c92b81d08):
- Banco: api/database/documento_termo.sql (já rodado no dev): tbldocumentomodelo.papel (como a pessoa assina), tbldocumentoassinatura.papel e codusuariopapel (quem anexou), tbldocumento.hasharquivo e integracao, e a tabela tbldocumentointegracao (o modelo de cada integração).
- Modelo: o campo "Como a pessoa assina" (no celular, com desenho e selfie; ou à mão, no papel). À mão: só a pessoa assina, sem link nem a filial; o RH imprime, colhe a assinatura e anexa o papel (JPG, PNG ou PDF, até 20 MB). Anexou, o documento conclui; grava quem anexou e quando e o hash do arquivo; o arquivo não se troca (errou, cancela e emite outro).
- Integrações dos documentos (menu Documentos, v1/documento-integracao): um card por integração com o modelo; agora só o termo de adesão, que exige modelo à mão (o modelo à mão não vira celular enquanto uma integração à mão usa ele).
- Tela da pessoa: o card Documentos, com os documentos que a pessoa assina, o aviso de quem não assinou o termo e o botão de emitir (POST v1/documento/termo-adesao, pela FDF, filial 201). Um termo por pessoa: com um pendente ou assinado, recusa o segundo (também pelo Emitir).
- Emitir: no celular, sem o termo assinado, avisa em vermelho e emite.
Teste no dev (20/12): modelo 11 virou à mão, integração salva (o recibo aparece desabilitado com o motivo), aviso no Emitir, termo emitido pela tela da pessoa (documento 14), PDF de uma página para imprimir, papel anexado (hash na tela igual ao do arquivo), papel abrindo como imagem, card da pessoa e Emitir sem o aviso depois do termo. Recusas conferidas: segundo termo, anexar de novo, anexar em documento do celular ou cancelado, modelo do termo virando celular, integração com modelo do celular. Corrigido no teste: o anexo saía como JSON (faltava o multipart) e a mensagem de arquivo inválido estava em inglês.

Fase 3, o acordo 5x2 e banco de horas (AC #4, 20/12), testado no dev, aguardando a validação para commitar:
- Banco: api/database/documento_acordo.sql (já rodado no dev): tbldocumento.codcolaborador, com FK e índice.
- Campos novos do editor, fonte "Colaborador": admissão (tblcolaborador.contratacao) e cargo (o tblcolaboradorcargo que vale na data). O documento guarda o colaborador; o Emitir geral usa o colaborador ativo da pessoa na filial escolhida e, sem ele, a prévia avisa "Colaborador (a pessoa não trabalha nesta filial)".
- Integração "Acordo 5x2 e banco de horas" (DocumentoIntegracaoService::ACORDO_5X2), modelo no celular. No dev: modelo 12, com o texto do anexo B e a cláusula sétima do docx.
- DocumentoAcordoService: um acordo por colaborador (o pendente ou o assinado; para refazer, cancela e emite outro), só para o CLT ativo que bate ponto, pela filial do colaborador. A recusa vem antes da conferência do cadastro. Concluído (pelo celular ou pela empresa assinando de novo), liga o tblcolaborador.bancohoras; cancelado, não mexe. Aviso quando a marcação e o acordo não batem: marcado sem o acordo assinado, ou assinado com a marcação desligada.
- API: GET/POST v1/documento/acordo-5x2 (lista com filtro de filial e situação; emite para os marcados, cada um na sua transação, e devolve o erro de quem não saiu), GET v1/documento/acordo-5x2/{codcolaborador} (o card), GET v1/documento/meus e v1/documento/meus/{coddocumento}/pdf (qualquer usuário, só o que a pessoa dele assina).
- Pessoas: no card do colaborador, o item do acordo (não emitido com o botão de emitir; desabilitado com o motivo para quem não é CLT ou não bate ponto; falta assinar com a mensagem do WhatsApp e o QR code; assinado) e a faixa vermelha do aviso. Tela "Acordo 5x2" no menu Documentos: os CLT que batem ponto, filtros de situação e filial, marcar todos, emitir para os marcados com a confirmação que avisa quem não assinou o termo, e a janela com quem não saiu e o motivo. "Meus documentos" no menu (grupo Metas, para todos): Assinar abre o link; o já assinado se baixa. A mensagem do WhatsApp virou uma só (copiarMensagemAssinatura) e o QR code de fora do detalhe é o DialogQrAssinatura, que busca o documento sozinho.
Teste no dev (20/12): no backend, numa transação desfeita, emitir sem integração, para terceirizado, sem a carteira de trabalho, segundo acordo (também pelo Emitir), linha pendente com o link, concluir ligando o banco de horas, cancelar mantendo a marcação com o aviso, prévia sem colaborador na filial, Meus documentos. Nas telas: integração salva com o modelo 12, card do colaborador do Fábio (terceirizado: botão desabilitado com o motivo; emitir recusado pela API), os estados falta assinar, assinado e com aviso simulados no navegador, mensagem copiada, QR sem sair da tela, lista com os 87, filtro, marcar todos, emitir de verdade para quem está sem a carteira de trabalho (recusado com o motivo, nada gravado), Meus documentos com Assinar e o download do papel do termo. De ponta a ponta, de verdade (20/12), com o colaborador do Fábio virando CLT e com uma carteira de trabalho fictícia por alguns minutos (eventos do calendário já sincronizados, para a conclusão não chamar o Google), desfeito no fim junto com os documentos 17 a 19 e a selfie 22: emitir pelo card (fica na tela), texto com a carteira e a admissão, assinar no celular (Pixel 7) pelo link, a filial assinando com o A1 do Depósito (PAdES válido), o banco de horas ligando sozinho, card, lista e Meus documentos em cada fase, cancelar mantendo a marcação com o aviso, emitir de novo, o RH desligar a marcação no cadastro (o item recarrega e o aviso some), Emitir geral recusando o segundo acordo e avisando quem não é colaborador da filial, fonte Colaborador no editor, filtros da lista, QR de verdade na lista e emissão em lote com um emitido e um recusado. Corrigido no teste: a linha sem cargo começava com "·" e os textos de um marcado só e de nenhum emitido.
Dado do dev: 21 dos 87 CLT que batem ponto estão sem a carteira de trabalho no cadastro, e para eles a emissão recusa com "Falta no cadastro".
Fase 4, o termo da LGPD (21/12, doc-11): virou a cláusula 6 do termo de adesão, um documento só, à mão. O texto foi revisto para ser legal e genérico (anexo A; análise no doc-11) e vale qualquer termo de adesão assinado. O rosto agora depende do termo de adesão (`DocumentoIntegracaoService::sqlTemTermo`, no ponto, na selfie e ao marcar a foto); cancelar o termo tira o rosto de todas as fotos (`DocumentoIntegracaoService::cancelou`). A galeria perdeu o botão do termo e, sem ele, o botão de rosto fica desabilitado com o motivo. O menor de 18 anos ganha o alerta no card Documentos e a autorização do responsável legal (integração nova, anexo C, campo novo "Data de nascimento"). Saíram a `tblpessoaconsentimento`, o `PessoaConsentimento*`, o `MgTermoRosto` e as rotas `pessoa/{codpessoa}/consentimento` (`api/database/documento_termo_rosto.sql`, já rodado no dev). No dev, o modelo 11 ganhou o texto novo e o modelo 13 é a autorização.
Testado de ponta a ponta (21/12) com a pessoa do Fábio (224) virando menor e com o termo 14 cancelado por alguns minutos, tudo desfeito no fim (documentos 20 e 21 apagados, termo 14, fotos e nascimento restaurados e conferidos): alerta do menor com a idade, emitir a autorização (texto com o nascimento), alerta "esperando o papel", anexar o papel e o alerta sumir; cancelar o termo com o aviso vermelho e o rosto saindo das duas fotos; galeria sem o botão do termo e o rosto desabilitado com o motivo; emitir o termo novo pelo card (texto e PDF de 2 páginas); a API recusando marcar rosto sem o termo e a segunda autorização. Segunda rodada (21/12): assinar no celular (Pixel 7) com o rosto do cadastro (semelhança 1,0, sem guardar a foto, como diz o termo), desmarcar e marcar o rosto na galeria com a Human, pessoa sem nascimento sem o alerta, adulto recusado na autorização, o campo "Data de nascimento" no editor, o modelo da autorização recusando virar celular, o `.sql` rodado de novo sem erro; tudo desfeito (documento 22, selfie 23, fotos restauradas e conferidas). Corrigido no teste: o gênero das recusas ("o Autorização…") na segunda autorização, nas Integrações e no modelo; e o mesmo modelo podia ser marcado em duas integrações, e o documento gravaria a integração errada (ela sai do modelo): agora a API recusa e a tela mostra o modelo desabilitado com "Já está em …".
Selfie no PDF (21/12, pedido do Fábio): quem assina no celular com rosto no cadastro também tem a selfie guardada (`RostoConfirmacaoService::conferir`, só na operação documento) e ela sai na página de evidências ao lado da semelhança; a página de assinar sempre manda a foto. Testado assinando no celular (documento 23, desfeito).
<!-- SECTION:NOTES:END -->
