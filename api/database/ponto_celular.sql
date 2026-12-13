-- =====================================================================
-- Bater o ponto no aparelho da loja, o REP-P (TASK-313)
--
-- O QUE MUDA:
--   tblbatida              origem "P": a batida do aparelho da loja (REP-P,
--                          Portaria 671 art. 78), feita pelo rosto ou com
--                          usuario e senha. Grava o colaborador (e o PIS,
--                          quando tem), o dispositivo (codpdv), o empregador
--                          (codfilial, o escopo do NSR), a localizacao do
--                          aparelho, a semelhanca do rosto (nula = bateu com
--                          senha) e, so' na batida com senha, a foto
--                          (codmidia, tipo batida da midia).
--                          A foto sai 60 dias depois de o RH conferir a
--                          ocorrencia; a localizacao, depois de 5 anos.
--   tblpontoregistro       o Armazenamento de Registro de Ponto (ARP, Anexo
--                          IX): cada registro do REP-P com o NSR do
--                          empregador e a linha do AFD como foi gravada
--                          (2 empresa, 5 empregado, 7 marcacao). Nunca muda
--                          nem sai (Anexo IX, item 7): o trigger recusa.
--
-- Rodar DEPOIS do ponto.sql (codcolaborador da tblbatida e o ramo P da
-- cns_tblbatida_origem) e do midia.sql (tblmidia).
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) A batida do aparelho
-- ---------------------------------------------------------------------
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS codpdv bigint;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS codfilial bigint;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS codmidia bigint;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS latitude double precision;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS longitude double precision;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS precisao double precision;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS semelhanca numeric(5,4);

COMMENT ON COLUMN tblbatida.codpdv IS 'Batida P: o aparelho da loja (dispositivo do PDV) onde bateu';
COMMENT ON COLUMN tblbatida.codfilial IS 'Batida P: o empregador, escopo do NSR do REP-P';
COMMENT ON COLUMN tblbatida.codmidia IS 'Batida P com senha: a foto de quem bateu, ate 60 dias depois de o RH conferir';
COMMENT ON COLUMN tblbatida.semelhanca IS 'Batida P: semelhanca do rosto reconhecido (0 a 1); nula = bateu com usuario e senha';

ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS fk_tblbatida_tblpdv;
ALTER TABLE tblbatida ADD CONSTRAINT fk_tblbatida_tblpdv
  FOREIGN KEY (codpdv) REFERENCES tblpdv(codpdv) ON UPDATE CASCADE;
ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS fk_tblbatida_tblfilial;
ALTER TABLE tblbatida ADD CONSTRAINT fk_tblbatida_tblfilial
  FOREIGN KEY (codfilial) REFERENCES tblfilial(codfilial) ON UPDATE CASCADE;
ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS fk_tblbatida_tblmidia;
ALTER TABLE tblbatida ADD CONSTRAINT fk_tblbatida_tblmidia
  FOREIGN KEY (codmidia) REFERENCES tblmidia(codmidia) ON UPDATE CASCADE ON DELETE SET NULL;

-- o detalhe da P; o ramo "OR origem = 'P'" esta' na cns_tblbatida_origem do ponto.sql
ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS cns_tblbatida_repp;
ALTER TABLE tblbatida ADD CONSTRAINT cns_tblbatida_repp CHECK (
  origem <> 'P' OR (codpdv IS NOT NULL AND codfilial IS NOT NULL AND nsr IS NOT NULL
    AND codcolaborador IS NOT NULL)
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblbatida_repp_nsr ON tblbatida (codfilial, nsr)
  WHERE origem = 'P';
CREATE INDEX IF NOT EXISTS ix_tblbatida_codpdv ON tblbatida (codpdv, batida)
  WHERE codpdv IS NOT NULL;
CREATE INDEX IF NOT EXISTS ix_tblbatida_codmidia ON tblbatida (codmidia)
  WHERE codmidia IS NOT NULL;

-- ---------------------------------------------------------------------
-- 2) O ARP do REP-P: a linha do AFD de cada registro, com o NSR do empregador
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblpontoregistro (
  codpontoregistro    bigserial PRIMARY KEY,
  codfilial           bigint NOT NULL,                  -- o empregador (estabelecimento)
  nsr                 bigint NOT NULL,                  -- sequencia do empregador, a partir de 1
  tipo                smallint NOT NULL,                -- 2 empresa, 5 empregado, 7 marcacao
  gravacao            timestamp(0) without time zone NOT NULL DEFAULT now(),
  linha               varchar(331) NOT NULL,            -- a linha do AFD, sem o CRLF
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  CONSTRAINT fk_tblpontoregistro_tblfilial
    FOREIGN KEY (codfilial) REFERENCES tblfilial(codfilial) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpontoregistro_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT cns_tblpontoregistro_tipo CHECK (tipo IN (2, 5, 7))
);
CREATE UNIQUE INDEX IF NOT EXISTS uk_tblpontoregistro_nsr ON tblpontoregistro (codfilial, nsr);
CREATE INDEX IF NOT EXISTS ix_tblpontoregistro_gravacao ON tblpontoregistro (codfilial, gravacao);

COMMENT ON TABLE tblpontoregistro IS
  'ARP do REP-P (Portaria 671, Anexo IX): a linha do AFD de cada registro, como foi gravada. Nunca muda nem sai.';

CREATE OR REPLACE FUNCTION fn_tblpontoregistro_imutavel() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'O registro do ponto (ARP do REP-P) nao se altera nem se apaga (Portaria 671, Anexo IX, item 7)';
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_tblpontoregistro_imutavel ON tblpontoregistro;
CREATE TRIGGER trg_tblpontoregistro_imutavel
  BEFORE UPDATE OR DELETE ON tblpontoregistro
  FOR EACH ROW EXECUTE FUNCTION fn_tblpontoregistro_imutavel();

COMMIT;
