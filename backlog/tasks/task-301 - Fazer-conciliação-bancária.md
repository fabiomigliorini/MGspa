---
id: TASK-301
title: Fazer conciliação bancária
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-11-28 13:42'
updated_date: '2026-12-05 03:25'
labels:
  - contas
dependencies: []
priority: low
type: feature
ordinal: 312000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Achar o que passou na conta do banco e ficou sem baixa no sistema: boleto pago, PIX feito, cliente que pagou e esquecemos de baixar. O extrato é comparado com o que já está lançado no portador banco; o que sobra do extrato é o que falta ver.

Foco definido pelo Fábio (28/11/2026):
- Primeiro a leitura pelo OFX e toda a conciliação. A automatização com a API dos bancos que disponibilizarem é a última coisa; o que já foi levantado sobre ela fica guardado aqui.
- Não é para fechar 100% do movimento ainda. É tentar bater o que já temos. Por isso o saldo do banco no painel /portador (doc-4, decisão 3) não entra aqui.
- Cartão fica de fora: o que entrar na conta vindo dos cartões é ignorado. Cartão no razão, período da maquineta e conciliação dos cartões são a TASK-195, sem prazo.

Ordem de execução (aprovada pelo Fábio em 28/11/2026):
1. Leitura do OFX (AC #5, parte do OFX).
2. Casar os lançamentos do sistema com o extrato, N:N (AC #1 e #2 juntos).
3. Ignorar os cartões (AC #4).
4. Ver o que sobrou (AC #3).
5. API dos bancos (AC #6, #7 e a parte da API no #5).

Relação N:N (AC #2, definido pelo Fábio em 28/11/2026): vários lançamentos do sistema podem ser uma linha só do extrato (o banco credita vários boletos juntos e o razão tem uma linha por boleto), e várias linhas do extrato podem ser uma liquidação só no sistema. Cobre todos os casos, não só os boletos. A ideia de "um pagamento por lote" (10/10/2026) foi descartada pelo Fábio em 04/12/2026: o N:N resolve, cada boleto fica com o seu pagamento e o crédito único do banco se liga a todos.

O que já existe:
- Entrada do extrato em tblextratobancario: OFX (PortadorService::importarOfx, botão no painel /portador) e API do BB (ExtratoBbService::consultarExtrato, pela tela Extrato do banco ou pelo comando extrato-bb:consultar-api, que não está agendado no repositório).
- Tela Extrato do banco: contas/src/pages/ExtratoPage.vue. Só mostra.
- Razão: tblportadormovimento, uma linha por lado do pagamento, a partir de mg.conferencia_inicio (padrão 02/10/2026). Nada anterior tem com o que bater.
- tblextratobancarioportadormovimento (N:N), tblextratobancario.conciliado e tblportadormovimento.conciliado: criados, mas nada grava neles. PortadorResource conta extratoconciliar e movimentoconciliar e nenhuma tela do contas usa.

Conferido em 28/11/2026, no banco do dev:
- O extrato do dev é só de OFX, de 01/09 a 06/10/2021. Não há um dia em comum com o razão, então não dá para testar sem importar extrato novo. Em produção não há extrato desde 01/10/2026 (consulta do Fábio, 28/11/2026).
- As linhas de cartão têm texto próprio no histórico (ex.: STONE PAGAMENTO DÉBITO, CIELO VENDAS CRÉDITO).
- Importação pela API do BB, pela leitura do código: (a) a chave da linha (fitid) é o numeroDocumento, e linha com documento repetido sobrescreve a anterior. No OFX do BB o número do documento se repete em 380 de 1.369 linhas; falta confirmar se o numeroDocumento da API repete igual. (b) o valor é gravado sem aplicar o indicadorsinallancamento, e no OFX a saída vem negativa. (c) a chave do OFX é outra (uniqueId): a mesma conta importada pelos dois caminhos pode ficar com as linhas em dobro.

Investimentos ligados à conta corrente (acertado com o Fábio em 03/12/2026, AC #8):
- O banco aplica e resgata sozinho todo dia (BB Rende Fácil), às vezes à mão, e pode haver vários produtos por conta. Não dá para ignorar na conciliação.
- Cada produto de investimento vira um portador do tipo Investimento, vinculado ao portador da conta corrente.
- Aplicação e resgate são transferências (tipo T) entre a conta corrente e o investimento. Quem cria é o usuário, na conciliação, marcando uma ou várias linhas do extrato de uma vez. Nada é gerado sozinho.
- Rendimento líquido: um lançamento avulso por mês no portador do investimento, até o saldo bater com o banco.
- Saldo separado por portador. O total da conta (corrente + investimentos) é só calculado; se aparece no painel, o Fábio decide depois.
- O investimento não tem OFX. A conferência é mensal, pela tela de resumo do mês no app do banco. Conferido o Rende Fácil de novembro/2026 da conta 13387-6: aplicações 324.727,91 e resgates líquidos 266.914,34 batem com o OFX; saldo de 25.328,39 em 30/10 para 83.146,21 em 27/11; rendimento bruto 13,69, líquido 4,25 (IR 0,90, IOF 8,54).

Furos fechados com o Fábio em 04/12/2026:
1. Vínculo: coluna nova tblportador.codportadorvinculado (FK para tblportador), apontando para a conta corrente. O investimento não repete banco, agência e conta.
2. Tipo novo 'I' (Investimento) no check de tblportador.tipo. A importação do OFX procura só o tipo B e nunca cai no investimento.
3. Saldo de partida: um ajuste de abertura no portador do investimento, no dia do início, com o saldo que o banco mostra.
4. As linhas de aplicação e resgate ficam junto das pendentes, sem regra por texto, até o usuário marcar e criar a transferência.
5. O usuário digita o saldo do app do banco no fim do mês, e ele vai para tblportadorsaldo.saldobancario do investimento, como o OFX faz na conta corrente. É o saldo informado pelo banco, separado do saldo calculado (tblportadorperiodo.saldofinal); a diferença entre os dois é o rendimento a lançar.
6. Cartões (AC #9): débito sai direto da conta corrente e não é portador. Os 6 portadores tipo B de cartão de débito (202021, 202022, 202040, 202041, 202043, 202045) são inativados; os pagamentos deles são todos anteriores a 02/10/2026 e ficam como histórico. Cartão de crédito continua portador tipo C, vinculado pelo codportadorvinculado à conta que paga a fatura.

Casamento e pendentes (definido com o Fábio em 04/12/2026):
1. Casa sozinho só o caso sem dúvida: mesmo valor e mesma data (sem folga de dias), e um único lançamento com aquele valor naquele dia dos dois lados (extrato e razão do portador). O resto o usuário casa à mão, marcando as linhas dos dois lados; a tela ajuda com filtro por valor e data, sem propor par.
2. Crédito de cartão (AC #4): o usuário marca a linha do extrato como ignorada, uma a uma ou em lote. Nada é reconhecido sozinho.
3. Linhas do extrato anteriores a mg.conferencia_inicio (02/10/2026) ficam fora das pendentes: continuam gravadas e aparecem na tela de extrato.
4. Conciliado é quem tem codconciliacao (ver o item 6 abaixo). As colunas tblextratobancario.conciliado e tblportadormovimento.conciliado saem; o extrato ganha uma coluna só para a linha ignorada.
5. Soma: só casa quando a soma das linhas do extrato é igual à soma dos lançamentos. Ao lado da diferença, um botão abre o lançamento avulso que já existe (tarifa, juros, rendimento, ajuste) com o valor da diferença, a data e o portador preenchidos; o usuário escolhe o tipo, e ao gravar o lançamento entra no grupo e a soma fecha.
6. Grupo: tabela nova tblconciliacao (um registro por casamento, com quem e quando), e coluna codconciliacao na tblextratobancario e na tblportadormovimento: N linhas de um lado e M lançamentos do outro apontam para o mesmo registro. Cada linha participa de um casamento só. A tblextratobancarioportadormovimento, vazia, é removida.
7. O casamento automático (item 1) tem botão próprio na conciliação e roda também a cada importação do OFX, a pedido do Fábio.
8. Desfazer: um botão desfaz o casamento inteiro (apaga o registro da tblconciliacao) e tudo volta a pendente. O lançamento que nasceu pelo botão da diferença continua no razão; se estiver errado, é excluído à parte. Ignorada se desmarca do mesmo jeito. Não dá para tirar um item só do grupo.
9. Permissão: casar, desfazer, ignorar e lançar a diferença exigem o grupo Financeiro, como a importação.
10. Lançamento conciliado que fica inativo no razão (pagamento cancelado, data ou valor trocado, inclusive o PIX de venda cancelada no PDV): o casamento se desfaz sozinho e tudo volta a pendente, a pedido do Fábio.
11. Linha que o banco altera depois de importada: o arquivo manda no período que cobre (DTSTART a DTEND). Ao importar, a linha gravada dentro desse período que não veio no arquivo é removida; se estava conciliada, o casamento se desfaz. O mesmo arquivo duas vezes continua sem mudar nada.

Origem: pedido do Fábio em 28/11/2026. O doc-4 (decisão 6) deixou a conciliação razão × extrato fora daquela tarefa.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Casar as linhas do extrato do banco com os lançamentos que já existem no razão do portador banco
- [x] #2 Relação N:N entre os lançamentos do sistema e as linhas do extrato: vários boletos podem ser um registro só no banco, e várias linhas do extrato podem ser uma liquidação só no sistema
- [x] #3 Ver o que está no extrato e não tem lançamento no sistema: boleto pago, PIX feito, cliente que pagou sem baixa
- [x] #4 O que entra na conta vindo dos cartões é ignorado e não aparece como pendente
- [ ] #5 Extrato importado sem perder, duplicar nem trocar o sinal de linha, pelo OFX ou pela API do BB
- [ ] #6 Por último, depois da conciliação pelo OFX: automatizar com a API dos bancos que disponibilizarem
- [ ] #7 Por último: extrato do BB entrando pela API v2 (a v1 foi anunciada só até 20/11/2026)
- [x] #8 Contas de investimento ligadas à conta corrente (ex.: BB Rende Fácil): cada produto vira um portador do tipo Investimento, vinculado à conta corrente; aplicação e resgate são transferências que o usuário cria na conciliação; o rendimento entra uma vez por mês; o saldo de cada portador fica separado e o total da conta é só calculado
- [x] #9 Cartão de débito não é portador: os portadores tipo B de cartão de débito ficam inativos; cartão de crédito segue portador tipo C, vinculado à conta corrente que paga a fatura
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
API do BB (28/11/2026): o Fábio relatou que não está funcionando e vai falar com o BB na segunda, 30/11/2026. Hipótese dele: falta o BB autorizar a permissão. Nada foi testado contra o BB.

O que foi levantado:
- O fórum do ACBr (tópico 92562, 27/05) diz que a Extratos v1 ficaria disponível até 20/11/2026 e que a v2 já está no Portal Developers, com identificador único por lançamento. O sistema chama a v1 (BB_URL_EXTRATO termina em /extratos/v1). Não é fonte oficial do BB e não está confirmado que a v1 caiu.
- No mesmo fórum (tópico 92436, maio e junho), a v2 aparece em https://extratos.mtls.api.bb.com.br/v2 e responde 403 "Certificate is not allowed to call this resource method"; em homologação o 403 foi "Application key is not allowed to call this resource method". Nenhuma solução confirmada lá.
- ExtratoBbApiService não manda certificado. O PIX v2 do BB manda o da filial (CertificadoService::opcoesCurlMTls).
- No .env do dev o BB_URL_EXTRATO é o de homologação (api.hm.bb.com.br) e o BB_URL_OAUTH é o de produção. O .env de produção não foi conferido.
- O token é um só para boleto, PIX e extrato (AuthService::SCOPE, com extrato-info). O commit 477975686 registra que o BB recusa o pedido inteiro se um escopo não estiver autorizado e separava o token por API; foi desfeito no mesmo dia (ce49f2fef). Escopo novo nessa lista pode derrubar boleto e PIX.

Perguntar ao BB:
1. A Extratos v1 foi desligada em 20/11/2026?
2. A API Extratos v2 está associada à nossa aplicação em produção? Cada CNPJ/filial tem a sua aplicação e AppKey.
3. A v2 exige certificado (mTLS)? Serve o e-CNPJ já usado no PIX, ou precisa cadastrar outro?
4. Qual a URL de produção, qual o escopo OAuth da v2 e qual o campo do identificador único do lançamento?
5. A conta precisa de autorização do correntista? Por onde, e conta por conta?

Enquanto a API não volta, o caminho é o OFX, que não depende dela. Atenção ao AC #5: conta importada por OFX e depois pela API pode ficar com as linhas em dobro.

Implementado em 04/12/2026 (no dev; o Fábio testa tudo no final):

Banco: api/database/extrato_ofx.sql (leitura do OFX) e api/database/conciliacao.sql (tblconciliacao, codconciliacao no extrato e no razão, ignorado/codusuarioignorado, sai conciliado e a tblextratobancarioportadormovimento, tblportador.codportadorvinculado, tipo 'I', inativa os 6 cartões de débito). Os dois já rodaram no dev.

Backend (api/app/Mg/Portador):
- ExtratoOfxService: leitura do OFX, idempotente; o arquivo manda no período que cobre (remove a linha que sumiu, desfazendo o casamento) e no fim roda o casamento automático.
- Conciliacao (model), ConciliacaoService e ConciliacaoController: casar (soma igual), automático, diferença (tarifa, taxa, rendimento, ajuste, transferência), desfazer, ignorar, saldo informado do investimento e a tela. Tudo do grupo Financeiro.
- PortadorMovimento: o evento `updated` desfaz o casamento da linha que deixa de valer ou muda de valor.
- Portador: tipo I e PortadorVinculado; PortadorStore/UpdateRequest aceitam os dois.
- Rotas: GET/POST v1/portador/{cod}/conciliacao, .../automatico, .../diferenca, .../ignorar, PUT v1/portador/{cod}/saldo-bancario, DELETE v1/conciliacao/{id}.

Front (contas): pages/portador/Conciliacao.vue + stores/conciliacaoStore.js (rota /portador/{cod}/conciliacao, botão Conciliação no detalhe do portador banco e investimento); PortadorDialog com o tipo Investimento e a conta corrente vinculada; OfxDialog avisa as linhas removidas e as conciliadas; a tela Extrato do banco mostra o histórico junto do MEMO.

Testado no dev: script com 30 conferências do backend, numa transação desfeita (OFX de novembro da 13387-6, casamento automático, N:N, soma diferente recusada, tarifa e transferência pela diferença, saldo informado, ignorar, desfazer, cancelar o ajuste, a tarifa e a transferência desfazendo sozinho, reimportar sem mudar nada, linha alterada pelo banco); e a tela num Chrome sem janela (cadastro do investimento, transferir a aplicação, desfazer, conciliar à mão, saldo do banco). O razão do dev quase não tem lançamento de banco: o casamento com dados reais fica para o backup de produção.

Roteiro de teste:
1. Portadores → Importar OFX → o OFX da conta. O aviso diz as linhas novas, as removidas e as conciliadas sozinhas.
2. Portador banco → Conciliação → período do arquivo. O resumo mostra o que está pendente nos dois lados.
3. Marcar linhas do extrato e do razão com a mesma soma → Conciliar. Com soma diferente → Lançar a diferença → escolher o tipo.
4. Crédito de cartão: marcar → Ignorar. "Mostrar conciliados" mostra as conciliadas e as ignoradas, com os botões de desfazer e de voltar para as pendentes.
5. Investimento: Portadores → + → tipo Investimento → conta corrente vinculada. No período do investimento, lançar o ajuste de abertura com o saldo do banco. Na conciliação da conta corrente, marcar as linhas do Rende Fácil → Lançar a diferença → Transferência. Na conciliação do investimento → + → saldo do app do banco no fim do mês → o botão do cofrinho lança a diferença como rendimento.
6. Cancelar um pagamento conciliado: a linha do extrato volta para as pendentes.

Decidido com o Fábio em 05/12/2026 (tela da conciliação no detalhe do portador banco):
- Seletor "Ordem: razão | extrato", padrão razão. Na do razão, a linha do extrato entra pela hora em que o dinheiro andou (a sem hora, pelo dia do banco, no começo do dia): o PIX de sábado contabilizado na terça aparece no sábado. Na do extrato, tudo pelo dia em que o banco contabilizou, e só nela aparece o saldo do banco no fim do dia. O par aparece nas duas, posicionado pela linha que manda na ordem. Os números do cabeçalho (pendentes, progresso) seguem a ordem escolhida.
- Sem ajuste de data: o razão tem a data dele e o extrato a dele; o seletor de ordem é que escolhe por qual a linha do tempo se organiza.
- Fechar o período do portador banco com linha pendente (do extrato ou do razão) é recusado, dizendo quantas faltam conciliar ou ignorar.
- Linha do extrato que chega depois de o período fechar fica no período dela; quem controla é o usuário (reabre, concilia e fecha). Nenhum tratamento especial.
- Saldo: coluna Saldo em cada lado (extrato e razão), o acumulado depois de cada movimento, como na tela do portador. Sem linha de saldo no fim do dia.
- Conciliado ou não conciliado, sem distinção de "automático": o que o sistema casa fica conciliado igual ao que o usuário casa (sai a coluna tblconciliacao.automatica e o selo da tela). Sem sugestão para aceitar.
- Razão do lado esquerdo, extrato do banco do lado direito.
- Clicar na linha abre o detalhe (razão: a tela do pagamento/lançamento que já existe; extrato: janela com a linha do OFX inteira). Marcar para conciliar é um ícone ao lado do valor, só na linha pendente. O ícone do trilho mostra o estado; no conciliado desfaz, na ignorada volta para as pendentes.
- Sem abas: ao abrir o movimento aparece tudo (conciliado, pendente, ignorado), uma lista só por dia dentro do período do portador.
<!-- SECTION:NOTES:END -->

**06/12/2026, tela nova no portador banco (aguarda o teste do Fábio):** `ConciliacaoBanco.vue` virou a linha do tempo da prévia (razão à esquerda, extrato à direita, `LinhaConciliacao.vue` para cada linha; `LinhaExtrato.vue` saiu). O seletor Razão | Extrato ordena; o saldo corrente de cada lado parte do `saldoInicial` que o `tela` devolve (o razão e o banco no fim da véspera). Fechar e Reabrir ficam no resumo; o `fechar` do portador banco recusa com linha sem conciliar (`ConciliacaoService::pendentes`). A coluna `tblconciliacao.automatica` saiu (o `conciliacao.sql` já faz o drop; rodado no dev).
