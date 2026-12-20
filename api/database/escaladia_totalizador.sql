-- TASK-336: os totalizadores do dia corrigidos pelo RH.
-- Uma linha por totalizador, filha do dia (tblescaladia). Sem linhas, valem os do
-- ponto, que são a sugestão. A soma dos que mexem no saldo (banco + extra - falta -
-- atraso) é o saldo das batidas de quando o RH corrigiu: se as batidas mudarem, a
-- correção para de valer e o ponto avisa.
--   banco      minutos com sinal (+ entra, - sai do banco)
--   extra      hora extra, com o percentual da convenção
--   falta      o dia de falta, em minutos
--   atraso     desconto em horas na folha
--   noturno    adicional noturno (à parte: não mexe no saldo)
--   intervalo  intervalo não feito, indenizado (à parte: não mexe no saldo)

CREATE TABLE IF NOT EXISTS tblescaladiatotalizador (
  codescaladiatotalizador bigserial PRIMARY KEY,
  codescaladia            bigint NOT NULL,
  totalizador             varchar(20) NOT NULL,
  percentual              numeric(6,2),
  minutos                 integer NOT NULL,
  criacao                 timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao       bigint,
  alteracao               timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao     bigint,
  CONSTRAINT fk_tblescaladiatotalizador_tblescaladia
    FOREIGN KEY (codescaladia) REFERENCES tblescaladia(codescaladia) ON UPDATE CASCADE,
  CONSTRAINT cns_tblescaladiatotalizador_totalizador
    CHECK (totalizador IN ('banco', 'extra', 'falta', 'atraso', 'noturno', 'intervalo')),
  CONSTRAINT cns_tblescaladiatotalizador_percentual
    CHECK ((totalizador = 'extra') = (percentual IS NOT NULL)),
  CONSTRAINT cns_tblescaladiatotalizador_minutos
    CHECK (totalizador = 'banco' OR minutos >= 0)
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblescaladiatotalizador
  ON tblescaladiatotalizador (codescaladia, totalizador, COALESCE(percentual, 0));
