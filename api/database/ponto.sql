-- =====================================================================
-- Ponto completo para desligar o Secullum (TASK-312, fase 6 do doc-10)
--
-- O QUE MUDA:
--   tblbatida              a batida passa a ter origem: "O" do relogio (como
--                          hoje) ou "I" incluida a mao pelo gerente ou pelo RH,
--                          com motivo. A incluida nao tem relogio nem NSR.
--                          desconsiderada: nula = o ponto decide (batida
--                          repetida); true/false = o gerente ou o RH decidiu.
--                          A batida original nunca muda (Portaria 671, art. 82).
--   tblrelogioponto        numerofabricacao do REP-C, lido do cabecalho do AFD,
--                          para o AEJ.
--   tblcolaborador         bancohoras: tem acordo individual de banco de horas.
--   tblgestacao            gestacoes da colaboradora (banco proibido ate 5 meses
--                          depois do parto, cl. 24 H da convencao).
--   tblatestado            atestado medico e os outros abonos (amamentacao,
--                          consulta de filho, vestibular, abono), com a foto.
--   tblescaladia           compensacao do domingo/feriado trabalhado (P paga,
--                          F folga) e, na folga a mais, o dia que ela compensa.
--   tbldiaria              ponto: diaria de CLT com batida no dia, as horas
--                          ficam com a diaria (D) ou entram no ponto (P).
--   tblpontomes            o mes do ponto (26 a 25): fechado ou aberto.
--   tblpontodia            a apuracao de cada dia, gravada no fechamento.
--   tblpontodsr            a decisao do DSR, por colaborador e semana.
--   tblbancohoras          lancamentos do banco que nao vem do dia: saldo
--                          inicial, pago, descontado, passado, rescisao.
--   tblpontociente         o ciente do espelho do mes, com a assinatura.
--
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) Batidas: origem e tratamento
-- ---------------------------------------------------------------------
ALTER TABLE tblbatida ALTER COLUMN codrelogioponto DROP NOT NULL;
ALTER TABLE tblbatida ALTER COLUMN nsr DROP NOT NULL;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS origem char(1) NOT NULL DEFAULT 'O';
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS motivo varchar(150);
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS desconsiderada boolean;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS tratamento timestamp(0) without time zone;
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS codusuariotratamento bigint;

ALTER TABLE tblbatida DROP CONSTRAINT IF EXISTS cns_tblbatida_origem;
ALTER TABLE tblbatida ADD CONSTRAINT cns_tblbatida_origem CHECK (
  (origem = 'O' AND codrelogioponto IS NOT NULL AND nsr IS NOT NULL)
  OR (origem = 'I' AND motivo IS NOT NULL)
);

ALTER TABLE tblrelogioponto ADD COLUMN IF NOT EXISTS numerofabricacao varchar(17);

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
-- 3) Decisoes do dia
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
  motivo              varchar(150),
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblpontodsr_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT uk_tblpontodsr_colaborador_semana UNIQUE (codcolaborador, semana)
);

-- ---------------------------------------------------------------------
-- 4) Mes do ponto, apuracao gravada e ciente do espelho
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblpontomes (
  codpontomes          bigserial PRIMARY KEY,
  inicio               date NOT NULL,                   -- dia 26
  fim                  date NOT NULL,                   -- dia 25
  fechado              timestamp(0) without time zone,  -- nulo = aberto
  codusuariofechamento bigint,
  criacao              timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao    bigint,
  alteracao            timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao  bigint,
  CONSTRAINT uk_tblpontomes_inicio UNIQUE (inicio),
  CONSTRAINT cns_tblpontomes_periodo CHECK (fim > inicio)
);

CREATE TABLE IF NOT EXISTS tblpontodia (
  codpontodia         bigserial PRIMARY KEY,
  codpontomes         bigint NOT NULL,
  codcolaborador      bigint NOT NULL,
  data                date NOT NULL,
  banco               integer NOT NULL DEFAULT 0,       -- minutos que entraram no banco
  dados               jsonb NOT NULL,                   -- a apuracao do dia inteira
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  CONSTRAINT fk_tblpontodia_tblpontomes
    FOREIGN KEY (codpontomes) REFERENCES tblpontomes(codpontomes) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblpontodia_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT uk_tblpontodia_colaborador_data UNIQUE (codcolaborador, data)
);
CREATE INDEX IF NOT EXISTS idx_tblpontodia_codpontomes ON tblpontodia (codpontomes);

CREATE TABLE IF NOT EXISTS tblpontociente (
  codpontociente        bigserial PRIMARY KEY,
  codpontomes           bigint NOT NULL,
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
  CONSTRAINT fk_tblpontociente_tblpontomes
    FOREIGN KEY (codpontomes) REFERENCES tblpontomes(codpontomes) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpontociente_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblpontociente_codcolaborador ON tblpontociente (codcolaborador, assinado);

-- ---------------------------------------------------------------------
-- 5) Banco de horas: o que nao vem do dia
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblbancohoras (
  codbancohoras       bigserial PRIMARY KEY,
  codcolaborador      bigint NOT NULL,
  data                date NOT NULL,
  tipo                char(1) NOT NULL,                 -- I inicial, P pago, D descontado, S passado, R rescisao
  minutos             integer NOT NULL,                 -- + entra no banco, - sai
  motivo              varchar(150),
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblbancohoras_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT cns_tblbancohoras_tipo CHECK (tipo IN ('I', 'P', 'D', 'S', 'R'))
);
CREATE INDEX IF NOT EXISTS idx_tblbancohoras_codcolaborador ON tblbancohoras (codcolaborador, data);

COMMIT;
