---
id: TASK-389
title: 'QR PIX na NF-e e NFS-e a prazo, com baixa automática'
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 16:28'
updated_date: '2026-12-29 16:56'
labels:
  - contas
dependencies: []
priority: medium
type: feature
ordinal: 395000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Ideia que chegou em 29/12/2026: imprimir um QR PIX na NF-e e na NFS-e a prazo, para estimular o cliente a pagar pelo PIX. O PIX que chegar se amarra sozinho ao título, e só fica pendente (PIX Sem uso, tela PIX do contas) o que não for encontrado.

Decisões do Fábio (29/12/2026):
- QR avulso (estático, BR Code) gerado pelo sistema. Não é cobrança registrada (cob/cobv) nem boleto.
- Um QR por nota. O identificador (txid, campo 62-05, até 25 letras e números, que o banco do pagador é obrigado a repassar intacto) é MGP + codpessoa (8 dígitos) + NF + codnotafiscal (8 dígitos), por exemplo MGP00012345NF39876543. Na NFS-e, NS + codnotafiscalservico. O texto que o cliente lê no app ("NF 12345 · parcela R$ 100") vai no infoAdicional (26-02), que não volta para o sistema.
- Valor: parcela única, ou todas as parcelas com o mesmo valor → QR com o valor preenchido. Parcelas com valores diferentes → QR em branco, o cliente digita.
- Impressão: dentro do DANFE e do DANFSe, no rodapé, ao lado das informações complementares. Toda nota a prazo leva o QR, inclusive a de quem junta as notas no fechamento do mês. A nota paga pelo QR não entra no fechamento.
- Conta: uma por empresa, marcada no cadastro do portador (Migliorini → Sicredi 82676-1 MIG; FDF → Safra).
- Baixa automática: só quando um único título em aberto do cliente tem o saldo igual ao valor do PIX e vencimento ≥ dia do PIX − 7 dias. Se mais de um título bate e o identificador traz a nota, baixa a parcela mais antiga em aberto daquela nota. Se o valor é exatamente a soma das parcelas em aberto da nota, baixa todas. Se a nota tem parcela vencida há mais de 7 dias, qualquer PIX dela fica com o usuário. Nos demais casos, fica com o usuário.
- PIX sem identificador: procura o cliente pelo CPF/CNPJ de quem pagou e aplica a mesma regra, sem o desempate pela nota. Só o BB manda o documento; o Sicredi e o Safra não mandam nada do pagador (consulta real à API em 29/12/2026). O OFX fica de fora.
- Título com boleto do BB registrado também entra, e o sistema pede junto ao BB a baixa do boleto.
- Sem teste prévio com PIX real: o QR já sai em todas as notas, e a conferência é feita nos primeiros PIX que chegarem.
- Dev consultando as mesmas contas: caso raro, sem trava.

Na produção (set–dez/2026): 2.589 NF-e a prazo. Destas, 288 têm duplicata de título a pagar (vale ou devolução) e não levam QR. 454 vêm do fechamento. Em 9, a duplicata é proporcional e não bate com o título. Pela SEFAZ, QR no DANFE é elemento gráfico permitido, desde que não atrapalhe a leitura (SEFAZ-SP RC 26799/2022).

A baixa automática abre uma exceção à regra da TASK-219/220 (o pagamento só nasce numa tela que sabe para que serve): aqui a integração sabe, porque o identificador ou o CPF levam ao título.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Portador: marca 'Recebe o PIX das notas' na janela do portador (contas), uma por empresa
- [x] #2 DANFE da NF-e a prazo traz o QR avulso no rodapé, com o identificador e o valor pela regra das parcelas
- [x] #3 DANFSe da NFS-e a prazo traz o QR avulso no rodapé, com NS + codnotafiscalservico
- [x] #4 Nota sem título a receber em aberto (vale, devolução, já paga) e nota avulsa, sem negócio (as de arquitetura da FDF), saem sem QR
- [x] #5 PIX com o identificador baixa sozinho pela regra (único título, desempate pela nota, nota inteira, parcela vencida há mais de 7 dias fica com o usuário)
- [x] #6 PIX sem identificador numa conta do BB procura o cliente pelo CPF/CNPJ e aplica a mesma regra
- [x] #7 Título com boleto do BB baixado pelo PIX pede junto ao BB a baixa do boleto
- [x] #8 A amarração só usa títulos da mesma empresa da conta
- [x] #9 doc-3 registra a exceção da baixa automática pelo QR da nota
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementado em 29/12/2026.

- QR: `PixBrCodeService` (BR Code estático com CRC16) e `PixNotaService::qrNfe/qrNfse`. Os títulos da nota saem do negócio dela (`tblnotafiscalprodutobarra` → `tblnegocioprodutobarra`; na NFS-e, `tblnotafiscalserviconegocio`) e seguem o agrupamento não cancelado. Nota avulsa, sem negócio, não tem título e sai sem QR.
- Impressão: `DanfeMg` (estreita o texto das Informações Complementares e põe o QR no canto) e `DanfseMg` (QR no canto de baixo das informações; se o texto chega ao canto, sai sem QR, para não cobrir o que a nota diz). Sem QR, o PDF é idêntico ao da sped-da.
- Baixa: `PixNotaService::amarrar`, chamada em `PixService::importarPix` só para o PIX novo, sem cobrança e que não é de boleto. Usa `PagamentoTituloService::baixar` com o PIX inteiro; erro na baixa desfaz tudo e o PIX fica Sem uso.
- Conta: `tblportador.recebepixnota` (`api/database/portador_recebepixnota.sql`), validada em `PortadorService` (chave, filial e uma por empresa).

Testes de 29/12 (dev, numa transação desfeita, com o BB substituído por um dublê): 169 verificações do BR Code, do QR por tipo de nota, de cada ramo da regra da baixa, da importação e do cadastro do portador; renderização do DANFE (texto longo, 90 itens em 2 páginas, sem texto, sem valor) e do DANFSe (texto longo, sem canhoto, cancelada), com o QR lido de volta a 150 dpi; o caminho real do `NFePHPService::danfe` e do `NfseService::danfse`; a janela do portador no navegador (marcar, desmarcar e a recusa da segunda conta).

Corrigido nos testes: QR com nome ou cidade vazios saía inválido (agora recusa e a nota sai sem QR); identificador devolvido em minúsculas não era reconhecido; DANFSe com informações complementares muito longas cobria o texto com o QR.
<!-- SECTION:NOTES:END -->
