---
id: TASK-301
title: Fazer conciliação bancária
status: To Do
assignee: []
created_date: '2026-11-28 13:42'
updated_date: '2026-11-28 20:37'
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

Relação N:N (AC #2, definido pelo Fábio em 28/11/2026): vários lançamentos do sistema podem ser uma linha só do extrato (o banco credita vários boletos juntos e o razão tem uma linha por boleto), e várias linhas do extrato podem ser uma liquidação só no sistema. Cobre todos os casos, não só os boletos. A ideia de "um pagamento por lote" (10/10/2026) segue em aberto.

O que já existe:
- Entrada do extrato em tblextratobancario: OFX (PortadorService::importarOfx, botão no painel /portador) e API do BB (ExtratoBbService::consultarExtrato, pela tela Extrato do banco ou pelo comando extrato-bb:consultar-api, que não está agendado no repositório).
- Tela Extrato do banco: contas/src/pages/ExtratoPage.vue. Só mostra.
- Razão: tblportadormovimento, uma linha por lado do pagamento, a partir de mg.conferencia_inicio (padrão 02/10/2026). Nada anterior tem com o que bater.
- tblextratobancarioportadormovimento (N:N), tblextratobancario.conciliado e tblportadormovimento.conciliado: criados, mas nada grava neles. PortadorResource conta extratoconciliar e movimentoconciliar e nenhuma tela do contas usa.

Conferido em 28/11/2026, no banco do dev:
- O extrato do dev é só de OFX, de 01/09 a 06/10/2021. Não há um dia em comum com o razão, então não dá para testar sem importar extrato novo. Em produção não há extrato desde 01/10/2026 (consulta do Fábio, 28/11/2026).
- As linhas de cartão têm texto próprio no histórico (ex.: STONE PAGAMENTO DÉBITO, CIELO VENDAS CRÉDITO).
- Importação pela API do BB, pela leitura do código: (a) a chave da linha (fitid) é o numeroDocumento, e linha com documento repetido sobrescreve a anterior. No OFX do BB o número do documento se repete em 380 de 1.369 linhas; falta confirmar se o numeroDocumento da API repete igual. (b) o valor é gravado sem aplicar o indicadorsinallancamento, e no OFX a saída vem negativa. (c) a chave do OFX é outra (uniqueId): a mesma conta importada pelos dois caminhos pode ficar com as linhas em dobro.

Origem: pedido do Fábio em 28/11/2026. O doc-4 (decisão 6) deixou a conciliação razão × extrato fora daquela tarefa.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Casar as linhas do extrato do banco com os lançamentos que já existem no razão do portador banco
- [ ] #2 Relação N:N entre os lançamentos do sistema e as linhas do extrato: vários boletos podem ser um registro só no banco, e várias linhas do extrato podem ser uma liquidação só no sistema
- [ ] #3 Ver o que está no extrato e não tem lançamento no sistema: boleto pago, PIX feito, cliente que pagou sem baixa
- [ ] #4 O que entra na conta vindo dos cartões é ignorado e não aparece como pendente
- [ ] #5 Extrato importado sem perder, duplicar nem trocar o sinal de linha, pelo OFX ou pela API do BB
- [ ] #6 Por último, depois da conciliação pelo OFX: automatizar com a API dos bancos que disponibilizarem
- [ ] #7 Por último: extrato do BB entrando pela API v2 (a v1 foi anunciada só até 20/11/2026)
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
<!-- SECTION:NOTES:END -->
