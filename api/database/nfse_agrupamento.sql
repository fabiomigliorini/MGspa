-- =====================================================================
-- Nota de servico ligada a varios negocios (TASK-384)
--
-- A nota de servico gerada no agrupamento de titulos junta os servicos de
-- varios negocios. Ate aqui ela so' se ligava a um negocio, pela coluna
-- tblnotafiscalservico.codnegocio (botao do negocio, TASK-292).
--
-- O QUE MUDA:
--   tblnotafiscalserviconegocio  os negocios de cada nota de servico. A do
--                                botao do negocio tem um; a do agrupamento,
--                                todos os que entraram nela. A nota aparece
--                                na tela de cada negocio, o botao Nova NFS-e
--                                do negocio nao gera de novo o mesmo servico
--                                e o cancelamento do negocio respeita a nota.
--   tblnotafiscalservico.codnegocio  sai: o vinculo de hoje passa para a
--                                tabela nova (o dado fica num lugar so').
--
-- Idempotente (IF NOT EXISTS, ON CONFLICT). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

CREATE TABLE IF NOT EXISTS tblnotafiscalserviconegocio (
  codnotafiscalserviconegocio bigserial PRIMARY KEY,
  codnotafiscalservico bigint NOT NULL,
  codnegocio           bigint NOT NULL,
  criacao              timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao    bigint,
  alteracao            timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao  bigint,
  CONSTRAINT uk_tblnotafiscalserviconegocio UNIQUE (codnotafiscalservico, codnegocio),
  CONSTRAINT fk_tblnotafiscalserviconegocio_tblnotafiscalservico
    FOREIGN KEY (codnotafiscalservico) REFERENCES tblnotafiscalservico(codnotafiscalservico) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblnotafiscalserviconegocio_tblnegocio
    FOREIGN KEY (codnegocio) REFERENCES tblnegocio(codnegocio) ON UPDATE CASCADE,
  CONSTRAINT fk_tblnotafiscalserviconegocio_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblnotafiscalserviconegocio_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_tblnotafiscalserviconegocio_codnegocio
  ON tblnotafiscalserviconegocio (codnegocio);

-- O vinculo de hoje (botao do negocio, nota substituta e duplicada), com a auditoria da nota
DO $$
BEGIN
  IF EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_name = 'tblnotafiscalservico' AND column_name = 'codnegocio'
  ) THEN
    INSERT INTO tblnotafiscalserviconegocio
      (codnotafiscalservico, codnegocio, criacao, codusuariocriacao, alteracao, codusuarioalteracao)
    SELECT codnotafiscalservico, codnegocio, criacao, codusuariocriacao, criacao, codusuariocriacao
    FROM tblnotafiscalservico
    WHERE codnegocio IS NOT NULL
    ON CONFLICT (codnotafiscalservico, codnegocio) DO NOTHING;
  END IF;
END $$;

-- O indice e a FK da coluna saem junto com ela
ALTER TABLE tblnotafiscalservico DROP COLUMN IF EXISTS codnegocio;

COMMIT;
