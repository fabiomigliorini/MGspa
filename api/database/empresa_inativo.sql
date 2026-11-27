-- =====================================================================
-- Inativar empresa (TASK-298).
--
--   tblempresa.inativo — quando a empresa foi inativada; nulo e' ativa.
--                   Mesmo jeito da tblfilial.inativo: a tela Empresas
--                   esconde as inativas atras do olho do topo.
--
-- Roda ANTES do deploy (o api passa a ler a coluna).
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '120s';

ALTER TABLE tblempresa ADD COLUMN IF NOT EXISTS inativo timestamp(0) without time zone;

COMMIT;
