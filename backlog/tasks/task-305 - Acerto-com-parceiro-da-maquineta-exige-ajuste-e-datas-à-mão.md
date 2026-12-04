---
id: TASK-305
title: Acerto com parceiro da maquineta exige ajuste e datas à mão
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-04 01:13'
updated_date: '2026-12-04 15:01'
labels:
  - contas
dependencies: []
priority: high
type: feature
ordinal: 316000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Conta corrente da maquineta de parceiro (contas → Itens do Caixa → maquineta). Decidido com o Fábio em 03/12/2026.

Sintomas: a conta corrente anda por semana fixa (domingo a sábado, CaixaItemContaService::periodo), mas a Rede Flex fecha duas vezes por semana (domingo e quarta, boleto na segunda e na quinta) e a Bilhete Agora não tem dia fixo (fica em aberto até o acerto); o período vai digitado na observação do título ('26/11 a 29/11', '12/11/26 até 25/12'). O Gerar título e o Ajuste abrem com a data de agora: na quinta o título do período de quarta cai no período seguinte, e o ajuste lançado com a tela em outubro foi gravado em 01/12. O valor sugerido é o saldo de hoje (pega borderô do dia seguinte ao fechamento). A comissão do parceiro (~2,9%) é lançada como ajuste à mão a cada fechamento. Data errada em ajuste/título só se corrige cancelando e lançando de novo.

Decisões:
- Período sem status (aberto/fechado): só cortes. Botões Dividir numa data (régua) e Juntar ao anterior, como no PeriodoCabecalho do portador. Fechar período = Dividir. Corte na data errada = Juntar e Dividir de novo. O corte grava o saldo, recalculado quando algo muda antes dele.
- Título e ajuste entram no período da tela: data sugerida = fim do período da tela (agora, se for o período atual).
- Gerar título: Valor (autofocus, sugere o saldo no fim do período da tela), Comissão % e Comissão R$ (um recalcula o outro), valor do título = valor − comissão (só mostra), Vencimento, Data, Observação por último. Valor e comissão gravados no mesmo lançamento (tblcaixaitemacerto); débito cheio na conta, nenhum ajuste lançado.
- Vencimento sugerido = data do título + prazo em dias do cadastro; no passado é aceito com aviso (é o boleto que o fornecedor mandou; recusar obriga a registrar vencimento errado).
- Cadastro da maquineta ganha % de comissão e prazo de vencimento (dias).
- Ajuste: Valor (autofocus), Aumenta/Diminui, Data, Motivo por último.
- Botão de data na linha do ajuste e do título, mesmo com título pago; a data do título a pagar muda junto.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Período da conta corrente por cortes, sem status: Dividir numa data (régua) e Juntar ao anterior; o corte grava o saldo e ele é recalculado quando algo muda antes do corte
- [x] #2 Gerar título e Ajuste lançados no período da tela, com a data sugerida no fim dele (agora, no período atual)
- [x] #3 Gerar título sugere o saldo no fim do período da tela e tem comissão em % e R$ (um recalcula o outro); o título sai pelo valor menos a comissão, valor e comissão gravados no mesmo lançamento, sem ajuste
- [x] #4 Vencimento sugerido = data do título + prazo do cadastro; vencimento no passado aceito com aviso
- [x] #5 Cadastro da maquineta com % de comissão e prazo de vencimento em dias, sugeridos no Gerar título
- [x] #6 Ordem dos campos: Valor primeiro com autofocus; Observação (título) e Motivo (ajuste) por último
- [x] #7 Botão para alterar a data do ajuste e do título na linha, mesmo com título pago; a data do título a pagar muda junto
- [x] #8 Corte em SQL no go-live na data de cada título já gerado e não cancelado
- [x] #9 Navegação da conta corrente igual à do portador: abas Ano → Mês → Período, com endereço por período
- [x] #10 Gerar título com campo Outros (R$, positivo aumenta o título, negativo desconta) e descrição obrigatória quando preenchido; título = valor − comissão + outros; tudo gravado no lançamento e mostrado na linha
- [x] #11 Gerar título no período em aberto pergunta se encerra o período antes; Sim abre o Dividir com o corte sugerido (hoje 00:00:00 ou o último lançamento, o mais novo) e depois o Gerar título no período encerrado; Não aborta
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Gaps resolvidos com o Fábio (03/12/2026):
1. Base da comissão = o campo Valor do diálogo (o que estiver digitado; sugere o saldo do período).
2. Lançamento com a mesma data e hora do corte fica no período de antes (o corte é o fim do período, inclusive).
3. Go-live: SQL cria um corte na data de cada título já gerado (não cancelado), com o saldo calculado.
4. Corrigir a data do título muda o número junto (a data nova, com sufixo se repetir).
5. Navegação igual à do portador: abas Ano → Mês → Período (a aba mostra o fim ou 'aberto'), endereço por período; setas, Semana, Mês e Personalizado saem.
6. Todo caminho que mexe na conta recalcula os cortes: borderô lançado/cancelado/data trocada no caixa, título, ajuste, data corrigida, dividir e juntar; o botão Recalcular continua.
7. O ajuste '+1,08 taxa rede flex' da André Maggi é lixo da base de teste: comissão sempre desconta.
8. Vencimento no passado: o TituloService não recusa; só o CaixaItemContaService::gerarTitulo (abort 'O vencimento não pode ser no passado') precisa sair, trocado por aviso no diálogo.

Campo Outros no Gerar título (03/12/2026): taxa de fechamento que o parceiro cobra quando o valor é baixo, ou outro acerto pontual. Valor em R$ com sinal (positivo aumenta o título, negativo desconta), sem % e sem padrão no cadastro; descrição obrigatória quando preenchido. Título = valor − comissão + outros. Valor, comissão, outros e a descrição gravados no lançamento do título (tblcaixaitemacerto) e mostrados na linha da conta corrente. Débito na conta continua o valor cheio.

Mais decisões (03/12/2026):
- Rede Flex manda um boleto só para Centro e Botânico: continua um título por maquineta, pagos juntos numa liquidação. Nada muda.
- Gerar título com a tela no período em aberto pergunta 'Encerrar o período antes de gerar o título?'. Não: aborta. Sim: abre o mesmo diálogo do Dividir (régua), com o corte sugerido em hoje 00:00:00 ou no último lançamento, o que for mais novo, editável; ao dividir, o Gerar título abre no período encerrado. Automação pedida pelo Fábio.
- Vencimento sugerido em sábado, domingo ou feriado fica como deu (sem passar para dia útil); a pessoa troca à mão.

Implementado em 03/12/2026 (sem commit):
- SQL do go-live: api/database/caixa_item_corte.sql (tblcaixaitemcorte; comissao/prazo em tblcaixaitem; comissao/outros/outrosdescricao em tblcaixaitemacerto; um corte em cada título não cancelado). Rodado no dev; idempotente.
- Backend: CaixaItemContaService (periodos, extrato por corte, dividir, juntar, recalcularCortes chamado pelo CaixaItemService::recalcularSaldo, gerarTitulo com comissão/outros e sem recusar vencimento passado, alterarData com auditoria e número do título junto); rotas POST caixa-item/{id}/conta/corte, DELETE caixa-item-corte/{id}, POST caixa-item-acerto/{id}/data; a conta recebe ?corte=.
- Front (contas): CaixaItemContaCorrente com abas Ano→Mês→Período e rota caixa-item/:id/:corte?, Dividir (régua), Juntar, data na linha (AlterarDataDialog), encerrar antes do título; Gerar título e Ajuste na ordem nova; cadastro com comissão e prazo. doc-4 atualizado.
- Testado: API ponta a ponta em transação revertida e a tela no Chrome headless do dev (fabio). Achados e corrigidos no teste: aba do período em aberto não ficava ativa (rota com parâmetro opcional vazio: aba usa o caminho); o diálogo do título fechava sozinho depois de encerrar o período (troca de rota fecha diálogo: navega antes de abrir).

04/12/2026, depois do primeiro commit: o Gerar título com os valores na coluna da direita, como uma conta (valor − comissão ± outros = título); lápis na linha do ajuste para corrigir o motivo (POST caixa-item-acerto/{id}/motivo).

04/12/2026: data e motivo num Editar só (lápis na linha, o AlterarDataDialog do portador com com-observacoes no ajuste; PUT caixa-item-acerto/{id}, como o PUT portador-movimento/{id} da TASK-248). Timeline sem o "De … a …": o Saldo inicial e o Saldo final são itens da timeline, com a hora, no dia deles (o inicial no corte anterior, o final no corte; no em aberto, agora).
<!-- SECTION:NOTES:END -->
