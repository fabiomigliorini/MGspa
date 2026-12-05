-- =====================================================================
-- Leitura do extrato do banco pelo OFX (TASK-301).
--
--   tblportadorsaldo.codportadorsaldo — a sequence existe mas nao estava
--                   ligada na coluna: gravar o saldo do dia dava erro.
--   tblextratobancario.sequencia — 1, 2, 3... das linhas iguais (mesma
--                   data, valor e documento).
--   tblextratobancario — a chave da linha deixa de ser portador + fitid e
--                   passa a ser portador + data + valor + documento +
--                   sequencia. O fitid do BB numera os iguais do dia pela
--                   ordem do arquivo e o do Bradesco e' a posicao da linha
--                   no arquivo: o arquivo seguinte sobrescrevia linhas.
--
-- Roda ANTES do deploy (o api passa a ler a coluna sequencia).
-- Idempotente. Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '120s';

CREATE SEQUENCE IF NOT EXISTS tblportadorsaldo_codportadorsaldo_seq;
ALTER SEQUENCE tblportadorsaldo_codportadorsaldo_seq OWNED BY tblportadorsaldo.codportadorsaldo;
ALTER TABLE tblportadorsaldo
    ALTER COLUMN codportadorsaldo SET DEFAULT nextval('tblportadorsaldo_codportadorsaldo_seq'::regclass);
SELECT setval('tblportadorsaldo_codportadorsaldo_seq', m.maximo)
  FROM (SELECT max(codportadorsaldo) AS maximo FROM tblportadorsaldo) m
 WHERE m.maximo >= (SELECT last_value FROM tblportadorsaldo_codportadorsaldo_seq);

ALTER TABLE tblextratobancario ADD COLUMN IF NOT EXISTS sequencia smallint NOT NULL DEFAULT 1;

-- numera as linhas iguais que ja' existem (so' na primeira vez, antes do indice)
UPDATE tblextratobancario e
   SET sequencia = n.sequencia
  FROM (
        SELECT codextratobancario,
               row_number() OVER (
                   PARTITION BY codportador, transacao, valor, coalesce(numero, '')
                   ORDER BY codextratobancario
               ) AS sequencia
          FROM tblextratobancario
       ) n
 WHERE n.codextratobancario = e.codextratobancario
   AND e.sequencia <> n.sequencia
   AND NOT EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'unq_tblextratobancario_linha');

ALTER TABLE tblextratobancario DROP CONSTRAINT IF EXISTS unq_tblextratobancario;
CREATE UNIQUE INDEX IF NOT EXISTS unq_tblextratobancario_linha
    ON tblextratobancario (codportador, transacao, valor, coalesce(numero, ''), sequencia);

COMMIT;
