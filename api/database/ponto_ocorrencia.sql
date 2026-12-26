-- TASK-375: as ocorrências do dia do ponto e o desconto do DSR marcado no dia.
--
-- As ocorrências são os fatos das batidas contra a escala e a lei, fora das contas do
-- dia (tblpontodiatotalizador): o ponto regrava a cada batida, também no dia que o RH
-- corrigiu, e o fechamento congela. Uma linha por ocorrência, filha do dia:
--   turno           faltou um turno da escala (minutos do turno)
--   entrada         chegou atrasado (minutos depois do início da escala)
--   saida           saiu antes (minutos antes do fim da escala)
--   intervalolongo  intervalo maior que 2 h (minutos acima de 2 h; art. 71)
--   jornada         mais de 2 h extras no dia (minutos acima do limite; art. 59)
--   continuo        mais de 6 h direto sem intervalo (minutos acima de 6 h; art. 71)
--   seguido         7º dia seguido sem folga (minutos trabalhados no dia; OJ 410)
--   domingo         domingo trabalhado acima do limite (minutos trabalhados no dia;
--                   Lei 10.101/2000 art. 6º; mulher, art. 386)
-- O RH ignora a ocorrência (ignorada, por quem, e os minutos de quando ignorou): se
-- os minutos mudarem, ela volta a valer.

CREATE TABLE IF NOT EXISTS tblpontodiaocorrencia (
  codpontodiaocorrencia bigserial PRIMARY KEY,
  codpontodia           bigint NOT NULL,
  ocorrencia            varchar(20) NOT NULL,
  minutos               integer NOT NULL DEFAULT 0,
  ignorada              timestamp(0) without time zone,
  codusuarioignorada    bigint,
  minutosignorada       integer,
  criacao               timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao     bigint,
  alteracao             timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao   bigint,
  CONSTRAINT fk_tblpontodiaocorrencia_tblpontodia
    FOREIGN KEY (codpontodia) REFERENCES tblpontodia(codpontodia) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblpontodiaocorrencia_tblusuario_ignorada
    FOREIGN KEY (codusuarioignorada) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT cns_tblpontodiaocorrencia_ocorrencia
    CHECK (ocorrencia IN ('turno', 'entrada', 'saida', 'intervalolongo', 'jornada', 'continuo',
      'seguido', 'domingo')),
  CONSTRAINT cns_tblpontodiaocorrencia_minutos CHECK (minutos >= 0),
  CONSTRAINT cns_tblpontodiaocorrencia_ignorada
    CHECK ((ignorada IS NULL) = (minutosignorada IS NULL))
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblpontodiaocorrencia
  ON tblpontodiaocorrencia (codpontodia, ocorrencia);

-- O desconto do DSR marcado no dia pelo gerente ou pelo RH: null segue o ponto (falta do
-- dia ou de um turno desconta), true desconta, false não desconta. Muda enquanto o
-- período do domingo estiver aberto, mesmo com o dia já fechado.
ALTER TABLE tblpontodia ADD COLUMN IF NOT EXISTS descontadsr boolean;
ALTER TABLE tblpontodia ADD COLUMN IF NOT EXISTS decisaodsr timestamp(0) without time zone;
ALTER TABLE tblpontodia ADD COLUMN IF NOT EXISTS codusuariodecisaodsr bigint;
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tblpontodia_tblusuario_decisaodsr') THEN
    ALTER TABLE tblpontodia ADD CONSTRAINT fk_tblpontodia_tblusuario_decisaodsr
      FOREIGN KEY (codusuariodecisaodsr) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE;
  END IF;
END $$;
