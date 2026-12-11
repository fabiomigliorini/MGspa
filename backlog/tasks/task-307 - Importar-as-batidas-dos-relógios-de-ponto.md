---
id: TASK-307
title: Importar as batidas dos relógios de ponto
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-11 01:04'
updated_date: '2026-12-11 02:11'
labels:
  - pessoas
dependencies: []
priority: medium
type: feature
ordinal: 318000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Baixar as batidas (AFD da Portaria 1510) dos relógios Henry SuperFácil das lojas e mostrar o que veio, cruzando com o colaborador pelo PIS. Importação mínima, só para conferir a escala contra o ponto; melhorar depois. Fase 4 do doc-10 (escala de folgas).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Cadastro dos relógios de ponto (nome, unidade, modelo, endereço, usuário e senha)
- [x] #2 Driver do Henry SuperFácil: baixar as batidas pela web do relógio (por data na primeira vez, depois pelo NSR)
- [x] #3 Gravar as batidas sem duplicar (relógio + NSR)
- [x] #4 Ver as batidas do dia por pessoa, cruzadas pelo PIS, e os PIS sem colaborador
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementado em 10/12, na árvore, sem commit.

Banco: api/database/relogioponto.sql (já rodou no dev). tblrelogioponto (senha com cast encrypted, hidden) e tblbatida (unique relógio + NSR; colaborador sai do PIS na consulta).

Backend em api/app/Mg/Ponto: RelogioPonto, RelogioPontoRequest, RelogioPontoResource, HenrySuperFacil (driver por socket: login pgCode=7, download pgCode=8 opType=5 lblId=2 por data, logout), RelogioPontoService (baixar fora da transação, gravar com INSERT ON CONFLICT DO NOTHING, dia() cruzando PIS → tblpessoa.pispasep → tblcolaborador e tblescaladia), RelogioPontoController (só o grupo Recursos Humanos). Rotas em v1/relogio-ponto: GET dia/{data}, POST /, PUT {cod}, POST {cod}/importacao.

Frontend pessoas: stores/relogioPonto.js (importação com timeout de 5 min), components/relogioponto/DialogRelogioPonto.vue e DialogImportarBatidas.vue, pages/relogioponto/RelogioPontoDia.vue, rota relogioPontoDia (/relogio-ponto/:data), menu Recursos Humanos > Relógios de Ponto.

Conferido: o driver baixou do 192.168.1.60 as batidas de 09 e 10/12 (70 batidas, 9 PIS, último NSR 90981) sem gravar no banco; a consulta do dia roda no dev.

Como testar: pessoas > Recursos Humanos > Relógios de Ponto. + Novo relógio: Depósito, unidade Depósito, Henry SuperFácil, 192.168.1.60, usuário e senha do relógio. Importar batidas (nuvem) a partir de 01/12. Ver o dia: pessoas com as batidas, a escala ao lado, PIS sem colaborador em laranja, folga com batida em vermelho. Importar de novo: as novas devem vir 0. Repetir com 192.168.2.60 e 192.168.4.60.

Fica para depois (doc-10): importação agendada, confirmar a folga pela batida, batida nas telas da escala, nome do PIS sem colaborador, inativar relógio.

Testado em 10/12 (pedido do Fábio): API ponta a ponta (cadastro, senha errada, relógio fora da rede, importar de novo sem duplicar, permissões) e tela (cadastrar, importar 106 batidas do 192.168.1.60, ver o dia, alterar sem trocar a senha). Corrigido: data inválida no endereço do dia dava erro 500, agora recusa com 422. Dados de teste apagados do dev.
<!-- SECTION:NOTES:END -->
