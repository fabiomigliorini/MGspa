---
id: TASK-380
title: Relatório do contador só sai com o ponto do período fechado
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-28 20:23'
updated_date: '2026-12-28 20:28'
labels:
  - pessoas
dependencies: []
priority: high
type: enhancement
ordinal: 386000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 28/12/2026: o RH precisa mandar à contabilidade os totais do período por filial do registro, colaboradores em ordem alfabética, uma coluna por total. O Relatório do contador (pessoas, tela do mês da escala, botão ao lado do dos espelhos) já faz isso, mas só libera com o ponto do período fechado. Decisão: liberar com o ponto aberto e marcar no relatório os colaboradores que ainda não estão com o ponto fechado.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Relatório do contador sai com o ponto do período aberto
- [x] #2 No relatório, quem ainda não está com o ponto fechado aparece marcado
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
28/12/2026: PontoRelatorioService::filiais e ::contador saem também com o ponto aberto. Fechado continua do gravado (colaboradoresGravados, filial de quando fechou); aberto usa os de agora (PontoService::colaboradores), os mesmos da tela do mês. Cada linha leva 'aberto' = fechadoate do colaborador antes do fim do período (a mesma conta do 'fechado' do PontoVisaoService::periodoTodos); o PDF (ponto/relatorio-contador.blade.php) põe '· ponto aberto' em laranja depois do nome e a explicação na nota do pé. Na tela (EscalaMes.vue) o botão Relatório do contador não fica mais apagado, e o diálogo de reabrir perdeu a frase 'O relatório do contador sai de novo depois de fechar'.

Teste: pessoas /escala/1/16 (dezembro, ponto aberto) → botão Relatório do contador (ao lado do dos espelhos) → escolher a filial. No dev saíram Depósito 47, Botânico 3, FDF 20, Fazenda 1 e Renascer 9; FDF com todos marcados; no Depósito, Edi Serlene e Maria Gilsilene (ponto fechado) sem a marca.

28/12/2026: o AEJ usa a mesma janela de filiais (DialogFilialPonto → filiais) e passou a sair também com o ponto aberto; o Fábio decidiu deixar assim (o PontoAejService já tratava o período aberto com os colaboradores de agora).
<!-- SECTION:NOTES:END -->
