---
id: TASK-358
title: Enviar colaborador novo ao relógio de ponto
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-21 23:23'
updated_date: '2026-12-22 17:19'
labels:
  - pessoas
dependencies: []
priority: high
type: feature
ordinal: 364000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 21/12/2026: entrou colaborador novo e o cadastro dele precisa ir para o relógio de ponto (REP), e o sistema não faz isso.

Hoje o sistema só lê os relógios Henry SuperFácil (TASK-307 Importar as batidas dos relógios de ponto, TASK-309 Confirmar as folgas pelas batidas do relógio): baixa as batidas e o cadastro de empregados que já está no relógio (AFD tipo 5, em tblrelogiopontoempregado). Nada vai do sistema para o relógio (doc-10: 'o Secullum fica fora: nada vai nem volta'). O empregado entra no REP fora do MGspa, pelo Secullum ou pelo teclado do relógio. Depois de cadastrado lá com o PIS igual ao da tblpessoa.pispasep, a importação agendada liga as batidas sozinha.

Relógios Henry: 192.168.1.60 (Depósito e Administrativo), 192.168.2.60 (Botânico e Sinopel), 192.168.4.60 (Imperial). Centro e André Maggi não têm relógio, e o Renascer não controla ponto.

Ainda não foi verificado se a página do SuperFácil aceita cadastro de empregado pela rede. O driver Mg\Ponto\HenrySuperFacil só usa o login (pgCode=7), a configuração (pgCode=4) e o download do AFD (pgCode=8).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Colaborador novo nasce com o Número Ponto igual ao código do colaborador com 8 dígitos, zeros à esquerda (o 325 vira 00000325), quando o RH não preencher
- [x] #2 Tela Relógios de Ponto, botão Sincronizar com os relógios: janela com um card por relógio (cadastrados; 'tudo ok, nada pra fazer nesse relógio' ou quantos para mandar) e uma linha por pessoa dizendo tudo o que vai ser feito: trazer do relógio o PIS (pela Referência) e o Número Ponto (pelo PIS), gravar o Número Ponto padrão de quem não está em relógio nenhum e mandar ao relógio quem é ativo, bate ponto e falta nele
- [x] #3 Quem não tem o que o RH decidir vem marcado; PIS ou Número Ponto diferente vem desmarcado, Número Ponto diferente entre relógios pede a escolha, e o que não pode ser feito (sem PIS, PIS inválido no relógio de quem não tem PIS no cadastro, Referência de outra pessoa) fica desabilitado com o motivo
- [x] #4 A sincronização manda um por um com barra de progresso; o erro de um vira aviso e segue para o próximo; no fim a janela recarrega com a lista desmarcada (o que sobrou é erro ou o que o RH deixou de fora), e o relógio sem pendência mostra 'tudo ok, nada pra fazer nesse relógio'
- [x] #5 PIS corrigido no cadastro de quem já está no relógio: a linha pergunta qual está certo, e o do cadastro troca no relógio (exclui a ficha velha, conferindo a posição, e cadastra de novo com a mesma Referência)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
21/12/2026, leitura nos relógios (nada gravado):
- A página do SuperFácil tem a tela Colaborador (rep.html?pgCode=3&opType=0, 15 por página, opType=3 com lblId=página). Depósito com 292 colaboradores.
- Inserir abre em pgCode=6&opType=3&lblId=-1; Editar em pgCode=6&opType=3&lblId=<posição na lista>. Campos: lblName (até 52), lblPis (12 dígitos), cbxVerDig (1 = verificação de digital habilitada, 0 = não), lblRegistration1 e lblRegistration2 (Referências, até 20 números). Salvar = subComp(1,6,-1): GET pgCode=6&opType=1&lblId=-1 com os campos do formulário (sendForm do scripts.js monta a query com todos os input e select).
- Excluir é GET pgCode=3&opType=2&lblId=<posição na lista>, sem nada que confirme do lado do relógio. A posição muda (a Ester, incluída em 18/12, está na 162 de 292). O sistema só chama esse endereço na troca do PIS, relendo antes a página da posição para conferir que ali está o PIS velho e, depois, a lista inteira para conferir que só ele saiu.
- O Secullum cadastrou a Ester e o Vinicius Goffi (18/12) nos 3 relógios com digital habilitada e Referência da numeração dele (21005705 e 21005706). O Vinicius Ramos tem 2100109, igual ao tblcolaborador.numeroponto dele.
- A biometria não passa pela página: quem entra registra o dedo no próprio relógio.
- tblrelogiopontoempregado na produção só tem os 9 cadastrados depois que a leitura começou (no dev, que leu desde o NSR 1, são 487): não serve para saber quem está no relógio. A fonte é a tela Colaborador.

Decidido pelo Fábio em 21/12/2026: urgente (High), porque o Secullum vai ser desligado e é ele que hoje manda o colaborador novo para os relógios. O Número Ponto padrão é o código do colaborador com 8 dígitos.

21/12/2026, o desenho mudou a pedido do Fábio: no lugar de um botão no card do colaborador, os dois botões na tela Relógios de Ponto (Importar e Sincronizar). Não se exclui nem se inativa ninguém no relógio: a página do SuperFácil não tem inativar (o cadastro é só nome, PIS, digital e Referências), e os rescindidos ficam lá como sempre ficaram com o Secullum. Quem não está em relógio nenhum recebe o Número Ponto padrão na importação (decidido em 21/12).

Cruzamento de 21/12 (lista dos 3 relógios × produção): cada relógio tem uns 285 cadastros, ~55 ativos, ~100 rescindidos e ~135 PIS que não são de ninguém no sistema (entre eles Elizandra, Eva e Cristiane, ativas e sem PIS no cadastro). Ativos nos relógios: 43 com Número Ponto igual à Referência, 11 vazios, Ana diferente (21005698 × 21005697), Suziele com Referência diferente entre relógios (2100249 × 2100492). PIS diferente: Raimundo (12841952403 × 13164187407) e Arthur (90753698510 × 907536985100). Ativos fora de todos os relógios: Darlan, Ivair, Marcyane, Marcia, Soelie, Ademar, Gabrielly, Edi, Rudney e Gustavo. A lista de um relógio lê em 2 a 3 s.

21/12/2026 20h18, teste de troca de PIS no TESTE MGSPA do Depósito (autorizado): o relógio não troca o PIS de uma ficha. O Salvar da ficha (pgCode=6&opType=1&lblId=<posição>) com PIS novo e a mesma Referência recusa com 'Matrícula já cadastrada'; com outra Referência, cria uma segunda ficha (AFD tipo 5 'I', NSR 91219) e a antiga fica. Por isso a Sincronizar só inclui quem falta, e o PIS diferente se resolve no Importar (trazer o do relógio). Ficaram dois cadastros de teste no Depósito para o Fábio ou o RH excluírem pela tela do relógio: TESTE MGSPA, PIS 010000000008, Referência 99999999 (NSR 91218), e TESTE MGSPA, PIS 010000000016, Referência 99999998 (NSR 91219).

21/12/2026 21h30, troca do PIS (pedido do Fábio: o RH corrige o PIS no cadastro de quem já está no relógio e a linha só oferecia trazer de volta o errado). A linha pergunta qual está certo: o do relógio (traz para o cadastro) ou o do cadastro (troca no relógio). Com o PIS do relógio inválido (o de 12 dígitos do Secullum), a troca é a única opção. A troca exclui a ficha velha e cadastra de novo com a mesma Referência (rota POST relogio-ponto/{codrelogioponto}/colaborador/{codcolaborador}/troca, com o PIS velho no corpo); a digital se cadastra de novo; o relógio que ainda faltar aparece na volta da sincronização. Teste no Depósito pela tela, com o TESTE MGSPA no dev com o PIS 100.00000.02/4: AFD NSR 91221 'E' do 010000000008 e NSR 91222 'I' do 010000000024, Referência 99999999; o 010000000016 ficou, 294 fichas antes e depois. No Depósito ficaram, para excluir à mão: TESTE MGSPA PIS 010000000024 Referência 99999999 e TESTE MGSPA PIS 010000000016 Referência 99999998.

21/12/2026, implementado (sem commit, esperando o teste):
- Mg\Ponto\HenrySuperFacil: colaboradores() lê a tela Colaborador inteira (recusa a lista que não veio inteira); incluirColaborador() confere a lista antes (já estava; Referência de outra pessoa recusa) e depois (só diz incluído se o PIS aparecer). Pedido montado como o url_encode do scripts.js do relógio, nome em ISO-8859-1.
- Mg\Ponto\RelogioPontoCadastroService: faltam() (Sincronizar), incluir() (um por um), importacao() e importar() (Importar). Ativo = sem rescisão ou com rescisão de hoje em diante, um por pessoa. Número Ponto e PIS gravam por UPDATE direto: o save() do colaborador sincroniza a agenda do Google. O PIS passa pelo PessoaService::conferePis.
- Rotas: GET/POST v1/relogio-ponto/cadastro, GET v1/relogio-ponto/{codrelogioponto}/sincronizacao, POST v1/relogio-ponto/{codrelogioponto}/colaborador/{codcolaborador}. Só RH.
- ColaboradorService::create: sem Número Ponto, nasce com o código do colaborador com 8 dígitos.
- Tela Relógios de Ponto (pessoas/src/pages/relogioponto/RelogioPontoDia.vue): botões badge (Importar) e sync (Sincronizar), com DialogImportarCadastro e DialogSincronizarRelogios em components/relogioponto.
- Validado só com leitura nos relógios de verdade, pelo serviço no dev: a lista do Depósito em 2,2 s, a importação dos 3 relógios em 7,4 s. Sem SQL.

21/12/2026: botão Desmarcar todos (remove_done) no cabeçalho de cada card da sincronização, pedido do Fábio para testar no dev sem mandar a lista inteira (o banco do dev é de julho e aponta para os relógios de verdade) e para o uso do dia a dia.

21/12/2026, depois do primeiro teste do Fábio ('traga pelo importar ficou um lixo, é pra fazer tudo nessa tela'): o Importar separado saiu e tudo ficou no Sincronizar, numa linha por pessoa com as ações dela (escolhido para o RH decidir uma vez por pessoa; o colaborador novo é uma linha só, e não uma por relógio). Rotas: GET v1/relogio-ponto/sincronizacao (lê os relógios uma vez), POST v1/relogio-ponto/cadastro/{codcolaborador} (PIS e Número Ponto) e POST v1/relogio-ponto/{codrelogioponto}/colaborador/{codcolaborador}. A janela grava o cadastro da pessoa antes de mandar ao relógio; se o cadastro falhar, ela não vai.

Rodada de testes de 22/12 (pedido "faz testes e corrige bugs"). Corrigido: (1) a leitura do relógio aceitava como lista vazia uma página sem o "Exibindo X de Y" (sessão caída) e mandaria todo mundo de novo: agora recusa; (2) a importação agendada e a sincronização no mesmo relógio derrubavam a sessão uma da outra (a sessão do relógio é pelo IP): agora uma conversa por relógio de cada vez (Cache::lock por endereço, espera até 90 s; a importação segura o relógio menos de 1 s); (3) se a lista não volta depois do Excluir da troca, o erro diz que a ficha velha já saiu e o que fazer; (4) o card do relógio dizia "Tudo ok" com troca de PIS pendente: agora mostra "N com PIS diferente". Testado: 32 casos do serviço e do driver (o Depósito sem gravação, conferido no AFD), 11 das rotas (permissão 403, validação 422, 404), e a tela com as gravações interceptadas no navegador (erro no meio segue para o próximo, cadastro recusado não vai ao relógio, barra fecha 128 de 128, volta desmarcada; banco igual antes e depois).

22/12, a pedido: a lista vem sempre toda desmarcada (o servidor não manda mais o marcado) e o botão do cabeçalho marca e desmarca todos. Marcar todos pega só quem pode ir: quem ainda tem PIS ou Número Ponto para escolher fica de fora até o RH escolher (a escolha marca a linha).
<!-- SECTION:NOTES:END -->
