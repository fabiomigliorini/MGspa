-- =====================================================================
-- Recebe o PIX das notas = a conta do QR PIX impresso na NF-e e na
-- NFS-e a prazo (TASK-389).
--
--   tblportador.recebepixnota — uma conta por empresa (a empresa sai da
--                   filial do portador). O QR avulso da nota leva a chave
--                   PIX (pixdict) dela, e o PIX que cai ali com o
--                   identificador da nota baixa o titulo sozinho.
--
-- Nasce desmarcada: sem conta marcada, a nota sai sem QR. Marcar pela
-- janela do portador, no contas (Migliorini = Sicredi 82676-1 MIG,
-- FDF = Safra).
--
-- Idempotente. Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';

ALTER TABLE tblportador
    ADD COLUMN IF NOT EXISTS recebepixnota boolean NOT NULL DEFAULT false;

COMMENT ON COLUMN tblportador.recebepixnota IS
    'Conta do QR PIX impresso na NF-e e na NFS-e a prazo: uma por empresa (TASK-389)';

COMMIT;

-- Conferencia: a conta do PIX das notas de cada empresa
SELECT f.codempresa, p.codportador, p.portador, p.pixdict,
       p.inativo IS NOT NULL AS inativo
  FROM tblportador p
  JOIN tblfilial f ON f.codfilial = p.codfilial
 WHERE p.recebepixnota
 ORDER BY f.codempresa, p.codportador;
