-- =====================================================================
-- Motor de imagens "midia" (TASK-82), primeira fase: as fotos da pessoa
--
-- O QUE MUDA:
--   tblmidia          um arquivo de imagem: uuid (o nome no disco e na URL),
--                     tipo (pessoa, logotipo, batida; lista fixa no PHP,
--                     Mg\Midia\MidiaTipo), extensao do original, largura,
--                     altura, bytes. inativo = na lixeira (apagada de vez
--                     30 dias depois, pelo agendamento midia:esvaziar-lixeira).
--   tblpessoamidia    a galeria da pessoa (N:1): cada midia e' de uma pessoa
--                     so, na ordem de arrastar. Sai junto quando a midia
--                     e' apagada de vez.
--   tblpessoa         codpessoamidia: a foto principal (o avatar; na
--                     pessoa juridica, o logotipo).
--   tblusuario        sai o codimagem: nunca foi usado (vazio em todos os
--                     usuarios); o icone do usuario e' o avatar da pessoa.
--
-- Os arquivos ficam em /opt/www/Arquivos/Midia (env MIDIA_PATH), fora do
-- banco: original/ab/cd/{uuid}.{ext}, publico|privado/ab/cd/{uuid}/{tamanho}.webp
--
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) A imagem
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblmidia (
  codmidia            bigserial PRIMARY KEY,
  uuid                uuid NOT NULL,
  tipo                varchar(20) NOT NULL,             -- Mg\Midia\MidiaTipo
  extensao            varchar(5) NOT NULL,              -- do original: jpg, png ou webp
  largura             integer NOT NULL,
  altura              integer NOT NULL,
  bytes               bigint NOT NULL,
  inativo             timestamp(0) without time zone,   -- na lixeira desde
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT uk_tblmidia_uuid UNIQUE (uuid),
  CONSTRAINT fk_tblmidia_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblmidia_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblmidia_lixeira ON tblmidia (inativo) WHERE inativo IS NOT NULL;

-- ---------------------------------------------------------------------
-- 2) A galeria da pessoa
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblpessoamidia (
  codpessoamidia      bigserial PRIMARY KEY,
  codpessoa           bigint NOT NULL,
  codmidia            bigint NOT NULL,
  ordem               integer NOT NULL DEFAULT 0,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT uk_tblpessoamidia_codmidia UNIQUE (codmidia),
  CONSTRAINT fk_tblpessoamidia_tblpessoa
    FOREIGN KEY (codpessoa) REFERENCES tblpessoa(codpessoa) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpessoamidia_tblmidia
    FOREIGN KEY (codmidia) REFERENCES tblmidia(codmidia) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblpessoamidia_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpessoamidia_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblpessoamidia_codpessoa ON tblpessoamidia (codpessoa, ordem);

-- ---------------------------------------------------------------------
-- 3) A principal (avatar)
-- ---------------------------------------------------------------------
ALTER TABLE tblpessoa ADD COLUMN IF NOT EXISTS codpessoamidia bigint;
ALTER TABLE tblpessoa DROP CONSTRAINT IF EXISTS fk_tblpessoa_tblpessoamidia;
ALTER TABLE tblpessoa ADD CONSTRAINT fk_tblpessoa_tblpessoamidia
  FOREIGN KEY (codpessoamidia) REFERENCES tblpessoamidia(codpessoamidia)
  ON UPDATE CASCADE ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- 4) A foto do usuario, que nunca foi usada
-- ---------------------------------------------------------------------
ALTER TABLE tblusuario DROP COLUMN IF EXISTS codimagem;

COMMIT;
