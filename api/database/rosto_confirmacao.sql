
-- =====================================================================
-- Confirmar com selfie as operações delicadas (TASK-320)
--
-- O QUE MUDA:
--   tblrostoconfirmacao     cada confirmação com selfie que um usuário logado
--                           pediu: o desafio (2 gestos sorteados, em ordem),
--                           o código do QR code, a validade do código, as
--                           tentativas e o resultado (quando o rosto conferiu e
--                           a semelhança). A foto não é guardada. Conferida, a
--                           confirmação vale 10 minutos para o mesmo usuário,
--                           só no login que pediu (token = oauth_access_tokens.id).
--   tblescalaciente         codrostoconfirmacao: a selfie que confirmou a
--   tblpontociente          assinatura do ciente; semrosto: assinado só com o
--                           desenho porque a pessoa não tinha rosto marcado com
--                           o termo da LGPD em vigor. Os dois vazios = assinado
--                           antes da selfie existir.
--   tblpessoaconsentimento  um termo ativo por pessoa e por versão: a versão 2
--                           entra no lugar da 1 sem apagar a 1, e só a versão em
--                           vigor (PessoaConsentimentoService::VERSAO) vale.
--
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) A confirmação com selfie
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblrostoconfirmacao (
  codrostoconfirmacao bigserial PRIMARY KEY,
  codpessoa           bigint NOT NULL,                    -- de quem é o rosto
  codusuario          bigint NOT NULL,                    -- quem pediu (o logado)
  token               varchar(100) NOT NULL,              -- o login que pediu (oauth_access_tokens.id)
  operacao            varchar(30) NOT NULL,               -- a operação que pediu: escala-ciente, ponto-ciente
  codigo              varchar(64) NOT NULL,               -- o do QR code e da câmera do aparelho
  gestos              varchar(100) NOT NULL,              -- sorteados, em ordem: piscar,esquerda
  validade            timestamp(0) without time zone NOT NULL, -- até quando o código vale
  tentativas          smallint NOT NULL DEFAULT 0,        -- rostos que não conferiram
  confirmado          timestamp(0) without time zone,     -- quando o rosto conferiu
  semelhanca          numeric(5,4),                       -- a do rosto que conferiu
  aparelho            varchar(500),                       -- o navegador que tirou a selfie
  ip                  varchar(50),
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT uk_tblrostoconfirmacao_codigo UNIQUE (codigo),
  CONSTRAINT fk_tblrostoconfirmacao_tblpessoa
    FOREIGN KEY (codpessoa) REFERENCES tblpessoa(codpessoa) ON UPDATE CASCADE,
  CONSTRAINT fk_tblrostoconfirmacao_tblusuario
    FOREIGN KEY (codusuario) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblrostoconfirmacao_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblrostoconfirmacao_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_tblrostoconfirmacao_codusuario
  ON tblrostoconfirmacao (codusuario, confirmado);

-- ---------------------------------------------------------------------
-- 2) Os cientes guardam a selfie que confirmou, ou que não havia rosto
-- ---------------------------------------------------------------------
ALTER TABLE tblescalaciente ADD COLUMN IF NOT EXISTS codrostoconfirmacao bigint;
ALTER TABLE tblescalaciente ADD COLUMN IF NOT EXISTS semrosto boolean NOT NULL DEFAULT false;
ALTER TABLE tblpontociente ADD COLUMN IF NOT EXISTS codrostoconfirmacao bigint;
ALTER TABLE tblpontociente ADD COLUMN IF NOT EXISTS semrosto boolean NOT NULL DEFAULT false;

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tblescalaciente_tblrostoconfirmacao') THEN
    ALTER TABLE tblescalaciente ADD CONSTRAINT fk_tblescalaciente_tblrostoconfirmacao
      FOREIGN KEY (codrostoconfirmacao) REFERENCES tblrostoconfirmacao(codrostoconfirmacao) ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tblpontociente_tblrostoconfirmacao') THEN
    ALTER TABLE tblpontociente ADD CONSTRAINT fk_tblpontociente_tblrostoconfirmacao
      FOREIGN KEY (codrostoconfirmacao) REFERENCES tblrostoconfirmacao(codrostoconfirmacao) ON UPDATE CASCADE;
  END IF;
END $$;

-- ---------------------------------------------------------------------
-- 3) Termo da LGPD: um ativo por pessoa e por versão
-- ---------------------------------------------------------------------
DROP INDEX IF EXISTS uk_tblpessoaconsentimento_ativo;
CREATE UNIQUE INDEX IF NOT EXISTS uk_tblpessoaconsentimento_ativo_versao
  ON tblpessoaconsentimento (codpessoa, versao) WHERE retirada IS NULL;

COMMIT;
