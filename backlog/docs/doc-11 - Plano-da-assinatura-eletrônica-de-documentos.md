---
id: doc-11
title: Plano da assinatura eletrônica de documentos
type: specification
created_date: '2026-12-19 22:28'
---

# Assinatura eletrônica de documentos

Planejado com o Fábio em 19/12/2026. Nasceu do acordo individual de jornada 5x2 e banco de horas
(EC 141/2026 e Segundo Termo Aditivo 2026 da CCT Sintracom/Fecomércio): o RH vai gerar o acordo
pelo sistema e o colaborador vai assinar no celular. Como muita coisa vai ser assinada (acordos,
cientes, termo da LGPD e, depois, confissão de dívida de cliente), a assinatura vira **um módulo
só**, "Documentos", em vez de uma tabela de assinatura por tela.

Task: TASK-337 (Centralizar a assinatura eletrônica de documentos).
Relacionadas: TASK-320 (Entrar no sistema pelo celular com o rosto: a selfie com prova de vida),
TASK-334 (Feriado trabalhado: colaborador não assina a escolha entre folga e pagamento: vai ser um
documento do módulo), TASK-336 (RH não consegue corrigir as contas do dia no ponto).

## Validade jurídica: o que decidiu

- **MP 2.200-2/2001, art. 10.** O § 1º dá presunção de verdade só ao certificado ICP-Brasil; o § 2º
  aceita qualquer outro meio de provar a autoria e a integridade "admitido pelas partes".
- **CLT, art. 59, § 5º** pede só "acordo individual escrito"; não exige assinatura à mão nem ICP.
  A Portaria 671/2021 exige ICP-Brasil só nos arquivos do ponto (art. 88), não nos acordos.
- **Jurisprudência.** Não há decisão do TST sobre acordo de banco de horas assinado
  eletronicamente. O TRT-GO (IRDR Tema 51, 04/2026) aceitou assinatura sem ICP-Brasil com
  identificação segura, num caso de procuração.
- **O risco é provar a autoria**, não a forma. Daí a decisão do Fábio (19/12):
  1. Cada pessoa (colaborador, cliente, fornecedor…) assina **à mão, uma única vez**, o termo de
     adesão à assinatura eletrônica (anexo A). É o "admitido pelas partes" do § 2º.
  2. Daí em diante tudo é digital no celular: desenho na tela + selfie com prova de vida
     conferida com o rosto (TASK-320), sem usuário e senha; data e hora, IP, aparelho, hash do
     PDF, assinatura com o A1 da filial (prova o lado da empresa e a integridade, não a autoria da
     pessoa) e cópia do PDF pelo link e por e-mail. (Revisto em 20/12: era "usuário e senha" e
     "cópia ao colaborador na hora"; ver "Processo simples".)
  3. O termo de adesão é gerado em PDF pelo sistema; o papel assinado é digitalizado e guardado.

## Decisões

1. **Um módulo central.** Modelo → documento emitido → assinaturas. Toda tela que precisa de
   assinatura emite um documento do módulo; nenhuma tela guarda assinatura própria.
2. **Migrar o que existe.** Os cientes da escala (`tblescalaciente`) e do ponto
   (`tblpontociente`) e o termo da LGPD (`tblpessoaconsentimento`) passam a ser documentos do
   módulo: "não tem nada pra valer em produção ainda" (Fábio, 19/12).
3. **Versão por filial.** Cada filial habilita a sua versão de cada modelo. Ao trocar a versão, o
   RH pede que todos (ou os selecionados) assinem de novo, e o sistema mostra quem falta.
4. **O empregador vem do colaborador** (`tblcolaborador.codfilial`): Migliorini & Migliorini Ltda
   (filiais 101–105, cada uma com o seu CNPJ), FDF Serviços Administrativos Ltda-EPP (201) e
   Vitorio Migliorini, pessoa física (401 Fazenda e 402 Renascer).
5. **Quem recebe o acordo de banco de horas:** só o CLT que bate ponto (`vinculo = 1` e
   `bateponto`). Aprendiz, estagiário, terceirizado e diarista ficam fora.
6. **Sem testemunhas.** A assinatura grava quem, quando e de onde.
7. **O texto é congelado** como foi assinado, com o hash; versão nova do modelo não mexe no que
   já foi emitido (mesma regra do `PessoaConsentimentoService` hoje).
8. **RH é soberano.** Regra legal vira aviso, nunca trava nem automação. Banco de horas antes da
   assinatura: se o RH marcou "Tem acordo de banco de horas", o ponto controla, e a assinatura vem
   mesmo com data atrasada.
9. **Um botão faz uma coisa.** Emitir emite, pedir assinatura pede, assinar assina. Emitir um
   modelo não liga nem desliga nada em outro cadastro (por exemplo, a marcação de banco de horas).
10. **Primeiro um processo simples e desacoplado** (Fábio, 19/12, na TASK-337): o módulo nasce
    sozinho, sem conhecer escala, ponto, LGPD nem banco de horas. O acoplamento com os outros
    processos (cientes, termo da LGPD, acordo 5x2, feriado trabalhado) vem depois, se necessário.

## Processo simples (desenho de 19/12)

- **Esqueleto:** modelo → documento emitido → assinaturas.
- **Signatários:** um documento tem N signatários. Cada signatário é uma filial ou uma pessoa,
  qualquer uma: não só o colaborador, nem só a filial dele.
- **A filial assina com o A1 dela.** Ninguém assina pela empresa: "não vou querer que alguém
  fique assinando esse documento pela empresa" (Fábio). Exemplo: documento do RH para um
  colaborador da FDF tem dois signatários, a FDF (o A1) e o colaborador.
- **Aprovação antes do A1: em alguns documentos sim, em outros não.** Em alguns, o responsável da
  loja autoriza antes de o A1 assinar; em outros, o A1 assina sem aprovação (Fábio). O modelo traz
  a marca "precisa de autorização do responsável da loja" como padrão, e quem emite pode ligar ou
  desligar naquele documento. Quem autoriza é um grupo de usuário definido no modelo (ex.: Gerente,
  RH): qualquer um desse grupo naquela filial pode autorizar, como nas outras permissões. Ele
  autoriza com a confirmação por selfie da TASK-320 (`RostoConfirmacaoService`), logado (Fábio).
- **Sem ordem.** As assinaturas das pessoas, a autorização do responsável e a assinatura do A1
  acontecem em paralelo, em qualquer ordem (Fábio). A assinatura do A1 é feita de fato só depois
  da última aprovação.
- **A pessoa assina sempre na tela do celular, com selfie** (Fábio). O cliente não vai ter
  usuário no sistema, por isso a assinatura não pede usuário e senha. Isso muda o item 2 da
  "Validade jurídica" e o item 2 do termo de adesão (anexo A), que falam em usuário e senha:
  rever (ponto em aberto 10). Única exceção: o termo de adesão continua em papel, assinado à mão
  uma vez (Fábio). O papel digitalizado fica no próprio documento do módulo (arquivo no servidor,
  como as fotos da galeria), não na pasta do colaborador no Drive. O termo é genérico: serve para
  qualquer pessoa (cliente, fornecedor, parceiro, colaborador…), não fala de RH nem de contrato de
  trabalho (Fábio, 20/12; texto no anexo A). Um termo só para o grupo: cita as três empresas
  (Migliorini & Migliorini Ltda, FDF Serviços Administrativos Ltda-EPP e Vitorio Migliorini, as
  três do `tblempresa`) e vale com qualquer uma; a pessoa assina uma vez só (Fábio, 20/12).
  Depois, também em 20/12: o termo pode ser feito em nome da empresa que fornece o sistema,
  valendo para qualquer empresa a que ela presta serviço, nos termos de "eu confio no sistema tal
  e reconheço como válido tudo o que for assinado nele" (Fábio). Texto aprovado no anexo A; a
  lista das três empresas saiu.
- **Dois apps: o do cliente e o interno.** A página de assinar (link e QR code) fica no app
  público do cliente, junto com o atendimento (senha e pedido de cópias) e o site de vendas: tudo o
  que o cliente usa no celular dele, sem usuário interno. Modelos, emissão e controle ficam no app
  interno `documentos`, porque tela da equipe não vai no pacote público (Fábio, 20/12; antes era
  tudo no app `documentos`). A tecnologia do app do cliente não está decidida: o site precisa de
  página renderizada no servidor para o Google Shopping. Enquanto isso, a página de assinar nasce
  no app `atendimento` (público, Quasar, já tem link por token), que vira o app do cliente; o site
  entra depois (Fábio, 20/12). **Mudou em 20/12: as telas internas ficam no app Pessoas, sem app
  `documentos` novo** (Fábio: "vamos fazer no Pessoas mesmo").
- **Prova de que é a pessoa:** a selfie com prova de vida é comparada com a foto marcada como rosto
  na galeria da pessoa. Sem rosto marcado (o cliente, por exemplo), não há com o que comparar. Com
  ou sem rosto, a selfie fica guardada e sai na página de evidências do PDF (Fábio, 21/12; antes,
  só sem rosto). A foto do cadastro não entra em cada documento: numa contestação, a selfie do
  documento se compara com a foto do cadastro, que fica na galeria (e na lixeira, se excluída).
- **Acesso ao documento: QR code ou link.** Na loja, quem atende mostra o QR code e a pessoa lê
  com o celular dela; à distância, o link. O QR code é o mesmo link do e-mail, desenhado, e vale
  como ele (Fábio, 20/12; antes era "vale uma vez só, por pouco tempo"). O link não expira: serve para assinar enquanto o documento está pendente e, depois, para ver a situação e
  baixar o PDF final; para de assinar se o documento for recusado ou cancelado (Fábio, 20/12).
- **Envio: tudo por e-mail.** O link para assinar e o PDF final vão para o e-mail que o cadastro da
  pessoa marca para os documentos. O sistema não manda WhatsApp: um botão copia uma mensagem com o
  link para o usuário enviar à mão pelo WhatsApp (Fábio: o WhatsApp Business não deixa mandar
  mensagem ativa, ele desistiu dele). Por isso o telefone não precisa de marca no cadastro.
- **Signatários: o modelo é um padrão, cada emissão é soberana.** O modelo pode ter alguns
  signatários; na emissão se inclui ou exclui signatários (Fábio).
- **Empresa de fora assina por uma pessoa física autorizada.** A pessoa física é cadastrada e
  amarrada à pessoa jurídica, dizendo que está autorizada a assinar por ela e para quais modelos de
  documento, podendo ser todos (proposta do Fábio, 20/12). Hoje o cadastro não tem vínculo entre
  pessoas. O comprovante (contrato social, procuração) é opcional: pode anexar, mas não é
  obrigatório (Fábio). Fica no cadastro da pessoa, no app pessoas: a pessoa jurídica ganha um card
  "Autorizados a assinar", com a pessoa física, os modelos e o comprovante (Fábio).
- **Campos do texto: do cadastro, sem corrigir.** O sistema preenche do cadastro e não deixa mudar
  na emissão; se estiver errado, corrige o cadastro e emite de novo (Fábio).
- **Fontes dos campos: lista aberta.** O módulo só conhece a pessoa (`tblpessoa` de cada
  signatário: nome, CPF, CTPS, endereço…) e a filial (a pessoa da filial: razão social, CNPJ,
  endereço). Cada processo que acoplar registra os campos que fornece: o RH, admissão e cargo; o
  negócio, o valor da dívida.
- **PDF próprio para assinar: dos dois jeitos** (Fábio, 20/12). Na emissão, sem modelo: sobe o PDF e
  escolhe os signatários (contrato de fornecedor, documento feito fora). E o modelo pode ser um PDF
  fixo, sem campos, guardado para usar de novo. O PDF vira o documento congelado, com o hash do
  arquivo; o resto do processo é igual, e a página de assinar mostra as páginas do PDF no lugar do
  texto. Quem sobe PDF sem modelo são grupos fixos, naquela filial: Gerente, Recursos Humanos,
  Financeiro e Administrador (Fábio, 20/12). A autorização antes do A1, quem emite decide: pode
  ligar e escolher o grupo que autoriza naquele documento (Fábio).
- **Recusa com motivo.** O botão "Recusar" pede o motivo; o documento fica recusado e para. Quem
  emitiu vê o motivo e decide o que fazer.
- **Cancelar: pendente ou assinado, com motivo.** Quem emitiu cancela em qualquer situação, com
  motivo. O assinado fica marcado como cancelado e o PDF continua guardado.
- **Cópia do PDF: no mesmo link e por e-mail.** O link (ou o QR code) usado para assinar mostra a
  situação do documento; quando todos assinaram e o A1 assinou, a pessoa baixa o PDF final pelo
  mesmo link, e ele também vai por e-mail. O cadastro da pessoa diz qual e-mail recebe os
  documentos (hoje o `tblpessoaemail` já tem as marcas `nfe` e `cobranca`).
- **Quem emite e cancela: um grupo definido no modelo** (ex.: RH para o acordo, Caixa para a
  confissão de dívida), naquela filial.

## O que já existe

| Peça | Onde | O que vira |
|---|---|---|
| Termo da LGPD (rosto) | `tblpessoaconsentimento` (`api/database/midia.sql`), `PessoaConsentimentoService` (texto em const, `VERSAO = 2`, SVG desenhado na tela do RH, PDF pelo mPDF, `{empresa}` da filial) | modelo + documentos do módulo |
| Ciente da escala | `tblescalaciente` (`api/database/escala.sql`): descricao, assinatura SVG, assinado, aparelho, ip, codusuarioassinatura, codrostoconfirmacao, semrosto | documento com origem na semana |
| Ciente do espelho do ponto | `tblpontociente` (`api/database/ponto.sql`), mesmas colunas, por `codperiodo` | documento com origem no período |
| Selfie com prova de vida | `tblrostoconfirmacao` + `RostoConfirmacaoService` (TASK-320): 2 gestos sorteados, biblioteca Human, `operacao` = escala-ciente/ponto-ciente | a confirmação de cada assinatura |
| Assinatura com o A1 | `PontoAssinaturaService` (openssl cms -cades e PAdES, `ESPACO_ASSINATURA = 32768`) | o lacre do PDF assinado |
| PDF do colaborador | `ColaboradorFichaController` (Dompdf + upload ao Google Drive, botão "Ficha do Colaborador" no `CardColaborador.vue`) | padrão de PDF e de pasta no Drive |

## Modelo de dados (proposta aceita em linhas gerais, colunas a detalhar)

- **`tbldocumentomodelo`**: nome, texto com campos (`{nome}`, `{cpf}`, `{empresa}`…), versão,
  vigência, público (colaborador ou cliente), filiais habilitadas, forma (eletrônica ou papel).
- **`tbldocumento`**: o documento emitido para uma pessoa: modelo e versão, texto já preenchido e
  congelado, hash, situação (pendente, assinado, recusado, cancelado), origem (a semana da escala,
  o período do ponto, o negócio…), PDF.
- **`tbldocumentoassinatura`**: uma por signatário: quem, quando, IP, aparelho, desenho (SVG),
  `codrostoconfirmacao`, foto do papel assinado (quando a forma é papel).
- **PDF**: o texto, uma página de evidências (quem, quando, de onde, a selfie conferida, o hash)
  e o lacre com o A1 da filial depois da última assinatura.

## Telas

1. **Modelos** (RH): cadastro, versões e filiais habilitadas.
2. **Documentos para assinar** (colaborador, no celular): lê, assina com senha e selfie, baixa a
   cópia.
3. **Controle** (RH): por modelo, quem falta assinar a versão vigente; botão para pedir a
   assinatura a todos ou aos selecionados.

Antes de codar: pesquisar como os ERPs e as plataformas de assinatura fazem, propor com mockup e
esperar o OK (padrão visual no doc-9).

## Página de assinar (prévia de 20/12)

Mockup no estilo do app atendimento: coluna de 600px, cards brancos, botão grande azul.
- **Assinar abre uma janela de tela cheia, desenhada de lado** (proposta do Fábio): a pessoa deita
  o celular e assina num quadro largo. A janela já vem girada, então funciona com a rotação de
  tela travada e no iPhone, que não deixa a página girar a tela. Depois de assinar, a selfie vem
  com o celular em pé (Fábio, 20/12).
- **Prévia aprovada em 20/12** (Fábio): título do documento e quem enviou; card "Quem assina" com a
  situação de cada signatário; card com o texto inteiro e o botão do PDF; "Assinar" (abre a janela
  deitada: nome, quadro largo com a linha, limpar, Cancelar e Confirmar; ao confirmar, a selfie) e
  "Recusar" (janela com o motivo); depois de assinar, "Você assinou" e o andamento; concluído, com
  "Baixar o PDF"; cancelado, com o motivo e a cópia marcada como cancelada; no rodapé, o código e o
  hash. Os prints ficaram no scratchpad da sessão (`mock/a-assinar.png`, `a-quadro.png`,
  `a-estados.png`).

## Detalhe do documento (prévia de 20/12, app interno)

Mockup no padrão do doc-9: cabeçalho com a situação e as ações, resumo em 4 cards, "Quem assina"
(com copiar a mensagem, QR code e e-mail em quem falta), andamento, dados do documento e o
texto. Detalhes conferidos um a um:
- **Abrir o link fica gravado, uma vez para cada abertura,** e aparece no signatário, no andamento
  e na página de evidências (Fábio).
- **Resumo com 4 cards, sempre:** Situação, Assinaturas ("0 de 1"), Autorização e Emitido. Quando
  o documento não pede autorização, o card mostra "Não precisa" (Fábio).
- **Autorizar fica no card de Autorização do resumo,** ao lado do "Falta", só para quem é do grupo
  que autoriza (Fábio); sai do cabeçalho.
- **O QR code da loja é o mesmo link do e-mail** e vale enquanto o documento existir (Fábio).
- **Depois de emitido, os signatários não mudam.** Errou, cancela com motivo e emite outro: o texto
  congelado pode citar os signatários (Fábio).
- **Prévia aprovada em 20/12** (Fábio), com o Autorizar no card do resumo. Prints no scratchpad da
  sessão (`mock/d-desktop.png`, `d-celular.png`, `d-qr.png`).

## Emitir documento (prévia de 20/12, app interno)

Mockup no padrão do doc-9: de modelo ou de PDF, filial, modelo, "Quem assina" (incluir e excluir),
card de Autorização e o texto com os campos do cadastro. Detalhes conferidos um a um:
- **Sem "A1" na tela:** o colaborador não sabe o que é (Fábio). A chave fica "Precisa de
  autorização antes de a empresa assinar", o campo do grupo fica "Quem autoriza" e a legenda da
  filial em "Quem assina" fica "Assina por último, depois de todos", aqui e no detalhe do
  documento.
- **Emitir só emite; o e-mail sai pelo envelope de cada signatário** no detalhe, ao lado de quem
  falta, uma pessoa por vez. Não há botão geral de pedir assinatura (Fábio). Isso resolve a decisão
  9 contra a prévia do detalhe, que mostrava o e-mail saindo logo depois de emitir.
- **O PDF final sai sozinho por e-mail ao concluir** (Fábio, pedido dele): quando a empresa assina
  por último, o sistema manda o PDF final para o e-mail de documentos de cada signatário, e cada
  envio aparece no andamento.
- **Campo que falta no cadastro: o Emitir recusa e diz o que falta** (Fábio). O botão fica
  desabilitado, com o nome da pessoa, o campo que falta e o link para o cadastro dela.
- **Signatário sem e-mail para documentos: avisa e emite** (Fábio). No signatário aparece "Sem
  e-mail para documentos no cadastro" e o envelope fica desabilitado com esse motivo; a pessoa
  assina pelo QR code na loja ou pelo link copiado, e pega o PDF final pelo mesmo link.
- **Depois de emitir, abre o detalhe do documento** (Fábio), onde estão o envelope, o QR code e o
  copiar a mensagem de cada signatário.
- **Prévia aprovada em 20/12** (Fábio). Prints no scratchpad da sessão (`mock/e-desktop.png`,
  `e-celulares.png`, `e-pdf.png`).

## Lista de documentos (prévia de 20/12, app interno)

Segue o que o doc-9 já fixa para lista: a linha só abre o detalhe, filtros no painel lateral, o
"+" abre o Emitir.
- **Prévia aprovada em 20/12** (Fábio): abre filtrada em Pendente; filtros Situação, Filial,
  Modelo, Quem assina e Emitido de/até; cada linha mostra o título, quem assina, a situação com o
  que falta, a data de emissão e a filial. Print no scratchpad da sessão (`mock/l-lista.png`).

## Detalhe do modelo (prévia de 20/12, app interno)

- **Prévia aprovada em 20/12** (Fábio): cabeçalho com o nome, editar e inativar; resumo com
  Versões, Filiais e Emitidos; card Regras (quem emite e cancela, quem autoriza antes de a empresa
  assinar, quem assina por padrão); card Filiais (cada filial com a versão que usa e desde quando,
  "+" habilita, trocar a versão, "×" desabilita); card Versões ("+" cria a versão nova a partir do
  texto da mais nova); e o texto da versão escolhida, com os campos em azul pelo nome legível
  (`{nome}`, `{cpf}`, `{admissão}`…).
- **Quem assina por padrão são papéis, não pessoas:** "a pessoa do documento e a filial"; a
  pessoa mesmo se escolhe na emissão.
- **O texto de uma versão só se edita enquanto nenhum documento a usou.** Depois disso, muda
  com versão nova.
- Prints no scratchpad da sessão (`mock/m-desktop.png`, `m-celular.png`).

## Editar o modelo (em conversa, 20/12)

- **O texto se escreve num editor com botões** (Fábio): negrito, itálico, título, lista numerada,
  lista e centralizar, como um Word simples; o texto aparece formatado enquanto se escreve, e o que
  aparece é o que sai no PDF.
- **Campo entra pelo botão "Campo" da barra** (Fábio): abre a lista dos campos agrupada pela fonte
  (a pessoa, a filial; depois o RH e o negócio, quando acoplarem). Clicou, o campo entra onde está
  o cursor como uma etiqueta azul inteira, que não se apaga letra a letra.
- **Pessoas numeradas** (Fábio): o texto pode ter campos de mais de uma pessoa (ex.: contrato com
  dois sócios). O modelo diz quantas pessoas tem (Pessoa 1, Pessoa 2…), a lista de campos traz os
  de cada uma, e na emissão se escolhe a pessoa de cada número. Isso ajusta a regra "quem assina
  por padrão: a pessoa do documento e a filial" do detalhe do modelo, que passa a ser as pessoas
  numeradas e a filial.
- **Quantas pessoas, o RH diz no modelo** (Fábio): a tela de editar o modelo tem um card
  "Pessoas" com Pessoa 1, Pessoa 2 e um "+" para mais uma; a lista de campos do editor só traz as
  pessoas que existem ali.
- **Sem chave liga/desliga no formulário** (Fábio: "não use checkbox, fica ridículo o form").
- **MVP simples, sem enfeite** (Fábio, 20/12): "por que a gente não faz algo simples e depois vai
  melhorando". O recorte do que entra na primeira fase está em conversa.

## Fases

Refeitas em 20/12, depois do processo simples (as de 19/12 falavam em senha e separavam a
assinatura no celular e o A1).

| Fase | O que entrega |
|---|---|
| 1 | MVP enxuto (Fábio, 20/12): modelo com nome e texto (editor), campos de uma pessoa e da filial; emitir escolhendo filial, modelo e a pessoa; link e QR code, e copiar a mensagem para o WhatsApp; assinar no celular (desenho + selfie); a filial assina por último e sai o PDF com a página de evidências; cancelar com motivo; lista e detalhe do documento |
| 2 | Autorizados a assinar por empresa de fora (card no cadastro da pessoa): TASK-345 |
| 3 | Acordo 5x2 como modelo (fonte de campos do RH: admissão, cargo) |
| 4 | Acoplamentos: cientes da escala e do ponto, termo da LGPD, feriado trabalhado |
| 5 | Confissão de dívida (ponto em aberto 9): TASK-346 |

A TASK-337 fica com o acoplamento com o RH (fases 3 e 4; os cientes estão na TASK-341 e o feriado trabalhado na TASK-334); o que não é do RH virou task à parte: a fase 2 (TASK-345) e a fase 5 (TASK-346). Os extras de "Depois, a pedido" ficam só aqui (Fábio, 20/12). O termo de adesão (anexo A) também fica na TASK-337 e entra antes da fase 3, porque o acordo 5x2 depende dele para valer (Fábio, 20/12).

**Termo de adesão na estrutura nova** (Fábio, 20/12): o termo é um modelo do módulo e cada termo emitido é um documento, vinculado ao cadastro da pessoa, como os outros documentos que ela assina. A tela da pessoa ganha a automação de emitir o termo, do mesmo jeito que outras telas vão emitir os documentos delas (escala, acordo 5x2): o sistema usa a própria estrutura de documentos para o documento que autoriza usá-la.

**Tipo de assinatura: no celular ou à mão** (Fábio, 20/12). O modelo diz como a pessoa assina: no celular (desenho e selfie) ou à mão, no papel (a assinatura tradicional, exigida em alguns documentos, como o termo de adesão). À mão: o RH imprime pelo sistema, a pessoa assina, o RH digitaliza e anexa o papel (foto ou PDF); subiu o arquivo, aquela assinatura está concluída. O sistema confia em quem conferiu e anexou e não confere a letra: grava quem anexou e quando, guarda o hash do arquivo e não deixa trocar o arquivo depois (errou, cancela com motivo e emite outro). O papel original fica guardado pelo RH: se a pessoa contestar a assinatura, a perícia de letra pede o original, não o scan.

**Sem o termo: avisa e emite** (Fábio, 20/12). Documento para assinar no celular, para quem ainda não tem o termo de adesão concluído: a prévia avisa em vermelho que a pessoa não assinou o termo, mas o documento sai; a assinatura vale menos sem o termo, e o RH decide. Modelo assinado à mão nunca pede o termo.

**Tela de configuração das integrações** (Fábio, 20/12). Cada acoplamento acha o modelo dele por uma tela de configuração, onde se marca o modelo usado por cada integração: o termo de adesão (a tela da pessoa) agora; a escala, o acordo 5x2 e as outras quando chegarem. Um modelo por integração; o RH troca o modelo ou o texto sem mexer em código. A automação da tela da pessoa emite o termo com a filial desenvolvedora (FDF, a fornecedora do anexo A).

**Prévias do termo aprovadas** (Fábio, 20/12): no modelo, o campo "Como a pessoa assina" (no celular, com desenho e selfie; ou à mão, no papel); a tela "Integrações dos documentos" no menu Documentos, um card por integração com o modelo usado (agora só o termo de adesão); no Emitir, o aviso em vermelho de quem não assinou o termo; no detalhe do documento à mão, "Imprimir" e "Anexar o papel assinado" no lugar do link e do QR code, e depois quem anexou, quando, o papel e o hash dele; na tela da pessoa, o card "Documentos" com os documentos que ela assina, o aviso de quem não assinou o termo e o botão de emitir o termo. No documento à mão só a pessoa assina: a FDF não lacra o papel com o A1.

**Fase 3: o documento guarda o colaborador** (Fábio, 20/12). O acordo 5x2 é de um contrato: o `tbldocumento` ganha o `codcolaborador`, e os campos da fonte "Colaborador" (a admissão, `tblcolaborador.contratacao`, e o cargo atual, `tblcolaboradorcargo` sem `fim`) vêm dele; o empregador é a filial do colaborador (`tblcolaborador.codfilial`), que é a filial do documento. O card do colaborador emite o acordo daquele contrato; no Emitir, o modelo com campo do Colaborador usa o colaborador ativo da pessoa na filial escolhida. Serve também para os cientes da fase 4.

**Fase 3: card e lista de quem falta** (Fábio, 20/12). O acordo se emite em dois lugares: no card de cada colaborador (a situação do acordo e o botão de emitir) e numa tela "Acordo 5x2" com a lista dos CLT que batem ponto (assinado, pendente ou não emitido), filtro por filial e um botão que emite para os marcados.

**Fase 3: o acordo assinado liga o banco de horas** (Fábio, 20/12). Quando o acordo 5x2 conclui, o sistema liga a marcação "Tem acordo de banco de horas" (`tblcolaborador.bancohoras`) do colaborador do documento. É automação de evento, a pedido do Fábio (exceção à decisão 9). Cancelar o acordo já assinado não mexe na marcação: o RH desliga à mão, se quiser; a tela só avisa quando a marcação e o acordo não batem (marcado sem acordo assinado, ou acordo assinado sem a marcação). Revisto pelo Fábio em 20/12: antes, o cancelar desligava.

**Fase 3: o link chega pela lista e por "Meus documentos"** (Fábio, 20/12). Na tela "Acordo 5x2", cada pendente tem os botões de copiar a mensagem para o WhatsApp e de mostrar o QR code. E quem entra no app Pessoas com o próprio usuário (como em "Minha Escala") tem o item "Meus documentos": os documentos em que ele assina, e o link dos que faltam.

**Prévias da fase 3 aprovadas** (Fábio, 20/12): o card "Acordo 5x2 e banco de horas" nas Integrações; no card do colaborador, o item do acordo (não emitido, em vermelho, com o botão de emitir; pendente, com copiar a mensagem e o QR code; assinado) e a faixa vermelha quando a marcação e o acordo não batem; a tela "Acordo 5x2" no menu Documentos, com os CLT que batem ponto, filtro por situação e filial, marcação nos sem acordo, o emitir para os marcados com a confirmação que avisa quem não tem o termo, e o aviso da marcação que não bate; "Meus documentos", com o "Assinar" nos que faltam e o baixar nos assinados. Um acordo por colaborador (o pendente ou o assinado); para quem não é CLT ou não bate ponto, o botão aparece desabilitado com o motivo; o editor ganha a fonte "Colaborador" (admissão e cargo).

**Fase 4: o termo do rosto entra no termo de adesão** (Fábio, 21/12; antes eram dois termos, o da LGPD assinado no celular com a selfie). Um documento só: o termo de adesão (anexo A) ganha a cláusula destacada do uso do rosto (LGPD, art. 8º, § 1º, e art. 11, I) e continua assinado à mão, no papel. Assinado, a pessoa assina no celular e pode ter foto de rosto; sem ele, ou cancelado, nenhuma das duas coisas. Como a adesão já pede a selfie em toda assinatura (item 2), não existe adesão sem o rosto. Todos assinam o termo novo no papel, inclusive o cliente do balcão que só quer comprar com o rosto.

**Fase 4: vale qualquer termo de adesão assinado** (Fábio, 21/12; antes, para o termo da LGPD, valia só o do modelo atual). Ter o termo é ter um termo de adesão assinado e não cancelado, de qualquer modelo, como o card Documentos já conta. Trocar o modelo nas Integrações vale para quem assinar dali em diante; se a mudança pedir o aceite de quem já assinou (um uso novo do rosto, por exemplo), o RH cancela e emite de novo para essas pessoas.

**Fase 4: retirar é cancelar o termo de adesão** (Fábio, 20/12; revisto em 21/12). Não há botão Retirar à parte: é cancelar o termo assinado, com o motivo, no detalhe do documento, como qualquer documento do módulo. Cancelado o termo, o rosto sai de todas as fotos da pessoa, que continuam na galeria como fotos comuns, e os documentos novos dela passam a ser no papel (item 5 do anexo A).

**Fase 4: o termo se emite no card Documentos da pessoa** (Fábio, 20/12; revisto em 21/12, antes era na galeria). É o botão do termo de adesão que já existe, pela FDF. A galeria de fotos perde o botão do termo e só recusa marcar a foto como rosto sem o termo de adesão assinado, dizendo para emitir no card Documentos.

**Fase 4: a tabela do termo antigo sai** (Fábio, 20/12). A `tblpessoaconsentimento` e o código do termo antigo saem (o `.sql` de remoção fica em `api/database`). Os 5 que assinaram a versão 1 na produção (12 a 14/12) assinam o termo de adesão no papel, como já teriam de assinar a versão 2.

**Fase 4: o menor de idade ganha o alerta e a autorização do responsável** (Fábio, 21/12). O menor não consente sozinho (LGPD, art. 14; Código Civil, arts. 3º e 4º). No card Documentos, quem tem nascimento (`tblpessoa.nascimento`) de menos de 18 anos ganha o alerta vermelho "Menor de idade: falta a autorização do responsável", com o botão de emitir, até a autorização estar assinada. É só alerta: não bloqueia o termo nem o rosto; sem nascimento no cadastro não há como saber, e não alerta. A autorização (anexo C) é uma integração nova, "Autorização do responsável legal", assinada à mão: sai pela FDF, em nome do menor, com linhas em branco para o responsável preencher e assinar.

**Prévias da fase 4 aprovadas** (Fábio, 21/12): no card Documentos, o aviso do termo de adesão diz também que sem ele nenhuma foto vira rosto, e o alerta do menor com o botão de emitir a autorização; na foto aberta, sem o termo, o botão de rosto desabilitado com o motivo ("Sem o termo de adesão assinado, a foto não vira rosto. Emita o termo no card Documentos."), e o card Fotos sem o botão do termo; nas Integrações, a descrição do termo de adesão com o rosto e o card "Autorização do responsável legal"; no cancelar do termo de adesão assinado, o aviso em vermelho de que o rosto sai de todas as fotos e os documentos novos passam a ser no papel.

**Fase 4: a foto do rosto vai impressa no termo de adesão e vira o rosto ao anexar o papel**
(Fábio, 21/12). A pessoa assina à mão junto da foto e confirma que ela é do rosto dela: a letra
prova o papel, o papel prova a foto e a foto confere cada selfie. Antes, o RH marcava qualquer foto
da galeria como rosto, sem a pessoa confirmar. O termo imprime a foto principal da galeria,
congelada no texto do documento (entra no hash); sem foto principal, ou sem um rosto legível nela,
o termo não sai e diz para tirar a foto antes. A assinatura numérica do rosto só se calcula no
navegador (a Human): o botão do card Documentos confere o rosto antes de emitir, a assinatura do
documento guarda qual foto saiu no papel (`tbldocumentoassinatura.codpessoamidia`) e, ao anexar o
papel, a tela do documento lê o rosto dessa foto e ela vira o rosto, sem guardar a assinatura do
rosto em duas tabelas. O termo só se emite pelo card: o Emitir genérico recusa e diz isso.
**O rosto é uma foto só, a impressa no termo** (Fábio, 21/12). A galeria não marca nem desmarca
rosto: o botão fica desabilitado, com o motivo. O índice único `uk_tblpessoamidia_rosto` garante
uma por pessoa (`api/database/pessoa_midia_rosto_unico.sql`, que antes tira o rosto das fotos
marcadas à mão). Se a tela não conseguir ler o rosto ao anexar o papel, o papel não entra e ela pede
para tentar de novo. Enquanto o termo vale, pendente ou assinado, a foto dele não se exclui, gira
nem corta, com o motivo no botão; trocar o rosto é cancelar o termo e emitir outro com a foto nova.
As permissões não mudaram: documento continua com RH, Gerente e Financeiro, e foto de colaborador
só com o RH.
**A foto de pessoa física é 3:4, como a 3x4 de documento** (Fábio, 21/12). O editor corta só em 3:4
(logotipo e grupo econômico continuam com Quadrada e Livre), a galeria mostra as miniaturas em 3:4,
e o termo só sai com a foto principal em 3:4: fora dela, o botão fica desabilitado com o motivo e a
API recusa. No termo, a foto sai com 3 × 4 cm (prévia aprovada: cabe numa página). As fotos que já
existem ficam como estão; as 3 de rosto da produção, quadradas, ficam até um termo novo. No celular,
o + do card Fotos abre direto a câmera do aparelho (foto inteira, de pé, com foco e flash), sem o
carregar foto; no computador continua a câmera embutida. A selfie de confirmar e de assinar continua
embutida, por causa dos gestos.
Na produção, só 7 dos 83 colaboradores ativos têm foto: o RH fotografa antes de emitir. A tela de
emitir o termo em lote foi descartada (Fábio, 21/12): fica o botão do card Documentos da pessoa.

**Documento à mão numa página só, e a foto onde o texto a cita** (Fábio, 21/12, prévia aprovada).
Assim o RH fotografa o papel assinado com o celular e anexa uma foto só. O PDF de documento à mão
sai com letra 9 e margens de 1,2 a 1,5 cm; o termo de adesão cabe numa página com folga de 1,5 cm.
A foto é um campo novo do editor, "Foto do rosto" (`pessoa.foto`), e no termo fica dentro do quadro
destacado, logo abaixo da frase que a autoriza (anexo A), não junto da assinatura.

**O PDF final vai por e-mail ao concluir** (Fábio, 21/12, depois de assinar o termo no celular e
não receber nada). Concluído (no celular, quando a empresa assina por último; à mão, quando o RH
anexa o papel), o sistema manda o arquivo assinado para os e-mails marcados "Documentos"
(`tblpessoaemail.documento`) de cada pessoa que assinou, pela fila, depois do commit. A marca segue
a regra da NF-e e da Cobrança: pelo menos um e-mail ativo de cada pessoa a tem (o `.sql` marcou o
primeiro ativo de quem já tinha e-mail). O link para assinar continua indo pela mensagem copiada
para o WhatsApp e pelo QR code; o envio no andamento e o envelope do link ficam para depois.

**Depois, a pedido** (fora do MVP, Fábio, 20/12): versões por filial; autorização antes de a empresa
assinar; pessoas numeradas e signatário a mais; PDF próprio (subir PDF, modelo PDF fixo); recusar
com motivo; e-mail do link (o do PDF final já vai, 21/12); autorizados a assinar pela PJ; gravar cada abertura do link.
As prévias de 20/12 desenham esses extras: ao codar a fase 1, eles ficam fora da tela.
No MVP, cadastrar modelos e emitir e cancelar documentos é de Recursos Humanos, Gerente e
Financeiro (e o Administrador, como em todo o sistema); o grupo por modelo fica para depois (Fábio,
20/12).
Se o certificado A1 da filial der erro logo depois da última pessoa, a assinatura dela fica
gravada e o documento espera; o detalhe mostra o botão para a empresa assinar de novo, só quando
todos já assinaram (Fábio, 20/12).
As possibilidades registradas neste documento servem para as tabelas não fecharem a porta a elas;
não são escopo. "Quanto mais simples, mais flexível": faz pequeno, enxuto, e vai empilhando e
melhorando (Fábio, 20/12).

## Pontos em aberto (perguntar ao Fábio, um por vez)

1. Em que fase entra a migração dos cientes e do termo da LGPD. Fica para depois do processo
   simples pronto (decisão 10).
2. ~~Termo da LGPD: hoje quem assina nem sempre tem usuário (desenho na tela do RH). Como fica no
   módulo.~~ Decidido: entra no termo de adesão, como cláusula destacada, assinado à mão (Fábio,
   21/12; em 20/12 tinha ficado no celular, com o desenho e a selfie).
3. Ciente da escala: um documento por semana publicada e por alteração, como é hoje? Fica para o
   acoplamento (decisão 10).
4. ~~Termo de adesão em papel: data em branco ou impressa.~~ Decidido: impressa, a da emissão.
5. ~~Onde guardar a digitalização do papel.~~ Decidido: no próprio documento (processo simples).
6. ~~Em que app fica o cadastro de modelos.~~ Decidido: no app interno `documentos`; a página de
   assinar fica no app do cliente (processo simples). Mudou em 20/12: as telas internas ficam no
   app Pessoas (Fábio).
7. ~~Acordo 5x2 eletrônico: o fim do texto e o lado da empresa.~~ Decidido: o texto termina
   remetendo à página de evidências (anexo B), e pela empresa assina o A1 da filial, ninguém
   assina por ela (processo simples).
8. ~~Representante de cada empregador no preâmbulo.~~ Decidido: sai do texto, porque pela
   empresa assina o A1; o preâmbulo fica só com {empresa}, CNPJ ou CPF e endereço, e serve
   igual para a Migliorini, a FDF e o Vitorio pessoa física (anexo B).
9. Confissão de dívida: o art. 784, III, do CPC pede 2 testemunhas para ser título executivo; o
   STJ já aceitou contrato eletrônico sem elas. Decidir na fase 5 (TASK-346).
10. ~~Assinatura sem usuário e senha: rever a "Validade jurídica" e o termo de adesão.~~
    Decidido: termo genérico aprovado em 20/12 (anexo A); a "Validade jurídica" diz o jeito novo.
11. ~~Até quando vale o link mandado por e-mail.~~ Decidido: enquanto o documento existir
    (processo simples).

## Anexo A: termo de adesão à assinatura eletrônica e ao uso do rosto (texto revisto em 21/12)

Genérico: serve para qualquer pessoa (cliente, fornecedor, parceiro, colaborador…). É uma adesão
ao sistema: "confio no sistema e reconheço como válido tudo o que for assinado nele", em nome da
empresa que fornece o sistema, valendo com ela e com qualquer empresa a que ela preste serviço
pelo sistema; empresa nova não pede termo novo. Só a pessoa assina, à mão, uma vez, no fim.
Substitui o texto de 19/12 (só colaborador, uma empresa, usuário, senha e RH), o de 20/12 com a
lista das três empresas e o de 20/12 sem o rosto. {fornecedora} = FDF Serviços Administrativos
Ltda-EPP, CNPJ 09.652.450/0001-33 (Fábio, 20/12). {sistema} = MGsis (Fábio, 20/12).

A cláusula 6 é a do rosto (Fábio, 21/12): o termo da LGPD versão 2 (TASK-320), num quadro
destacado das outras cláusulas (LGPD, art. 8º, § 1º, e art. 11, I). Autoriza a {fornecedora} e as
empresas que ela atende pelo sistema, como o item 1, e não mais a filial do colaborador ou de quem
emite.

Revisão de 21/12 (análise pedida pelo Fábio, "legal e genérico, para não refazer quando entrar
funcionalidade nova"):

- O que podia anular o consentimento (LGPD, art. 9º, § 1º): a frase "a imagem não é guardada" não
  batia com o sistema, que guarda a selfie na página de evidências de quem assina documento sem
  rosto marcado (`RostoConfirmacaoService::conferir`).
- O que faltava informar: o tempo de guarda, os direitos do art. 18 e que retirar é de graça
  (art. 8º, § 5º, e art. 9º).
- Saiu "e as versões novas desses documentos" do item 1: lida como aceitar mudança sem assinar,
  é abusiva (CDC, art. 51, XIII; CLT, art. 468) e não acrescentava nada.
- O termo diz que é opcional: o consentimento de empregado só se sustenta com alternativa sem
  prejuízo (o ponto com usuário e senha).
- Genérico: o rosto tem uma finalidade só, confirmar que é a pessoa para evitar fraude, com as
  operações como exemplo. Uso novo dentro dela não pede aceite novo (art. 9º, § 2º); a lei só proíbe
  a autorização genérica, sem finalidade (art. 8º, § 4º). O item 2 aceita outros meios de assinar;
  saíram os 60 dias da foto do ponto e o "em PDF" da cópia.
- Não é parecer de advogado: antes de imprimir em série, vale a leitura do advogado da empresa.
- A foto (Fábio, 21/12): a frase autoriza a foto impressa logo abaixo dela como a referência do
  rosto, o que amarra a foto à assinatura à mão. A referência é uma foto só: trocar é assinar um
  termo novo, com a foto nova. Assim o consentimento para o dado biométrico fica específico (art.
  11, I) e o que confere cada selfie é a foto que a pessoa viu e assinou junto. As outras fotos do
  cadastro continuam só no item b, para mostrar a quem atende, sem conferência de rosto.
- Menor de 18 anos: o termo não muda; o menor não consente sozinho (LGPD, art. 14; Código Civil,
  arts. 3º e 4º), então a tela da pessoa alerta quem é menor e o RH emite um documento à parte para
  o responsável legal assinar (Fábio, 21/12).

> **Termo de adesão à assinatura eletrônica e ao uso do rosto**
>
> Eu, {nome}, CPF {cpf}, declaro que:
>
> 1. Confio no sistema {sistema}, fornecido por {fornecedora}, {CNPJ}, e reconheço como válido
>    tudo o que eu assinar eletronicamente nele, com ela ou com qualquer empresa a que ela preste
>    serviço pelo sistema. Essas assinaturas têm o mesmo valor da minha assinatura à mão (MP nº
>    2.200-2/2001, art. 10, § 2º).
> 2. Assino pelos meios que o sistema oferecer, como o desenho da assinatura e a foto do meu rosto
>    na hora (selfie). O sistema registra a data e a hora, o aparelho e o endereço de internet (IP)
>    de cada assinatura, e guarda o documento exatamente como foi assinado.
> 3. Os meios de assinar são pessoais: não os empresto a ninguém. Se eu desconfiar que outra
>    pessoa assinou por mim, aviso {fornecedora} na hora.
> 4. Recebo uma cópia de cada documento que assinar no sistema e posso pedir outra à empresa do
>    documento quando quiser.
> 5. Este termo é opcional. Posso retirá-lo quando quiser, de graça, avisando {fornecedora} ou
>    qualquer empresa atendida por ela pelo sistema. A partir daí, assino os documentos novos em
>    papel, o meu rosto deixa de ser usado (cláusula 6) e o que já assinei no sistema continua
>    valendo.
>
> | **Cláusula destacada: uso do meu rosto (dado biométrico)** |
> |---|
> | 6. Autorizo {fornecedora} e as empresas a que ela preste serviço pelo sistema a usar as fotos do meu rosto do meu cadastro para: a) confirmar que sou eu sempre que o sistema pedir a minha identificação ou a minha assinatura, para evitar fraude, por exemplo ao assinar um documento, comprar ou autorizar uma compra, bater o ponto ou aprovar uma operação; b) me identificar, mostrando a foto do meu cadastro para quem me atende. |
> | A foto abaixo é do meu rosto e autorizo o seu uso como a referência do meu cadastro para essas finalidades. Para trocar a foto de referência, assino um termo novo. |
> | {foto do rosto} |
> | Para conferir, o sistema transforma a foto numa assinatura numérica do rosto, compara com o rosto na câmera e pode pedir gestos, como piscar ou virar o rosto, para mostrar que sou uma pessoa de verdade. A foto da câmera só fica guardada quando serve de prova, como na página de evidências de um documento que assinei. |
> | Os dados do meu rosto ficam no sistema só para essas finalidades, pelo tempo necessário a elas ou que a lei exigir, e não são vendidos nem repassados a ninguém de fora, salvo quando a lei ou a Justiça exigir. |
> | Se eu retirar este termo, a assinatura do meu rosto é apagada e as fotos deixam de confirmar a minha identidade, mas podem continuar no cadastro para me identificar, se eu não pedir para apagá-las. Aí confirmo a minha identidade de outra forma (no ponto, com usuário e senha). |
> | Posso pedir de graça, a {fornecedora} ou a qualquer dessas empresas, para ver, corrigir ou apagar os meus dados, e os outros direitos do art. 18 da LGPD. |
> | A foto tirada na batida do ponto como prova da batida segue as regras do ponto e não depende deste termo. |
> | Este termo substitui o que eu tiver assinado antes sobre o uso do meu rosto. |
>
> {cidade da filial}, {data da emissão}
>
> ______________________________
> {nome} — CPF {cpf}

## Anexo B: acordo individual de jornada 5x2 e banco de horas (texto final de 19/12)

Revisto item a item com o Fábio. O docx do RH com este texto está em
`/home/usuario/Documentos/Acordo_Individual_Jornada_5x2_e_Banco_de_Horas_Migliorini.docx` (fora do
repositório). Aqui com os campos do modelo.

> **ACORDO INDIVIDUAL DE JORNADA 5x2 E BANCO DE HORAS**
>
> Pelo presente instrumento, {empresa}, {CNPJ ou CPF} nº {documento}, com endereço para
> notificação na {endereço}, {cidade}, doravante EMPREGADOR(A), e, de outro lado, {nome}, CPF nº
> {cpf}, doravante EMPREGADO(A), com contrato individual de trabalho firmado em {admissão}, nos
> termos do artigo 59 e parágrafos da CLT e das cláusulas 23ª e 24ª da Convenção Coletiva de
> Trabalho 2025/2027 (registro no MTE nº MT000345/2025) e do seu Segundo Termo Aditivo 2026,
> acordam o seguinte:
>
> **Cláusula Primeira** – A partir de 16/12/2026, ou da data de admissão, se posterior, o(a)
> empregado(a) cumprirá jornada normal de trabalho em escala 5x2, com 5 (cinco) dias de trabalho
> por semana: (a) nos dias de trabalho: 8h24 (oito horas e vinte e quatro minutos) por dia até
> 15/12/2027 e 8 (oito) horas por dia a partir de 16/12/2027, com intervalo para refeição e
> descanso de no mínimo 1 (uma) e no máximo 2 (duas) horas; (b) repouso semanal remunerado de 2
> (dois) dias, nos dias definidos na escala, observados o art. 7º, XV, da Constituição Federal, a
> legislação e a convenção coletiva vigente; (c) nos períodos de movimento sazonal, o segundo dia
> de repouso semanal, criado pela Emenda Constitucional nº 141/2026, poderá ser concedido em outra
> data do mesmo mês, com no mínimo 1 (um) dia de repouso a cada 6 (seis) dias seguidos de
> trabalho, nos termos da convenção coletiva vigente; (d) os horários de entrada, intervalo e
> saída e os dias de repouso são os da escala de trabalho, definida pelo(a) empregador(a) e divulgada
> no prazo e nos termos da convenção coletiva vigente, da qual o(a) empregado(a) toma ciência; (e)
> total de horas trabalhadas na semana: 42 (quarenta e duas) horas até 15/12/2027 e 40 (quarenta)
> horas a partir de 16/12/2027.
>
> **Cláusula Segunda** – Até 15/12/2027, as 42 (quarenta e duas) horas semanais são distribuídas
> em 5 (cinco) dias de até 8h24 (oito horas e vinte e quatro minutos), sem adicional de hora extra
> sobre os 24 (vinte e quatro) minutos além da 8ª (oitava) hora, nos termos da convenção coletiva
> vigente.
>
> **Cláusula Terceira** – Todavia, a jornada diária do(a) empregado(a) poderá ser prorrogada, nos
> dias de trabalho, até o limite máximo de 10 (dez) horas diárias, com o objetivo de compensação
> de horas não trabalhadas em outros dias, pelo banco de horas deste acordo.
>
> **Cláusula Quarta** – O excesso de horas em um dia será compensado pela correspondente
> diminuição em outro dia (uma hora por uma hora), sem ultrapassar o limite de 10 (dez) horas
> diárias, nos termos do art. 59, § 5º, da CLT e da cláusula 24ª da Convenção Coletiva. O banco de
> horas é apurado em períodos de até 6 (seis) meses, contados do fechamento anterior; o primeiro
> começa na data da Cláusula Primeira. No fim de cada período, o saldo zera, na forma da Cláusula
> Quinta. O saldo do banco de horas constará do espelho de ponto de cada mês, do qual o(a)
> empregado(a) toma ciência.
>
> **Cláusula Quinta** – O saldo de horas a favor do(a) empregado(a) no fim de cada período será
> pago como hora extra, com o adicional de 60% (sessenta por cento) da cláusula 8ª da Convenção
> Coletiva. O saldo negativo no fim do período poderá, a critério do(a) empregador(a), ser descontado
> na folha de pagamento ou transferido para o período seguinte. Na rescisão do contrato, o saldo a
> favor do(a) empregado(a) será pago com o mesmo adicional, calculado sobre a remuneração na data
> da rescisão (art. 59, § 3º, da CLT e cláusula 24ª, alínea G, da Convenção Coletiva), e o saldo
> negativo não será descontado no aviso prévio nem na rescisão (cláusula 24ª, alínea I).
>
> **Cláusula Sexta** – O trabalho em dia de repouso ou em feriado será compensado com folga ou
> pago nos termos da lei e da convenção coletiva vigente, e essas horas não entram no banco de
> horas.
>
> **Cláusula Sétima** – Do fundamento legal: “Art. 59. A duração diária do trabalho poderá ser
> acrescida de horas extras, em número não excedente de duas, por acordo individual, convenção
> coletiva ou acordo coletivo de trabalho. (…) § 2º Poderá ser dispensado o acréscimo de salário
> se, por força de acordo ou convenção coletiva de trabalho, o excesso de horas em um dia for
> compensado pela correspondente diminuição em outro dia, de maneira que não exceda, no período
> máximo de um ano, à soma das jornadas semanais de trabalho previstas, nem seja ultrapassado o
> limite máximo de dez horas diárias. § 3º Na hipótese de rescisão do contrato de trabalho sem que
> tenha havido a compensação integral da jornada extraordinária, na forma dos §§ 2º e 5º deste
> artigo, o trabalhador terá direito ao pagamento das horas extras não compensadas, calculadas
> sobre o valor da remuneração na data da rescisão. (…) § 5º O banco de horas de que trata o § 2º
> deste artigo poderá ser pactuado por acordo individual escrito, desde que a compensação ocorra
> no período máximo de seis meses. § 6º É lícito o regime de compensação de jornada estabelecido
> por acordo individual, tácito ou escrito, para a compensação no mesmo mês.”
>
> **Cláusula Oitava** – O presente acordo vigorará por prazo indeterminado, é acessório ao
> Contrato de Trabalho celebrado entre as partes e substitui, a partir da data da Cláusula
> Primeira, o acordo de jornada e banco de horas anterior, se houver. O saldo do banco de horas
> acumulado até 15/12/2026 será compensado ou pago nas condições e no prazo do acordo anterior e
> da cláusula 24ª da Convenção Coletiva (cláusula 7ª, § 1º, do Segundo Termo Aditivo 2026).
>
> E, por estarem de comum acordo, as partes assinam eletronicamente o presente: o(a) empregador(a) com
> certificado digital ICP-Brasil (art. 10, § 1º, da MP nº 2.200-2/2001) e o(a) empregado(a) por
> assinatura eletrônica com foto do rosto (art. 10, § 2º). A data e a hora de cada assinatura
> constam da página de evidências.
>
> (Sem data nem linhas de assinatura no texto: cada um assina num dia. Decidido em 19/12.)

### Por que o texto ficou assim (revisão de 19/12)

- Remete à lei e à convenção vigente em vez de fixar números (repouso, horários, sazonal,
  trabalho em repouso ou feriado): a convenção muda, o acordo não precisa mudar.
- As duas datas (8h24 até 15/12/2027, 8 h depois) ficam no texto, como no aditivo (cl. 3ª, § 3º).
- O saldo antigo segue o prazo do acordo antigo (cl. 7ª, § 1º, do aditivo).
- Sazonal só como a convenção permite (cl. 4ª do aditivo).
- Saída mais cedo ou loja fechada: desconta do banco, mas o acordo não fala disso.
- Menor de 18 e gestante: o acordo não fala nada. O RH decide quem tem banco; o ponto só avisa
  (TASK-336, critérios #4 e #5).
- Sem cláusula de revogação geral; sem testemunhas.

### Revisão de 21/12 (o texto assinado no celular)

- **A carteira de trabalho saiu do preâmbulo; fica só o CPF** (Fábio, 21/12). A carteira é
  identificada pelo CPF (art. 16 da CLT, redação da Lei 13.874/2019; a digital, desde 09/2019, é
  o próprio CPF: 7 dígitos de número e 4 de série), e nenhuma lei pede o número dela no acordo.
  Com o campo no texto, 17 dos 73 CLT que batem ponto na produção ficavam sem emitir por falta da
  carteira no cadastro. No dev, o modelo 12 perdeu os campos da carteira.
- **O fecho diz como cada parte assina** (Fábio, 21/12). A empresa assina com o A1 ICP-Brasil,
  que é o § 1º do art. 10 da MP 2.200-2/2001 (presunção de verdade); só o colaborador assina pelo
  § 2º (meio aceito pelas partes, o termo de adesão). Antes o texto punha as duas partes no § 2º.
- **A Cláusula Sétima é só o artigo entre aspas** (Fábio, 21/12). Saiu a nota "(Redação dada pela
  Lei nº 13.467, de 2017)", que atribuía à Lei 13.467 também o § 2º, cuja redação é da MP nº
  2.164-41/2001. O texto da cláusula agora está inteiro aqui, para o modelo da produção.
- **O colaborador sem gênero no preâmbulo** (Fábio, 21/12): "{nome}, CPF nº {cpf}", no lugar de
  "inscrito no CPF sob nº", que ficava no masculino para todos.
- **O preâmbulo diz quem é quem** (Fábio, 21/12): "doravante EMPREGADOR(A)" e "doravante
  EMPREGADO(A)", os nomes que as cláusulas usam. EMPREGADOR(A), e "o(a) empregador(a)" nas
  cláusulas, porque o Vitorio Migliorini (filiais 401 e 402) é pessoa física.
- **O endereço do(a) empregador(a) leva a cidade** (teste de 21/12). No sistema o campo Endereço é
  rua, número, complemento e bairro, e a cidade é outro campo (`filial.cidade`, "Sinop/MT"); o
  modelo só tinha o Endereço, e o acordo saía sem a cidade. O modelo 12 do dev ganhou a Cidade.

## Anexo C: autorização do responsável legal (texto aprovado em 21/12)

Para a pessoa menor de 18 anos (fase 4). Sai pela FDF, em nome do menor; o responsável preenche à
mão o nome, o CPF e o parentesco e assina. Só remete ao termo de adesão (anexo A), sem repetir as
regras: mudar o termo não pede autorização nova. {nascimento} é o campo "Data de nascimento" da
pessoa.

> **Autorização do responsável legal**
>
> Eu, ______________________________________, CPF ____________________, responsável legal por
> {nome}, CPF {cpf}, nascido(a) em {nascimento}, na condição de ____________________ (mãe, pai,
> tutor ou guardião), declaro que li o termo de adesão à assinatura eletrônica e ao uso do rosto de
> {nome} e:
>
> 1. Autorizo {nome} a aderir à assinatura eletrônica no sistema {sistema}, fornecido por
>    {fornecedora}, {CNPJ}, como está no termo de adesão, e confirmo, como responsável, a
>    assinatura dele(a) naquele termo.
> 2. Dou o meu consentimento, como responsável, para o uso das fotos do rosto de {nome} descrito na
>    cláusula 6 do termo, com as mesmas finalidades, regras e direitos (LGPD, art. 14).
> 3. Posso retirar esta autorização quando quiser, de graça, avisando {fornecedora} ou qualquer
>    empresa atendida por ela pelo sistema. A partir daí, vale para {nome} o que o termo diz para
>    quem o retira.
> 4. Esta autorização vale até {nome} completar 18 anos; a partir daí, vale só o termo assinado
>    por ele(a).
>
> {cidade da filial}, {data da emissão}
>
> ______________________________
> Assinatura do responsável legal
