# Schemas da NFS-e Nacional

Uma pasta por versão do leiaute; a do `.env` (`NFSE_VERSAO`, sem ela é a 1.01) é a que o
`Mg\NotaFiscalServico\NfseSefinService::validar` usa antes de cada envio (TASK-279, TASK-329).

- `1.01/` = `nfse-esquemas_xsd-v1-01-20260209.zip` do portal nfse.gov.br (Documentação
  técnica → Documentação atual). Só a produção aceita, em `sefin.nfse.gov.br/SefinNacional`.
- `1.02/` = `esquemas-xsd-v1.02-20261208.zip` (Documentação atual), o leiaute da NT 009
  (reforma tributária), idêntico arquivo por arquivo ao da produção restrita
  (`esquemas-xsd-producao-restrita-20261208.zip`). Na produção fica em
  `sefin.nfse.gov.br/v2`; a produção restrita só aceita esta desde 08/12/2026.

Os endereços por versão estão em `NfseSefinService::URL_SEFIN`. O leiaute da DPS muda entre as
duas (`NfseXmlService::dps`): na 1.02, `finNFSe` depois do `tpEmit`, `indDest` no `infDPS`
logo depois do `toma` e `xDescServ` no fim do `cServ`. A consulta da DPS na 1.02 usa só os 42
números do identificador. Quando o portal desligar a 1.01, sai a pasta `1.01/` e o ramo antigo.

## Alteração local

- `1.01/tiposSimples_v1.01.xsd`, `TSSerieDPS`: o oficial traz `^0{0,4}\d{1,5}$`. Em
  expressão regular de XSD `^` e `$` não são âncoras, são caracteres literais, e o libxml
  recusa qualquer série. Ficou `0{0,4}\d{1,5}` (o padrão já casa a string inteira). A 1.02
  veio corrigida pelo portal: está como o oficial.
