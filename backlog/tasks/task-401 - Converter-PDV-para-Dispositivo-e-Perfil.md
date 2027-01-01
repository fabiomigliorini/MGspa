---
id: TASK-401
title: Converter PDV para Dispositivo e Perfil
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-31 14:50'
updated_date: '2027-01-01 01:49'
labels:
  - negocios
dependencies:
  - TASK-400
priority: high
type: feature
ordinal: 407000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio (31/12/2026). Limpar o perfil do Chrome (lixo, defeito no perfil) obriga a cadastrar e configurar o dispositivo de novo, e o mesmo computador às vezes tem vários perfis. Hoje o tblpdv é 1:1 com o uuid: na base de dev o Centro Caixa 01 já foi cadastrado 4 vezes (47, 102, 229, 496) e o Centro Xerox 01, 7 vezes.

Decisões:
- tbldispositivo (nova) = o computador: apelido, setor, funções, local de estoque, natureza, impressora, portador, maquineta, PIX, monitoramento, minutosesquecido, observações e inativo. A configuração sai do tblpdv, sem ficar em dobro.
- tblpdv vira tbldispositivoperfil = o perfil do Chrome: uuid, apelido opcional, navegador, plataforma, sincronização, inativo e coddispositivo (vazio até liberar). codpdv vira coddispositivoperfil em todas as tabelas, com os mesmos números: o negócio continua dizendo de que perfil saiu, e a sincronização e o Apropriar continuam por perfil.
- Só o Administrador libera, como hoje para ativar.
- Tela antiga depois da virada: Ctrl+F5 e sincronizar de novo.
- Cadastros antigos: juntar por apelido sem ligar para maiúscula, acento, espaço, ordem das palavras e zero à esquerda (Centro Caixa 01 = Caixa Centro 1), mesmo com mais de um ativo. A configuração vem do perfil ativo usado por último; sem ativo, do último usado. Centro Caixa 06 A, B, C, D e E (45, 226, 236, 495, 497) = um dispositivo Centro Caixa 06, com a letra no apelido do perfil.
- Sem apelido: o ativo vira um dispositivo próprio; o inativo fica como perfil sem dispositivo.

Começar depois da TASK-400, que mexe nos mesmos arquivos; as funções que ela cria no tblpdv (pdv, quiosque, ponto, totem, totempos, patio) passam para a tbldispositivo.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Perfil novo nasce inativo e sem dispositivo; o Administrador escolhe um dispositivo que já existe, e a configuração já vem pronta, ou cria um novo
- [x] #2 Só entra com o perfil e o dispositivo ativos: inativar o perfil corta só ele, inativar o dispositivo corta todos, e reativar o dispositivo não reativa o perfil que estava inativo
- [x] #3 A página do dispositivo mostra a configuração e a lista de perfis, com ativar, inativar, editar o apelido e mover para outro dispositivo
- [x] #4 O apelido do perfil, quando existe, aparece junto do nome do dispositivo (Centro Caixa 06 · E)
- [x] #5 Os cadastros antigos foram juntados por nome, sem perder o vínculo dos negócios com o perfil de origem
- [x] #6 A venda gravada no navegador antes da virada é convertida na primeira abertura e sincroniza
- [x] #7 O MGpos cadastra e tira senha no Gertec sem atualizar o aplicativo
- [x] #8 MGsis e MGLara não citam mais codpdv nem tblpdv
- [x] #9 Existe a tbldispositivo com a configuração, e o tblpdv virou tbldispositivoperfil, com coddispositivoperfil no lugar do codpdv em todas as tabelas, funções, api e telas
- [x] #10 O filtro de PDV tem dois selects: o dispositivo e o perfil dele; perfil em branco traz os registros de todos os perfis do dispositivo
- [x] #11 Nas telas e mensagens só existem dois nomes: dispositivo (o computador) e perfil (o Chrome dele); nunca navegador nem PDV para dizer um dos dois
<!-- AC:END -->
