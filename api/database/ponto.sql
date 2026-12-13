-- =====================================================================
-- Ponto completo para desligar o Secullum (TASK-312, fase 6 do doc-10;
-- acertado na TASK-316)
--
-- O QUE MUDA:
--   tblbatida              a batida passa a ter origem: "O" (original) lida do
--                          AFD do relogio, com relogio e NSR, ou "I" incluida a
--                          mao pelo gerente ou pelo RH, com motivo e o
--                          colaborador (a incluida nao depende do PIS).
--                          desconsiderada: nula = o ponto decide (batida
--                          repetida); true/false = o gerente ou o RH decidiu.
--                          A batida original nunca muda (Portaria 671, art. 82).
--   tblrelogioponto        numerofabricacao: o numero de fabricacao do REP-C
--                          (17 digitos), lido da pagina do relogio a cada
--                          importacao, para o AEJ. Unico entre os ativos.
--   tblcolaborador         bancohoras: tem acordo individual de banco de horas.
--   tblgestacao            gestacoes da colaboradora (banco proibido ate 5 meses
--                          depois do parto, cl. 24 H da convencao).
--   tblatestado            atestado medico e os outros abonos (amamentacao,
--                          consulta de filho, vestibular, abono), com a foto.
--   tblescaladia           compensacao do domingo/feriado trabalhado (P paga,
--                          F folga) e, na folga a mais, o dia que ela compensa.
--   tbldiaria              ponto: diaria de CLT com batida no dia, as horas
--                          ficam com a diaria (D) ou entram no ponto (P).
--   tblconvencao           a convencao coletiva, com vigencia: percentuais da
--                          hora extra, do domingo e do feriado, prazo da folga
--                          a mais, meses do banco e o nome que sai no relatorio.
--   tblperiodo             o ponto segue o periodo do RH (o mesmo da meta):
--                          pontofechado e codusuariopontofechamento fecham o
--                          ponto do periodo, separado do status A/F da meta.
--   tblpontodia            a apuracao de cada dia, gravada no fechamento.
--   tblpontodsr            a decisao do DSR, por colaborador e semana, com as
--                          faltas e os atrasos de quando foi tomada (se mudarem,
--                          o ponto pede de novo).
--   tblbancohoras          lancamentos do banco que nao vem do dia:
--                            I saldo inicial (RH)
--                            A ajuste (RH, com motivo)
--                            P fechamento: a sobra paga na folha (zera o banco)
--                            D fechamento: o negativo descontado na folha
--                            S fechamento: o negativo passado para o banco seguinte
--                            T o negativo trazido do banco anterior (dia seguinte ao S)
--                            R rescisao: a sobra paga, o negativo perdoado (cl. 24 G e I)
--   tblpontociente         o ciente do espelho do periodo, com a assinatura.
--
-- Rodar DEPOIS do periodo_sem_sobreposicao.sql.
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 0) Quem rodou a versao antiga (dev): tblpontomes sai. So se estiver vazia.
-- ---------------------------------------------------------------------
DO $$
BEGIN
  IF to_regclass('tblpontomes') IS NOT NULL THEN
    IF EXISTS (SELECT 1 FROM tblpontomes) OR EXISTS (SELECT 1 FROM tblpontodia)
       OR EXISTS (SELECT 1 FROM tblpontociente) THEN
      RAISE EXCEPTION 'tblpontomes com dados: migrar a mao para o codperiodo antes';
    END IF;
    DROP TABLE tblpontodia;
    DROP TABLE tblpontociente;
    DROP TABLE tblpontomes;
  END IF;
END $$;

-- ---------------------------------------------------------------------
-- 1) Batidas: origem e tratamento
-- ---------------------------------------------------------------------
ALTER TABLE tblbatida ALTER COLUMN codrelogioponto DROP NOT NULL;
ALTER TABLE tblbatida ALTER COLUMN nsr DROP NOT NULL;
ALTER TABLE tblbatida ALTER COLUMN pis DROP NOT NULL;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS origem char(1) NOT NULL DEFAULT 'O';
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS codcolaborador bigint;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS motivo varchar(150);
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS desconsiderada boolean;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS tratamento timestamp(0) without time zone;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS codusuariotratamento bigint;

COMMENT ON COLUMN tblbatida.origem IS 'O original, lida do AFD do relogio; I incluida a mao, com motivo; P do REP-P (TASK-313)';
COMMENT ON COLUMN tblbatida.codcolaborador IS 'O colaborador da batida, sem depender do PIS (incluida e REP-P); nulo na do relogio, que vai pelo PIS';

ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS fk_tblbatida_tblcolaborador;
ALTER TABLE tblbatida ADD CONSTRAINT fk_tblbatida_tblcolaborador
  FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE;

ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS cns_tblbatida_origem;
ALTER TABLE tblbatida ADD CONSTRAINT cns_tblbatida_origem CHECK (
  (origem = 'O' AND codrelogioponto IS NOT NULL AND nsr IS NOT NULL AND pis IS NOT NULL)
  OR (origem = 'I' AND motivo IS NOT NULL AND codcolaborador IS NOT NULL)
  OR origem = 'P' -- marcação do REP-P (TASK-313): o detalhe fica na cns_tblbatida_repp
);
CREATE INDEX IF NOT EXISTS ix_tblbatida_codcolaborador ON tblbatida (codcolaborador, batida)
  WHERE codcolaborador IS NOT NULL;

ALTER TABLE tblrelogioponto ADD COLUMN IF NOT EXISTS numerofabricacao varchar(17);
COMMENT ON COLUMN tblrelogioponto.numerofabricacao IS
  'Numero de fabricacao do REP-C (17 digitos), lido da pagina do relogio a cada importacao, para o AEJ';
CREATE UNIQUE INDEX IF NOT EXISTS uk_tblrelogioponto_numerofabricacao ON tblrelogioponto (numerofabricacao)
  WHERE inativo IS NULL AND numerofabricacao IS NOT NULL;

-- ---------------------------------------------------------------------
-- 2) Cadastros do colaborador
-- ---------------------------------------------------------------------
ALTER TABLE tblcolaborador ADD COLUMN IF NOT EXISTS bancohoras boolean NOT NULL DEFAULT false;

CREATE TABLE IF NOT EXISTS tblgestacao (
  codgestacao         bigserial PRIMARY KEY,
  codcolaborador      bigint NOT NULL,
  inicio              date NOT NULL,                    -- inicio da gestacao
  previsaoparto       date,
  parto               date,
  perda               date,                             -- perda do bebe
  semanasperda        smallint,                         -- semanas de gestacao na perda
  observacoes         text,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblgestacao_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT cns_tblgestacao_fim CHECK (parto IS NULL OR perda IS NULL),
  CONSTRAINT cns_tblgestacao_perda CHECK (perda IS NULL OR semanasperda IS NOT NULL)
);
CREATE INDEX IF NOT EXISTS idx_tblgestacao_codcolaborador ON tblgestacao (codcolaborador, inicio);

CREATE TABLE IF NOT EXISTS tblatestado (
  codatestado         bigserial PRIMARY KEY,
  codcolaborador      bigint NOT NULL,
  tipo                varchar(20) NOT NULL,             -- atestado, amamentacao, filho, vestibular, abono
  inicio              date NOT NULL,
  fim                 date NOT NULL,
  horainicio          time(0),                          -- nulas = dias inteiros
  horafim             time(0),
  emissao             date,                             -- do documento
  medico              varchar(100),
  crm                 varchar(20),
  cid                 varchar(10),
  motivo              varchar(150),
  arquivo             varchar(100),                     -- foto ou PDF no disco "atestado"
  observacoes         text,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblatestado_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT cns_tblatestado_tipo CHECK (tipo IN ('atestado', 'amamentacao', 'filho', 'vestibular', 'abono')),
  CONSTRAINT cns_tblatestado_periodo CHECK (fim >= inicio),
  CONSTRAINT cns_tblatestado_horas CHECK (
    (horainicio IS NULL AND horafim IS NULL)
    OR (horainicio IS NOT NULL AND horafim IS NOT NULL AND horafim > horainicio)
  )
);
CREATE INDEX IF NOT EXISTS idx_tblatestado_codcolaborador ON tblatestado (codcolaborador, inicio);

-- ---------------------------------------------------------------------
-- 3) Convencao coletiva, com vigencia: vale a de inicio mais recente ate o dia
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblconvencao (
  codconvencao        bigserial PRIMARY KEY,
  convencao           varchar(150) NOT NULL,            -- o nome que sai no relatorio
  inicio              date NOT NULL,
  percentualextra     numeric(5,2) NOT NULL,            -- hora extra e a sobra do banco paga
  percentualdomingo   numeric(5,2) NOT NULL,
  percentualferiado   numeric(5,2) NOT NULL,            -- 100 = em dobro
  prazofolga          smallint NOT NULL,                -- dias para a folga a mais do domingo ou feriado
  mesesbanco          smallint NOT NULL,                -- prazo do banco de horas
  observacoes         text,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT uk_tblconvencao_inicio UNIQUE (inicio),
  CONSTRAINT cns_tblconvencao_valores CHECK (
    percentualextra >= 50 AND percentualdomingo >= 0 AND percentualferiado >= 0
    AND prazofolga > 0 AND mesesbanco > 0
  )
);

-- a convencao de quando o ponto comecou; a seguinte o RH cadastra
INSERT INTO tblconvencao (convencao, inicio, percentualextra, percentualdomingo, percentualferiado,
  prazofolga, mesesbanco)
SELECT 'Convenção Sintracom/MT × Fecomércio/MT 2025/2027', '2026-12-14', 60, 110, 100, 15, 6
WHERE NOT EXISTS (SELECT 1 FROM tblconvencao);

-- ---------------------------------------------------------------------
-- 4) Decisoes do dia
-- ---------------------------------------------------------------------
ALTER TABLE tblescaladia ADD COLUMN IF NOT EXISTS compensacao char(1);
ALTER TABLE tblescaladia ADD COLUMN IF NOT EXISTS codescaladiacompensada bigint;
ALTER TABLE tblescaladia DROP CONSTRAINT IF EXISTS cns_tblescaladia_compensacao;
ALTER TABLE tblescaladia ADD CONSTRAINT cns_tblescaladia_compensacao
  CHECK (compensacao IS NULL OR compensacao IN ('P', 'F'));
ALTER TABLE tblescaladia DROP CONSTRAINT IF EXISTS fk_tblescaladia_compensada;
ALTER TABLE tblescaladia ADD CONSTRAINT fk_tblescaladia_compensada
  FOREIGN KEY (codescaladiacompensada) REFERENCES tblescaladia(codescaladia) ON UPDATE CASCADE ON DELETE SET NULL;

ALTER TABLE tbldiaria ADD COLUMN IF NOT EXISTS ponto char(1);
ALTER TABLE tbldiaria DROP CONSTRAINT IF EXISTS cns_tbldiaria_ponto;
ALTER TABLE tbldiaria ADD CONSTRAINT cns_tbldiaria_ponto CHECK (ponto IS NULL OR ponto IN ('D', 'P'));

CREATE TABLE IF NOT EXISTS tblpontodsr (
  codpontodsr         bigserial PRIMARY KEY,
  codcolaborador      bigint NOT NULL,
  semana              date NOT NULL,                    -- segunda-feira da semana
  desconta            boolean NOT NULL,
  faltas              smallint NOT NULL DEFAULT 0,      -- de quando foi decidido
  atrasos             smallint NOT NULL DEFAULT 0,
  motivo              varchar(150),
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblpontodsr_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT uk_tblpontodsr_colaborador_semana UNIQUE (codcolaborador, semana)
);
ALTER TABLE tblpontodsr ADD COLUMN IF NOT EXISTS faltas smallint NOT NULL DEFAULT 0;
ALTER TABLE tblpontodsr ADD COLUMN IF NOT EXISTS atrasos smallint NOT NULL DEFAULT 0;

-- ---------------------------------------------------------------------
-- 5) O ponto no periodo do RH: fechamento, apuracao gravada e ciente
-- ---------------------------------------------------------------------
ALTER TABLE tblperiodo ADD COLUMN IF NOT EXISTS pontofechado timestamp(0) without time zone;
ALTER TABLE tblperiodo ADD COLUMN IF NOT EXISTS codusuariopontofechamento bigint;
COMMENT ON COLUMN tblperiodo.pontofechado IS 'Ponto do periodo fechado (nulo = aberto), separado do status da meta';

CREATE TABLE IF NOT EXISTS tblpontodia (
  codpontodia         bigserial PRIMARY KEY,
  codperiodo          bigint NOT NULL,
  codcolaborador      bigint NOT NULL,
  data                date NOT NULL,
  banco               integer NOT NULL DEFAULT 0,       -- minutos que entraram no banco
  dados               jsonb NOT NULL,                   -- a apuracao do dia inteira
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  CONSTRAINT fk_tblpontodia_tblperiodo
    FOREIGN KEY (codperiodo) REFERENCES tblperiodo(codperiodo) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpontodia_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT uk_tblpontodia_colaborador_data UNIQUE (codcolaborador, data)
);
CREATE INDEX IF NOT EXISTS idx_tblpontodia_codperiodo ON tblpontodia (codperiodo);

CREATE TABLE IF NOT EXISTS tblpontociente (
  codpontociente        bigserial PRIMARY KEY,
  codperiodo            bigint NOT NULL,
  codcolaborador        bigint NOT NULL,
  descricao             text NOT NULL,
  assinatura            text,                           -- SVG da assinatura desenhada
  assinado              timestamp(0) without time zone,
  aparelho              varchar(500),
  ip                    varchar(50),
  codusuarioassinatura  bigint,
  criacao               timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao     bigint,
  alteracao             timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao   bigint,
  CONSTRAINT fk_tblpontociente_tblperiodo
    FOREIGN KEY (codperiodo) REFERENCES tblperiodo(codperiodo) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpontociente_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblpontociente_codcolaborador ON tblpontociente (codcolaborador, assinado);

-- ---------------------------------------------------------------------
-- 6) Banco de horas: o que nao vem do dia
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblbancohoras (
  codbancohoras       bigserial PRIMARY KEY,
  codcolaborador      bigint NOT NULL,
  data                date NOT NULL,
  tipo                char(1) NOT NULL,
  minutos             integer NOT NULL,                 -- + entra no banco, - sai
  motivo              varchar(150),
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblbancohoras_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE
);
ALTER TABLE tblbancohoras DROP CONSTRAINT IF EXISTS cns_tblbancohoras_tipo;
ALTER TABLE tblbancohoras ADD CONSTRAINT cns_tblbancohoras_tipo CHECK (tipo IN ('I', 'A', 'P', 'D', 'S', 'T', 'R'));
COMMENT ON COLUMN tblbancohoras.tipo IS
  'I saldo inicial; A ajuste; fechamento: P sobra paga, D negativo descontado, S negativo passado; '
  'T negativo trazido do banco anterior; R rescisao';
CREATE INDEX IF NOT EXISTS idx_tblbancohoras_codcolaborador ON tblbancohoras (codcolaborador, data);

COMMIT;
