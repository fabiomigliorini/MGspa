---
id: TASK-276
title: >-
  Caixa que troca de loja depende do suporte para poder mexer nos caixas da loja
  nova
status: To Do
assignee: []
created_date: '2026-11-16 19:55'
updated_date: '2026-12-22 20:51'
labels:
  - contas
dependencies: []
priority: high
type: feature
ordinal: 289000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido de 16/11/2026: os caixas trocam de filial com frequência e cada troca vira chamado de suporte. Precisa de um jeito simples de fazer essa troca.

A permissão no dinheiro é a lista de usuários de cada portador (tblportadorusuario: depositante, operador e gestor; PortadorAutorizador), mantida à mão no cadeado de cada portador (TASK-222). O PDV também depende dela: o caixa precisa do papel na gaveta. Quem muda de loja tem que entrar em cada portador da loja nova e sair dos da antiga, um por um.

A permissão por grupo e filial existiu e saiu na TASK-39. Relacionada: TASK-99 (mostrar, no cadastro do usuário, os papéis dele nos portadores).

Reforço do Fábio em 21/12/2026: o colaborador ora opera um caixa, ora outro (Botânico Caixa 04, Botânico Caixa 03), e todo dia alguém tira o papel dele num portador e põe no outro. Na sangria para o cofre, é preciso habilitar o caixa como depositante no destino ou dar ao gerente papel no Troco. E, com a FDF nas máquinas das cópias, o gerente da loja não vê como pendentes as maquinetas da FDF que ficam na loja dele: o painel separa por filial, e a FDF tem uma filial só (201) para todas as lojas.

Decisões de 21/12/2026 (Fábio):
1. Gaveta livre no PDV: pelo negocios, a gaveta do PDV (tblpdv.codportador) não pede papel do usuário; quem libera é o dispositivo (X-Pdv). Volta o PortadorAutorizador::livre(), que saiu em 09/10/2026 e hoje devolve null. Pelo contas, continua valendo o papel.
2. Fluxo de dinheiro: cada portador em espécie tem, no cadastro, a lista dos destinos para onde pode mandar dinheiro, com sentido (A → B não dá B → A). Amarra portador com portador, nunca usuário com portador. A transferência em espécie só vai para um destino da lista, no negocios e no contas, e o destino da lista não pede depositante. No contas, a origem continua pedindo operador.
   Tabela do Fábio (22/12/2026), que o SQL usa para preencher a lista:
   - gaveta → Caixa Central e Troco da loja dela; gaveta ↔ as outras gavetas da loja;
   - Troco → as gavetas da loja dele; Troco ↔ todos os outros Trocos, de todas as lojas (inclui o Troco Financeiro);
   - Caixa Central ↔ Troco da loja; Caixa Central → gavetas da loja; Caixa Central → Caixa Financeiro; Caixa Central → bancos da filial dele ou da Matriz (Bb Matriz e Sicredi MIG; o Brad Matriz, sem filial e sem movimento em 90 dias, fica de fora).
   Ficaram de fora, mesmo tendo acontecido desde outubro: Caixa Financeiro → Central ou Troco de loja (2), gaveta ou Troco → Caixa Financeiro (2), Caixa Central Botânico → Troco Centro (1). Caixa Financeiro, Caixa Cobrança, Acerto Folha e Caixa Arquitetura não mandam para ninguém por transferência.
3. Confirmação: a transferência lançada pelo caixa no PDV fica a confirmar até o gestor do outro lado, o que não é a gaveta do PDV, confirmar (sangria: o gestor do destino; reforço: o gestor do Troco ou do Central de origem; de gaveta para gaveta: o gestor da outra gaveta). Lançada por quem já é gestor desse lado (o gerente no Troco), nasce confirmada.
4. Consulta no contas, sem papel: Financeiro e Administrador veem todos os portadores; o Gerente, os da filial em que é Gerente (a regra do painel, ConferenciaAutorizador). Mexer continua pedindo o papel.
5. O painel continua por filial. A maquineta aparece no painel e na lista de Maquinetas da filial do cadastro e também na loja de cada PDV ligado a ela (tblpdv.codmaquineta). Para o painel, a loja do PDV vem do setor dele (tblpdv.codsetor → tblsetor.codunidadenegocio → tblunidadenegocio.codfilial), não do local de estoque: nos PDVs das cópias o local é o 'Fdf', da filial FDF. Exemplo: a FDF Alfa, filial FDF, num PDV do Centro, aparece na FDF e no Centro, e o gerente do Centro a confere.

Considerado e descartado: amarrar portador e maquineta à unidade de negócio (tblunidadenegocio). Fica por filial, com a maquineta achada pelo PDV.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Decidido o jeito simples de trocar o caixa de loja: quem faz e em que tela
- [ ] #2 Trocar um caixa de loja é uma ação só, sem editar a lista portador por portador
- [ ] #3 Pelo negocios, abrir, lançar, receber, transferir, contar e fechar a gaveta do PDV não pedem papel no portador
- [ ] #4 Portador em espécie tem, no cadastro, a lista dos destinos para onde pode mandar dinheiro, preenchida de início pela tabela do Fábio
- [ ] #5 Transferência em espécie só vai para portador da lista, no negocios e no contas, sem pedir depositante no destino
- [ ] #6 Transferência lançada no PDV fica a confirmar pelo gestor do outro lado (destino na sangria, Troco no reforço); lançada por quem já é gestor desse lado nasce confirmada
- [ ] #7 No contas, Financeiro e Administrador consultam todos os portadores e o Gerente os da filial dele, sem papel; mexer continua pedindo o papel
- [ ] #8 Maquineta ligada a PDV aparece no painel e na lista de Maquinetas da loja do PDV (pelo setor do PDV), além da filial dela, e o gerente dessa loja confere
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
21/12/2026 — Modelo conferido contra a produção (claude_ro):
- Transferências desde 13/10: 2.488, todas entre portadores em espécie; 47 pares (65 com sentido) cobrem tudo, então a lista de destinos é viável. Inclui gaveta↔gaveta da mesma loja (12), Central → Caixa Financeiro (52) e Troco ↔ Troco de outra loja (11).
- Sangria gaveta → Central: 704 lançadas por caixa operador na gaveta e depositante no Central, confirmadas pelo gestor em 0,8 h em média; é o caso que o depositante obriga a amarrar.
- Reforço Troco → gaveta: 131, todos lançados pelo gerente (gestor dos dois lados), nascidos confirmados.
- Dinheiro recebido no PDV, últimos 30 dias: 5.779 pagamentos, 100% na gaveta do próprio PDV (tblpdv.codportador). O PC Reserva divide a gaveta com o Botânico Caixa 03.
- Abertura e fechamento das gavetas, últimos 30 dias: 307 e 274 feitos por gestor (gerente).
- Todo gestor de portador em espécie é Gerente da filial do portador ou Financeiro/Administrador; os 9 gerentes também são Gerente na filial FDF.
- PDVs das cópias (Xerox, Tablet Xerox Centro): local de estoque 'Fdf' (filial FDF), sem gaveta, setor 'Cópias <loja>' com a unidade da loja. As maquinetas da FDF estão ligadas a eles. Daí a loja pelo setor.
- PIX pela chave no PDV: 2 em 30 dias (QR: 9.003); continua pedindo papel, sem impacto.

22/12/2026 — Tabela do fluxo passada no histórico da produção (transferências desde 13/10): cobre 1.153 das 1.167 efetivadas. Das 14 de fora, o Fábio incluiu gaveta ↔ gaveta da mesma loja (6) e Caixa Central → gaveta da mesma loja (3); as outras 5 ficam de fora. Central → banco nunca aconteceu: hoje o depósito sai do Caixa Financeiro como pagamento, não como transferência.
<!-- SECTION:NOTES:END -->
