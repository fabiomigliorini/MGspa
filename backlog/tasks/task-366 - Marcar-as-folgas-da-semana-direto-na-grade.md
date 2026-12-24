---
id: TASK-366
title: Marcar as folgas da semana direto na grade
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 17:17'
updated_date: '2026-12-24 21:43'
labels:
  - pessoas
dependencies: []
priority: high
type: feature
ordinal: 372000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 23/12/2026: as Unidades montam as folgas da equipe sem olhar os grupos de rodízio, e hoje marcar folga no sistema é um caminho por pessoa e por dia (semana → célula → janela do dia → Folga → confirma).

Decidido em 23/12/2026:
- Os grupos de rodízio ficam como sugestão: o "Montar rascunho" continua sugerindo pela fila e o gerente/RH corrige na grade. A fila da semana seguinte já parte das folgas realmente marcadas na anterior, trocas incluídas (EscalaMontagemService), então o que o gerente corrige alimenta a sugestão.
- Modo "Marcar folgas" na tela da semana (pessoas/src/pages/escala/EscalaSemana.vue). Prévia aprovada: botão redondo event_busy no cabeçalho da Unidade, antes do +, azul quando ligado; faixa azul "Marcando folgas: toque no dia para trocar Trabalha ↔ Folga. Domingo, feriado e afastamento continuam na janela do dia." com o botão Concluir. Desligado, a célula abre a janela do dia como antes.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Botão Marcar folgas no cabeçalho da Unidade da semana, só para quem pode editar, liga e desliga o modo; a faixa diz o que o toque faz e o Concluir desliga
- [x] #2 Com o modo ligado, o toque na célula de segunda a sábado troca Trabalha ↔ Folga na hora, sem abrir janela; Trabalha volta com o horário padrão do colaborador naquele dia da semana
- [x] #3 Domingo, feriado e afastamento não trocam com o toque: continuam na janela do dia
- [x] #4 Na semana publicada, a troca grava como na janela do dia, sem pedir ciente novo (desde a TASK-339 o colaborador vê a escala ao vivo)
- [x] #5 Nome do colaborador na semana abre a escala do colaborador no período, não a pessoa (o diarista sem cadastro de colaborador continua na pessoa)
<!-- AC:END -->
