-- TASK-341: o espelho do ponto se assina como documento (módulo Documentos, TASK-337).
--
-- tbldocumento.codperiodo  o período do espelho (integracao = 'espelho-ponto'), com o
--                          codcolaborador que já existe.
-- tblpontociente           sai: o pedido e a assinatura do espelho ficam no documento. Para
--                          sem apagar nada se houver espelho já assinado nela.

BEGIN;

ALTER TABLE tbldocumento ADD COLUMN IF NOT EXISTS codperiodo bigint;

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tbldocumento_tblperiodo') THEN
    ALTER TABLE tbldocumento ADD CONSTRAINT fk_tbldocumento_tblperiodo
      FOREIGN KEY (codperiodo) REFERENCES tblperiodo (codperiodo) ON UPDATE CASCADE;
  END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_tbldocumento_codperiodo ON tbldocumento (codperiodo, codcolaborador)
  WHERE codperiodo IS NOT NULL;

DO $$
DECLARE
  assinados integer;
BEGIN
  IF to_regclass('tblpontociente') IS NOT NULL THEN
    EXECUTE 'SELECT count(*) FROM tblpontociente WHERE assinado IS NOT NULL' INTO assinados;
    IF assinados > 0 THEN
      RAISE EXCEPTION 'A tblpontociente tem % espelho(s) assinado(s): não apaguei.', assinados;
    END IF;
    DROP TABLE tblpontociente;
  END IF;
END $$;

COMMIT;
