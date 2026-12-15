-- =====================================================================
-- Setor com fila de atendimento (TASK-324)
--
-- O QUE MUDA:
--   tblsetor.indicadorfila     o setor atende por fila de senhas e recebe o
--                              pedido pelo celular. A pagina inicial do app
--                              Atendimento lista os setores com fila, do mais
--                              perto para o mais longe, e o link do pedido
--                              (/setor/{codsetor}) so' abre em setor com fila.
--                              Nasce marcado nos setores de copias (os que tem
--                              "Xerox" no nome); rodar antes do setor_copias.sql,
--                              que troca o nome.
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

BEGIN;

ALTER TABLE tblsetor ADD COLUMN IF NOT EXISTS indicadorfila boolean NOT NULL DEFAULT false;

COMMENT ON COLUMN tblsetor.indicadorfila IS
    'Atende por fila de senhas e recebe o pedido pelo celular (app Atendimento, TASK-324)';

UPDATE tblsetor SET indicadorfila = true WHERE setor ILIKE '%xerox%' AND NOT indicadorfila;

COMMIT;
