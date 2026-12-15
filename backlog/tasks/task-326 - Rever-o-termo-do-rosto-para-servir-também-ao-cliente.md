---
id: TASK-326
title: Rever o termo do rosto para servir também ao cliente
status: Done
assignee: []
created_date: '2026-12-15 03:51'
updated_date: '2026-12-15 03:53'
labels:
  - pessoas
dependencies: []
priority: low
type: enhancement
ordinal: 337000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 14/12/2026, ao aprovar o texto da versão 2 do termo da LGPD do rosto (TASK-320, Confirmar com selfie as operações delicadas): o texto está escrito como se quem assina fosse sempre colaborador (ponto, ciente da escala e do espelho, cancelar venda, estornar pagamento), mas o termo também vale para clientes (comprar em nome de um cliente). Rever para ficar mais direcionado à identificação em geral, servindo ao colaborador e ao cliente.

Onde está: PessoaConsentimentoService::TEXTO (api), assinado na tela do RH ou do Financeiro (MgTermoRosto). O texto aprovado da versão 2 está nas notas da TASK-320.

A considerar: a LGPD anula autorização genérica (art. 8º, § 4º), por isso a versão 2 lista as operações uma a uma. Mudar o texto é versão nova, e todo mundo que já assinou assina de novo.
<!-- SECTION:DESCRIPTION:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
14/12/2026: reformulado antes da versão 2 entrar em produção, para ninguém assinar duas vezes. O item 1 separa o cliente (comprar ou autorizar compra no seu nome, ou comprar no nome de um cliente que o autorizou) do colaborador, e as frases só do colaborador começam com 'Se eu for colaborador'. Texto aprovado pelo Fábio, nas notas da TASK-320; vai como a versão 2.
<!-- SECTION:NOTES:END -->
