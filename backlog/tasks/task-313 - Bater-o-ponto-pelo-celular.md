---
id: TASK-313
title: Bater o ponto pelo celular
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-11 13:11'
updated_date: '2026-12-13 02:38'
labels:
  - pessoas
dependencies:
  - TASK-82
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

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Tela de bater o ponto no Negócios (/ponto), em modo quiosque e sem ninguém logado: reconhece o rosto, pede o toque em "Bater o ponto" ou "Não sou eu", e tem o botão de voltar ao PDV
- [x] #2 Batida com usuário e senha quando o rosto não confere, com a foto da câmera, virando ocorrência do ponto para o RH; nunca bloqueia a batida
- [x] #3 Cada batida grava o registro do REP-P (NSR por empregador, CRC e hash encadeado) numa tabela que não aceita alteração nem exclusão
- [x] #4 Comprovante de cada batida em PDF assinado (PAdES, A1 da FDF), no Meu Painel e por e-mail
- [x] #5 AFD do REP-P assinado (.p7s), gerado pelo RH na tela Relógios de Ponto
- [x] #6 Tela Ocorrências do Ponto no Pessoas, só RH: a foto da batida ao lado da foto do cadastro, com Conferir (com observação) e Reabrir
- [x] #7 Agendamento diário: apaga a foto da batida 60 dias depois de conferida, a localização depois de 5 anos, e tira do REP-P quem saiu
- [x] #8 As batidas do aparelho da loja aparecem na tela Relógios de Ponto, num card por aparelho, junto dos relógios do dia
- [x] #9 No ponto, a batida do aparelho mostra o nome do aparelho e o rótulo da origem P na janela do dia
- [x] #10 O AEJ leva o REP-P: o registro 02 (tipo 3, número do INPI) e o idRep da batida do aparelho
- [x] #11 Só bate o ponto o dispositivo que o Administrador habilitou no cadastro do dispositivo; todos nascem desligados
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Portaria 671, conferida em 11/12/2026 na FAQ do MTE (Perguntas e Respostas REP; o texto da portaria no DOU não abriu): app próprio é REP-P. O programa precisa de registro no INPI (art. 91, pergunta 12), sem homologação nem certificação do Ministério. O AFD vai assinado em CAdES (.p7s) e o comprovante da batida é um PDF assinado em PAdES com o certificado da desenvolvedora (perguntas 30 e 44). O comprovante não precisa sair na hora: basta o trabalhador acessar sozinho os das últimas 48 h (pergunta 40). Batida offline não é obrigatória (pergunta 52). A FAQ não fala em foto, localização nem reconhecimento facial.

Decidido em 11/12/2026: app nosso (REP-P), não o relógio Henry nas duas lojas. Programa registrado no INPI em nome da FDF; comprovante assinado com o A1 dela.

Decidido em 11/12/2026: o ponto se bate num aparelho fixo da loja (modo quiosque), não no celular de cada um. A batida guarda a geolocalização do aparelho.

Decidido em 11/12/2026: identificação por reconhecimento facial, comparando com a foto de referência do RH (a mesma peça da TASK-310). Biometria é dado sensível na LGPD: precisa do consentimento de cada colaborador.

Decidido em 11/12/2026: reconhecimento facial com a biblioteca Human (github.com/vladmandic/human, MIT), rodando no navegador do aparelho: acha o rosto, reconhece e faz a prova de vida. Ficaram de fora: OpenCV YuNet + SFace (prova de vida à parte), CompreFace (servidor em Docker, manutenção incerta), DeepFace (cada modelo com uma licença), face-api.js (parada desde 2020) e InsightFace (modelos só para uso não comercial).

Decidido em 11/12/2026: no Centro o aparelho é um tablet; no André Maggi, o celular da loja. Os 3 relógios Henry (Depósito/Administrativo, Botânico/Sinopel, Imperial) serão trocados por tablet ou celular quando derem problema, então o app vale para qualquer unidade.

Decidido em 11/12/2026: a foto de referência é tirada pelo RH, na tela da pessoa, com o termo de consentimento da LGPD (como na TASK-310).

Decidido em 11/12/2026: se o rosto não for reconhecido, o colaborador escolhe o nome, digita a senha e bate. A batida entra com a foto e o destaque "sem reconhecimento", para o gerente ou o RH conferir. Nunca impede a batida: a portaria proíbe exigir autorização prévia.

Decidido em 11/12/2026: o comprovante de cada batida (PDF assinado) fica no Meu Painel do colaborador e também vai por e-mail. O aparelho da loja mostra na tela o nome, o horário e o número da batida.

Confirmado em 11/12/2026: o comprovante é assinado com o A1 da FDF, a desenvolvedora, como diz a FAQ do MTE (pergunta 44), e não com o da filial do registro.

Decidido em 11/12/2026: o aparelho só bate com internet. Sem internet, ele avisa, e o gerente ou o RH inclui a batida depois, com motivo (TASK-312). A FAQ do MTE (pergunta 52) diz que a batida offline não é obrigatória no REP-P.

Decidido em 11/12/2026: no aparelho, a câmera fica ligada esperando um rosto. Quando reconhece, mostra a foto e o nome, com os botões "Bater o ponto" e "Não sou eu"; a batida só entra no toque. "Não sou eu" leva para a batida com senha.

Gaps em aberto (11/12/2026):
1. Transição: até a TASK-312 (Controlar o ponto) existir, o RH apura o ponto do Centro e do André Maggi no Secullum, com as batidas do app da Secullum. Trocando pelo nosso, o Secullum fica sem essas batidas.
2. Senha da batida sem reconhecimento: a do usuário do sistema (a inicial é fácil de deduzir) ou um PIN só do ponto.
3. Onde o gerente ou o RH confere a batida "sem reconhecimento" enquanto a tela do ponto (TASK-312) não existe.
4. Cadastro do aparelho: em Relógios de Ponto, como mais um relógio da unidade, ligado uma vez pelo gerente ou pelo RH logado, para ninguém bater de casa.
5. Registro do programa no INPI: fica fora do sistema, como o atestado técnico; o número vai no AFD e no comprovante.
6. Por quanto tempo guardar a foto e a localização de cada batida (LGPD).
Técnico, sem decisão: a escala casa as batidas pelo PIS (tblbatida.pis NOT NULL); a batida do app já sabe quem é e entra pela pessoa (o AFD do REP-P usa o CPF). A hora é a do servidor, não a do aparelho.

Gap 1 (11/12/2026): quando o aparelho entra no Centro e no André Maggi é decisão do Fábio. Fica fora do plano.

Gap 2 decidido em 11/12/2026: sem reconhecimento, o colaborador digita o usuário e a senha do sistema (os mesmos do Meu Painel), em vez de escolher o nome numa lista. Não tem PIN do ponto.

Gap 3 decidido em 11/12/2026: a batida que entrou com senha vira um tipo novo no Livro de ocorrências (tblocorrencia, TASK-205), com a foto. O RH confere numa tela Ocorrências do pessoas, que mostra só as do ponto, com o Conferir (com observação) e o Reabrir que já existem.

Gap 4 decidido em 11/12/2026: o aparelho da loja entra no cadastro de Dispositivos (PDV, tblpdv), com a autorização pelo uuid no cabeçalho X-Pdv e a localização que o PDV já usa. Não entra em Relógios de Ponto.

Gap 5 decidido em 11/12/2026: o registro no INPI vira a TASK-315 (Registrar o programa de ponto no INPI), feita depois do go-live, fora do sistema (R$ 210,00, código 730 do e-Software). O sistema só precisa do campo do número do INPI, que vai no AFD e no comprovante.

Gap 6 decidido em 11/12/2026: a foto e a localização de cada batida ficam guardadas por 5 anos, o prazo para reclamar na Justiça do Trabalho, e servem de defesa se o colaborador disser que a batida não foi dele. Depois disso, um agendamento apaga as duas; a batida continua.

Decidido em 11/12/2026: a base de rostos conhecidos fica no servidor. Na foto de referência do RH, a Human gera a assinatura do rosto (embedding), e a API guarda a foto e a assinatura. No aparelho da loja, a Human gera a assinatura de quem está na frente da câmera e manda a assinatura e a foto para a API (com o X-Pdv). A API compara com as assinaturas de todos e devolve quem é. A assinatura só se compara com outra do mesmo modelo: a foto de referência fica guardada para recalcular as assinaturas se o modelo mudar.

Ideia do Fábio em 11/12/2026, para depois: usar o mesmo reconhecimento facial para autenticar quem está autorizado a comprar no cadastro de um cliente (hoje o sistema não tem lista de autorizados). Proposta: a tabela das referências fica ligada à pessoa (tblpessoa), não ao colaborador, para servir também aos autorizados.

Complemento da ideia (11/12/2026): uma pessoa pode estar autorizada a comprar em vários cadastros (o Fábio compra pelo dele, pelo da esposa, pelo da FDF e pelos das Migliorini). A foto de referência é uma só, da pessoa; a autorização é outra ligação, pessoa × cadastro (N:N).

Decidido em 11/12/2026: a foto de referência e a assinatura do rosto ficam ligadas à pessoa (tblpessoa), e só pessoa física (tblpessoa.fisica) pode ter. Para pessoa jurídica, o sistema recusa e diz o motivo.

Consequência (11/12/2026): qualquer pessoa física pode ter o rosto cadastrado. No aparelho do ponto, a API compara só com os rostos dos colaboradores ativos; cliente com rosto cadastrado não é reconhecido no ponto.

Decidido em 12/12/2026: a tela de bater o ponto é uma página do app Negócios, onde o aparelho já é dispositivo do PDV (X-Pdv, localização). A foto de referência continua no Pessoas, na tela da pessoa.

Decidido em 12/12/2026: o rosto é genérico, da pessoa, e não do RH. Um card Rosto na tela da pessoa, para qualquer pessoa física: tira as fotos e a pessoa assina o termo da LGPD com o dedo na tela (como no ciente da escala); sem o termo, a foto não é salva. É um componente compartilhado (@components), para servir depois aos autorizados do cliente no Negócios. Quem cadastra ou troca o rosto: se a pessoa tem colaborador vinculado, só o grupo Recursos Humanos; senão, o grupo Financeiro.
Em discussão (12/12/2026): o Fábio quer também o logotipo da pessoa jurídica e sugeriu a mesma estrutura de imagens da pessoa, marcando qual imagem é o rosto da autenticação.

Decidido em 12/12/2026: as fotos do rosto ficam no motor de imagens da TASK-82, como tipo privado. A TASK-313 depende dela.

Decidido em 12/12/2026: o rosto da autenticação é uma ou mais imagens da galeria da pessoa (TASK-82), marcadas como rosto. A pessoa tem várias imagens (N:1); a principal, o avatar, pode ser uma delas ou outra.

Decidido em 12/12/2026 (muda o gap 6): a foto da batida reconhecida pelo rosto serve só para identificar e é jogada fora. Só a foto da batida feita com senha (sem reconhecimento) fica guardada, na ocorrência, para o RH conferir; é o tipo batida da midia (TASK-82).

Decidido em 12/12/2026 (muda o gap 6): a foto da batida feita com senha fica guardada até 60 dias depois de o RH conferir a ocorrência; aí o colaborador já assinou o ponto. Depois disso, um agendamento apaga a foto. A localização da batida continua com os 5 anos do gap 6.

Decidido em 12/12/2026: a foto da batida feita com senha fica na tblbatida.codmidia (midia tipo batida, TASK-82). A ocorrência aponta para a batida.

Decidido em 12/12/2026 (escopo): marcar o rosto na galeria com a Human (assinatura do rosto na tblpessoamidia), o termo da LGPD (tblpessoaconsentimento) e a foto da batida (tblbatida.codmidia) são desta task. O motor, a galeria, o avatar, o editor e a lixeira são da TASK-82.

Decidido em 12/12/2026: o rosto se marca na janela da foto da galeria (TASK-82), num botão com o ícone de rosto ao lado da estrela da principal. Tocar marca ou desmarca. Se a pessoa ainda não assinou o termo da LGPD, o termo abre para ela assinar com o dedo antes de marcar. A Human confere que a foto tem um rosto só; senão, recusa e explica o motivo. Só aparece para pessoa física.

Feito em 12/12/2026 (ACs #1 a #7). Banco: api/database/ponto_celular.sql, que roda depois do ponto.sql da TASK-316 (tblbatida.codcolaborador e o ramo origem P) e do midia.sql. A tblbatida ganha codpdv, codfilial, codmidia, latitude, longitude, precisao e semelhanca; a tblpontoregistro guarda as linhas do AFD, e um gatilho recusa UPDATE e DELETE.

Rotas do aparelho (GET v1/ponto/aparelho, POST aparelho/reconhecimento, aparelho/batida, aparelho/batida-senha): só o dispositivo, sem login (withoutMiddleware auth:api + middleware pdv). É padrão novo na API, porque o tablet fica aberto na loja sem ninguém logado. A batida com senha tem limite de 10 por minuto.

Reconhecimento: a API compara a assinatura do rosto (cosseno) só com colaboradores que batem ponto, com contrato ativo, rosto marcado no mesmo modelo e termo da LGPD assinado. O limiar é 0,55. No dev, com câmera de verdade, a mesma pessoa deu de 0,60 a 0,68; calibrar com o uso.

REP-P (leiaute 004 da Portaria 671). O NSR conta por filial do empregador (a do contrato do colaborador), não pela filial do aparelho. CRC-16/KERMIT nos registros 1 a 5. O hash do registro 7 é SHA-256 dos campos com o hash anterior da mesma filial. Os registros 4 (ajuste do relógio) e 6 não são gerados: a hora é a do servidor. O registro 2 sai na primeira batida e quando os dados do empregador mudam; o CPF do responsável é o de quem alterou o dispositivo. O registro 5 sai como I na primeira batida e como A quando o nome muda; o CPF do responsável é o de quem alterou o colaborador. A batida pede CPF no cadastro da pessoa; o PIS vai quando tem.

Comprovante: mPDF assinado em PAdES por atualização incremental (o pdfsig confere). O e-mail vai pela fila depois do commit, para o primeiro e-mail válido da pessoa. O Meu Painel mostra os dos últimos 40 dias. O AFD sai num zip com o .p7s (CAdES, signingCertificateV2); o botão fica no cabeçalho de Relógios de Ponto. O número do INPI vem do REPP_INPI do .env; vazio, o comprovante diz "em andamento".

A ocorrência tipo 20 (Batida com senha) fica fora do livro do caixa, do painel e da página do dispositivo; só o RH vê, no Pessoas.

Pedido em 12/12/2026 (AC #8): a listagem das batidas feitas fica no Pessoas, para o RH, na mesma tela dos aparelhos do dia (Relógios de Ponto). As ACs #8 a #10 mexem no RelogioPontoService, no PontoService e no PontoAejService, que estão na reescrita da TASK-316; entram depois do push dela.

Testado em 12/12/2026 no dev:
- backend numa transação desfeita: reconhecer, bater, repetida em 30 s, rosto diferente, senha errada, comprovante, AFD (tamanhos das linhas, CRLF, CRC, .p7s);
- quiosque no navegador com câmera falsa: reconheceu em 4 s, bateu com o rosto e com a senha (a foto vai junto), e o botão volta ao PDV;
- Pessoas: ocorrências (listar, conferir, reabrir, filtro), item no menu, AFD vazio avisando e AFD da 101 baixado e conferido, card de comprovantes abrindo o PDF.

Feito em 12/12/2026, depois do push da TASK-316 (ACs #8 a #10):
- Relógios de Ponto: o RelogioPontoService::dia devolve os aparelhos (as batidas P do dia, por PDV, com a filial do local de estoque). Na tela, cada aparelho é um card depois dos relógios e entra no resumo do dia.
- O nome do aparelho vai na batida do ponto (PontoService::contexto) e nas batidas da escala (EscalaService::batidas), pelo LEFT JOIN do tblpdv. Na janela do dia, a batida P aparece com o nome do aparelho no lugar do "Celular".
- AEJ: os aparelhos da loja são um REP só, o REP-P. O registro 02 sai com o tipo 3 e o número do INPI, e a batida P aponta para ele no 05. Decidido pelo Fábio em 12/12/2026: enquanto o número do INPI não sai (TASK-318), o AEJ é gerado com o número em branco, sem recusar.
Testado no dev:
- numa transação desfeita: o dia com o card do Dev Fabio, o nome do aparelho no contexto do ponto e na escala, e o AEJ com e sem o número do INPI;
- no navegador: o card em Relógios de Ponto, a linha levando para a escala e ponto do colaborador, e a janela do dia mostrando "Dev Fabio".

Decidido pelo Fábio em 12/12/2026: em todo texto que a pessoa lê, o aparelho da loja se chama dispositivo, que é o nome do cadastro no Negócios. Isso vale para os cards de Relógios de Ponto, as Ocorrências do Ponto, a janela do AFD, o Meu Painel, o comprovante, o e-mail, a tela de bater o ponto e a janela do dia. Na janela do dia, os relógios e os dispositivos vêm em listas separadas ("Batidas no dispositivo Dev Fabio"); no ponto, a batida diz "Dispositivo Dev Fabio · NSR 3". Os nomes internos do código continuam como estavam.

Corrigido em 12/12/2026, pelo print do celular: na tela de bater o ponto, a câmera ocupa todo o espaço livre entre o cabeçalho e o botão "Bater com usuário e senha", em vez da caixa fixa deitada (4:3); no celular em pé ela fica em pé e bem maior. A confirmação do nome e o "Ponto registrado" ficam numa coluna centrada que não quebra: antes, na caixa baixa do celular, o nome ia para o lado da foto e os botões "Bater o ponto" e "Não sou eu" sumiam. Se não couber (celular deitado), a confirmação rola.

Pedido do Fábio em 12/12/2026 (AC #11): o dispositivo só bate o ponto se estiver habilitado. Coluna tblpdv.ponto (boolean, padrão false em todos; api/database/pdv_ponto.sql, já rodado no dev). Só o Administrador liga e desliga, no Editar dispositivo (o gerente da filial edita o resto do cadastro, mas não vê o campo; a API recusa com 403 se outro mudar o valor). O detalhe do dispositivo mostra "Bater o ponto: Habilitado/Não habilitado". Desligado, a API recusa reconhecer, bater e bater com senha (403), e a tela /ponto mostra "Dispositivo não habilitado para o ponto" sem ligar a câmera.
<!-- SECTION:NOTES:END -->
