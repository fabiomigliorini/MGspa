-- =====================================================================
-- Horario da loja (TASK-314, criterio #17; doc-10)
--
-- O QUE MUDA:
--   tblunidadenegociohorario    trechos do horario padrao da unidade em cada
--                               dia de 1 (segunda) a 6 (sabado), como o
--                               dayOfWeekIso e o tblcolaboradorhorario. O
--                               domingo nao tem padrao: domingo aberto e'
--                               sempre horario de uma data.
--   tblescalaabertura.horario   o horario da loja naquela data, em
--                               [["07:30","12:00"], ...]. A abertura deixa de
--                               ser so' de sabado ou domingo: qualquer data
--                               pode ter horario proprio (volta as aulas,
--                               Natal ate' mais tarde). Em sabado fechado e
--                               domingo, ter a data e' abrir a loja.
--   tblunidadenegocio.abresabado  continua dizendo se a loja abre todo
--                               sabado; passa a ser alterado na tela do
--                               horario padrao, junto do horario da loja.
--
-- O padrao de todas as unidades: segunda a sexta das 07:30 as 18:00; sabado
-- das 07:30 as 12:30 e das 14:00 as 17:24. Abrem todo sabado o Botanico (1),
-- o Centro (2), o Administrativo (6) e o Deposito (7), onde o rodizio diz
-- quantos vem no sabado; nas outras, o horario de sabado vale quando abrirem.
-- So' grava na primeira vez, com a tabela vazia.
--
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

CREATE TABLE IF NOT EXISTS tblunidadenegociohorario (
  codunidadenegociohorario bigserial PRIMARY KEY,
  codunidadenegocio        bigint NOT NULL,
  diasemana                smallint NOT NULL,
  inicio                   time(0) NOT NULL,
  fim                      time(0) NOT NULL,
  criacao                  timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao        bigint,
  alteracao                timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao      bigint,
  CONSTRAINT fk_tblunidadenegociohorario_tblunidadenegocio
    FOREIGN KEY (codunidadenegocio) REFERENCES tblunidadenegocio(codunidadenegocio) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT cns_tblunidadenegociohorario_diasemana CHECK (diasemana BETWEEN 1 AND 6),
  CONSTRAINT cns_tblunidadenegociohorario_trecho CHECK (fim > inicio)
);
CREATE INDEX IF NOT EXISTS idx_tblunidadenegociohorario_codunidadenegocio
  ON tblunidadenegociohorario (codunidadenegocio);

COMMENT ON TABLE tblunidadenegociohorario IS 'Horario padrao da loja: trechos de cada dia, de segunda a sabado';
COMMENT ON COLUMN tblunidadenegociohorario.diasemana IS '1 segunda ... 6 sabado (dayOfWeekIso); domingo nao tem padrao';

ALTER TABLE tblescalaabertura ADD COLUMN IF NOT EXISTS horario jsonb;
COMMENT ON COLUMN tblescalaabertura.horario IS 'Horario da loja na data: [["07:30","12:00"], ...]';

-- Primeira vez (a tabela vazia): o padrao de todas as unidades e quem abre
-- todo sabado. Rodar de novo nao desfaz o que for alterado na tela.
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM tblunidadenegociohorario) THEN
    INSERT INTO tblunidadenegociohorario (codunidadenegocio, diasemana, inicio, fim)
    SELECT u.codunidadenegocio, t.diasemana, t.inicio, t.fim
    FROM tblunidadenegocio u
    CROSS JOIN (
      SELECT d AS diasemana, time '07:30' AS inicio, time '18:00' AS fim FROM generate_series(1, 5) d
      UNION ALL SELECT 6, time '07:30', time '12:30'
      UNION ALL SELECT 6, time '14:00', time '17:24'
    ) t
    WHERE u.inativo IS NULL;

    -- abrem todo sabado: Botanico (1), Centro (2), Administrativo (6) e Deposito (7)
    UPDATE tblunidadenegocio SET abresabado = codunidadenegocio IN (1, 2, 6, 7);
  END IF;
END $$;

COMMIT;
