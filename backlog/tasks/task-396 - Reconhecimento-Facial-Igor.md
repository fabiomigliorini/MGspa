---
id: TASK-396
title: Reconhecimento Facial Igor
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-30 14:30'
updated_date: '2026-12-30 17:35'
labels:
  - negocios
dependencies: []
priority: high
type: bug
ordinal: 402000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 30/12/2026. O Igor Soares (colaborador 199, pessoa 13485) não é reconhecido pelo rosto nos celulares do ponto do André Maggi (PDV 76 e 546) e bate com usuário e senha. Desde 29/12 12:53 foram 4 batidas seguidas com senha.

Diagnóstico (só leitura na produção): o cadastro está certo (bate ponto, termo assinado, rosto marcado na foto 264 de 28/12). A foto de frente de 30/12 07:31, passada pelo reconhecer() de verdade contra a galeria da produção, deu Igor 0,56 e Francisco Diego 0,56. A regra (TASK-368: o mais parecido >= 0,60 e 0,09 à frente do segundo) recusou. A mesma foto dá 0,69 contra outra foto dele tirada no celular do ponto. O modelo de hoje (faceres, da Human 3.3.6) não segura a diferença entre a foto da galeria (câmera de trás, de perto) e a câmera da frente do celular do ponto (de baixo, luz do teto).

Decisão do Fábio: o reconhecimento tem que funcionar em qualquer ângulo, sem pedir foto nova. As fotos cortadas das batidas com senha são do momento em que ele digita a senha; o RH identifica a pessoa assim mesmo, e isso fica fora desta task.

Próximo passo: medir o InsightFace (TFJS em github.com/vladmandic/insightface, que a Human aceita em face.insightface) contra o faceres, com as fotos da produção, num Chrome sem tela no dev, sem mexer no sistema.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Medir o InsightFace contra o faceres com as fotos da galeria e das batidas da produção (acerto e folga sobre o segundo colocado)
- [x] #2 Conferir se a licença dos modelos treinados permite uso comercial
- [x] #3 Medir o modelo do dlib (domínio público) do mesmo jeito
- [x] #4 Medir os modelos oficiais da InsightFace (buffalo_l/raccoon_l e antelopev2)
- [x] #5 Medir o pacote oficial completo no servidor (detector, alinhamento e prova de vida da InsightFace)
- [x] #6 InsightFace Server no docker-compose da api, sem porta para fora, com a interface web só na rede interna
- [x] #7 Galeria assinada pela API a partir do arquivo da foto e as fotos de rosto de hoje assinadas de novo
- [x] #8 Ponto reconhece pelo servidor, com 1 gesto conferido no servidor e o aviso para afastar o rosto
- [x] #9 Desafio dos documentos conferido no servidor (2 gestos, sem o piscar)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Licença (30/12): os 5 InsightFace do vladmandic/insightface são conversões dos treinos do leondgarse/Keras_insightface (bases Emore/MS1MV3). O README dele, linha 7: 'The training data containing the annotation (and the models trained with these data) are available for non-commercial research purposes only.' Não servem para uso comercial. O faceres de hoje (HSE_FaceRec_tf, treinado no VGGFace2) não tem arquivo de licença no repositório de origem. Candidato com licença limpa: o modelo de reconhecimento do dlib (dlib_face_recognition_resnet_model_v1), que o autor liberou em domínio público (repositório dlib-models com CC0-1.0), com versão TFJS no face-api.

Teste (30/12), num Chrome sem tela no dev, com o rosto.js de verdade e a galeria da prod (60 rostos), sobre 82 fotos da prod em 8 variações de câmera. Roteiro em /tmp/claude-1000/-opt-www-MGspa/ca428a1f-5918-54e5-8b47-8d44bc3f0281/scratchpad/pw (modelos.mjs, analise.mjs, separacao.mjs).
- Fotos reais do celular do ponto (8 fotos com rosto, 5 pessoas, 62 tentativas): faceres põe a pessoa certa em 1º em 92%, mas a regra de hoje (0,60/0,09) só reconhece 34%. InsightFace com o rosto alinhado (5 pontos da malha no padrão 112x112 do ArcFace): 1º lugar certo em 100% em 4 dos 5 modelos.
- Sem o alinhamento, o InsightFace sai pior que o faceres: o recorte da Human não serve para ele.
- Igor, foto de frente de 30/12 07:31: faceres 0,567 contra 0,554 do 2º (folga 0,013); efficientnet-b0 alinhado 0,549 contra 0,328 (folga 0,221); ghostnet-s1 alinhado 0,576 contra 0,307 (folga 0,269).
- Regra de hoje, numa variação simulada: pessoa fora da galeria (3105) saiu com o nome da 224 (0,632 contra 0,538).
- Limite do teste: poucas fotos reais do aparelho e nenhuma de ângulo bem diferente; a regra ótima foi achada nas mesmas fotos (otimista).

dlib (30/12): pesos do dlib_face_recognition_resnet_model_v1 pelo face-api 1.7.15 (vladmandic, MIT), recorte de 150 px alinhado nos 5 pontos do rosto médio do dlib (folga 0,25). Roteiro dlib.mjs e regua.mjs. Nas 62 tentativas com fotos do celular do ponto: 1º lugar certo em 100% (faceres 92%). Folga do dono sobre o melhor errado, medida em desvios-padrão das notas de pessoa errada (régua comum aos modelos): faceres pior -0,4 / mediana 0,7; dlib pior 0,3 / mediana 1,0; InsightFace efficientnet-b0 alinhado pior 1,5 / mediana 4,4. Igor 30/12 07:31: faceres 0,2; dlib 1,3; efficientnet-b0 2,8. O dlib melhora pouco; a folga grande é a do InsightFace alinhado (licença só para pesquisa: o uso comercial pede licença paga da InsightFace, inclusive no InsightFace Server auto-hospedado).

Modelos oficiais (30/12): pacotes do release model-zoo da InsightFace. O raccoon_l usa o mesmo w600k_r50.onnx do buffalo_l (sha256 4c06341c...), mais um verificador; MODEL.LICENSE público assinado com grant non-commercial. Recortes ArcFace 112x112 alinhados pela malha da Human (recortes.mjs) e assinatura no ONNX Runtime do Python, normalização (x-127,5)/127,5 em RGB (oficiais.py). Fotos do celular, folga em desvios: w600k_r50 pior 4,4 / mediana 6,6 / Igor 6,2; glintr100 (antelopev2) 4,3 / 5,9 / 5,7. CPU: w600k_r50 67 ms, glintr100 392 ms por assinatura. w600k_r50: pessoa certa no mínimo 0,58, pessoa errada no máximo 0,35; régua 1:N >= 0,45 e 0,10 à frente = 62/62 no celular, nenhum nome errado; 1:1 >= 0,45 = 70/70 e ninguém de fora passa. Decisão do Fábio: usar o modelo oficial (top), testar um mês e comprar a licença; o mesmo serviço deve servir depois para validar cliente no crediário.
Pacote oficial completo (30/12): FaceAnalysis do insightface 2.2 com o buffalo_l (detector SCRFD det_10g, alinhamento oficial, w600k_r50) e o addon de prova de vida (liveness.onnx), em modo observe, pegando o maior rosto do quadro como o Server. Roteiro pipeline.py, galeria_borda.py e analise_pipeline.mjs. 314 ms por quadro na CPU.
- Galeria: em 7 das 60 fotos (m41, m44, m45, m47, m65, m75, m265) o detector não acha o rosto porque o RH recortou justo demais; com borda de 25% em volta acha nas 7. Assinar a galeria com essa borda.
- Nas mesmas fotos em que a Human acha o rosto: pessoa certa no mínimo 0,573, pessoa errada no máximo 0,351. Régua 1:N >= 0,45 e 0,10 à frente: 62/62 no celular, nenhum nome errado (o mesmo de 0,40 a 0,50).
- Contando as fotos cortadas da batida com senha (o detector oficial acha rosto nelas, a Human não): 0,40 reconhece 74/78, 0,45 68/78, nenhum nome errado.
- Igor: foto de 29/12 0,729 contra 0,248 do 2º; foto de frente de 30/12 07:31 0,675 contra 0,265.
- Prova de vida nas fotos originais do celular do ponto: 5 de 11 avaliadas, todas acima de 0,99. As outras 6, inclusive a do Igor de 30/12, voltam input_rejected: rosto perto demais da câmera, sem área em volta para a prova de vida. O rosto ocupava 0,42 a 0,54 da altura do quadro nas recusadas e 0,26 a 0,48 nas aceitas: o celular precisa pedir para afastar antes de mandar.
- Prova de vida nas fotos da galeria (tiradas pelo RH), originais e com escuro/estourado/desfoque/giro: 1 a 4 em 40 abaixo de 0,80 e 5 a 8 em 40 abaixo de 0,95. As variações com a foto colada num quadro cinza saem como falsas, e está certo: é o jeito de uma foto mostrada para a câmera.
- O modo normal do Server recusa sem assinatura qualquer quadro sem prova de vida, inclusive a foto da galeria. Com o modo observe, ele devolve a assinatura junto com a prova de vida e quem decide é a API: exige no ponto e no desafio, ignora na galeria.

Plano aprovado em 30/12: InsightFace Server (buffalo_l + prova de vida, modo observe) no compose da api; interface web pelo nginx só na rede interna; galeria assinada pela API com borda de 25%; ponto e documentos com o gesto conferido no servidor pelos 5 pontos do rosto (esquerda, direita, cima; o piscar sai). Ponto com 1 gesto (decisão do Fábio); documentos continuam com 2. Réguas: 1:N >= 0,45 e 0,10 à frente; 1:1 >= 0,45; prova de vida 0,95.

Placa de vídeo (30/12), para referência futura. Decisão do Fábio: seguir SEM placa, só no processador.
- Por que sem placa: uma batida de 5 fotos dá cerca de 1,5 s (0,3 s por foto, medido num i7-12700), e o mercurio tem um i7-14700. Dá conta dos 60 funcionários.
- Quando pensar em comprar: se a fila medida no mercurio incomodar, o que se espera só com o crediário.
- Sugestão, se for comprar: NVIDIA RTX A400 4 GB, da PNY (VCNRTXA400ATX-PB). Preço visto em 30/12/2026: R$ 1.342 no Pix (Crystal Informática), R$ 1.440 no Pix (Waz), cerca de R$ 1.800 (Pichau, garantia de 12 meses).
- Motivos: linha profissional (estação de trabalho), 50 W, um slot, cerca de 16 cm, alimentada só pelo slot, sem cabo da fonte, ventoinha comum. 4 GB sobram para os modelos (200 MB) e ela aceita CUDA 12.
- Não comprovado: não achei garantia da NVIDIA para uso 24 horas, relato de dono com anos de uso, nem medição desse reconhecimento nela. Antes de contar com o ganho, medir.
- Descartadas: RTX 3050 6 GB (placa de jogo, o Fábio não quer ligada dia e noite); GT 1030 (R$ 540, estimativa de não ganhar do i7-14700, e a linha parou no driver 580); GTX 1650 e T400 (R$ 1.200 ou mais, mais antigas pelo preço da A400); T4/A2/L4 (caras, sem ventoinha própria); watercooler e usada (fora do critério: simples e fácil de repor).
- Servidor mercurio: PC comum, 31 GB de memória, Ubuntu 24.04, Docker 29, Secure Boot ligado, sem placa NVIDIA.
- Antes de comprar: a infra confirma o slot x16 livre e se o gabinete é alto ou baixo (muda o suporte metálico). Não foi conferido, o servidor fica em outro endereço.
- Na instalação: driver assinado do próprio Ubuntu (por causa do Secure Boot) + nvidia-container-toolkit; NVIDIA fora da atualização automática (senão a placa some até reiniciar); versão CPU do InsightFace Server pronta como reserva.

Implementação (30/12):
- Servidor: InsightFace Server 0.3.2 CPU no compose da api, publicado só no 172.17.0.1:18097, com a chave no .env (INSIGHTFACE_URL, INSIGHTFACE_API_KEY). Os modelos são baixados pelo serviço insightface-modelos (profile ferramentas). A interface web passa pelo nginx do MGweb, só para a rede interna: insightface-dev.mgpapelaria.com.br no dev e insightface.mgpapelaria.com.br na produção.
- Galeria: o comando rosto:assinar assinou de novo as 36 fotos de rosto do dev, sem borda. O detector do Server acha o rosto nas fotos recortadas justas; a borda só fazia falta no teste em Python. A foto nova marcada como rosto é assinada na hora.
- Ponto: o celular só guia (Human com o detector e a malha) e manda a foto. Quem decide é o servidor:
  - reconhece (1:N >= 0,45 e 0,10 à frente do segundo) e exige a prova de vida (>= 0,95);
  - sorteia 1 gesto e confere esse gesto pelos 5 pontos do rosto na foto, com a mesma pessoa (>= 0,40).
  Cada tentativa fica na tblbatidatentativa, só com números, e a batida grava o modelorosto.
- Enquadramento no celular, calibrado em 461 recortes das fotos reais contra o Server: a caixa dos 5 pontos aumentada 5 vezes precisa ter 62% dentro do quadro, e os olhos, 8% do lado menor. A Human não acha o rosto colado na câmera. Nesse caso o celular procura de novo com a imagem reduzida dentro de uma borda cinza e pede para afastar.
- Documentos: o desafio é conferido quadro a quadro no servidor (frente, 2 gestos, final). Com 3 rostos errados, a confirmação fica recusada. A foto final e a semelhança são gravadas junto com o modelo.
- App antigo: as rotas velhas respondem 'Atualize o aplicativo'.
- Batidas e confirmações antigas: marcadas com o modelorosto human-faceres-3.3.6, num update avulso fora do repositório.
- Testes no dev:
  - smoke no tinker de todos os caminhos do ponto e do documento;
  - erros pela API com curl;
  - ponta a ponta no Chrome sem tela, com câmera falsa:
    - ponto: Igor reconhecido com 0,72, depois o gesto e a batida; rosto perto demais; pessoa desconhecida; outra pessoa no gesto; sem gesto por 20 s;
    - selfie do pessoas: caso ok; rosto trocado no fim, que recomeça;
    - selfie da página de assinar: caso ok, com 0,72; rosto de outra pessoa, recusado 3 vezes e mandado ao RH.
- A medir no celular de verdade: o gesto. A câmera falsa só imita o levantar a cabeça, e a semelhança no gesto deu 0,42, perto do mínimo de 0,40. As colunas gestomedida e gestosemelhanca da tblbatidatentativa mostram os valores reais.
<!-- SECTION:NOTES:END -->
