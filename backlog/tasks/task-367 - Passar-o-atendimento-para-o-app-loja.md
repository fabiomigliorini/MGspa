---
id: TASK-367
title: Passar o atendimento para o app loja
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 17:40'
updated_date: '2026-12-26 19:01'
labels:
  - loja
dependencies: []
priority: medium
type: feature
ordinal: 373000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Decisões de 24/12/2026 (Fábio): as páginas do app atendimento são refeitas do zero no app loja (Nuxt + Nuxt UI, seguindo o jeito do Nuxt e não o do Quasar), e depois o app atendimento é desligado. Endereços: / → /copias; /setor/{n} → /copias/setor/{n}; /atendimento/{token} → /copias/atendimento/{token}; /balcao/{n} → /copias/balcao/{n}; /documento/{token} continua /documento/{token}. Os redirecionamentos /senha e /pedido (só existiram de 15 a 20/12) não vêm. O domínio atendimento.mgpapelaria.com.br é eliminado, sem redirecionamento: link mandado antes da troca para de abrir.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 /copias: os pedidos abertos neste celular e os setores do mais perto para o mais longe
- [x] #2 /copias/setor/{nome}: o pedido de cópias pelo celular
- [x] #3 /copias/atendimento/{token}: a senha, o pedido e a linha do tempo
- [x] #4 /copias/balcao/{n}: o pedido aberto pelo PDV
- [x] #5 /documento/{token}: assinar documento pelo celular
- [x] #6 API monta os links para o app loja
- [x] #7 Nome do setor no endereço (centro, botanico, imperial, andre-maggi): coluna nova no tblsetor, preenchida no cadastro do setor no pessoas; a API aceita o nome e o QR do totem sai com ele
- [x] #8 Regra da tinta: o sulfite A3 e o colorido que já vinham marcados saem assim que aparece a página carregada, mesmo com a conferência no meio
- [x] #9 Adiantar meu pedido: com a consulta da senha falhando, o pedido vai para a senha do papel do mesmo jeito (o servidor recusa se não puder)
- [x] #10 Quais páginas: teclado inteiro no iPhone (com traço e vírgula) e o erro aparece enquanto escreve
- [x] #11 Balcão: mudar as páginas de um arquivo com coloridas marcadas pede a cor de novo, em vez de virar o arquivo todo colorido
- [x] #12 Foto grande reduzida sobe virada como o celular tirou
- [x] #13 A prova do QR só é gasta quando vai junto do pedido
- [x] #14 Voltar ao começo zera o Estou na loja e o preferencial, como o Começar de novo
- [x] #15 Foto que não volta do rascunho avisa que um arquivo não voltou
- [x] #16 Celular não deixa letra nem o 12º número no campo
- [x] #17 Folha do editor de fotos não rola nem dá zoom na página com o dedo
- [x] #18 Prévia acompanha a tela ao girar o celular, e o iPhone não transforma em telefone os números do texto
- [x] #19 CPF ou CNPJ com o botão ABC/123 dentro do campo para trocar o teclado (o CNPJ novo tem letras)
- [x] #20 Zoom da página liberado; a assinatura e o editor de fotos voltam a página a 100% e travam o zoom enquanto estão abertos
- [x] #21 Folha nova do editor de fotos que volta sem nada mudado fecha sem perguntar e não fica no pedido
- [x] #22 Balcão: o resumo mostra os arquivos na ordem do pedido, com as folhas montadas antes no lugar delas
- [x] #23 Papel que aceita ou não foto segue a marca do cadastro do papel, não o nome sulfite
- [x] #24 Sobras do modelo do Nuxt UI e o endereço do atendimento antigo saem do loja e da API
- [x] #25 Letras do CNPJ aparecem em maiúscula enquanto digita, também no computador
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
24/12: /copias feito no jeito do Nuxt: app/pages/copias/index.vue, layouts/copias.vue, composables useApi (plugins/api.ts, $fetch com NUXT_PUBLIC_API_URL) e usePedidos (localStorage 'copias:pedidos'), utils formatters e localizacao. /copias e /copias/** rodam só no navegador (routeRules ssr: false): dependem do celular. O servidor do Nuxt no container não confia no certificado autoassinado da api-dev; quando houver página com renderização no servidor, isso precisa ser resolvido.

24/12: app/error.vue (UError, em português, com o cabeçalho das cópias e o botão Ir para as cópias) no lugar do 404 padrão do Nuxt. Temporário: / redireciona (302) para /copias pelo routeRules, enquanto a loja não tem página inicial. Testado no navegador: API fora do ar, localização negada e permitida (ordem por distância), pedidos guardados (só os abertos), guardado estragado, lista vazia, modo escuro, 404 e volta.

24/12: decisão do Fábio: o endereço do setor usa o nome no lugar do número, /copias/setor/centro (com a palavra setor, para nenhum nome bater com /copias/atendimento ou /copias/balcao). Não sai do nome da unidade: a Imperial tem 4 setores.

24/12: nome do setor feito em parte (AC #7): api/database/setor_slug.sql (tblsetor.slug, único, já rodou no dev com botanico 2, centro 5, imperial 8, andre-maggi 11); Setor fillable + SetorStoreRequest/SetorUpdateRequest (formato e único, mensagens em português); campo Nome no endereço no DialogSetor de Empresas (pessoas); v1/atendimento/publico/setor devolve o slug e o /copias liga por ele (setor sem nome vai pelo número). Falta, junto com o /copias/setor (AC #2) e os links da API (AC #6): a API aceitar o nome nas rotas do setor e o QR do totem sair com ele.

24/12: testes da loja (404, 500 sem detalhe técnico, raiz, API fora, localização, pedidos guardados, guardado estragado, lista vazia, escuro, computador) e do campo Nome no endereço no pessoas (formato, repetido, válido). Corrigido no DialogSetor de Empresas: a janela fechava antes de salvar e perdia o digitado quando o nome era repetido; agora só fecha quando salva, com o Salvar travado enquanto salva.

24/12: /copias/setor/{nome} (AC #2) refeito do zero no jeito do Nuxt: pages/copias/setor/[setor].vue; o pedido em composables/usePedidoCopias.ts (createInjectionState), com useOrcamento, useRascunhoCopias (localStorage copias:rascunho:{codsetor} + IndexedDB copias-rascunho, 24 h), useEnvioArquivos/useEnvioFotos (XHR com progresso), usePresencas, useCliente; as etapas em components/copias/etapa (Arquivos, Paginas, Como, Montagem, Resumo); pdf.js (legacy, preguiçoso) para contar, prévia, tinta e coloridas, pdf-lib para o Só algumas. A montagem de fotos (components/montagem, utils/encaixe.ts, imagens.ts, folhasPdf.ts: konva, maxrects-packer, jspdf) é a mesma do estado versão 1, e o balcão reabre a do cliente. O 'Enquadrar' do editor fica desabilitado em vez de sumir (pedido do Fábio). Corrigido no caminho: o Coloridas marcava todas as páginas (texto do Chrome com franja colorida no canvas opaco: a página agora desenha num canvas transparente com fundo branco); o rascunho era gravado de novo depois de enviar; o 'Quero imprimir mais um' não abria (o erro do Nome aparecia ao sair do campo e empurrava o botão: o formulário só confere ao digitar e ao enviar); o $api não mandava Accept: application/json, e o erro de um GET voltava como página HTML do Laravel (o login vencido, como redirecionamento).

24/12: /copias/balcao/{n} (AC #4): pages/copias/balcao/[codatendimento].vue, o mesmo passo a passo com o pedido da senha: a chave do # fica no sessionStorage (copias:balcao:{n}) e sai do endereço; o login é o cookie access_token do SSO; baixa os arquivos ('Abrindo o pedido (x de y)…'), a montagem volta com as fotos e o estado, a de antes volta só com as folhas ('Estas folhas foram montadas antes…'); rascunho por senha (copias:rascunho:b{n}) com a versão do servidor; sem Seus dados, Onde está, Fila, observação e prazo; 'Salvar pedido' (PUT com a versão) e 'Pedido salvo'. Testado no dev com um pedido de teste (criado e apagado): sem chave, chave errada (403), login vencido (401), Só algumas marcado, 2 cópias, F5, montagem reaberta, salvar e reabrir do servidor, folhas antigas.

24/12: /copias/atendimento/{token} (AC #3): pages/copias/atendimento/[token].vue, components/copias/atendimento (Chegar, Vez, Adiantar, Andamento com UTimeline, Pedido, Arquivo), composables useAtendimento (consulta a cada 10 s só com a aba visível e nas situações aberto/fila/chamado/pronto, volta à aba, vibração na chamada, Já estou na loja e Cancelar) e usePreviasAtendimento; usePedidos ganhou atualizarPedido e esquecerPedido (404 tira o token da lista); utils/endereco.ts com o link do mapa (Apple no iPhone, Google nos outros), usado também no Longe. Cores só as do tema (fila normal primary, preferencial secondary, rápido info, retirada warning).

24/12: links da API para o app loja (AC #6, parte de /copias, e AC #7): config mg.apps.loja (LOJA_URL, padrão https://loja.mgpapelaria.com.br; no dev https://loja-dev.mgpapelaria.com.br:8090, backup do .env em .env.backup.20261224); o QR do totem abre /copias/setor/{nome}?presenca= (o número, se o setor não tem nome), o papel da senha e o WhatsApp /copias/atendimento/{token}, o Alterar pedido do PDV /copias/balcao/{n}#chave=. Decisão do Fábio (24/12): o escopo desta rodada é só o que fica dentro de /copias; o /documento/{token} (AC #5) e o link dele (DocumentoService::linkDoToken, ainda no app atendimento) ficam para depois. O $api da loja passou a mandar Accept: application/json e não repete o GET que falha (retry 0).

24/12: testes de /copias no dev (pedidos de teste criados e apagados): PDF, cores, tinta, só algumas, encadernação, F5 no meio do pedido e da montagem, montagem de fotos, senha e longe; pedido de verdade até a página do atendimento, Já estou na loja, Meus pedidos e Cancelar senha; senha do papel, Adiantar meu pedido (a senha muda de N para R) e QR do totem; balcão de senha vazia; caminhos de erro (arquivo que não sobe, foto que não sobe, conta que falha, envio recusado e sem rede, arquivo maior que o limite do setor); endereços errados (token, setor, balcão). Corrigido: o erro 500 mostrava 'Server Error' (agora a mensagem da tela); os links Adiantar meu pedido e Fazer outro pedido da página do atendimento iam pelo número do setor (a API agora devolve o nome); o arquivo maior que o limite oferecia Tentar de novo, que só falhava de novo (agora só o Tirar).

24/12: /documento/{token} (AC #5): pages/documento/[token].vue com layouts/documento.vue; composables useDocumento (abre, pede a selfie, grava) e useDesafioRosto (olhar de frente, os gestos sorteados, olhar de novo; manda a assinatura do rosto e a foto do fim); components/documento Quadro (o desenho com o dedo, de lado com o celular em pé), Selfie e Assinar; utils/rosto.ts, o motor do rosto reescrito no loja por decisão do Fábio (24/12): a mesma Human 3.3.6 (fixa no package.json), os mesmos limites e contas de components/midia/rosto.js e MgDesafioRosto.vue, que precisam andar juntos com os de lá. O link da API (DocumentoService::linkDoToken) passou para o app loja (AC #6). Testado no dev: as situações (pendente, você assinou, assinado por todos com o PDF, cancelado com o motivo, não encontrado, erro e Tentar de novo), o quadro de lado e no computador, o escuro, e a assinatura de verdade em documentos de teste (criados e apagados, com as selfies e as fotos): selfie pedida, rosto conferido no servidor, assinatura gravada e Você assinou depois do F5. No teste a Human foi trocada por poses roteirizadas e a câmera foi a falsa do Chrome; com rosto de verdade, só no celular.

26/12: revisão do que ficou sem converter do atendimento (comparação, só lendo, de atendimento/src e components/montagem com o loja) e testes de novo de tudo. Corrigido (ACs #8 a #18): a tinta só desmarcava no fim da conferência (Como.vue: agora assim que acha a página carregada; o colorido sai junto com as coloridas marcadas); com a consulta da senha do papel falhando, a senha virava null e o pedido saía novo (setor/[setor].vue manda só o token; SenhaPapel com número, fila e situação opcionais); inputmode numeric no Quais páginas (o do iPhone não tem traço) e erro só no Continuar; soltarColoridas no usePedidoCopias (as páginas mudaram com paginascor: cor e paginascor saem, como no antigo); reduzirFoto com imageOrientation from-image; a prova do QR apagada em todo pedido que não ficou aberto (agora só quando foi no pedido); limpar() zera naLoja e preferencial também no Voltar ao começo; useRascunhoCopias conta as fotos que não voltaram; o setter do celular escreve no campo quando a máscara devolve o mesmo texto; touch-none no palco do editor; useAlturaPrevia (useWindowSize) no lugar de utils/tela.ts; meta format-detection telephone=no. Testado no navegador: tinta com PDF de 300 páginas e a carregada na 120 (o colorido herdado sai na 120 de 300; antes disso o Continuar pede para aguardar), Adiantar com a consulta da senha cortada (sem Onde está e Fila, corpo com o token, a prova guardada continua), celular com 7a a mais, Quais páginas com 2-, 2-4, 9 e vazio, prévia em pé e deitado, Começar de novo, foto apagada do IndexedDB e F5, foto 6000x4000 com EXIF 6 (subiu 3266x4899 de pé). Não mudado, por ser igual ao antigo ou não acontecer: o cartão de senha pronta e cancelada (a API não manda essas duas para a página: pronto sem retirada mostra o Chegar, cancelado vem sem a vez), regras de papel pela chave (iguais com o catálogo de hoje), CPF/CNPJ com teclado numérico (igual ao antigo), zoom da página liberado (o antigo bloqueava).

26/12: pendências da revisão, uma a uma com o Fábio (ACs #19 a #24). O CPF ou CNPJ abre no teclado de números e o botão ABC/123 dentro do campo troca para o de letras (Resumo.vue: inputmode trocado, com blur e focus para o celular trocar o teclado). O zoom da página continua liberado; o composable useTravaZoom põe maximum-scale=1 no viewport enquanto o quadro da assinatura (Assinar.vue) ou o editor de fotos (Editor.vue) estão abertos, o que volta a página a 100%. A folha nova do editor que volta sem nada mudado fecha sem perguntar e não fica no pedido (Editor.vue compara com como abriu). No balcão o resumo segue a ordem do pedido, com as folhas montadas antes no lugar delas (ordem no usePedidoCopias, usada no Resumo.vue). As regras de foto e de tinta seguem a marca foto de cada papel do catálogo do setor, e não o nome sulfite (Como.vue). Tirados os componentes do modelo do Nuxt UI (AppLogo, TemplateMenu, CodePanel, ColorPicker), a pages/index.vue (o / já vai para /copias pelo routeRules) e o mg.apps.atendimento (config/mg.php e .env.example; o ATENDIMENTO_URL do .env do dev ficou, sem uso). Decidido deixar como está: o R$ — no lugar do preço quando o papel fica sem preço, e o azul da marca no modo escuro. Testado no navegador: ABC/123 (troca o teclado e mantém o foco), viewport travando e voltando ao abrir e fechar o quadro e o editor, Mais uma folha e voltar, balcão simulado com três arquivos, catálogo trocado (sulfite com foto liberada, cartão sem foto), / indo para /copias. Só no celular: se o teclado pisca na troca do ABC/123 e se a página volta mesmo a 100% (o gesto de pinça não roda no navegador sem tela).

26/12: testes de novo depois do commit das pendências: 26 de 28 roteiros passaram inteiros; os outros dois só com o que já era conhecido (roteiro do cabeçalho desatualizado, fila do pedido 600 do dev que mudou). Uma vez a página do setor não abriu em 30 s (cnpj1); não se repetiu em 31 aberturas seguidas nem refazendo a sequência da bateria. Decisão do Fábio: as letras do CNPJ em maiúscula ao digitar (AC #25). Feito pela classe uppercase no campo (Resumo.vue) e com toUpperCase no envio e no cliente guardado (usePedidoCopias): trocar o valor a cada letra leva o cursor para o fim, e no teclado do Android repete letras. Testado no navegador: 12abc345/01de-35 aparece 12ABC345/01DE-35, o cursor fica no lugar ao corrigir no meio, o pedido e o copias:cliente vão em maiúscula.
<!-- SECTION:NOTES:END -->
