---
id: TASK-298
title: 'Juntar empresas, filiais, unidades e setores numa tela só'
status: Done
assignee:
  - '@fabio'
created_date: '2026-11-27 00:08'
updated_date: '2026-11-27 20:27'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 309000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: print do Fábio em 26/11/2026 da tela Unidades & Setores (/unidade-negocio), com três listas soltas e o setor longe da sua unidade: "não era mais lógico fazer um card por unidade de negócio, e dentro dele os setores daquela unidade?". Em seguida: "redesenhar empresa/filial pra ficar no mesmo padrão... talvez consolidar tudo na mesma tela".

Decidido:
- Uma tela só, em árvore, na /empresa: um card por empresa; dentro, as filiais; embaixo de cada filial, as unidades de negócio; embaixo de cada unidade, os setores.
- O detalhe da empresa e o da filial continuam como estão; a árvore leva até eles.
- Tipos de setor num card no fim da tela.
- A tela Unidades & Setores sai do menu e /unidade-negocio cai na /empresa.
- Menu Empresas para Administrador, Recursos Humanos e Meta; + empresa e + filial só para Administrador.
- Sai o painel lateral de filtro por nome/código da empresa.
<!-- SECTION:DESCRIPTION:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
27/11/2026, segunda rodada (o Fábio viu a prévia da árvore em card por empresa: "não ficou muito legal"):
- Um título por empresa e um card por filial, com as unidades de negócio e os setores dentro do card.
- O detalhe da filial vem para o card: tudo, mas condensado (sem criação/alteração, que ficam no botão i; Emite NF-e/NFS-e/DF-e numa linha só). O Simples entra no card das filiais que emitem NFS-e.
- O formulário da filial vira janela (nova e editar).
- A empresa também vem para o título: nome, selo da NFC-e (Normal ou Contingência desde…), i, editar, excluir, + filial. O editar abre janela com o nome e a contingência. Saem as telas de detalhe, editar e nova de empresa e de filial; os endereços antigos caem na /empresa.

27/11/2026, rodadas seguintes:
- Detalhe da filial em 3 linhas de uma coluna (pessoa + regime; o que emite + série e NSU; NFC-e + ID/token/IBPT); Empresa Domínio no título do card.
- Janelas de unidade e de setor sem o campo do pai (a unidade só mostra Filial quando não tem filial).
- Simples: só o último mês como 4ª linha do detalhe; histórico em janela, com editar e excluir lá.
- Unidade vira subtítulo do card da filial, setores embaixo com ícone e separador recuado; + de nova unidade no título do card.
- Contingência da NFC-e (é da empresa): botão no título da empresa. Entrar abre janela com data de início e justificativa (o POST de contingência passa a aceitar a data); voltar ao normal pede confirmação. O combo saiu da janela de editar empresa, que grava nome, contingência automática e tolerância só no Salvar.

- Inativar empresa e filial (27/11): coluna nova tblempresa.inativo em api/database/empresa_inativo.sql (rodar ANTES do deploy; já rodado no dev); rotas POST/DELETE v1/empresa/{cod}/inativo e v1/filial/{id}/inativo, só Administrador. Um olho por lugar: topo (empresas inativas), título da empresa (filiais inativas), card da filial (unidades e setores inativos).
<!-- SECTION:NOTES:END -->
