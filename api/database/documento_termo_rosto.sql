-- =====================================================================
-- Assinatura eletrônica de documentos: o rosto entra no termo de adesão
-- (TASK-337, doc-11, fase 4)
--
-- O QUE MUDA:
--   tblpessoamidia          o rosto (assinaturarosto, modelorosto) sai das fotos
--                           de quem não tem o termo de adesão assinado: o uso do
--                           rosto agora está no termo, e sem ele o dado
--                           biométrico não tem consentimento. As fotos ficam na
--                           galeria, como fotos comuns.
--   tblpessoaconsentimento  sai: o termo da LGPD do rosto virou a cláusula 6 do
--                           termo de adesão, um documento do módulo.
--
-- Idempotente (IF EXISTS). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

UPDATE tblpessoamidia pm
SET assinaturarosto = NULL, modelorosto = NULL
WHERE pm.assinaturarosto IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM tbldocumento d
    JOIN tbldocumentoassinatura a ON a.coddocumento = d.coddocumento
    WHERE d.integracao = 'termo-adesao'
      AND d.concluido IS NOT NULL
      AND d.cancelado IS NULL
      AND a.codpessoa = pm.codpessoa
  );

DROP TABLE IF EXISTS tblpessoaconsentimento;

COMMIT;
