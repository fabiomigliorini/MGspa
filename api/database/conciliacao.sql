-- =====================================================================
-- Conciliacao bancaria (TASK-301).
--
--   tblconciliacao — um registro por casamento: N linhas do extrato e M
--                   linhas do razao apontam para ele (codconciliacao).
--   tblextratobancario.codconciliacao / tblportadormovimento.codconciliacao
--                 — o casamento da linha. Desfazer apaga o registro e as
--                   linhas voltam a pendente (ON DELETE SET NULL).
--   tblextratobancario.ignorado / codusuarioignorado — a linha que o
--                   Financeiro marcou para ignorar (credito de cartao).
--   tblextratobancario.conciliado e tblportadormovimento.conciliado — saem:
--                   conciliado e' quem tem codconciliacao.
--   tblextratobancarioportadormovimento — sai (vazia, nada gravava nela).
--   tblportador.codportadorvinculado — o investimento e o cartao de credito
--                   apontam para a conta corrente.
--   tblportador.tipo — aceita 'I' (Investimento).
--   Cartao de debito nao e' portador: os portadores tipo B de cartao de
--                   debito ficam inativos (os pagamentos sao todos
--                   anteriores a 02/10/2026 e ficam como historico).
--
-- Roda ANTES do deploy. Idempotente. Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '120s';

CREATE TABLE IF NOT EXISTS tblconciliacao (
    codconciliacao bigserial PRIMARY KEY,
    codportador bigint NOT NULL REFERENCES tblportador(codportador) ON UPDATE CASCADE,
    criacao timestamp(0) without time zone DEFAULT now(),
    codusuariocriacao bigint REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblconciliacao_codportador ON tblconciliacao (codportador);
-- conciliado ou nao: sem distincao de "automatica"
ALTER TABLE tblconciliacao DROP COLUMN IF EXISTS automatica;

ALTER TABLE tblextratobancario
    ADD COLUMN IF NOT EXISTS codconciliacao bigint
        REFERENCES tblconciliacao(codconciliacao) ON UPDATE CASCADE ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS ignorado timestamp(0) without time zone,
    ADD COLUMN IF NOT EXISTS codusuarioignorado bigint
        REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
    DROP COLUMN IF EXISTS conciliado;
CREATE INDEX IF NOT EXISTS idx_tblextratobancario_codconciliacao ON tblextratobancario (codconciliacao);

ALTER TABLE tblportadormovimento
    ADD COLUMN IF NOT EXISTS codconciliacao bigint
        REFERENCES tblconciliacao(codconciliacao) ON UPDATE CASCADE ON DELETE SET NULL,
    DROP COLUMN IF EXISTS conciliado;
CREATE INDEX IF NOT EXISTS idx_tblportadormovimento_codconciliacao ON tblportadormovimento (codconciliacao);

DROP TABLE IF EXISTS tblextratobancarioportadormovimento;

ALTER TABLE tblportador
    ADD COLUMN IF NOT EXISTS codportadorvinculado bigint
        REFERENCES tblportador(codportador) ON UPDATE CASCADE;
CREATE INDEX IF NOT EXISTS idx_tblportador_codportadorvinculado ON tblportador (codportadorvinculado);

ALTER TABLE tblportador DROP CONSTRAINT IF EXISTS tblportador_tipo_check;
ALTER TABLE tblportador ADD CONSTRAINT tblportador_tipo_check
    CHECK (tipo = ANY (ARRAY['E'::bpchar, 'B'::bpchar, 'A'::bpchar, 'C'::bpchar, 'O'::bpchar, 'I'::bpchar]));

UPDATE tblportador
   SET inativo = now(), alteracao = now()
 WHERE codportador IN (202021, 202022, 202040, 202041, 202043, 202045)
   AND inativo IS NULL;

COMMIT;
