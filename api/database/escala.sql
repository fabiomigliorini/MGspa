-- =====================================================================
-- Escala de folgas 5x2, ciente e diarias (doc-10)
--
-- O QUE MODELA:
--   1. Cadastros que a escala usa:
--      tblunidadenegocio.abresabado   a unidade abre no sabado
--      tblescalaabertura              abertura especial da unidade numa data
--      tblcolaboradorcargo.cargasemanal  carga semanal em horas (42 hoje, 40 depois)
--      tblcolaborador.valordiaria     valor padrao da diaria do colaborador
--      tblcolaboradorhorario          trechos do horario padrao (seg-sex / sabado)
--      tblafastamento                 afastamentos fora as ferias (maternidade, atestado...)
--   2. Rodizio: tblescalagrupo (dias de folga do grupo, dentro do setor) e
--      tblescalagrupocolaborador (quem esta no grupo; um grupo por colaborador).
--   3. A escala: tblescalasemana (semana de uma unidade, rascunho ou publicada)
--      e tblescaladia (o dia de cada colaborador). Domingo e' folga fixa.
--      tipo: T trabalha, F folga, H feriado (nao trabalha e nao conta como folga).
--      horario = [["08:00","12:00"],["13:30","17:54"]].
--      confirmada: null prevista, true tirou, false nao tirou (so' folga).
--   4. tblescalaalteracao: alteracao de dia ja' publicado (antes, depois, motivo,
--      troca com quem). tblescalaciente: ciente pedido e assinado.
--   5. tbldiaria: diaria prevista e executada (percentual), com o titulo a pagar.
--      Conta contabil "Diarias" com codigo FIXO 1002
--      (DiariaService::CODCONTACONTABIL).
--
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) Cadastros
-- ---------------------------------------------------------------------
ALTER TABLE tblunidadenegocio ADD COLUMN IF NOT EXISTS abresabado boolean NOT NULL DEFAULT true;
ALTER TABLE tblcolaboradorcargo ADD COLUMN IF NOT EXISTS cargasemanal numeric(4,1) NOT NULL DEFAULT 42;
ALTER TABLE tblcolaborador ADD COLUMN IF NOT EXISTS valordiaria numeric(14,2);

CREATE TABLE IF NOT EXISTS tblescalaabertura (
  codescalaabertura   bigserial PRIMARY KEY,
  codunidadenegocio   bigint NOT NULL,
  data                date NOT NULL,
  observacao          varchar(200),
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblescalaabertura_tblunidadenegocio
    FOREIGN KEY (codunidadenegocio) REFERENCES tblunidadenegocio(codunidadenegocio) ON UPDATE CASCADE,
  CONSTRAINT uk_tblescalaabertura_unidade_data UNIQUE (codunidadenegocio, data)
);

CREATE TABLE IF NOT EXISTS tblcolaboradorhorario (
  codcolaboradorhorario bigserial PRIMARY KEY,
  codcolaborador        bigint NOT NULL,
  sabado                boolean NOT NULL DEFAULT false,   -- false = segunda a sexta
  inicio                time(0) NOT NULL,
  fim                   time(0) NOT NULL,
  criacao               timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao     bigint,
  alteracao             timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao   bigint,
  CONSTRAINT fk_tblcolaboradorhorario_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT cns_tblcolaboradorhorario_trecho CHECK (fim > inicio)
);
CREATE INDEX IF NOT EXISTS idx_tblcolaboradorhorario_codcolaborador ON tblcolaboradorhorario (codcolaborador);

CREATE TABLE IF NOT EXISTS tblafastamento (
  codafastamento      bigserial PRIMARY KEY,
  codcolaborador      bigint NOT NULL,
  inicio              date NOT NULL,
  fim                 date NOT NULL,
  motivo              varchar(50) NOT NULL,             -- Maternidade, Atestado, INSS...
  observacoes         text,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblafastamento_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT cns_tblafastamento_periodo CHECK (fim >= inicio)
);
CREATE INDEX IF NOT EXISTS idx_tblafastamento_codcolaborador ON tblafastamento (codcolaborador, inicio);

-- ---------------------------------------------------------------------
-- 2) Rodizio
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblescalagrupo (
  codescalagrupo      bigserial PRIMARY KEY,
  codsetor            bigint NOT NULL,
  grupo               varchar(100) NOT NULL,
  dias                jsonb NOT NULL DEFAULT '[]',      -- dias de folga, na ordem do giro: 1 seg ... 6 sab
  inativo             timestamp(0) without time zone,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblescalagrupo_tblsetor
    FOREIGN KEY (codsetor) REFERENCES tblsetor(codsetor) ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS tblescalagrupocolaborador (
  codescalagrupocolaborador bigserial PRIMARY KEY,
  codescalagrupo            bigint NOT NULL,
  codcolaborador            bigint NOT NULL,
  criacao                   timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao         bigint,
  alteracao                 timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao       bigint,
  CONSTRAINT fk_tblescalagrupocolaborador_tblescalagrupo
    FOREIGN KEY (codescalagrupo) REFERENCES tblescalagrupo(codescalagrupo) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblescalagrupocolaborador_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT uk_tblescalagrupocolaborador_codcolaborador UNIQUE (codcolaborador)
);

-- ---------------------------------------------------------------------
-- 3) A escala
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblescalasemana (
  codescalasemana       bigserial PRIMARY KEY,
  codunidadenegocio     bigint NOT NULL,
  inicio                date NOT NULL,                  -- a segunda-feira
  status                char(1) NOT NULL DEFAULT 'R',   -- R rascunho, P publicada
  publicacao            timestamp(0) without time zone,
  codusuariopublicacao  bigint,
  criacao               timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao     bigint,
  alteracao             timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao   bigint,
  CONSTRAINT fk_tblescalasemana_tblunidadenegocio
    FOREIGN KEY (codunidadenegocio) REFERENCES tblunidadenegocio(codunidadenegocio) ON UPDATE CASCADE,
  CONSTRAINT fk_tblescalasemana_tblusuario_publicacao
    FOREIGN KEY (codusuariopublicacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT uk_tblescalasemana_unidade_inicio UNIQUE (codunidadenegocio, inicio),
  CONSTRAINT cns_tblescalasemana_status CHECK (status IN ('R', 'P')),
  CONSTRAINT cns_tblescalasemana_segunda CHECK (extract(isodow FROM inicio) = 1)
);

CREATE TABLE IF NOT EXISTS tblescaladia (
  codescaladia            bigserial PRIMARY KEY,
  codescalasemana         bigint NOT NULL,
  codcolaborador          bigint NOT NULL,
  data                    date NOT NULL,
  tipo                    char(1) NOT NULL,               -- T trabalha, F folga, H feriado
  codunidadenegocio       bigint,                         -- onde trabalha no dia (realocacao)
  codsetor                bigint,
  horario                 jsonb,                          -- [["08:00","12:00"],["13:30","17:54"]]
  motivo                  varchar(500),                   -- motivo da ultima alteracao
  confirmada              boolean,                        -- folga: null prevista, true tirou, false nao tirou
  confirmacao             timestamp(0) without time zone,
  codusuarioconfirmacao   bigint,
  criacao                 timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao       bigint,
  alteracao               timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao     bigint,
  CONSTRAINT fk_tblescaladia_tblescalasemana
    FOREIGN KEY (codescalasemana) REFERENCES tblescalasemana(codescalasemana) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblescaladia_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT fk_tblescaladia_tblunidadenegocio
    FOREIGN KEY (codunidadenegocio) REFERENCES tblunidadenegocio(codunidadenegocio) ON UPDATE CASCADE,
  CONSTRAINT fk_tblescaladia_tblsetor
    FOREIGN KEY (codsetor) REFERENCES tblsetor(codsetor) ON UPDATE CASCADE,
  CONSTRAINT uk_tblescaladia_colaborador_data UNIQUE (codcolaborador, data),
  CONSTRAINT cns_tblescaladia_tipo CHECK (tipo IN ('T', 'F', 'H'))
);
CREATE INDEX IF NOT EXISTS idx_tblescaladia_codescalasemana ON tblescaladia (codescalasemana);
CREATE INDEX IF NOT EXISTS idx_tblescaladia_data ON tblescaladia (data);

CREATE TABLE IF NOT EXISTS tblescalaalteracao (
  codescalaalteracao   bigserial PRIMARY KEY,
  codescaladia         bigint NOT NULL,
  antes                jsonb,
  depois               jsonb,
  motivo               varchar(500) NOT NULL,
  codcolaboradortroca  bigint,                            -- troca de folga com outro colaborador
  criacao              timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao    bigint,
  alteracao            timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao  bigint,
  CONSTRAINT fk_tblescalaalteracao_tblescaladia
    FOREIGN KEY (codescaladia) REFERENCES tblescaladia(codescaladia) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblescalaalteracao_tblcolaborador
    FOREIGN KEY (codcolaboradortroca) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblescalaalteracao_codescaladia ON tblescalaalteracao (codescaladia);

CREATE TABLE IF NOT EXISTS tblescalaciente (
  codescalaciente       bigserial PRIMARY KEY,
  codescalasemana       bigint NOT NULL,
  codcolaborador        bigint NOT NULL,
  descricao             text NOT NULL,                  -- "Publicada em 03/12" ou o que mudou
  assinatura            text,                           -- SVG da assinatura desenhada
  assinado              timestamp(0) without time zone,
  aparelho              varchar(500),                   -- user agent
  ip                    varchar(50),
  codusuarioassinatura  bigint,                         -- quem estava logado (o colaborador ou o gerente)
  criacao               timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao     bigint,
  alteracao             timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao   bigint,
  CONSTRAINT fk_tblescalaciente_tblescalasemana
    FOREIGN KEY (codescalasemana) REFERENCES tblescalasemana(codescalasemana) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblescalaciente_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT fk_tblescalaciente_tblusuario_assinatura
    FOREIGN KEY (codusuarioassinatura) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblescalaciente_codcolaborador ON tblescalaciente (codcolaborador, assinado);

-- ---------------------------------------------------------------------
-- 4) Diarias
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tbldiaria (
  coddiaria           bigserial PRIMARY KEY,
  codpessoa           bigint NOT NULL,                  -- quem fez (colaborador ou diarista sem vinculo)
  codcolaborador      bigint,                           -- preenchido quando e' colaborador
  data                date NOT NULL,
  codunidadenegocio   bigint NOT NULL,
  codsetor            bigint,
  horario             jsonb,
  valor               numeric(14,2) NOT NULL,           -- valor cheio da diaria
  percentual          numeric(5,2),                     -- executado: null = prevista
  execucao            timestamp(0) without time zone,
  codusuarioexecucao  bigint,
  codtitulo           bigint,                           -- titulo a pagar da diaria executada
  observacao          varchar(500),
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tbldiaria_tblpessoa
    FOREIGN KEY (codpessoa) REFERENCES tblpessoa(codpessoa) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldiaria_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldiaria_tblunidadenegocio
    FOREIGN KEY (codunidadenegocio) REFERENCES tblunidadenegocio(codunidadenegocio) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldiaria_tblsetor
    FOREIGN KEY (codsetor) REFERENCES tblsetor(codsetor) ON UPDATE CASCADE,
  CONSTRAINT fk_tbldiaria_tbltitulo
    FOREIGN KEY (codtitulo) REFERENCES tbltitulo(codtitulo) ON UPDATE CASCADE,
  CONSTRAINT cns_tbldiaria_valor CHECK (valor > 0),
  CONSTRAINT cns_tbldiaria_percentual CHECK (percentual IS NULL OR (percentual > 0 AND percentual <= 100))
);
CREATE INDEX IF NOT EXISTS idx_tbldiaria_data ON tbldiaria (data);
CREATE INDEX IF NOT EXISTS idx_tbldiaria_codpessoa ON tbldiaria (codpessoa, data);

-- Conta contabil das diarias, codigo FIXO (DiariaService::CODCONTACONTABIL).
INSERT INTO tblcontacontabil (codcontacontabil, contacontabil)
VALUES (1002, 'Diárias')
ON CONFLICT (codcontacontabil) DO NOTHING;

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM tblcontacontabil
                 WHERE codcontacontabil = 1002 AND contacontabil = 'Diárias') THEN
    RAISE EXCEPTION 'Conta contabil 1002 ja existe com outro nome: escolha outro codigo (e a constante DiariaService::CODCONTACONTABIL)';
  END IF;
END $$;

SELECT setval('tblcontacontabil_codcontacontabil_seq',
              GREATEST((SELECT max(codcontacontabil) FROM tblcontacontabil),
                       (SELECT last_value FROM tblcontacontabil_codcontacontabil_seq)));

COMMIT;

-- Conferencia
SELECT codcontacontabil, contacontabil FROM tblcontacontabil WHERE codcontacontabil = 1002;
SELECT codunidadenegocio, descricao, abresabado FROM tblunidadenegocio ORDER BY 1;
