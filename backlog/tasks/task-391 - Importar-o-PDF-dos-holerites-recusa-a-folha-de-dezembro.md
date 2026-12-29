---
id: TASK-391
title: Importar o PDF dos holerites recusa a folha de dezembro
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 21:03'
updated_date: '2026-12-29 21:19'
labels:
  - pessoas
dependencies: []
priority: high
type: bug
ordinal: 397000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Na tela do lote da folha (pessoas, /folha-pagamento/novo), o PDF dos holerites de dezembro/2026 do escritório (FDF e Fazenda) é recusado com "Este PDF não está no formato do holerite do escritório".

Causa: o formulário é o mesmo, mas o rótulo "Valor Líquido" agora vem partido em dois textos no PDF ("Va" + "lor Líquido"), nas 62 vias dos dois PDFs. O FolhaPagamentoPdfService::lerHolerite só reconhecia o rótulo inteiro, não achava o líquido e descartava todos os holerites.

Origem: PDFs Recibo_de_Pagamento (FDF, 23 holerites, R$ 49.144,10) e Recibo_de_Pagamento_2 (Fazenda, 8 holerites, R$ 22.274,38), enviados em 29/12/2026.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 O PDF de dezembro da FDF e o da Fazenda importam todos os holerites com o líquido certo
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Correção: FolhaPagamentoPdfService::lerHolerite reconhece o rótulo do líquido pelo pedaço que termina em "Líquido" (str_ends_with), em vez do texto inteiro "Valor Líquido".

Conferido no dev com importarPdf (só lê): FDF (201) 23 holerites, R$ 49.144,10, 21 casados (Diogo e Fernanda, do pró-labore, sem colaborador no cadastro); Fazenda (402) 8 holerites, R$ 22.274,38, todos casados.

Testes (29/12, a pedido):
- API (rota importar-pdf como fabio, transação desfeita): FDF na FDF 23 holerites R$ 49.144,10; Fazenda na 402 8 holerites R$ 22.274,38 com o aviso de PDF sem CNPJ; FDF na filial errada recusa pelo CNPJ; PDF válido que não é holerite (com o texto "Valor Líquido") recusa; gravar o lote da FDF grava as 21 linhas com o valor do PDF e o título no total.
- Líquido conferido nas 62 vias: igual a total de vencimentos menos total de descontos, centavo a centavo.
- Tela (headless, pessoas-dev): os mesmos totais e a observação "Dezembro de 2026"; importar o mesmo PDF de novo não dobra valor nem anexo.
- Produção (só leitura): FDF casa 21 de 23 (Diogo e Fernanda, do pró-labore, não são colaboradores da FDF); Fazenda casa os 8, 4 com código do cadastro diferente do PDF (Corrigir código).

<!-- SECTION:NOTES:END -->
