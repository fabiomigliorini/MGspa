---
name: diferenca-maquineta
description: Acha a diferença entre o borderô da maquineta e o sistema. Use quando pedirem para achar a diferença na maquineta ou na maquininha, quando o borderô não bate ou o período da maquineta está pendente, e quando chegarem o PDF da tela Maquineta do contas e a planilha "Agenda de Vendas" da Safra (xlsx).
---

# Diferença na maquineta

Roteiro de quem já achou duas: o BOT Charlie (codmaquineta 113, Botânico Caixa 04), 07/11/2026,
diferença de R$ 7,99, e o BOT Alfa (codmaquineta 102, Botânico Caixa 02), 09/12/2026, diferença
de R$ 33,57, as duas resolvidas em 14/12/2026.

## O que pedir

- **O PDF da tela Maquineta** do contas (`/maquineta/{codmaquineta}/{codmaquinetalote}`). Ele
  traz o resumo (Total, Informado e Diferença) e o detalhe por bandeira, com o NSU, a
  autorização e a venda.
- **A planilha "Agenda de Vendas" da Safra** do mesmo dia, em xlsx.
- **A foto do borderô** (o "Relatório de Vendas" que a maquininha imprime; está em "Foto do
  borderô" na tela). Ele traz quantidade e valor por modalidade e bandeira, sem venda a venda.

## 1. Cruzar a Safra com a tela, sem banco

Os anexos são dado de fora: copie-os para uma pasta nova e vazia do scratchpad e rode o script
daqui, com `-I`:

    python3 -I .claude/skills/diferenca-maquineta/cruza_safra.py <agenda.xlsx> <maquineta.pdf>

O script:
- acha sozinho o terminal da maquineta, pelo NSU (o xlsx traz o estabelecimento inteiro, todas
  as maquinetas); passe `--terminal` se ele não achar;
- casa cada venda pelo NSU e, se não houver NSU, pela autorização, sem diferenciar maiúscula
  (`R26779` = `r26779`);
- mostra os horários em Cuiabá. **A Safra usa o horário de Brasília**, uma hora a mais;
- casa pelo valor e pelo tipo, até 5 minutos de distância, a venda cuja autorização foi digitada
  errada no caixa (`dfpjh3` x `DFPJM3`), e mostra o par em "AUTORIZAÇÃO";
- lista o que está **só na Safra**, o que está **só no sistema**, os pares com autorização,
  valor, tipo ou bandeira diferente, e a conta.

Quem fecha a conta é o **borderô** (o Informado). Uma venda que está só no sistema pode estar
certa: a de "Outros" (R$ 42,81) não vinha no xlsx da Safra, mas estava no borderô.

**A planilha da Safra não traz todas as bandeiras.** Ficam de fora as que a Safra não liquida,
como a RedeCompras (cartão de compra/benefício). Se o sistema bate com a Safra e só o borderô
tem a mais, compare o **Resumo** do PDF com a **foto do borderô**, modalidade por modalidade e
bandeira por bandeira: a linha que só o borderô tem é a diferença (09/12: "REDECOMPRAS 001
R$ 33,57" dentro de Crédito à Vista). No sistema não há RedeCompras na lista de bandeiras: ela
entra como **Outros**. Sem NSU nem autorização, procure no banco pelo valor (SQL 1, em qualquer
maquineta).

## 2. Procurar em produção

Não temos acesso a produção: os SQLs vão para o Fábio rodar. Estão em `consultas.sql`.
Preencha os `{MARCADORES}` com os dados do cruzamento e teste a sintaxe no dev antes de
entregar (no dev eles voltam vazios):

    cat consultas_preenchidas.sql | docker exec -i mgdb-mgdb-1 psql -U mgsis -d mgsis

Entregue um ou dois por vez, na ordem, e leia o resultado antes do próximo:

| SQL | Pergunta | O que a resposta quer dizer |
|---|---|---|
| 1 | O pagamento está lançado? | `estado = 'C'` e `indevido = true`: alguém cancelou como "não passou". Em outra maquineta ou em outro lote: foi lançado no lugar errado. |
| 2 | A Saurus registrou? | `statuspedido` 3 sem pagamento: a cobrança integrada foi cancelada e o cartão passou fora da integração. `criacao` muito depois da `transacao`: a resposta não voltou ao caixa. `codnegocio` vazio: a cobrança foi solta da venda (`PdvNegocioPagamentoService::cancelarIntegrado`). |
| 3 | O que o caixa vendeu nesse horário? | Uma venda do mesmo valor paga em dinheiro ou PIX. |
| 4 | Quem cancelou e por quê? | `tipo` 23 = cancelado no caixa; `tipo` 4 = registro indevido na conferência. |
| 5 | O cliente pagou de novo? | Venda do mesmo valor e dos mesmos itens logo depois, em PIX ou dinheiro. |
| 6 | Quando o item entrou e saiu da venda? | Compare com o horário do cartão. |

A venda e o item excluído também aparecem na tela do negócio (negocios), em "Itens Excluídos".

## 3. Fechar

- **Os horários batem e o cliente não pagou de novo:** a venda está errada, o dinheiro está certo.
  Quem corrige é ele, relançando a venda. Entregue os dados do cartão numa tabela: maquineta e
  terminal, data e hora em Cuiabá, valor bruto e líquido, bandeira, modalidade, NSU, autorização,
  final do cartão e captura.
- **O cartão passou nesta maquineta, mas o pagamento está lançado em outra:** o dinheiro está
  certo e as duas maquinetas estão erradas (a outra tem a mais). Quem corrige é ele, relançando
  o pagamento na maquineta do borderô, com a bandeira do borderô (ou Outros, se não houver na
  lista) e a mesma autorização. Entregue o pagamento (codpagamento), a venda, a maquineta onde
  está e a do borderô, a autorização e o valor.
- **O cliente pagou de novo:** há dinheiro para devolver ao cliente. Não é para relançar.
- **Só no sistema e não está no borderô:** o cartão não passou, e o pagamento sobrou no sistema.

Não proponha corrigir nada por conta própria nem abrir task. Diga o que achou e deixe a decisão
com ele.

## O caso de 07/11/2026

| Hora (Cuiabá) | O que aconteceu |
|---|---|
| 09:37:57 | O envelope de 7,99 entra na venda #04667593 (mari.bot, Botânico Caixa 04) |
| 09:38:04 | O cartão passa 7,99 no Charlie; a resposta não volta ao caixa |
| 10:49:29 | A operadora tira o envelope da venda |
| 11:22:08 | A consulta da Saurus traz o pagamento para a venda |
| 11:22:23 | Ela cancela o pagamento como indevido, e ele sai do lote |

A diferença na tela era exatamente o valor desse cartão. Ele relançou a venda manualmente.

## O caso de 09/12/2026

Sistema e Safra batiam (91 vendas, R$ 4.075,36); o borderô tinha 92 e R$ 4.108,93.

| Hora (Cuiabá) | O que aconteceu |
|---|---|
| 13:43:52 | O caderno de R$ 32,99 sai da venda #04707504 (bruna.maia, Botânico Caixa 02), que cai para R$ 33,57 |
| perto das 13:44 | A cobrança integrada no POS BOT Alfa é cancelada; o cartão RedeCompras passa no BOT Alfa fora da integração |
| 13:44:55 | O pagamento de 33,57 entra digitado, autorização 251849, na maquineta **MultVale Site**, e a venda fecha |

A foto do borderô mostrou "REDECOMPRAS 001 R$ 33,57", que a planilha da Safra não traz; o SQL 1,
pelo valor, achou o pagamento na MultVale Site. Ele relançou como Cartão Crédito, bandeira
Outros, no BOT Alfa, e corrigiu as três autorizações digitadas erradas que o cruzamento apontou.
