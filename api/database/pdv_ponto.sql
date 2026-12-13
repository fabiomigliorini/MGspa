-- =====================================================================
-- Dispositivo habilitado para o ponto (TASK-313)
--
-- O QUE MUDA:
--   tblpdv.ponto           o dispositivo bate o ponto (a tela /ponto do
--                          Negocios). Nasce desligado em todos: o
--                          Administrador habilita um a um, no cadastro do
--                          dispositivo. Desligado, a API recusa reconhecer
--                          o rosto e bater, e a tela avisa.
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

ALTER TABLE tblpdv ADD COLUMN IF NOT EXISTS ponto boolean NOT NULL DEFAULT false;

COMMENT ON COLUMN tblpdv.ponto IS
    'Dispositivo habilitado para bater o ponto (TASK-313); so o Administrador altera';

COMMIT;
