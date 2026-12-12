-- =====================================================================
-- Quantos vem em cada dia do rodizio e ordem do grupo (TASK-314, criterios
-- #14 e #15; doc-10)
--
-- O QUE MUDA:
--   tblescalagrupo.vem                quantos do grupo vem (trabalham) em
--                                     cada dia de folga do grupo, por dia
--                                     da semana: {"6": 1} = no sabado vem
--                                     1 e os outros folgam. Dia sem numero
--                                     divide por igual quem sobra. Vazio:
--                                     as folgas se dividem por igual entre
--                                     todos os dias, como antes.
--   tblescalagrupocolaborador.ordem   ordem do rodizio no grupo: desempata
--                                     a fila (o comeco do grupo).
--
-- Quem ja esta num grupo ganha a ordem pelo nome, que era o desempate de
-- antes. Idempotente (IF NOT EXISTS + so' preenche ordem vazia).
-- Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

ALTER TABLE tblescalagrupo ADD COLUMN IF NOT EXISTS vem jsonb;
ALTER TABLE tblescalagrupocolaborador ADD COLUMN IF NOT EXISTS ordem integer;

UPDATE tblescalagrupocolaborador gc
SET ordem = o.ordem
FROM (
  SELECT gc2.codescalagrupocolaborador,
    row_number() OVER (PARTITION BY gc2.codescalagrupo ORDER BY p.pessoa, gc2.codcolaborador) AS ordem
  FROM tblescalagrupocolaborador gc2
  JOIN tblcolaborador c ON c.codcolaborador = gc2.codcolaborador
  JOIN tblpessoa p ON p.codpessoa = c.codpessoa
) o
WHERE o.codescalagrupocolaborador = gc.codescalagrupocolaborador
  AND gc.ordem IS NULL;

COMMIT;
