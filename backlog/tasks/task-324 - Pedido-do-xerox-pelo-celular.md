---
id: TASK-324
title: Pedido do xerox pelo celular
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-15 03:17'
updated_date: '2026-12-16 23:34'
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
- [x] #2 O cliente vê a prévia do arquivo (as páginas do PDF ou a foto) antes de escolher as opções
- [x] #3 A página inicial lista os setores com fila para o cliente escolher, com a distância de cada um, do mais perto para o mais longe
- [x] #4 Padronizado como setor: o link é /setor/{codsetor} e só abre em setor com fila (tblsetor.indicadorfila, marcado nos setores de cópias)
- [x] #5 Os setores "Xerox" passam a se chamar "Cópias" (Xerox é marca registrada)
- [x] #6 O celular que já fez pedido lembra nome, celular e CPF/CNPJ do último: o próximo pedido já vem preenchido
- [x] #7 A3 encaderna, só na borda menor, com os kits A3 até 200 folhas
- [x] #8 Já estou na loja põe na fila sem conferir localização nem pedir o QR do totem
- [x] #9 O card do atendimento mostra ao lado de cada arquivo o que fazer (papel, cor, lados, cópias, encadernação, plastificação), bem destacado
- [x] #10 O negócio gerado do pedido mostra de qual pedido veio, com link para o detalhe do atendimento
- [x] #11 O atendente pode adiantar o pedido de quem ainda não chegou na loja; o botão Pronto tira o card do meio e o põe no grupo Prontos da lateral; quando o cliente chega e toca Já estou na loja, ganha uma senha da fila de retirada (espera curta) e qualquer atendente chama; quem vai direto ao balcão, o atendente acha no Prontos, traz o card para o meio e dá Atendida
- [x] #12 O papel da senha e a tela do totem convidam a ler o QR e mandar os arquivos; o pedido feito pela página da senha fica naquela senha, sem senha nova
- [x] #13 Os textos das telas e as mensagens falam em cópias, não em xerox
- [x] #14 Foto com resolução baixa para o tamanho escolhido avisa que vai sair borrada, sem impedir
- [x] #15 As páginas do pedido e da senha terminam com Fazer outro pedido (na mesma loja; na senha, só quando ela já tem pedido) e Meus pedidos (o início)
- [x] #16 No PDF de mais de uma página, o cliente escolhe Todas ou Só algumas páginas (ex.: 10-20, 30-35); o preço e o limite da encadernação contam só essas, e no balcão chega o arquivo já cortado
- [x] #17 Na cor, a opção Colorido só onde tem cor: o celular acha as páginas coloridas e mostra a lista para o cliente conferir e ajustar; as outras saem em preto e branco e o preço soma as duas
- [x] #18 Vários PDFs numa encadernação só: cada PDF continua um arquivo do pedido, com a opção Encadernar junto com o arquivo anterior no acabamento
- [x] #19 A distância de cada loja na página inicial sai da posição real da loja, conferida no Google Maps, não da localização dos PDVs
- [x] #20 Na montagem de fotos, 3 por folha de dois jeitos: em faixa (três vagas iguais, uma embaixo da outra) e 1 deitada e 2 de pé (folha em pé, uma grande deitada em cima e duas de pé embaixo, as três no formato da 10x15)
- [x] #21 O cliente põe os arquivos numa lista só, em quadrados lado a lado (a foto inteira; o PDF com o nome e as páginas); o último quadrado, Adicionar, pergunta se vêm Fotos (da galeria) ou PDFs, vários de uma vez; cada quadrado mostra o envio, sai pelo X e abre a prévia no toque; o Continuar passa arquivo por arquivo
- [x] #22 Na lista, a foto vai para a montagem das fotos e o PDF segue como documento; com fotos, a lista acaba no tamanho da folha delas (A4 ou A3), e o quadro tocado já segue, sem o Continuar
- [x] #23 Cada documento mostra Arquivo 2 de 3 e passa pelas páginas e o Como vai sair?: uma tela só com cópias, tamanho (A4 ou A3), papel (sulfite, cartão ou fotográfico), cor, lados, encadernação (sem, sim ou junto com o anterior) e plastificação, o preço de cada uma e a conta do arquivo item por item (impressão, encadernação e plastificação) com o total; o primeiro já vem com só frente, 1 cópia, sem encadernação e sem plastificação, e do segundo em diante as opções vêm marcadas como as do anterior, sem atalho para pular as telas
- [x] #24 A encadernação e a plastificação ficam no Como vai sair?, e o mesmo arquivo pode levar as duas; cada uma mostra o preço da unidade e quanto soma naquele arquivo
- [x] #25 As fotos para imprimir vêm depois dos documentos, no tamanho de folha escolhido na lista: um layout para todas (N por folha, o mosaico, um tamanho padrão ou personalizado) e as folhas já vêm montadas, na ordem das fotos; o papel (cartão ou fotográfico; o sulfite desabilitado, Indisponível para fotos) se escolhe no Como vai sair?, junto com as cópias e o acabamento
- [x] #26 Nas folhas, cada folha troca o seu layout, ganha folha nova ou sai; a foto tocada troca de tamanho (a folha dela vira misturada), gira, reenquadra, fica inteira ou preenchendo a vaga, ganha mais uma cópia ou sai; arrastar troca as fotos de lugar e tocar na vaga vazia escolhe a foto que vai nela (cada uma com quantas vezes já vai para o papel, ou fora) ou adiciona uma foto nova da galeria, que entra nessa vaga
- [x] #27 Mexer numa folha rearruma só ela: o que não couber vai para uma folha nova logo depois, e as outras folhas não mudam
- [x] #28 Enquanto monta, o cliente vê quantas folhas são e quanto custam; as fotos postas depois entram na mesma montagem, em folhas novas no fim
- [x] #29 A montagem vira um PDF só, que entra no pedido como mais um arquivo; no Como vai sair? dele, as cópias são de todas as folhas
- [x] #30 No tamanho da foto, além dos padrões, o cliente pode digitar um tamanho personalizado (largura × altura em cm), que recusa o que não cabe na folha e avisa se vai sair borrada
- [x] #31 O cliente tira um arquivo pelo X na lista e no resumo; no resumo, o Alterar refaz as etapas daquele arquivo e volta para o resumo
- [x] #32 Os botões Voltar (à esquerda) e a ação da etapa (à direita) ficam no fim da página e rolam com ela, sem rodapé fixo
- [x] #33 O pedido em andamento fica guardado no celular: recarregar a página continua de onde parou; o rascunho sai ao enviar o pedido, no Começar de novo ou depois de 24 horas parado
- [x] #34 No N por folha (para todas ou só na folha), as fotos que são menos que as vagas e dividem as vagas certinho se repetem até encher a folha, cada uma junto das cópias dela (1 foto no 6 por folha: 6 vezes; 2 fotos: 3 vezes cada); senão, uma vez cada (5 fotos no 9 por folha: 4 vagas vazias)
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

15/12/2026, o fluxo refeito depois do teste do Fabio Rodrigues (pediu para pôr vários arquivos de uma vez e passar um por um). SetorPage.vue: a etapa 'arquivos' é a lista (dois input file multiple, um só handler); o caminho sai de proximo(): o primeiro documento sem 'configurado', depois as fotos (fotosPapel → montagem → como), depois preferencial/dados ou o resumo. 'como' junta lados, cópias, encadernação e plastificação; o total do arquivo vem do orcamento do servidor (contaDe). Foto para revelar não sobe sozinha: vai no PDF da montagem (chave 'montagem'), que deixa de valer quando as fotos, o papel ou as folhas mudam depois dela (montagemDesatualizada). Montagem: encaixe.js com o layout por folha (paginasDoLayout, trocarLayout, trocarTamanho → folha misturada, copiar, acrescentar); MgMontagemFotos recebe folha, fotos [{chave, arquivo}], precoFolha e devolve o estado (v-model:estado) para o rascunho. Rascunho: rascunhos[codsetor] na store (persisted state) e os arquivos no IndexedDB (src/utils/rascunho.js, chave codsetor:chave); o token com mais de 20 h sobe de novo (o servidor apaga em 24 h o arquivo sem pedido).

16/12/2026, testes: (1) a lógica do encaixe em Node, todos os layouts no A4 e no A3 (todas as fotos, na ordem, dentro da folha, sem sobrepor, recorte certo), troca de layout, de tamanho, cópia, guardar e voltar; (2) dois roteiros no Chrome headless contra o dev (celular 390×844, setores 2 e 5), do arquivo ao envio (o POST do pedido interceptado, nada gravado), com recarregar no meio, Alterar, foto nova depois, tirar foto já montada, tirar a montagem, Começar de novo, arquivo grande e tipo recusado; (3) build de produção (quasar build -m pwa) num worktree. Bugs achados e corrigidos: trocar o tamanho de uma foto fora da primeira folha voltava o editor para a folha 1 (trocarTamanho devolvia o índice relativo); a foto nova, depois de recarregar a página, entrava no fim da montagem mas o editor abria na folha 1, e no modo livre ficava de fora.

16/12/2026: saiu o Revelar/Documento da lista, a pedido do Fábio. Foto vai sempre para a montagem e PDF segue como documento (documentos e fotos saem do tipo do arquivo). Foto de RG ou comprovante entra na montagem, que não leva sulfite.

16/12/2026: a cor saiu da etapa própria e virou o primeiro quadro do Como vai sair? (pedido do Fábio). O Colorido só nas páginas coloridas abre as miniaturas e volta para o Como vai sair?. O rascunho guardado na etapa da cor ou das coloridas volta no Como vai sair?.

16/12/2026: o papel também entrou no Como vai sair? (pedido do Fábio), em duas fileiras de quadros: Tamanho (A4 ou A3) e Papel (sulfite, cartão ou fotográfico); os dois juntos dizem o papel do catálogo. Cor, lados, encadernação e plastificação aparecem depois do papel escolhido. As opções viraram quadros lado a lado, e as cópias vêm primeiro. O rascunho passou a lembrar o 'Sim, vou buscar lá': o F5 não pergunta a loja de novo.

16/12/2026: 3 mm de branco entre as fotos em todos os layouts, para refilar na guilhotina (pedido do Fábio). No tamanho e na misturada, o espaço só quando não gasta folha a mais; senão as fotos encostam, com a linha de corte. Nos tamanhos padrão só a 10x15 no A4 encosta (com o espaço, cabiam 2 por folha em vez de 3), decidido com o Fábio. Conta conferida: A4 13x18 2 por folha com 3 mm; A3 10x15 6, 13x18 4, 15x21 2, 20x25 2, todos com 3 mm.

16/12/2026, decidido com o Fábio: (1) a conta do arquivo no Como vai sair? sai item por item, com quantidade × preço = total (o orçamento do servidor manda o tipo de cada item: impressao com a cor, encadernacao, plastificacao); (2) o primeiro arquivo e a montagem já vêm com só frente, 1 cópia, sem encadernação e sem plastificação (papel e cor o cliente escolhe); (3) no editor da montagem, a faixa com a miniatura de cada folha no lugar das setas, com o + que põe mais uma folha (o botão Mais uma folha de baixo saiu); (4) a prévia do arquivo (PreviaArquivo) mostra as páginas lado a lado numa faixa que rola, cada página desenhada quando aparece, e o toque abre a página grande.

16/12/2026: nas fotos para revelar, a primeira etapa pergunta só o tamanho da folha (A4 ou A3, com o a partir de quanto sai a folha); o tipo do papel saiu dela e foi para o Como vai sair?, na fileira Papel, como nos documentos (pedido do Fábio). Na montagem a fileira Tamanho não aparece (é o da folha, guardado no item da montagem em folha) e o sulfite fica desabilitado com o motivo. A montagem refeita mantém o tipo escolhido, no tamanho novo. A montagem não mostra mais o preço das folhas (depende do papel, que vem depois).

16/12/2026: no quadro do tamanho das fotos, o A4 diz Tamanho tradicional e o A3 O dobro do tamanho, com a medida e o a partir de quanto sai a folha em letra pequena e cinza (pedido do Fábio). Teste (Chrome headless de celular contra o dev, setor 2, envio interceptado, nada gravado): 3 fotos, A4, 4 por folha, montagem sem preço, Como vai sair? sem a fileira Tamanho, sulfite desabilitado com o motivo, Escolha o papel ao continuar sem ele, fotográfico A4 R$ 3,00, F5 no Como vai sair? volta igual, resumo A4 fotográfico, Alterar para A3 mantém o fotográfico (R$ 10,00) e o pedido sai com a3-foto; documento continua com Tamanho e Papel e o sulfite liberado. Nenhum erro no console.

16/12/2026: o mosaico girou (pedido do Fábio): 3 por folha, 1 deitada e 2 de pé, com a folha em pé como os outros layouts, a vaga grande deitada em cima na largura da folha e as duas de pé lado a lado embaixo, as mesmas medidas de antes (A4: 20 × 13,3 e 9,9 × 14,8 cm; A3: 28,7 × 19,1 e 21,3 × 14,2 cm). A deitada vai na grande e as de pé nas pequenas; sobrando de um jeito só, entram giradas, e com uma ou duas de pé a grande fica vazia. Saiu a página deitada (deitada, folhaDaPagina, o palco do editor por página e o giro da folha no PDF): todas as folhas são em pé. O ícone desenha a folha em pé. Teste: as contas em Node no A4 e no A3 (formato 2:3, dentro da folha, sem sobrepor, 3 mm entre as vagas, centrado, quem vai em cada vaga com 3, 2 e 5 fotos) e no Chrome de celular (opção, ícone em pé, editor e miniatura em pé, PDF de 1 folha em pé), sem erro no console.

16/12/2026 (pedido do Fábio): no editor da montagem saíram o Folha N de M · A4 e o nome do layout embaixo das miniaturas (a miniatura marcada já diz a folha; o modo livre tem a explicação dele embaixo do palco); tituloDoLayout saiu do encaixe.js, só o editor usava. A gente não fala revelar, fala imprimir: o cabeçalho é Fotos para imprimir (N) e a pergunta de tirar a montagem diz As N fotos para imprimir e as folhas montadas saem do pedido (comentários também; a variável fotosRevelar ficou, porque outro chat mexe no mesmo arquivo). Teste no Chrome de celular repetido inteiro, sem erro no console.

16/12/2026 (pedido do Fábio): no Como vai sair? da montagem o cabeçalho é Páginas para imprimir (N), N = as páginas montadas (no tamanho e na montagem continua Fotos para imprimir, N = as fotos). A legenda das cópias, nos documentos e na montagem, diz 1 cópia de 3 páginas, e com mais cópias 2 cópias de 3 páginas = total de 6 páginas. Teste no Chrome de celular: documento de 5 páginas com 1 e 2 cópias, os três cabeçalhos das fotos, montagem de 3 páginas com 1 e 2 cópias, e o roteiro inteiro de novo, sem erro no console.

16/12/2026 (pedido do Fábio): no Papel das fotos, o sulfite desabilitado diz só Indisponível para fotos (o porquê, encharca e enrosca na copiadora, ficou no comentário do código). Teste repetido no Chrome de celular, sem erro no console.

16/12/2026 (pedido do Fábio): no Como vai sair?, a encadernação e a plastificação aparecem assim que o tamanho está escolhido, antes do tipo do papel (no catálogo as duas são do tamanho: o mesmo kit e o mesmo preço em todos os papéis dele); na montagem, de início. A cor e os lados continuam esperando o tipo. As contas delas leem papelDoTamanho (o papel escolhido ou, sem ele, um do tamanho); o motivo de não ter virou Não existe no A4/A3. Teste no Chrome de celular: documento sem tamanho (nada aparece), só A4 (encadernar e plastificar com preço, sem cor e lados), marcar a encadernação antes do tipo e trocar para A3 (borda menor, até 200 folhas), A4 sulfite (cor e lados aparecem, encadernação continua marcada, conta com o kit), segundo documento junto com o anterior, montagem com o acabamento de início e a plastificação marcada antes do tipo, e o roteiro inteiro de novo, sem erro no console.

Card "Você está a X km": botão "Ver no mapa" com o endereço da loja (o da pessoa da filial da unidade, que a API do setor passou a devolver: endereco, numero, cep, cidade, uf). iPhone abre o Mapas (maps.apple.com), Android o app de mapa padrão (geo:0,0?q=endereço), computador o Google Maps (linkMaps). Testado no Chrome headless com os três aparelhos, sem erro no console.

Lista e tamanho das fotos numa tela só: os arquivos em quadrados lado a lado (col-4; foto pela miniatura, PDF com ícone, nome, páginas e a barra do envio no pé; X no canto e o refresh no PDF que não subiu); o último quadrado, Adicionar, abre a janela de baixo com Fotos ou PDFs. Com foto na lista, embaixo vem "As fotos, em qual tamanho de folha?" (A4/A3, sem navegar); o Continuar sem o tamanho recusa com "Escolha o tamanho da folha das fotos.". A etapa fotosTamanho saiu: o caminho das fotos começa na montagem, e o Alterar da montagem no resumo vai direto para ela. Prévia no celular (390×844) com 3 fotos e 1 PDF, sem erro no console.

Com fotos na lista, tocar no A4/A3 já segue (como as outras etapas de quadro) e o Continuar some; só com PDFs, o Continuar fica. Documento que não subiu: o toque no tamanho marca e avisa para tentar de novo ou tirar da lista.

Montagem: "Suas fotos" ganhou o quadrado Adicionar no fim (MgMontagemFotos emite adicionar; o SetorPage abre a galeria). As fotos novas entram em folhas novas no fim, no layout de todas, e o editor vai para a primeira delas (o acrescentar que já existia). Conferido: 2 fotos em 4 por folha (1 folha), +3 pelo Adicionar = 2 folhas A4 · 5 fotos, sem erro no console.

Correção: a foto adicionada na montagem ia sempre para folha nova. Agora entra primeiro nas vagas vazias das folhas, na ordem, e só o que sobra abre folha nova no layout de todas; o editor abre na folha da primeira foto nova (no modo livre, sem vagas, continua em folha nova). Conferido: 2 fotos em 4 por folha, +1 = 1 folha · 3 fotos; +2 = 2 folhas · 5 fotos.

Montagem: o quadro "Suas fotos" embaixo do editor saiu (e com ele o Adicionar que estava lá e o + de mais uma cópia, que continua tocando na foto da folha). O "Qual foto vai aqui?" da vaga vazia ganhou a etiqueta de quantas vezes cada foto vai para o papel (1×; fora em laranja) e o Adicionar no fim: abre a galeria, a primeira foto nova entra na vaga tocada e as outras nas vagas vazias ou em folha nova. Conferido: 3 fotos em 4 por folha, vaga vazia + 2 pela galeria = 2 folhas A4 · 5 fotos, a primeira na vaga tocada.

Repetição no N por folha (encaixe.js: repetirNaFolha, usada pelo montarTodas, escolha para todas e as remontagens, e pelo trocarLayout, Layout desta folha). Foto nova que chega depois (Adicionar) não repete. Tamanho padrão e personalizado ficam como estavam. Conferido no Node: 1→6, 2→3+3, 3→2+2+2 no 6; 5 no 9 com 4 vazias; 3 no 9 = 3 cada; 1 no mosaico = 3; 7 no 6 = 2 folhas; folha de 2 fotos trocada para 6 = 3 cada. No navegador: 1 foto no 6 por folha = 1 folha A4 · 6 fotos, sem erro no console.

Como vai sair?: o título da linha do papel virou "Escolha o Tipo de Papel" e o Continuar fica desabilitado enquanto o tipo do papel não foi escolhido (documentos e fotos). Conferido no navegador: desabilitado sem papel, habilita ao tocar no Cartão, sem erro no console.

Ver no mapa: o link agora sai do linkMaps de @components/formatters (o mesmo do cartão de endereço do Pessoas), que passou a escolher o app: Mapas da Apple só no iPhone de verdade, Google Maps nos outros (no Android abre o app). O geo: saiu. O Chrome do computador simulando iPhone se diz iPhone mas tem navigator.userAgentData, que nenhum navegador do iPhone tem: abre o Google Maps. Teste final no navegador (lista em quadrados + Adicionar, PDF, tamanho que segue no toque, montagem 6 por folha com repetição, Layout desta folha, vaga + Adicionar, como da montagem com o Continuar desabilitado sem papel, recarregar, resumo, Alterar, troca para A3, envio, só PDF, mapa): tudo ok, sem erro no console; testes do encaixe no Node: 2112 ok.
<!-- SECTION:NOTES:END -->
