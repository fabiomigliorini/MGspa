-- =====================================================================
-- Relogios de ponto e batidas importadas (TASK-307, fase 4 do doc-10)
--
-- O QUE MODELA:
--   tblrelogioponto  cadastro do relogio: nome, unidade, modelo (qual driver
--                    baixa as batidas), endereco na rede, usuario e senha da
--                    pagina do relogio (senha criptografada pelo Laravel).
--   tblbatida        batida lida do AFD (Portaria 1510, registro tipo 3):
--                    relogio, NSR, data/hora e PIS. Um NSR nao repete no
--                    mesmo relogio, entao importar de novo nao duplica.
--                    O colaborador NAO e' gravado: sai do PIS na consulta
--                    (tblpessoa.pispasep -> tblcolaborador).
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

CREATE TABLE IF NOT EXISTS tblrelogioponto (
  codrelogioponto     bigserial PRIMARY KEY,
  relogioponto        varchar(60) NOT NULL,
  codunidadenegocio   bigint NOT NULL,
  modelo              varchar(30) NOT NULL DEFAULT 'henry_superfacil',
  endereco            varchar(100) NOT NULL,
  usuario             varchar(20),
  senha               text,
  ultimaleitura       timestamp(0) without time zone,
  inativo             timestamp(0) without time zone,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblrelogioponto_tblunidadenegocio
    FOREIGN KEY (codunidadenegocio) REFERENCES tblunidadenegocio(codunidadenegocio) ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS tblbatida (
  codbatida           bigserial PRIMARY KEY,
  codrelogioponto     bigint NOT NULL,
  nsr                 bigint NOT NULL,
  batida              timestamp(0) without time zone NOT NULL,
  pis                 numeric(12,0) NOT NULL,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  CONSTRAINT fk_tblbatida_tblrelogioponto
    FOREIGN KEY (codrelogioponto) REFERENCES tblrelogioponto(codrelogioponto) ON UPDATE CASCADE,
  CONSTRAINT uk_tblbatida_relogio_nsr UNIQUE (codrelogioponto, nsr)
);

CREATE INDEX IF NOT EXISTS ix_tblbatida_batida ON tblbatida (batida);
CREATE INDEX IF NOT EXISTS ix_tblbatida_pis ON tblbatida (pis);
CREATE INDEX IF NOT EXISTS ix_tblpessoa_pispasep ON tblpessoa (pispasep) WHERE pispasep IS NOT NULL;

COMMIT;
