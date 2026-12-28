-- TASK-379: o fechamento do ponto por colaborador e o dia conferido por unidade.
--
-- tblpontofechamento   uma linha = o ponto do colaborador está fechado no período (quem e
--                      quando na criação). Reabrir apaga a linha. O período
--                      (tblperiodo.pontofechado) só fecha com todos os que batem ponto fechados.
-- tblpontoconferencia  uma linha = o RH conferiu o ponto da unidade naquele dia. Só marca:
--                      não trava nada. Desmarcar apaga a linha.

BEGIN;

CREATE TABLE IF NOT EXISTS tblpontofechamento (
  codpontofechamento  bigserial PRIMARY KEY,
  codperiodo          bigint NOT NULL,
  codcolaborador      bigint NOT NULL,
  criacao             timestamp(0) without time zone NOT NULL DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT uk_tblpontofechamento UNIQUE (codperiodo, codcolaborador),
  CONSTRAINT fk_tblpontofechamento_tblperiodo
    FOREIGN KEY (codperiodo) REFERENCES tblperiodo(codperiodo) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpontofechamento_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpontofechamento_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblpontofechamento_codcolaborador ON tblpontofechamento (codcolaborador);

CREATE TABLE IF NOT EXISTS tblpontoconferencia (
  codpontoconferencia bigserial PRIMARY KEY,
  codunidadenegocio   bigint NOT NULL,
  data                date NOT NULL,
  criacao             timestamp(0) without time zone NOT NULL DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT uk_tblpontoconferencia UNIQUE (data, codunidadenegocio),
  CONSTRAINT fk_tblpontoconferencia_tblunidadenegocio
    FOREIGN KEY (codunidadenegocio) REFERENCES tblunidadenegocio(codunidadenegocio) ON UPDATE CASCADE,
  CONSTRAINT fk_tblpontoconferencia_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

COMMIT;
