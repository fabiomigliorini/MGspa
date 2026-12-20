-- =====================================================================
-- Assinatura eletrônica de documentos, fase 1: o MVP enxuto (TASK-337, doc-11)
--
-- O QUE MUDA:
--   tbldocumentomodelo      o modelo: nome e texto (HTML do editor) com os campos
--                           do cadastro (a pessoa e a filial) marcados.
--   tbldocumento            o documento emitido: o texto já preenchido e
--                           congelado, com o hash; a filial do documento; o
--                           cancelamento com motivo; e o PDF final, guardado
--                           quando a filial assina por último com o certificado.
--   tbldocumentoassinatura  quem assina: uma linha por signatário, que é uma
--                           pessoa (assina no celular pelo link, com desenho e
--                           selfie) ou uma filial (o certificado A1 dela). O MVP
--                           emite com uma pessoa e a filial; a tabela já serve
--                           para N signatários.
--   tblrostoconfirmacao     a selfie de quem assina documento não tem usuário:
--                           codusuario e token passam a aceitar vazio. Sem rosto
--                           marcado (o cliente), a selfie fica guardada (foto).
--
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) O modelo
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tbldocumentomodelo (
  coddocumentomodelo  bigserial PRIMARY KEY,
  documentomodelo     varchar(100) NOT NULL,              -- o nome do modelo
  texto               text NOT NULL DEFAULT '',           -- HTML do editor, com os campos marcados
  inativo             timestamp(0) without time zone,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tbldocumentomodelo_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumentomodelo_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

-- ---------------------------------------------------------------------
-- 2) O documento emitido
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tbldocumento (
  coddocumento           bigserial PRIMARY KEY,
  coddocumentomodelo     bigint,                          -- vazio = sem modelo (o PDF próprio, depois)
  codfilial              bigint NOT NULL,                 -- a empresa do documento
  titulo                 varchar(200) NOT NULL,
  texto                  text NOT NULL,                   -- preenchido e congelado na emissão
  hash                   varchar(64) NOT NULL,            -- SHA-256 do texto
  cancelado              timestamp(0) without time zone,
  codusuariocancelamento bigint,
  motivocancelamento     varchar(500),
  concluido              timestamp(0) without time zone,  -- todos assinaram, a filial por último
  arquivo                varchar(200),                    -- o PDF final assinado, em storage/app
  criacao                timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao      bigint,
  alteracao              timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao    bigint,
  CONSTRAINT fk_tbldocumento_tbldocumentomodelo
    FOREIGN KEY (coddocumentomodelo) REFERENCES tbldocumentomodelo(coddocumentomodelo) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumento_tblfilial
    FOREIGN KEY (codfilial) REFERENCES tblfilial(codfilial) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumento_tblusuario_cancelamento
    FOREIGN KEY (codusuariocancelamento) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumento_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumento_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_tbldocumento_criacao ON tbldocumento (criacao);
CREATE INDEX IF NOT EXISTS idx_tbldocumento_coddocumentomodelo ON tbldocumento (coddocumentomodelo);

-- ---------------------------------------------------------------------
-- 3) Quem assina: uma pessoa ou uma filial por linha
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tbldocumentoassinatura (
  coddocumentoassinatura bigserial PRIMARY KEY,
  coddocumento           bigint NOT NULL,
  ordem                  smallint NOT NULL DEFAULT 1,     -- a ordem em que aparecem
  codpessoa              bigint,                          -- quem assina no celular
  codfilial              bigint,                          -- ou a filial, com o certificado
  token                  uuid,                            -- o link da pessoa (a filial não tem)
  assinatura             text,                            -- o desenho, em SVG
  codrostoconfirmacao    bigint,                          -- a selfie que confirmou
  assinado               timestamp(0) without time zone,
  ip                     varchar(50),
  aparelho               varchar(500),                    -- o navegador que assinou
  criacao                timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao      bigint,
  alteracao              timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao    bigint,
  CONSTRAINT ck_tbldocumentoassinatura_quem
    CHECK ((codpessoa IS NULL) <> (codfilial IS NULL)),
  CONSTRAINT uk_tbldocumentoassinatura_token UNIQUE (token),
  CONSTRAINT uk_tbldocumentoassinatura_codrostoconfirmacao UNIQUE (codrostoconfirmacao),
  CONSTRAINT fk_tbldocumentoassinatura_tbldocumento
    FOREIGN KEY (coddocumento) REFERENCES tbldocumento(coddocumento) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumentoassinatura_tblpessoa
    FOREIGN KEY (codpessoa) REFERENCES tblpessoa(codpessoa) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumentoassinatura_tblfilial
    FOREIGN KEY (codfilial) REFERENCES tblfilial(codfilial) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumentoassinatura_tblrostoconfirmacao
    FOREIGN KEY (codrostoconfirmacao) REFERENCES tblrostoconfirmacao(codrostoconfirmacao) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumentoassinatura_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldocumentoassinatura_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_tbldocumentoassinatura_coddocumento ON tbldocumentoassinatura (coddocumento);
CREATE INDEX IF NOT EXISTS idx_tbldocumentoassinatura_codpessoa ON tbldocumentoassinatura (codpessoa);

-- ---------------------------------------------------------------------
-- 4) A selfie de quem assina documento: sem usuário e, sem rosto, com a foto
-- ---------------------------------------------------------------------
ALTER TABLE tblrostoconfirmacao ALTER COLUMN codusuario DROP NOT NULL;
ALTER TABLE tblrostoconfirmacao ALTER COLUMN token DROP NOT NULL;
ALTER TABLE tblrostoconfirmacao ADD COLUMN IF NOT EXISTS foto varchar(200);  -- a selfie guardada, em storage/app

COMMIT;
