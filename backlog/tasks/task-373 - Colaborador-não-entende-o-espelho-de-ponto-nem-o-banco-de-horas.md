---
id: TASK-373
title: Colaborador não entende o espelho de ponto nem o banco de horas
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 22:29'
updated_date: '2026-12-26 10:44'
labels:
  - pessoas
dependencies: []
priority: high
type: enhancement
ordinal: 379000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
O cartão ponto impresso do Secullum tem o que a contabilidade precisa, mas o colaborador não entende, principalmente o banco de horas. O espelho do MGspa (PontoEspelhoService + ponto/espelho.blade.php) passa a repetir o desenho da tela da escala (barra do dia com a escala em cinza claro e as batidas em cinza escuro), sem cores, sem textos de atraso, e com o extrato do banco de horas igual ao card da tela. Desenho aprovado pelo Fábio em 24/12/2026 depois de várias prévias, testado com 7 casos reais da produção (16/12 a 24/12 estendidos a 31 dias): todos cabem numa página A4 em pé.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Cabe numa página A4 em pé: cabeçalho, até 31 dias, totais, extrato do banco e assinaturas
- [x] #2 Cabeçalho com o título grande, empregador e colaborador em destaque e CNPJ/CPF, admissão e cargo na linha de baixo
- [x] #3 Card do período (período, jornada e horário padrão da semana) em cima da grade
- [x] #4 Grade do dia: barra com a escala em cinza claro e as batidas em cinza escuro com o horário escrito; folga, domingo, feriado e afastamento como barra inteira com o texto; sem linhas verticais das horas
- [x] #5 Batida lançada à mão com *, batida da madrugada seguinte com +1 e desconsiderada riscada na coluna Ocorrências
- [x] #6 Colunas Trab. (negrito), Banco e Ocorrências (o que saiu do padrão no dia: desconsideradas, hora extra, DSR, falta, atraso, abono, intervalo, interjornada, noturno), com linha Total no fim
- [x] #7 Coluna lateral com o card Totais do período (só o que não é zero; trabalhado e carga sempre) e o card Banco de horas (saldo anterior, um dia por linha, saldo final)
- [x] #8 Assinaturas do colaborador e do RH no rodapé; ciente eletrônico continua aparecendo quando assinado
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementado em PontoEspelhoService + ponto/espelho.blade.php + ponto/espelho-rodape.blade.php (novo).
- mPDF: duas colunas em float (div com borda dentro de td o mPDF desenha quebrada); a régua de cada dia é SVG em linha (décimos de mm); o text-anchor do SVG o mPDF mede errado, então a posição do texto é calculada.
- Assinaturas no rodapé (SetHTMLFooter por colaborador, margem de baixo 'stretch'); no PDF da unidade cada colaborador conta as páginas à parte (AddPage com resetpagenum). Com o ciente assinado, o desenho da assinatura vai em cima da linha do colaborador, com a data e o rosto.
- Régua das 7h às 18h, alargada pela escala e pelas batidas do período (até 24h); com mais de ~14h as horas do alto vão de duas em duas.
- Par curto: o horário cheio em 6pt, senão em 5pt, senão só a entrada; o que não coube escrito vai para Ocorrências (toda marcação aparece).
- Ocorrências em até duas linhas por dia, cada item inteiro (quebra só entre itens); se não couber, a coluna cresce até 44mm e a régua diminui, a não ser que isso deixe mais horas sem caber na barra.
- Mantidos da versão anterior nas Ocorrências: nome do feriado/domingo trabalhado, atestado de horas, diária, Paga/Folga e batida ímpar. Saiu a tabela Marcações tratadas (motivo/quem/quando), como decidido.
Teste: scratchpad render.php (dev, período 16, colaboradores 1, 26, 37, 52, 104, 199, 209, 314, 320, 325; estendidos a 31 dias e com casos sintéticos de incluída, desconsiderada, falta, madrugada, domingo pago, férias, atestado de horas e DSR): todos numa página.

Conferência legal (26/12): o art. 84 da Portaria 671 é coberto inteiro (CNO/CAEPF opcionais, item 47 das perguntas e respostas do MTE); o motivo da batida tratada a lei exige só no AEJ, que já leva; assinatura do espelho não é exigida (TST), as linhas ficam. Banco de horas: cláusula 20, F da CCT do comércio de Cuiabá e VG 2025/2026, coberta pelo card e pela coluna Banco. Decidido com o Fábio: o horário contratual é o padrão, escrito no card do período; a escala do dia que muda é horário excepcional e fica só na barra cinza. Fora do espelho, cadastro do RH: na produção, 17 de 79 que batem ponto estão sem horário padrão e 10 sem cargo.
<!-- SECTION:NOTES:END -->
