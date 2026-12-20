-- =====================================================================
-- Assinatura eletrônica de documentos: o termo de adesão (TASK-337, doc-11)
--
-- O QUE MUDA:
--   tbldocumentomodelo      papel: a pessoa assina à mão, no papel (o termo de
--                           adesão), em vez de no celular.
--   tbldocumentoassinatura  papel: esta assinatura é à mão (congelado na
--                           emissão); codusuariopapel: quem anexou o papel
--                           assinado. A hora é o "assinado".
--   tbldocumento            hasharquivo: o SHA-256 do arquivo guardado (o papel
--                           digitalizado, que não se troca depois); integracao:
--                           a integração que o documento atende, congelada na
--                           emissão ('termo-adesao').
--   tbldocumentointegracao  a tela "Integrações dos documentos": o modelo que
--                           cada integração usa (uma linha por integração).
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) Como a pessoa assina: no celular ou à mão, no papel
-- ---------------------------------------------------------------------
ALTER TABLE tbldocumentomodelo ADD COLUMN IF NOT EXISTS papel boolean NOT NULL DEFAULT false;

ALTER TABLE tbldocumentoassinatura ADD COLUMN IF NOT EXISTS papel boolean NOT NULL DEFAULT false;
ALTER TABLE tbldocumentoassinatura ADD COLUMN IF NOT EXISTS codusuariopapel bigint;
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tbldocumentoassinatura_tblusuario_papel') THEN
    ALTER TABLE tbldocumentoassinatura ADD CONSTRAINT fk_tbldocumentoassinatura_tblusuario_papel
      FOREIGN KEY (codusuariopapel) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE;
  END IF;
END $$;

-- ---------------------------------------------------------------------
-- 2) O documento: o hash do arquivo guardado e a integração que atende
-- ---------------------------------------------------------------------
ALTER TABLE tbldocumento ADD COLUMN IF NOT EXISTS hasharquivo varchar(64);
ALTER TABLE tbldocumento ADD COLUMN IF NOT EXISTS integracao varchar(30);

CREATE INDEX IF NOT EXISTS idx_tbldocumento_integracao ON tbldocumento (integracao) WHERE integracao IS NOT NULL;

-- ---------------------------------------------------------------------
-- 3) O modelo de cada integração
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tbldocumentointegracao (
  coddocumentointegracao bigserial PRIMARY KEY,
  integracao             varchar(30) NOT NULL,            -- 'termo-adesao'
  coddocumentomodelo     bigint NOT NULL,
  criacao                timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao      bigint,
  alteracao              timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao    bigint,
  CONSTRAINT uk_tbldocumentointegracao_integracao UNIQUE (integracao),
  CONSTRAINT fk_tbldocumentointegracao_tbldocumentomodelo
    FOREIGN KEY (coddocumentomodelo) REFERENCES tbldocumentomodelo(coddocumentomodelo) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumentointegracao_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumentointegracao_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

COMMIT;
