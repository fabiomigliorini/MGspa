-- =====================================================================
-- Folga confirmada pelas batidas do relogio (TASK-309, fase 4 do doc-10)
--
-- O QUE MUDA:
--   tblcolaborador.bateponto   false para quem nao bate ponto (cargo de
--                              confianca): a folga dele continua confirmada
--                              a mao. Todos comecam batendo (true).
--   tblbatida                  a batida passa a ser unica pelo conteudo
--                              (relogio, NSR, hora e PIS), nao so pelo NSR:
--                              o relogio do Botanico tem 45 NSR repetidos com
--                              batidas diferentes, e um registro pode sumir e o
--                              NSR voltar a ser usado (visto em 11/12/2026).
--   tblrelogiopontoempregado   cadastro de empregados do relogio, lido do
--                              AFD (Portaria 1510, registro tipo 5: inclusao,
--                              alteracao ou exclusao). Da o nome de quem bate
--                              ponto e nao e' colaborador. Um PIS por relogio;
--                              fica o nome do registro de NSR mais alto.
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

ALTER TABLE tblcolaborador ADD COLUMN IF NOT EXISTS bateponto boolean NOT NULL DEFAULT true;

ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS uk_tblbatida_relogio_nsr;
ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS uk_tblbatida_relogio_nsr_batida_pis;
ALTER TABLE tblbatida ADD CONSTRAINT uk_tblbatida_relogio_nsr_batida_pis UNIQUE (codrelogioponto, nsr, batida, pis);

CREATE TABLE IF NOT EXISTS tblrelogiopontoempregado (
  codrelogiopontoempregado  bigserial PRIMARY KEY,
  codrelogioponto           bigint NOT NULL,
  pis                       numeric(12,0) NOT NULL,
  nome                      varchar(52) NOT NULL,
  nsr                       bigint NOT NULL,
  criacao                   timestamp(0) without time zone DEFAULT now(),
  alteracao                 timestamp(0) without time zone DEFAULT now(),
  CONSTRAINT fk_tblrelogiopontoempregado_tblrelogioponto
    FOREIGN KEY (codrelogioponto) REFERENCES tblrelogioponto(codrelogioponto) ON UPDATE CASCADE,
  CONSTRAINT uk_tblrelogiopontoempregado_relogio_pis UNIQUE (codrelogioponto, pis)
);

COMMIT;
