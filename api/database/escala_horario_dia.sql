-- =====================================================================
-- Horario padrao por dia da semana (TASK-314, criterio #2; doc-10)
--
-- O QUE MUDA:
--   tblcolaboradorhorario.diasemana   dia do trecho, de 1 (segunda) a 6
--                                     (sabado), como o dayOfWeekIso. Troca
--                                     a coluna sabado (false = segunda a
--                                     sexta), porque tem colaborador com
--                                     horario diferente em alguns dias.
--
-- Os horarios que ja existem viram o mesmo de antes, dia a dia: o trecho de
-- segunda a sexta e' repetido de segunda a sexta, e o sabado fica com o
-- trecho de sabado ou, se nao tinha, com o de segunda a sexta (era o que a
-- escala usava: sabado vazio = o mesmo da semana).
--
-- Idempotente (so' converte enquanto existir a coluna sabado). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

DO $$
BEGIN
  IF EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_schema = current_schema()
      AND table_name = 'tblcolaboradorhorario'
      AND column_name = 'sabado'
  ) THEN
    ALTER TABLE tblcolaboradorhorario ADD COLUMN IF NOT EXISTS diasemana smallint;

    UPDATE tblcolaboradorhorario SET diasemana = 6 WHERE sabado;

    -- sabado de quem nao tinha horario de sabado: o de segunda a sexta
    INSERT INTO tblcolaboradorhorario
      (codcolaborador, diasemana, inicio, fim, criacao, codusuariocriacao, alteracao, codusuarioalteracao)
    SELECT h.codcolaborador, 6, h.inicio, h.fim, h.criacao, h.codusuariocriacao, h.alteracao, h.codusuarioalteracao
    FROM tblcolaboradorhorario h
    WHERE NOT h.sabado
      AND NOT EXISTS (
        SELECT 1 FROM tblcolaboradorhorario s
        WHERE s.codcolaborador = h.codcolaborador AND s.sabado
      );

    -- segunda a sexta: copia de terca a sexta, e o trecho original fica na segunda
    INSERT INTO tblcolaboradorhorario
      (codcolaborador, diasemana, inicio, fim, criacao, codusuariocriacao, alteracao, codusuarioalteracao)
    SELECT h.codcolaborador, d, h.inicio, h.fim, h.criacao, h.codusuariocriacao, h.alteracao, h.codusuarioalteracao
    FROM tblcolaboradorhorario h
    CROSS JOIN generate_series(2, 5) d
    WHERE h.diasemana IS NULL;

    UPDATE tblcolaboradorhorario SET diasemana = 1 WHERE diasemana IS NULL;

    ALTER TABLE tblcolaboradorhorario ALTER COLUMN diasemana SET NOT NULL;
    ALTER TABLE tblcolaboradorhorario
      ADD CONSTRAINT cns_tblcolaboradorhorario_diasemana CHECK (diasemana BETWEEN 1 AND 6);
    ALTER TABLE tblcolaboradorhorario DROP COLUMN sabado;
  END IF;
END $$;

COMMENT ON COLUMN tblcolaboradorhorario.diasemana IS '1 segunda ... 6 sabado (dayOfWeekIso); domingo e'' folga fixa';

COMMIT;
