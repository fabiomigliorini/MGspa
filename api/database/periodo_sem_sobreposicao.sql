-- =====================================================================
-- Periodo do RH sem sobreposicao (TASK-316)
--
-- O ponto passa a seguir o periodo do RH (tblperiodo). O robo das vendas
-- (ProcessarVendaService::resolverPeriodo) criava o periodo do mes sem trava,
-- e chamadas ao mesmo tempo criaram periodos repetidos, com as mesmas datas.
--
--   1) Junta os repetidos no de menor codigo: os lancamentos das metas vao
--      para o indicador igual do que fica (somando o acumulado); o indicador
--      sem par muda de periodo. As rubricas e os colaboradores do repetido
--      saem com ele (o que fica tem os seus).
--      Recusa se o repetido tiver acerto ou recarga do Bee.
--   2) O banco passa a recusar periodo que encosta em outro (EXCLUDE).
--
-- Depois, reprocessar as rubricas do periodo que ficou (rh:reprocessar-periodo).
-- Rodar ANTES do ponto.sql. Idempotente. Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '120s';

LOCK TABLE tblperiodo IN SHARE ROW EXCLUSIVE MODE;

CREATE TEMP TABLE tmp_periodo_dup ON COMMIT DROP AS
SELECT p.codperiodo AS dup, k.codperiodo AS fica
FROM tblperiodo p
JOIN LATERAL (
  SELECT min(x.codperiodo) AS codperiodo
  FROM tblperiodo x
  WHERE x.periodoinicial = p.periodoinicial AND x.periodofinal = p.periodofinal
) k ON true
WHERE p.codperiodo <> k.codperiodo;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM tblbeerecarga b JOIN tmp_periodo_dup d ON d.dup = b.codperiodo)
     OR EXISTS (
       SELECT 1 FROM tblperiodocolaboradoracerto a
       JOIN tblperiodocolaborador pc USING (codperiodocolaborador)
       JOIN tmp_periodo_dup d ON d.dup = pc.codperiodo
     ) THEN
    RAISE EXCEPTION 'Periodo repetido com acerto ou recarga do Bee: juntar a mao';
  END IF;
END $$;

-- indicador do repetido -> indicador igual do que fica
CREATE TEMP TABLE tmp_indicador_dup ON COMMIT DROP AS
SELECT i.codindicador AS dup, d.fica AS codperiodo, (
  SELECT min(k.codindicador)
  FROM tblindicador k
  WHERE k.codperiodo = d.fica
    AND k.tipo = i.tipo
    AND k.codunidadenegocio IS NOT DISTINCT FROM i.codunidadenegocio
    AND k.codsetor IS NOT DISTINCT FROM i.codsetor
    AND k.codcolaborador IS NOT DISTINCT FROM i.codcolaborador
) AS fica
FROM tblindicador i
JOIN tmp_periodo_dup d ON d.dup = i.codperiodo;

-- sem par: o indicador muda de periodo
UPDATE tblindicador i SET codperiodo = t.codperiodo
FROM tmp_indicador_dup t
WHERE t.dup = i.codindicador AND t.fica IS NULL;

-- com par: os lancamentos e o acumulado vao para o par
UPDATE tblindicador k SET valoracumulado = k.valoracumulado + s.soma
FROM (
  SELECT t.fica, sum(i.valoracumulado) AS soma
  FROM tmp_indicador_dup t
  JOIN tblindicador i ON i.codindicador = t.dup
  WHERE t.fica IS NOT NULL
  GROUP BY t.fica
) s
WHERE k.codindicador = s.fica;

UPDATE tblindicadorlancamento l SET codindicador = t.fica
FROM tmp_indicador_dup t
WHERE t.dup = l.codindicador AND t.fica IS NOT NULL;

-- rubrica de fora que aponte para o indicador repetido passa para o par
UPDATE tblcolaboradorrubrica r SET codindicador = t.fica
FROM tmp_indicador_dup t
WHERE t.dup = r.codindicador AND t.fica IS NOT NULL;

UPDATE tblcolaboradorrubrica r SET codindicadorcondicao = t.fica
FROM tmp_indicador_dup t
WHERE t.dup = r.codindicadorcondicao AND t.fica IS NOT NULL;

-- as rubricas e os colaboradores do repetido saem com ele
DELETE FROM tblcolaboradorrubrica r
USING tblperiodocolaborador pc, tmp_periodo_dup d
WHERE pc.codperiodocolaborador = r.codperiodocolaborador AND pc.codperiodo = d.dup;

DELETE FROM tblperiodo p USING tmp_periodo_dup d WHERE d.dup = p.codperiodo;

ALTER TABLE tblperiodo DROP CONSTRAINT IF EXISTS exc_tblperiodo_sobreposicao;
ALTER TABLE tblperiodo ADD CONSTRAINT exc_tblperiodo_sobreposicao
  EXCLUDE USING gist (tsrange(periodoinicial, periodofinal, '[]') WITH &&);

COMMIT;
