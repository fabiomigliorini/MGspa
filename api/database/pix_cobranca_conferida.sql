-- =====================================================================
-- PIX: no nosso banco só o que a gente conferiu (TASK-328)
--
-- O QUE MUDA:
--   tblportador.pixconsultadoate   até onde a consulta dos PIX recebidos
--                                  veio completa (todas as páginas). A
--                                  próxima começa dali, menos 1 hora de
--                                  folga. Nulo = nenhuma ainda: consulta
--                                  as últimas 36 horas.
--
--   tblpixcob                      o status deixa de ser o que o banco
--                                  manda. As já gravadas passam a seguir a
--                                  regra: com PIX = CONCLUIDA; sem PIX e
--                                  vencida pelo nosso relógio (criação +
--                                  expiração) = EXPIRADO; CONCLUIDA sem
--                                  PIX (copiada do banco) volta a ATIVA.
--
-- Idempotente. Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '120s';

ALTER TABLE tblportador ADD COLUMN IF NOT EXISTS pixconsultadoate timestamp(0) without time zone;

COMMENT ON COLUMN tblportador.pixconsultadoate IS
    'Até onde a consulta dos PIX recebidos veio completa; a próxima começa dali (TASK-328)';

INSERT INTO tblpixcobstatus (pixcobstatus)
SELECT s.pixcobstatus
FROM (VALUES ('ATIVA'), ('CONCLUIDA'), ('EXPIRADO')) AS s (pixcobstatus)
WHERE NOT EXISTS (SELECT 1 FROM tblpixcobstatus t WHERE t.pixcobstatus = s.pixcobstatus);

-- com PIX = paga
UPDATE tblpixcob c
SET codpixcobstatus = (SELECT codpixcobstatus FROM tblpixcobstatus WHERE pixcobstatus = 'CONCLUIDA' ORDER BY codpixcobstatus LIMIT 1)
WHERE EXISTS (SELECT 1 FROM tblpix p WHERE p.codpixcob = c.codpixcob)
AND c.codpixcobstatus <> (SELECT codpixcobstatus FROM tblpixcobstatus WHERE pixcobstatus = 'CONCLUIDA' ORDER BY codpixcobstatus LIMIT 1);

-- CONCLUIDA sem PIX: o banco disse, a gente não conferiu. Volta a ATIVA
UPDATE tblpixcob c
SET codpixcobstatus = (SELECT codpixcobstatus FROM tblpixcobstatus WHERE pixcobstatus = 'ATIVA' ORDER BY codpixcobstatus LIMIT 1)
WHERE c.codpixcobstatus = (SELECT codpixcobstatus FROM tblpixcobstatus WHERE pixcobstatus = 'CONCLUIDA' ORDER BY codpixcobstatus LIMIT 1)
AND NOT EXISTS (SELECT 1 FROM tblpix p WHERE p.codpixcob = c.codpixcob);

-- ATIVA sem PIX e vencida pelo nosso relógio
UPDATE tblpixcob c
SET codpixcobstatus = (SELECT codpixcobstatus FROM tblpixcobstatus WHERE pixcobstatus = 'EXPIRADO' ORDER BY codpixcobstatus LIMIT 1)
WHERE c.codpixcobstatus = (SELECT codpixcobstatus FROM tblpixcobstatus WHERE pixcobstatus = 'ATIVA' ORDER BY codpixcobstatus LIMIT 1)
AND c.criacao + c.expiracao * interval '1 second' < now()
AND NOT EXISTS (SELECT 1 FROM tblpix p WHERE p.codpixcob = c.codpixcob);

COMMIT;
