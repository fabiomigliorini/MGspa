---
id: TASK-276
title: >-
  Caixa que troca de loja depende do suporte para poder mexer nos caixas da loja
  nova
status: Done
assignee:
  - '@fabio'
created_date: '2026-11-16 19:55'
updated_date: '2026-12-28 20:29'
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
1. Gaveta livre no PDV: pelo negocios, a gaveta do PDV (tblpdv.codportador) não pede papel do usuário; quem libera é o dispositivo (X-Pdv). Volta o PortadorAutorizador::livre(), que saiu em 09/10/2026 e hoje devolve null. Pelo contas, continua valendo o papel. Livre é só a gaveta: receber título no PDV com cartão digitado, cheque ou vale continua pedindo depositante no portador da forma (22 dos 23 caixas já têm, não é rodízio).
2. Fluxo de dinheiro: cada portador em espécie tem, no cadastro, a lista dos destinos para onde pode mandar dinheiro, com sentido (A → B não dá B → A). Amarra portador com portador, nunca usuário com portador. Quem mantém a lista é o Financeiro, num botão no cabeçalho do detalhe do portador, ao lado do cadeado dos usuários: a janela segue a dos usuários (TASK-222), mexe só na tela e grava tudo no Salvar. A transferência em espécie só vai para um destino da lista, no negocios e no contas, e o destino da lista não pede depositante. Vale para todos, inclusive o Financeiro e a diferença lançada como transferência pela conciliação bancária (TASK-301); para o Caixa Financeiro depositar, o Financeiro cadastra os bancos na lista dele (27/12/2026). No contas, a origem continua pedindo operador.
   Tabela do Fábio (22/12/2026), que o SQL usa para preencher a lista:
   - gaveta → Caixa Central e Troco da loja dela; gaveta ↔ as outras gavetas da loja;
   - Troco → as gavetas da loja dele; Troco ↔ todos os outros Trocos, de todas as lojas (inclui o Troco Financeiro);
   - Caixa Central ↔ Troco da loja; Caixa Central → gavetas da loja; Caixa Central → Caixa Financeiro; Caixa Central → bancos da filial dele ou da Matriz (Bb Matriz e Sicredi MIG; o Brad Matriz, sem filial e sem movimento em 90 dias, fica de fora).
   Ficaram de fora, mesmo tendo acontecido desde outubro: Caixa Financeiro → Central ou Troco de loja (2), gaveta ou Troco → Caixa Financeiro (2), Caixa Central Botânico → Troco Centro (1). Caixa Financeiro, Caixa Cobrança, Acerto Folha e Caixa Arquitetura não mandam para ninguém por transferência.
3. Confirmação, a regra de hoje (27/12/2026): confirma o gestor do destino; se quem lança já é gestor do destino, nasce confirmada. Vale também para a transferência lançada pelo caixa no PDV: a sangria espera o gestor do Central ou do Troco; o reforço e a de gaveta para gaveta, o gestor da gaveta que recebe. Na produção, os gestores da gaveta, do Troco e do Central de cada loja são os mesmos gerentes. Substitui "o gestor do outro lado", que exigiria gravar no lançamento de qual PDV ele saiu.
4. Consulta no contas, sem papel: Financeiro e Administrador veem todos os portadores; o Gerente, os portadores em espécie (gavetas, Troco e Central) da filial em que é Gerente (a regra do painel, ConferenciaAutorizador); banco, só onde ele tem papel (27/12/2026: os 9 gerentes também são Gerente na FDF e passariam a ver os bancos dela). Mexer continua pedindo o papel.
5. O painel continua por filial. A maquineta aparece no painel e na lista de Maquinetas da filial do cadastro e também na loja de cada PDV ligado a ela (tblpdv.codmaquineta). Para o painel, a loja do PDV vem do setor dele (tblpdv.codsetor → tblsetor.codunidadenegocio → tblunidadenegocio.codfilial), não do local de estoque: nos PDVs das cópias o local é o 'Fdf', da filial FDF. Exemplo: a FDF Alfa, filial FDF, num PDV do Centro, aparece na FDF e no Centro, e o gerente do Centro a confere.

Considerado e descartado: amarrar portador e maquineta à unidade de negócio (tblunidadenegocio). Fica por filial, com a maquineta achada pelo PDV.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Decidido o jeito simples de trocar o caixa de loja: quem faz e em que tela
- [x] #2 Trocar um caixa de loja é uma ação só, sem editar a lista portador por portador
- [x] #3 Pelo negocios, a gaveta do PDV não pede papel no portador para abrir, lançar, receber e pagar em dinheiro, transferir e contar; o que é de gestor (confirmar, reabrir, mexer em período pendente) continua pedindo
- [x] #4 Portador em espécie tem a lista dos destinos para onde pode mandar dinheiro, preenchida de início pela tabela do Fábio e mantida pelo Financeiro num botão do cabeçalho do detalhe do portador
- [x] #5 Transferência em espécie só vai para portador da lista, no negocios e no contas, inclusive a do Financeiro e a da conciliação bancária, sem pedir depositante no destino
- [x] #6 Transferência, inclusive a lançada no PDV, fica a confirmar pelo gestor do destino, como hoje; lançada por quem já é gestor do destino nasce confirmada
- [x] #7 No contas, Financeiro e Administrador consultam todos os portadores e o Gerente os em espécie da filial dele, sem papel; mexer continua pedindo o papel
- [x] #8 Maquineta ligada a PDV aparece no painel e na lista de Maquinetas da loja do PDV (pelo setor do PDV), além da filial dela, e o gerente dessa loja confere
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

27/12/2026 — Implementado (falta o teste do Fábio):
- api/database/portador_fluxo.sql: tblportadorfluxo (codportador → codportadordestino) e a carga pela tabela, só com a tabela vazia. Rodado no dev (31 pares); simulado na produção só com SELECT: 183 pares, cobrem 1.230 das 1.234 transferências feitas.
- PortadorAutorizador::livre(): a gaveta do PDV do cabeçalho X-Pdv (PdvService::podeAcessar), lembrada no request. Livre só até operador: LancamentoDataService (mudar data com período pendente) e PagamentoTituloAutorizador::motivoPapel continuam pedindo gestor.
- PortadorFluxoService/PortadorFluxoController: GET/PUT v1/portador/{cod}/destino (Financeiro) e GET v1/portador/{cod}/transferencia (as origens e os destinos de quem está lançando). PortadorLancamentoService::transferir passa por autorizarTransferencia: em espécie, só destino da lista e sem depositante; a origem pede operador, menos a gaveta do PDV e o reforço que o PDV recebe; banco segue o papel. A conciliação passa pelo mesmo transferir.
- Consulta: PortadorAutorizador::podeConsultar/codportadoresConsulta no painel, na tela, no borderô e na foto; pode.operar esconde abrir, contar, fechar e o + de quem só consulta.
- Maquineta: MaquinetaService::listar(codfilial) e filiaisDosPdvs pelo setor do PDV; a lista do contas agrupa também na filial do PDV (filiaispdv); ConferenciaAutorizador::autorizarMaquineta aceita o gerente da filial do PDV.
- Front: TransferirCaixaDialog lê v1/portador/{cod}/transferencia; PortadorDestinosDialog (contas) no botão alt_route do cabeçalho do detalhe.
- AC #3 reescrito: o PDV não tem fechar (quem fecha é o gerente, no contas) e a gaveta livre também cobre pagar em dinheiro.

28/12/2026 — Rodada de testes no dev, a pedido do Fábio:
- API pelo kernel HTTP, tudo numa transação desfeita no fim (111 conferências): gaveta livre só com o X-Pdv de PDV ativo e com gaveta; caixa sem papel (laryssa) abre, conta, transfere para a lista, recebe título em dinheiro e cancela o a confirmar; fora da lista recusa (até o Administrador); reforço e sangria nascem a confirmar e o gestor do destino confirma; Gerente consulta só os em espécie da filial; Financeiro mantém a lista (incluir, tirar, ele mesmo, repetido, banco, inexistente); data com período pendente continua de gestor; maquineta pela filial do PDV (PDV inativo não conta) e o Gerente da filial do PDV confere.
- Telas no Chrome sem tela: contas (Financeiro, Gerente, Administrador: 23) e negocios /caixa no PDV 514 (9). Corrigido: na lista de Maquinetas a máquina que entra pela filial do PDV ficava fora da ordem do apelido.
<!-- SECTION:NOTES:END -->
