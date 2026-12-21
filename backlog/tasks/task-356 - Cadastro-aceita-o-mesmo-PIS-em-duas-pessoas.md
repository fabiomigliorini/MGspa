---
id: TASK-356
title: Cadastro aceita o mesmo PIS em duas pessoas
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-21 16:33'
updated_date: '2026-12-21 16:50'
labels:
  - pessoas
dependencies: []
priority: low
type: bug
ordinal: 362000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Em 15/12/2026 o cadastro da Luiza Rizzi Minatto (tblpessoa 26867) ficou com o PIS da Isabela Dos Santos Carvalho (26719), 220.19525.60-6. As batidas da Luiza no relógio (PIS 269.11595.47-7) ficaram sem colaborador, com o aviso "PIS sem colaborador", e as da Isabela caíram no ponto da Luiza: com o PIS repetido, o dono da batida é o colaborador mais novo (ORDER BY codcolaborador DESC em PontoBatidaService::colaboradorDaBatida, RelogioPontoService::diasDasBatidas e PontoDiaService::ligarBatidas). Corrigido à mão em 21/12/2026: o RH arrumou o PIS e as batidas de 16 a 21/12 foram religadas e os dias regravados.

O tblpessoa.pispasep não tem índice único e nem o PessoaService nem a tela (CardDetalhesPessoa.vue, MgInput com máscara) conferem o dígito verificador.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 O cadastro recusa o PIS que já está em outra pessoa, dizendo de quem é
- [x] #2 O cadastro recusa o PIS com dígito verificador errado
- [x] #3 Ao abrir outra pessoa, a tela não mostra nem deixa editar a pessoa aberta antes
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Backend: PessoaService::conferePis, chamado no update sempre que o PIS vem no salvamento (decisão de 21/12: confere todo salvamento, não só quando o PIS muda; quem não é do RH não manda o PIS e não passa pela conferência). Recusa com 422 em errors.pispasep: dígito errado (pisValido no MgHelpers, módulo 11 com pesos 3,2,9,8,7,6,5,4,3,2) ou PIS em outra tblpessoa, com o nome e o código dela.

Tela: CardDetalhesPessoa.vue, :rules no campo PIS/PASEP com isPisValido de @components/validador; o PIS gravado entra no formulário com os zeros à esquerda (padStart 11).

No dev (cópia de julho) não há PIS repetido; 3 estão com o dígito errado e passam a ter o salvamento dos detalhes recusado até o RH corrigir: 25198, 26088 e 20736 (inativa).

Achado no teste (21/12): a tela da pessoa mostrava a pessoa aberta antes até o GET da nova voltar; Editar + Salvar nesse intervalo gravava os dados da anterior na nova (causa possível do PIS da Isabela na Luiza). Causa: pessoas/src/stores/pessoa.js usava `paths`, que o pinia-plugin-persistedstate 4 ignora, e o store inteiro (com o `item`) ia para o localStorage. Trocado por `pick`, e o PessoaView limpa o `item` quando abre outra pessoa (cobre a troca dentro do app). O negocios/src/stores/mercos.js tem o mesmo `paths` (outro app, não mexido).

Testado em 21/12: API com rollback (dígito errado, repetido com e sem pontuação, o próprio PIS, PIS gravado errado, não-RH, PIS livre, apagar) e tela no headless (regra do campo, recusa do servidor dizendo de quem é, abrir pelo endereço e trocar dentro do app sem aparecer a anterior).

Índice único (pedido em 21/12): api/database/pessoa_pispasep_unico.sql troca o ix_tblpessoa_pispasep por uk_tblpessoa_pispasep (UNIQUE, WHERE pispasep IS NOT NULL), numa transação; já rodou no dev.
<!-- SECTION:NOTES:END -->
