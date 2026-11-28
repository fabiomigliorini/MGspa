-- =====================================================================
-- Emite Boleto = conta que registra boleto pela API do BB (TASK-300).
--
--   tblportador.emiteboleto — so' estava marcado nos Bradesco (CNAB,
--                   abandonado), e o registro do boleto procurava a conta
--                   do BB com convenio sem olhar a coluna. Agora o
--                   registro e o PDV (que desabilita a condicao Boleto na
--                   filial sem conta) leem o emiteboleto: marca as contas
--                   do BB com convenio e desmarca as dos outros bancos.
--
-- Roda ANTES do deploy (sem ele nenhuma filial oferece nem registra
-- boleto). Idempotente. Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';

UPDATE tblportador
   SET emiteboleto = true
 WHERE codbanco = 1
   AND convenio IS NOT NULL
   AND NOT emiteboleto;

UPDATE tblportador
   SET emiteboleto = false
 WHERE coalesce(codbanco, 0) <> 1
   AND emiteboleto;

COMMIT;

-- Conferencia: contas que emitem boleto, por filial
SELECT p.codportador, p.portador, p.codfilial, f.filial, p.convenio,
       p.inativo IS NOT NULL AS inativo
  FROM tblportador p
  LEFT JOIN tblfilial f ON f.codfilial = p.codfilial
 WHERE p.emiteboleto
 ORDER BY p.codfilial, p.codportador;
