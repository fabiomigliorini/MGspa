---
name: caixa-pendente
description: Resolve caixa pendente no contas, isto é, o período de uma gaveta, do Caixa Central ou do Troco que não fecha porque a contagem não bate com o sistema. Use quando pedirem para resolver, acertar ou fechar caixas pendentes, achar a sobra ou a falta de um caixa, consertar uma sangria ou um reforço lançado errado, ou recuperar pelo backup uma contagem que sumiu.
---

# Caixa pendente

Roteiro de quem fechou os caixas do Botânico em 29/12/2026: os caixas 01 a 04 e o Caixa Central,
de 05/12 a 28/12. O caso está no fim.

## Como se trabalha

- **Quem mexe é o Fábio, na tela do contas.** Eu leio a produção, só com SELECT e o usuário
  `claude_ro`, e confiro o banco depois de cada "feito". Não mexo em código nem abro task.
- **Um caixa por vez, um passo por vez**, começando pelo dia mais antigo. Os períodos fecham do
  mais antigo para o mais novo: enquanto um anterior estiver pendente, os seguintes não fecham.
- **Consertar o lançamento, nunca lançar "ajuste".** Cancele a transferência errada e lance a
  certa, corrija a contagem que esqueceu uma nota, unifique o dia que não teve contagem.
- Decisão é com o AskUserQuestion, uma pergunta por vez, na língua da filial: "a contagem de
  19/12 não tem nenhuma nota de R$ 2", e não "diferença de -51,48 no período 842".
- Se ele já fez outra coisa, confira o que ele fez (SQL 10) antes de dar o próximo passo.

## Como o caixa conta

- `diferenca = contado final - saldo final`. Positivo é **sobra**: tem mais dinheiro do que o
  sistema diz. Negativo é **falta**.
- O saldo inicial é a contagem final do período anterior. Por isso, uma contagem errada aparece
  duas vezes: falta num dia e sobra do mesmo tamanho no dia seguinte, ou o contrário.
- Tolerância em `tblportador.tolerancia`: R$ 3,00 nas gavetas e R$ 2,00 no Central do Botânico.
- Contar não fecha. A contagem fica gravada mesmo sem data de fim. Quem fecha é o cadeado.
- **Dividir** corta o período e leva a contagem final para a segunda parte. A primeira fica sem
  contagem.
- **Unificar com o anterior**: o anterior fica com o fim, a contagem final e a diferença deste,
  e este some.
- Cancelar uma transferência cancela os dois lados, com justificativa. O lápis edita só a data e
  a observação. Para mudar o valor, cancele e lance de novo.
- Fluxo normal do dinheiro: **Troco → Caixa → Caixa Central → Caixa Financeiro**. Do Central
  para um caixa quase nunca acontece. Quando aparece, é lançamento invertido.

Na tela, o período fica em `/portador/{codportador}/{codportadorperiodo}`:
- No cabeçalho estão o cadeado (Fechar), Início e fim, Dividir e Unificar com o anterior.
- No resumo, as calculadoras de Cédulas e de Moedas mudam a contagem. R$ 1 é moeda.
- Nos lançamentos há o Cancelar e o lápis.
- O botão "+ Lançar" abre a Transferência: de onde sai, para onde vai, a data dentro do período,
  o valor e a observação.

## Roteiro

As consultas estão em `consultas.sql`. Copie o bloco para o scratchpad, troque os `{MARCADORES}`
e rode em produção com o comando do topo do arquivo.

1. **O que está pendente** (SQL 1). Escolha o caixa e o dia mais antigo.
2. **Os períodos do caixa em sequência** (SQL 2):
   - **Falta e sobra parecidas em dias seguidos:** é a contagem do meio. Compare nota a nota
     com os vizinhos (SQL 3). A nota ou moeda que some num dia só foi esquecida. Proponha a
     quantidade que deixa os dois dias dentro da tolerância, e ele corrige na calculadora.
   - **Período sem contagem:** procure no backup (abaixo). Sem contagem no backup, o caminho é
     unificar com o dia seguinte. Ele pode preferir procurar mais antes de juntar dias
     diferentes.
3. **Transferências fora do fluxo** (SQL 4). A que está ativa do Central para um caixa é
   invertida: ele cancela com justificativa e lança no sentido certo, na mesma data e hora.
   Confira antes no outro lado (SQL 2 do Central) se a inversão fecha a conta.
4. **Sangria no caixa errado.** Uma sangria lançada num caixa que não tinha aquele dinheiro (a
   contagem do backup, feita depois da sangria, mostra o dinheiro ainda lá) vai para o caixa
   que teve a sobra e não teve sangria no dia. Ele cancela e lança do caixa certo.
5. **As vendas do período** (SQL 6, 7 e 8):
   - a maquineta (diferença de lote é da skill `diferenca-maquineta`);
   - PIX sem confirmação do banco;
   - pagamento ou venda cancelada com o dinheiro;
   - troco incoerente com o que o cliente deu.
6. **Títulos** (SQL 9):
   - título de entrega em aberto que pode ter voltado no malote;
   - venda "na entrega" que tem confissão (é fechamento lançado errado);
   - venda a prazo sem confissão.
   Ele confere com o contas a receber e com quem vendeu.
7. **Sem causa achada**, a decisão é dele. Até agora, ele escolheu levar a diferença para o
   Caixa Central com uma transferência de valor redondo. Assim o caixa fecha e o problema fica
   num lugar só:

   | Diferença no caixa | Transferência | No caixa | No Central |
   |---|---|---|---|
   | Sobra de X | do Central para o caixa | a sobra cai X | a sobra sobe X (ou a falta cai) |
   | Falta de X | do caixa para o Central | a falta cai X | a sobra cai X (ou a falta sobe) |

   - **Sangria corrige falta, não sobra.** Sangria numa sobra dobra a sobra.
   - A data tem que cair dentro do período do caixa e também do período do Central que vai
     concentrar a diferença. Use um minuto antes do fim: no segundo exato da troca de
     período, o lançamento pode cair no período vizinho.
   - Centavos acima da tolerância ele fecha subindo a tolerância do portador por um instante.
8. **Fechar.** Cadeado do mais antigo para o mais novo. Depois, confira pelos SQLs 1 e 10.

## Contagem perdida: o backup

Todo dia às 21:45 sai um backup em `/mnt/backup/mercurio/postgres/BackupAAAAMMDD_214501.gz`. É
SQL puro em gzip e só existe no servidor: eu passo o comando e ele roda. Primeiro, a ordem das
colunas, porque ela pode mudar:

    zcat /mnt/backup/mercurio/postgres/Backup20261217_214501.gz | grep -m1 '^COPY mgsis.tblportadorperiodo '

Depois, os períodos que interessam, nos dias que interessam. A saída mostra só as mudanças de um
backup para o outro: id, fim, alteração, quem alterou, contagem final e itens da contagem final.
São as colunas 1, 4, 13, 14, 16 e 19 do cabeçalho de 29/12.

    cd /mnt/backup/mercurio/postgres
    for f in Backup2026121[678]_*.gz; do zcat "$f" | sed -n '/^COPY mgsis.tblportadorperiodo /,/^\\\.$/{/^\\\.$/q;p}' | grep -P '^(817|837)\t' | cut -f1,4,13,14,16,19 | sed "s/^/$f\t/"; done | awk -F'\t' '{v=$0; sub(/^[^\t]*\t/,"",v); if (seen[$2]!=v) {print; seen[$2]=v}}'

- A contagem achada volta pela calculadora, nota a nota.
- Contagem vazia no backup da noite quer dizer que ninguém gravou naquele dia até as 21:45.
- O que foi gravado entre um backup e outro e depois sumiu (por exemplo, numa divisão) só
  aparece no log de acesso do servidor web, e sem os valores.

## O caso de 29/12/2026 (Botânico)

| Caixa | Dia | Diferença | Causa | Conserto |
|---|---|---|---|---|
| Caixa 03 | 24/12 | contagem sumiu | — | contagem das 16:43 recuperada do backup de 24/12 |
| Caixa 01 | 17/12 | sangria de 700 | lançada no 01, saiu do 04 (o backup mostrou o 01 contado depois da sangria, com o dinheiro) | cancelada no 01 e lançada do 04 |
| Caixa 01 | 05 a 17/12 | falta de 97,13 | sem causa | sangria de 100 para o Central em 08/12 |
| Caixa 02 | 17/12 | troco de 16,82 | título de entrega de 33,18 voltou no malote com R$ 50, e o troco saiu do 02 | 16,82 do 02 para o Central e do Central para o Financeiro |
| Caixa 04 | 19/12 | reforço de 100 | invertido pela operadora | cancelado e lançado do 04 para o Central |
| Caixa 04 | 17/12 | sem contagem | não contaram (o backup confirmou) | unificado com 18/12 |
| Caixa 04 | 19 e 21/12 | −51,48 e +55,16 | a contagem de 19/12 não tinha nenhuma nota de R$ 2 | 27 notas de R$ 2 na contagem de 19/12 |
| Caixa 04 | 16 a 18/12 e 22/12 | +32,49 e +59,23 | sem causa | 32 e 60 do Central para o 04 |
| Caixa 02 | 16/12 | +153,70 | sem causa | 155 do Central para o 02 |
| Caixa 02 e 04 | 17/12 e 23/12 | +3,35 e +3,06 | centavos | tolerância |
| Central | 07 a 23/12 | +87,00 | soma do que ficou sem causa | fechado com a tolerância; a diferença ficou em aberto |
