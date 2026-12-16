---
id: TASK-324
title: Pedido do xerox pelo celular
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-15 03:17'
updated_date: '2026-12-16 02:24'
labels:
  - negocios
dependencies:
  - TASK-323
priority: low
type: feature
ordinal: 335000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 2 de 3 das senhas do xerox (fase 1: TASK-323).

Decisões (14/12/2026):
- O QR code leva a uma página com passo a passo: o cliente sobe o arquivo e escolhe as opções (preto e branco ou colorido, frente e verso, encadernação, plastificação).
- Arquivos: só PDF e foto, para a conta de páginas sair exata; a tela explica como salvar Word e PowerPoint em PDF.
- Preço automático pelas páginas e pelos produtos do xerox no sistema; o atendente confere antes de imprimir.
- O cliente informa nome e celular; CPF ou CNPJ é opcional, para quem quer nota.
- Fila: pedido sem acabamento entra no rápido; com encadernação ou plastificação vira normal. O rápido só existe pelo QR (o totem não tem esse botão).
- O pedido pode ser montado de qualquer lugar. Quem vai pagar no caixa entra na fila ao tocar 'Já estou na loja', como no app do McDonald's. O botão não confere nada: nem a localização nem o QR do totem (15/12).
- A vez aparece na página do pedido, no celular.
- Preferencial: o passo a passo pergunta "Sou preferencial" (idoso, gestante, PcD, lactante, criança de colo). Marcado, a senha é preferencial, com ou sem acabamento; o atendente pode conferir no balcão.
- Limite do rápido: acima de N páginas (no .env da API, ex.: 50) o pedido vai para o normal, mesmo sem acabamento.
- Loja: cada xerox tem o seu QR e o seu link, e o pedido é da loja do link. Se a localização do cliente estiver longe dessa loja, o passo a passo pede para ele confirmar a loja.
- Impressão: a tela da fila abre ou baixa o arquivo, e o atendente imprime pelo computador do xerox, como hoje (cor e frente e verso no driver da copiadora). Não passa pelo MGprint.
- Arquivos: uma rotina diária apaga os arquivos dos pedidos atendidos ou cancelados N dias depois (N no .env da API). Pedido em aberto mantém o arquivo. O pedido continua no histórico, sem o arquivo.
- Cancelar: o botão 'Cancelar' fica na página do pedido (cliente) e na tela da fila (atendente). Nada cancela sozinho: pedido que ninguém cancelou fica em aberto, com o arquivo.
- Nota: ao gerar o negócio, o sistema procura o CPF/CNPJ do pedido no cadastro e põe a pessoa no negócio. Se não achar, o atendente cadastra na hora, como hoje. A NFS-e sai pelo botão Nova NFS-e do negócio (doc-8, seção 4).
- O passo a passo fica no app público do xerox criado na TASK-323.
- Faixas de preço A, B e C (ex.: Impresso Mg A4 Preto e Branco A R$ 1,00, B R$ 0,75, C R$ 0,50; o mesmo no colorido): a faixa sai da quantidade de páginas do pedido, e quanto mais páginas, mais barato. Os limites ficam no .env da API (ex.: A até 99, B de 100 a 499, C de 500 para cima). Hoje nada no cadastro diz quando usar cada faixa.
- Catálogo do pedido pelo celular: A4 comum (preto e branco e colorido, faixas A, B e C), A4 cartão e fotográfico, e A3 (sulfite para projetos, cartão e fotográfico). Foto 3x4 fica de fora. O kit de encadernação sai do tamanho e do número de folhas: A4 até 50, 51 a 100, 101 a 200, 201 a 300; A3 até 50, 51 a 100, 101 a 200, só na borda menor (15/12). A plastificação sai do tamanho (Ofício/A4 ou A3).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Quem lê o QR do totem ganha a vaga na fila na hora da leitura: o pedido feito na loja entra direto na fila ao enviar, e a espera conta desde o QR (vale enquanto a prova de presença vale, 1 hora)
- [x] #2 Passo a passo com um arquivo por vez e uma opção por etapa (papel, cor, frente e verso, cópias, encadernação, plastificação), que avança sozinho ao tocar
- [x] #3 As opções são de cada arquivo; a partir do segundo vêm marcadas com as do anterior, com atalho para repetir; ao terminar um arquivo, adicionar outro ou terminar
- [x] #4 O cliente vê a prévia do arquivo (as páginas do PDF ou a foto) antes de escolher as opções
- [x] #5 A página inicial lista os setores com fila para o cliente escolher, com a distância de cada um, do mais perto para o mais longe
- [x] #6 Padronizado como setor: o link é /setor/{codsetor} e só abre em setor com fila (tblsetor.indicadorfila, marcado nos setores de cópias)
- [x] #7 Os setores "Xerox" passam a se chamar "Cópias" (Xerox é marca registrada)
- [x] #8 O celular que já fez pedido lembra nome, celular e CPF/CNPJ do último: o próximo pedido já vem preenchido
- [x] #9 O cliente tira um arquivo pelo X na lista do arquivo pronto
- [x] #10 A3 encaderna, só na borda menor, com os kits A3 até 200 folhas
- [x] #11 Já estou na loja põe na fila sem conferir localização nem pedir o QR do totem
- [x] #12 O card do atendimento mostra ao lado de cada arquivo o que fazer (papel, cor, lados, cópias, encadernação, plastificação), bem destacado
- [x] #13 O negócio gerado do pedido mostra de qual pedido veio, com link para o detalhe do atendimento
- [x] #14 O atendente pode adiantar o pedido de quem ainda não chegou na loja; o botão Pronto tira o card do meio e o põe no grupo Prontos da lateral; quando o cliente chega e toca Já estou na loja, ganha uma senha da fila de retirada (espera curta) e qualquer atendente chama; quem vai direto ao balcão, o atendente acha no Prontos, traz o card para o meio e dá Atendida
- [x] #15 O papel da senha e a tela do totem convidam a ler o QR e mandar os arquivos; o pedido feito pela página da senha fica naquela senha, sem senha nova
- [x] #16 Os textos das telas e as mensagens falam em cópias, não em xerox
- [x] #17 O cliente monta folhas de fotos: escolhe A4 ou A3, marca várias fotos de uma vez e, para cada uma, um tamanho padrão (10x15, 13x18, 15x21, 20x25, 20x30) ou N por folha (1, 2, 4, 6, 9) com foto inteira ou preenchendo a vaga, e as cópias; a escolha vem marcada com a da foto anterior, com atalho para usar em todas
- [x] #18 Foto que vai ser cortada (tamanho padrão ou preencher a vaga) abre a tela de corte com a moldura centralizada, sem distorcer, com botão para girar a moldura
- [x] #19 O encaixe é automático: os tamanhos padrão se misturam nas mesmas folhas para gastar menos papel; o N por folha vira uma grade em folhas próprias, e a última folha fica com as vagas que sobraram vazias
- [x] #20 No fim, um editor mostra as folhas: o cliente troca as fotos de lugar, gira, tira e reenquadra; um botão passa para o modo livre, de mover e mudar o tamanho de cada foto
- [x] #21 A montagem vira um PDF que entra no pedido como mais um arquivo; o papel se escolhe entre os do tamanho, com o sulfite desabilitado e o motivo (foto encharca o papel e enrosca na copiadora)
- [x] #22 Foto com resolução baixa para o tamanho escolhido avisa que vai sair borrada, sem impedir
- [x] #23 As páginas do pedido e da senha terminam com Fazer outro pedido (na mesma loja; na senha, só quando ela já tem pedido) e Meus pedidos (o início)
- [x] #24 Os botões de ação ficam num rodapé fixo, que não some no scroll: Voltar à esquerda e a ação principal da etapa à direita; as ações secundárias ficam na página
- [x] #25 Na montagem, além dos tamanhos padrão, o cliente pode digitar um tamanho personalizado (largura × altura em cm), que recorta, mistura com os outros e leva a linha de corte como os padrões; recusa o que não cabe na folha e avisa se vai sair borrada
- [x] #26 No PDF de mais de uma página, o cliente escolhe Todas ou Só algumas páginas (ex.: 10-20, 30-35); o preço e o limite da encadernação contam só essas, e no balcão chega o arquivo já cortado
- [x] #27 Na cor, a opção Colorido só onde tem cor: o celular acha as páginas coloridas e mostra a lista para o cliente conferir e ajustar; as outras saem em preto e branco e o preço soma as duas
- [x] #28 Vários PDFs numa encadernação só: cada PDF continua um arquivo do pedido, com a opção Encadernar junto com o arquivo anterior no acabamento
- [x] #29 Encadernação e plastificação em etapas separadas, e o mesmo arquivo pode levar as duas; cada quadro mostra o preço da unidade e quanto soma naquele arquivo
- [x] #30 A distância de cada loja na página inicial sai da posição real da loja, conferida no Google Maps, não da localização dos PDVs
- [x] #31 Na montagem de fotos, 3 por folha de dois jeitos: em faixa (três vagas iguais, uma embaixo da outra) e 2 deitadas e 1 de pé (folha deitada, uma grande de pé e duas deitadas, as três no formato da 10x15)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementado em 15/12/2026 (na árvore, sem commit).

Banco: api/database/atendimento_pedido.sql (já rodou no dev): tblunidadenegocio.latitude/longitude (preenchidas pela mediana das localizações dos PDVs de cada loja; no dev a Imperial ficou sem), tblatendimentosenha.cancelada, tblatendimentopedido (opções, valor, cliente, senha, chegada, cancelamento) e tblatendimentopedidoarquivo (nome, tipo, páginas, tamanho, apagado).

API (api/app/Mg/Atendimento): AtendimentoPedidoService e AtendimentoPedidoController. Rotas públicas em v1/atendimento/publico: loja/{codsetor} (catálogo com os preços), arquivo (PDF ou foto, até 16 MB; páginas do PDF pelo smalot/pdfparser), orcamento, pedido, pedido/{token}, chegada e cancelamento (throttle 120/60 por minuto). Totem: totem/qr (o QR troca a cada minuto). Atendente (pdv + login): pedido/{id}/cancelamento e pedido/{id}/negocio; o arquivo abre por URL assinada de 4 h. Preço pelos produtos do xerox do cadastro (config/mg.php > atendimento.papeis, encadernacao, plastificacao), faixa A/B/C pelas impressões (páginas × cópias). No .env: ATENDIMENTO_RAIO_LOJA (100 m), ATENDIMENTO_RAPIDO_PAGINAS (50), ATENDIMENTO_FAIXA_B/C (100/500), ATENDIMENTO_DIAS_ARQUIVO (7), ATENDIMENTO_ARQUIVO_PATH. Rotina atendimento:apagar-arquivos todo dia às 03:35 (atendidos e cancelados depois de N dias; arquivo sem pedido depois de 24 h).

App atendimento: /loja/{codsetor} (passo a passo Arquivos > Impressão > Seus dados, com o preço estimado e a fila; pede para confirmar a loja se a localização estiver longe), /pedido/{token} (Já estou na loja; a vez; cancelar) e o início lista os pedidos guardados no celular.

Negócios: /totem mostra o QR "Adiante o seu xerox"; /fila mostra o pedido junto da senha (cliente, opções, valor, arquivos para abrir), os pedidos que ainda não chegaram e o cancelar; Gerar negócio já lança os produtos do pedido e põe o cliente pelo CPF/CNPJ (se não estiver no PDV, avisa para informar).

Regras deduzidas para confirmar: frente e verso só nos papéis sulfite (A4 comum e A3 sulfite); plastificação na faixa B acima de 10 folhas; um kit de encadernação por cópia, até 300 folhas; o limite do rápido conta páginas × cópias.

Testes de 15/12 (dev): roteiro de API com rollback, 50 conferências ok. Tela no Chrome headless, 21 ok: QR do totem, upload de PDF e foto, opções e preço, pedido pelo QR do totem (N001), loja longe pede confirmação, chegada recusada longe e aceita na loja (R001), fila com os pedidos e o que não chegou, arquivo abre, Gerar negócio com a impressão e a encadernação, cancelar pelo atendente e pelo cliente. Bug achado e corrigido no teste: Gerar negócio com dois itens mandava dois PUT do negócio novo ao mesmo tempo e o segundo dava chave duplicada; agora cada item espera o envio. Dados do teste apagados e o PDV 514 voltou a totem desligado.

Como testar: 1) no totem (TASK-323) aparece o QR "Adiante o seu xerox"; 2) ler no celular, subir um PDF, escolher as opções e enviar; 3) Já estou na loja (entra na fila de onde estiver); 4) no PDV, Fila de Senhas: o pedido aparece com os arquivos; Chamar próxima, Gerar negócio e conferir os produtos e o cliente. O link da loja é https://atendimento-dev.mgpapelaria.com.br:8089/loja/{codsetor}.

Segunda rodada de testes (15/12), corrigido:
- Gerar negócio com dois produtos mandava dois PUT do negócio novo juntos (chave duplicada no servidor): cada item espera o envio.
- Arquivo acima de 20 MB: o nginx corta sem cabeçalho CORS e o celular via só "tente de novo" depois de subir tudo. A API manda o limite (16 MB) no catálogo da loja e o passo a passo recusa antes de subir.
- A fila carregava todos os pedidos já atendidos da loja a cada consulta: o banco filtra os em aberto.
- Preço estimado: a resposta de uma conta velha não cobre a da opção marcada depois.
- O código do QR do totem só sai do endereço depois que a loja carregou (recarregar a página ainda prova a presença).
- Arquivo que foi ao disco e não virou linha no banco sai do disco na hora.
- Texto do totem não promete mais a fila do rápido (com acabamento vai para o normal).
Conferido sem problema: contagem de páginas em 245 PDFs reais do servidor e em PDFs gerados (Chrome 120 páginas, Word/LibreOffice, PDF 1.7 com object streams, protegido, com senha de abrir, digitalizado de 13 MB), todos iguais ao pdfinfo, até 0,05 s e 53 MB; .docx recusado com a explicação.
Testes: API 51 ok, tela 21 ok.

PDF com senha (decisão de 15/12): recusado no envio, com "Este PDF está protegido com senha. Salve uma cópia sem senha (Imprimir › Salvar como PDF) e mande de novo. Se não conseguir, o atendente te ajuda quando chegar a sua vez." A biblioteca não separa a senha de abrir da proteção só contra cópia, então o protegido contra cópia também é recusado. Testado com PDF protegido do Ghostscript (índice comum e xref stream) e exportado com senha pelo LibreOffice; os 245 PDFs reais do servidor continuam passando.

15/12 — passo a passo por arquivo e fila desde o QR:
- Opções por arquivo: papel, cor, frenteverso, copias, acabamento e valor saíram de tblatendimentopedido e foram para tblatendimentopedidoarquivo (atendimento_pedido.sql já no formato final; dev migrado). A faixa A/B/C sai do total do mesmo produto no pedido; a plastificação, do total de folhas por tamanho. Gerar negócio soma os produtos.
- Fila desde o QR: a prova de presença guarda quando vence (leitura + 60 min); presencaLida devolve a hora da leitura. Com a prova, o envio já põe o pedido na fila com emissao = leitura (nunca antes de hoje); o Já estou na loja pelo QR também. O app apaga a prova depois de usada; ler o QR de novo mantém a primeira leitura.
- Prévia: pdfjs-dist 6 (build legacy, carregado só quando aparece PDF) em components/PreviaArquivo.vue; no pdf.js 6 quem libera o documento é a tarefa (getDocument().destroy()).
- Envio dos arquivos um de cada vez: o dedup do axios junta POSTs de FormData (JSON.stringify dá {}).
- Setor: rotas publico/setor, publico/setor/{codsetor}[/arquivo|/orcamento|/pedido]; app /setor/:codsetor (SetorPage). tblsetor.indicadorfila (setor_fila.sql) e a troca Xerox → Cópias no nome (setor_copias.sql, rodar depois), ambos já rodados no dev. A lista da página inicial ordena pela distância no próprio celular (a localização não vai ao servidor).
- Teste: roteiro de API 72 ok; roteiro de tela 36 ok (QR, senha recusada, prévia, passo a passo, atalho, localização, fila do PDV, Gerar negócio, cancelar, lista de setores).

15/12 — tirar arquivo, A3 encadernado e Já estou na loja livre:
- O pronto tem o X em cada arquivo da lista; tirar o da vez passa para o último que ficou, tirar o único volta para a escolha do arquivo.
- config mg.atendimento.encadernacao por tamanho (A4 920500/920700/921300/922000; A3 920800/921200/921999). O catálogo manda encadernacaofolhas em cada papel (vazio = não encaderna); a descrição do A3 diz "encadernação na borda menor", no celular e na fila do atendente.
- Já estou na loja: a API não recebe mais localização nem prova; a coluna tblatendimentopedido.distancia saiu (DDL e dev). A localização ficou só na lista de setores e na confirmação de loja longe do passo a passo (ATENDIMENTO_RAIO_LOJA). O totem não pede mais para ler o QR para avisar que chegou.
- O roteiro de API apagava do disco os arquivos de todos os pedidos do dev, não só os dele: apagou os 6 arquivos dos pedidos #74 e #75 de quem testava. Corrigido (só os que ele subiu, e os de fora somem só dentro da transação).
- Teste: roteiro de API 74 ok; roteiro de tela 37 ok.

15/12 — montagem de fotos (ACs #17 a #22), decidido com o Fábio: componente reutilizável em @components/montagem (MgMontagemFotos devolve o PDF, sem saber de pedido; encaixe.js com as contas, JS puro), para o balcão usar depois. Konva + vue-konva no editor, maxrects-packer no encaixe dos tamanhos padrão, jspdf no PDF (todas MIT). Margem de 5 mm que a copiadora não imprime. O editor abre no modo de ajustar na vaga e tem botão para o modo livre. O papel vem depois da montagem, só entre os do tamanho (B); sulfite A4 e A3 não levam foto nem impressão chapada (encharca e atoalha na copiadora), A3 sulfite é só texto e projeto.

15/12 — montagem de fotos implementada (na árvore, sem commit).
Componente @components/montagem: MgMontagemFotos (passo a passo: folha, fotos da galeria, tamanho de cada foto, corte, cópias, editor; devolve o PDF no evento pronto), MgMontagemCorte (moldura parada, foto arrasta e aproxima com dois dedos ou a barra; girar a moldura), MgMontagemEditor (Konva direto, sem vue-konva: ajustar na vaga = arrastar sobre outra do mesmo tamanho troca, para a vaga vazia muda; tocar = Girar, Enquadrar, Tirar; Mover à vontade = modo livre com os cantos, sem distorcer; voltar ao encaixe monta de novo), encaixe.js (contas em mm, margem 5 mm; tamanhos padrão misturados pelo maxrects-packer nos 3 jeitos + grade simples, fica o de menos folhas e, no empate, o que gira menos; N por folha em grade 1x1, 1x2, 2x2, 2x3, 3x3 com 3 mm entre vagas) e imagens.js (prévia de 1200 px na tela; o PDF abre as originais folha a folha, 300 dpi, A3 a 287 dpi pelo limite de canvas do iPhone; passou do tamanho máximo do upload, desenha mais leve até 200 dpi, senão pede para dividir). Linha de corte cinza fina só entre os tamanhos padrão.
App atendimento: botão Montar folha de fotos na etapa do arquivo; o PDF entra como arquivo do pedido (paginasPrevia = folhas) e vai direto ao papel, só os do tamanho da montagem, com o sulfite desabilitado e o motivo; o componente fica montado escondido, então o Voltar do papel volta às folhas como estavam. konva, maxrects-packer e jspdf no package.json e com alias no quasar.config.js (como o pinia).
API: config mg.atendimento.papeis com 'foto' => false no a4 e no a3 (sulfite), e o catálogo do setor devolve foto por papel.
Testes (dev, Chrome headless de celular, sem enviar pedido): contas do encaixe em Node (margem, sem sobrepor, recorte casa com a vaga, trocar, girar, 4+4+2, 6 de 10x15 numa A3); roteiro A4 com 5 fotos (paisagem, retrato, pequena, PNG quadrada, EXIF 6 do iPhone de pé), 20x30 desabilitado no A4, escolha vem da anterior, aviso de borrada, usar em todas, editor (enquadrar, girar, trocar, tirar, mover para vaga vazia, modo livre com arrasto e cantos), PDF de 2 páginas A4 300 dpi igual ao editor, papel só A4 com sulfite desabilitado, Voltar mantém as folhas, R$ 6,00 no A4 fotográfico; roteiro A3 (3 folhas a 287 dpi, papéis só A3); gestos de toque pelo CDP (pinça, arrasto, troca, toque seleciona). Corrigido no teste: arrasto do modo livre parava no meio (redesenhava ao selecionar), borda da foto tocada quase invisível, vaga da foto inteira cinza no editor (sai branca), empacotador girava foto à toa.

15/12 — 3 por folha (AC #31; a Maria não achava como pôr 3 fotos numa folha). Decidido com o Fábio: os dois jeitos. Em faixa = grade 1×3 (A4: 20 × 9,4 cm). 2 deitadas e 1 de pé = mosaico com a folha deitada: a grande de pé à esquerda e duas deitadas à direita, as três no formato 2:3 da 10x15 (A4: 13,3 × 20 e 14,8 × 9,9 cm; A3: 19,1 × 28,7 e 21,3 × 14,2 cm). encaixe.js: GRADES com chave em texto ('1', '2', '3', 'mosaico', '4', '6', '9'); no mosaico a moldura segue a foto e o encaixe põe a de pé na grande e as deitadas nas pequenas (sobrando de um jeito só, entram giradas; no fim, uma ou duas deitadas deixam a grande vazia). A página tem deitada: true: o editor desenha a folha deitada e o PDF põe a folha girada numa página em pé (todas as páginas iguais para a copiadora). No editor, na folha de N por folha, a foto troca com qualquer vaga (no mosaico, a grande com a pequena), e a inteira gira junto quando a vaga muda de sentido. A cópia sugerida no mosaico é 1 (junta fotos diferentes).

Teste de 15/12 (Chrome headless de celular, sem enviar pedido), 4 roteiros ok: mosaico A4 (medidas, moldura segue a foto, cópia sugerida 1, folha deitada no editor com a de pé na grande, troca grande × pequena e volta, sobra de pé sozinha na grande, PDF A4 em pé com a folha girada); em faixa A4 (1 folha, 3 vagas iguais, PDF de 1 página); regressão A4 (10x15 trocando, 4 por folha com vaga vazia e mover para ela); mosaico A3 (medidas, inteira indo para a vaga pequena gira junto, modo livre na folha deitada, PDF A3). Nenhum erro no console.
<!-- SECTION:NOTES:END -->
