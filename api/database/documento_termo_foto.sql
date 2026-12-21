-- TASK-337 (Centralizar a assinatura eletrônica de documentos): a foto do rosto impressa no termo
-- de adesão. A assinatura guarda qual foto da galeria saiu no papel; ao anexar o papel assinado,
-- é essa foto que vira o rosto (doc-11, fase 4, 21/12).

ALTER TABLE tbldocumentoassinatura ADD COLUMN IF NOT EXISTS codpessoamidia bigint;
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tbldocumentoassinatura_tblpessoamidia') THEN
    ALTER TABLE tbldocumentoassinatura ADD CONSTRAINT fk_tbldocumentoassinatura_tblpessoamidia
      FOREIGN KEY (codpessoamidia) REFERENCES tblpessoamidia(codpessoamidia) ON UPDATE CASCADE ON DELETE SET NULL;
  END IF;
END $$;
