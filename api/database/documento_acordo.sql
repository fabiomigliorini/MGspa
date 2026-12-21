-- =====================================================================
-- Assinatura eletrônica de documentos: o acordo 5x2 (TASK-337, doc-11, fase 3)
--
-- O QUE MUDA:
--   tbldocumento  codcolaborador: o contrato do documento (o acordo 5x2 é de
--                 um colaborador). A admissão e o cargo do texto vêm dele, e a
--                 filial do documento é a dele (o empregador). Nulo nos
--                 documentos que não são de um contrato.
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

ALTER TABLE tbldocumento ADD COLUMN IF NOT EXISTS codcolaborador bigint;
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tbldocumento_tblcolaborador') THEN
    ALTER TABLE tbldocumento ADD CONSTRAINT fk_tbldocumento_tblcolaborador
      FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE;
  END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_tbldocumento_codcolaborador ON tbldocumento (codcolaborador) WHERE codcolaborador IS NOT NULL;

COMMIT;
