---
id: TASK-359
title: Sincronizar manda ao relógio colaborador que não bate nele
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-22 17:49'
updated_date: '2026-12-22 21:12'
labels:
  - pessoas
dependencies: []
priority: medium
type: feature
ordinal: 365000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
O Sincronizar da tela Relógios de Ponto (TASK-358) manda todo colaborador ativo que bate ponto para os três relógios da cidade (Depósito, Botânico, Imperial), inclusive quem trabalha na fazenda, a 100 km, e nunca bate neles. A filial não serve para separar: é o CNPJ (59 dos 100 ativos são da filial Depósito, trabalhando em várias lojas). Decidido com o Fábio em 22/12: amarração unidade de negócio × relógio no cadastro do relógio e colaborador × relógio gravada no cadastro do colaborador. Quando a pessoa entra numa unidade (setor do período), entram sozinhos os relógios da unidade; sai sozinho só no desligamento; o RH inclui e tira à mão quem quiser. O Sincronizar continua sem excluir ficha do relógio.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Cadastro do relógio com as unidades que batem nele, começando com Depósito (Depósito e Administrativo), Botânico (Botânico e Sinopel) e Imperial (Imperial)
- [x] #2 Cadastro do colaborador com os relógios em que ele bate: o RH inclui e tira à mão, e o card da pessoa mostra
- [x] #3 A lista começa com os relógios da unidade do setor de cada colaborador no período atual
- [x] #4 Quando o setor do colaborador no período passa para outra unidade, entram os relógios da unidade nova; os que ele já tinha ficam
- [x] #5 Colaborador desligado sai de todos os relógios da lista
- [x] #6 O Sincronizar manda cada um só aos relógios dele; quem bate ponto sem relógio não aparece
- [x] #7 No card de cada relógio, um botão abre a janela com todos os colaboradores ativos, um card por unidade (marca e desmarca a unidade inteira), e o Salvar grava quem bate no relógio
- [x] #8 A janela Sincronizar abre do cabeçalho (todos os relógios da rede) ou do card do relógio (só ele); cada relógio lê sozinho, com o seu erro, e lista em ordem alfabética o que não bate entre os amarrados e as fichas, cada problema com o botão que o resolve (cadastrar, tirar a amarração, gravar o padrão, trazer, atualizar no relógio, amarrar, excluir do relógio)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Feito em 22/12. Banco: api/database/relogio_ponto_amarracao.sql (tblrelogiopontounidadenegocio e tblcolaboradorrelogioponto, com a carga; já rodou no dev). As unidades vão pelo código da unidade, igual no dev e na produção (os códigos dos relógios mudam; na produção o relógio do Depósito está na unidade Administrativo). Servidor: RelogioPontoAmarracaoService; a entrada na unidade é o evento do PeriodoColaborador (incluir no período, mudar o setor, copiar o período), comparando com a unidade de antes da linha ou do período anterior; com a rescisão gravada não ganha relógio e sai de todos (ColaboradorService). O Sincronizar procura PIS e Número Ponto em todos os relógios, mas troca o PIS e manda só nos relógios da pessoa; sem relógio, "Sem relógio no cadastro" (quem tem rescisão nem aparece). Telas: "Unidades que batem aqui" no cadastro do relógio (MgSelectUnidadeNegocio ganhou multiple), "Relógios de ponto" no card do colaborador e "Relógios em que bate ponto" no formulário (MgSelectRelogioPonto novo, GET v1/select/relogio-ponto). Testado: 28 casos do servidor numa transação desfeita (relógios só lidos), as telas com as gravações bloqueadas. No dev: 45 amarrados; sem relógio só André Maggi, Centro, Renascer, Casa Paineiras e 3 sem setor no período.
<!-- SECTION:NOTES:END -->
