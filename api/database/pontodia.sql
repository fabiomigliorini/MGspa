-- =====================================================================
-- TASK-339: o dia do ponto (doc-12)
--
-- A escala de verdade passa a ser o dia do ponto: uma linha por
-- colaborador e data, que o RH altera à vontade e o colaborador vê ao vivo.
-- O dia guarda a carga e as contas (totalizadores), os turnos com o setor
-- de cada um, e as batidas apontam para ele.
--
-- O QUE MUDA:
--   tblpontodia (a de antes)   a foto do fechamento (banco, dados) sai: fechar
--                              o período só trava os dias. Recusa se algum
--                              período tiver o ponto fechado: reabra antes.
--   tblescaladia               vira a tblpontodia (codescaladia vira
--                              codpontodia, codescaladiacompensada vira
--                              codpontodiacompensada), com:
--                                carga               minutos devidos no dia
--                                correcao            o RH assumiu a conta do dia
--                                codusuariocorrecao  quem
--   tblpontodiahorario         os turnos do dia (saem do horario jsonb), cada
--                              um no seu setor. O dia sem turno fica no setor
--                              do colaborador no período do RH.
--   tblescaladiatotalizador    vira a tblpontodiatotalizador, com abono,
--                              desconsiderado, interjornada e dsr:
--                                banco           ± entra e sai do banco
--                                extra           hora extra, com o percentual
--                                falta           falta, em minutos
--                                atraso          desconto na folha
--                                abono           falta abonada (atestado, abono)
--                                desconsiderado  ± o que não conta (tolerância,
--                                                almoço indenizado, diária)
--                                noturno         adicional noturno (à parte)
--                                intervalo       almoço não feito (à parte)
--                                interjornada    menos de 11 h (à parte)
--                                dsr             DSR descontado (à parte)
--                              Os do saldo fecham com as batidas:
--                                banco + extra - falta - atraso - abono
--                                + desconsiderado = trabalhado - carga
--   tblbatida                  codpontodia: o dia do ponto da batida (a de até
--                              as 5h é do dia anterior). O RH muda.
--
-- As decisões de antes (Paga ou Folga, diária com batida e DSR) viram a
-- correção do dia no comando `php artisan ponto:converter-decisoes`, depois
-- deste script. As colunas e tabelas de antes saem no pontodia_limpeza.sql
-- (TASK-342), depois do comando.
-- =====================================================================

BEGIN;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM tblperiodo WHERE pontofechado IS NOT NULL)
     OR EXISTS (SELECT 1 FROM tblpontodia) THEN
    RAISE EXCEPTION 'Há período com o ponto fechado: reabra o ponto do período antes de rodar este script e feche de novo depois.';
  END IF;
END $$;

-- a foto do fechamento de antes
DROP TABLE tblpontodia;

-- ---------------------------------------------------------------------
-- tblescaladia vira tblpontodia
-- ---------------------------------------------------------------------

ALTER TABLE tblescaladia RENAME TO tblpontodia;
ALTER TABLE tblpontodia RENAME COLUMN codescaladia TO codpontodia;
ALTER TABLE tblpontodia RENAME COLUMN codescaladiacompensada TO codpontodiacompensada;
ALTER SEQUENCE tblescaladia_codescaladia_seq RENAME TO tblpontodia_codpontodia_seq;
ALTER INDEX tblescaladia_pkey RENAME TO tblpontodia_pkey;
ALTER INDEX idx_tblescaladia_codescalasemana RENAME TO idx_tblpontodia_codescalasemana;
ALTER INDEX idx_tblescaladia_data RENAME TO idx_tblpontodia_data;
ALTER TABLE tblpontodia RENAME CONSTRAINT uk_tblescaladia_colaborador_data TO uk_tblpontodia_colaborador_data;
ALTER TABLE tblpontodia RENAME CONSTRAINT cns_tblescaladia_tipo TO cns_tblpontodia_tipo;
ALTER TABLE tblpontodia RENAME CONSTRAINT fk_tblescaladia_tblescalasemana TO fk_tblpontodia_tblescalasemana;
ALTER TABLE tblpontodia RENAME CONSTRAINT fk_tblescaladia_tblcolaborador TO fk_tblpontodia_tblcolaborador;
ALTER TABLE tblpontodia RENAME CONSTRAINT fk_tblescaladia_compensada TO fk_tblpontodia_compensada;

-- o dia nasce também da batida e da conta, sem a semana da publicação
ALTER TABLE tblpontodia ALTER COLUMN codescalasemana DROP NOT NULL;

ALTER TABLE tblpontodia
  ADD COLUMN carga integer NOT NULL DEFAULT 0,
  ADD COLUMN correcao timestamp(0) without time zone,
  ADD COLUMN codusuariocorrecao bigint,
  ADD CONSTRAINT cns_tblpontodia_carga CHECK (carga >= 0),
  ADD CONSTRAINT fk_tblpontodia_tblusuario_correcao
    FOREIGN KEY (codusuariocorrecao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE;

-- a carga de antes: a do cargo no dia de trabalho (carga semanal ÷ 5); o
-- ponto acerta a sugestão na próxima conta
UPDATE tblpontodia d
SET carga = COALESCE((
    SELECT round(cc.cargasemanal * 60 / 5)::integer
    FROM tblcolaboradorcargo cc
    WHERE cc.codcolaborador = d.codcolaborador AND cc.inicio <= d.data
    ORDER BY cc.inicio DESC
    LIMIT 1
  ), 504)
WHERE d.tipo = 'T';

-- ---------------------------------------------------------------------
-- os turnos do dia
-- ---------------------------------------------------------------------

CREATE TABLE tblpontodiahorario (
  codpontodiahorario  bigserial PRIMARY KEY,
  codpontodia         bigint NOT NULL,
  entrada             timestamp(0) without time zone NOT NULL,
  saida               timestamp(0) without time zone NOT NULL,
  codsetor            bigint NOT NULL,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblpontodiahorario_tblpontodia
    FOREIGN KEY (codpontodia) REFERENCES tblpontodia(codpontodia) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblpontodiahorario_tblsetor
    FOREIGN KEY (codsetor) REFERENCES tblsetor(codsetor) ON UPDATE CASCADE,
  CONSTRAINT cns_tblpontodiahorario_saida CHECK (saida > entrada)
);

CREATE INDEX idx_tblpontodiahorario_codpontodia ON tblpontodiahorario (codpontodia, entrada);
CREATE INDEX idx_tblpontodiahorario_codsetor ON tblpontodiahorario (codsetor);

-- do horario jsonb ([["07:30","11:30"], ...]); o setor era o do dia
INSERT INTO tblpontodiahorario (codpontodia, entrada, saida, codsetor,
  criacao, codusuariocriacao, alteracao, codusuarioalteracao)
SELECT d.codpontodia,
  d.data + (t.trecho->>0)::time,
  d.data + (t.trecho->>1)::time,
  d.codsetor,
  d.criacao, d.codusuariocriacao, d.alteracao, d.codusuarioalteracao
FROM tblpontodia d
CROSS JOIN LATERAL jsonb_array_elements(d.horario) AS t(trecho)
WHERE d.horario IS NOT NULL AND jsonb_typeof(d.horario) = 'array';

-- o dia de trabalho sem horário fora do setor do cadastro perde o lugar (não tem turno)
DO $$
DECLARE n integer;
BEGIN
  SELECT count(*) INTO n
  FROM tblpontodia d
  WHERE d.tipo = 'T'
    AND (d.horario IS NULL OR jsonb_array_length(d.horario) = 0)
    AND d.codsetor IS DISTINCT FROM (
      SELECT pc.codsetor
      FROM tblperiodocolaborador pc
      JOIN tblperiodo per ON per.codperiodo = pc.codperiodo
      WHERE pc.codcolaborador = d.codcolaborador AND pc.codsetor IS NOT NULL
        AND per.periodoinicial <= d.data + time '23:59:59'
      ORDER BY per.periodoinicial DESC, per.codperiodo DESC
      LIMIT 1
    );
  IF n > 0 THEN
    RAISE NOTICE '% dia(s) de trabalho sem horário fora do setor do cadastro: ficam no setor do cadastro.', n;
  END IF;
END $$;

-- ---------------------------------------------------------------------
-- os totalizadores do dia
-- ---------------------------------------------------------------------

ALTER TABLE tblescaladiatotalizador RENAME TO tblpontodiatotalizador;
ALTER TABLE tblpontodiatotalizador RENAME COLUMN codescaladiatotalizador TO codpontodiatotalizador;
ALTER TABLE tblpontodiatotalizador RENAME COLUMN codescaladia TO codpontodia;
ALTER SEQUENCE tblescaladiatotalizador_codescaladiatotalizador_seq
  RENAME TO tblpontodiatotalizador_codpontodiatotalizador_seq;
ALTER INDEX tblescaladiatotalizador_pkey RENAME TO tblpontodiatotalizador_pkey;
ALTER INDEX uk_tblescaladiatotalizador RENAME TO uk_tblpontodiatotalizador;
ALTER TABLE tblpontodiatotalizador
  RENAME CONSTRAINT fk_tblescaladiatotalizador_tblescaladia TO fk_tblpontodiatotalizador_tblpontodia;
ALTER TABLE tblpontodiatotalizador
  DROP CONSTRAINT cns_tblescaladiatotalizador_totalizador,
  DROP CONSTRAINT cns_tblescaladiatotalizador_percentual,
  DROP CONSTRAINT cns_tblescaladiatotalizador_minutos,
  ADD CONSTRAINT cns_tblpontodiatotalizador_totalizador CHECK (totalizador IN (
    'banco', 'extra', 'falta', 'atraso', 'abono', 'desconsiderado',
    'noturno', 'intervalo', 'interjornada', 'dsr')),
  ADD CONSTRAINT cns_tblpontodiatotalizador_percentual
    CHECK ((totalizador = 'extra') = (percentual IS NOT NULL)),
  ADD CONSTRAINT cns_tblpontodiatotalizador_minutos
    CHECK (totalizador IN ('banco', 'desconsiderado') OR minutos >= 0);

ALTER TABLE tblpontodiatotalizador DROP CONSTRAINT fk_tblpontodiatotalizador_tblpontodia;
ALTER TABLE tblpontodiatotalizador ADD CONSTRAINT fk_tblpontodiatotalizador_tblpontodia
  FOREIGN KEY (codpontodia) REFERENCES tblpontodia(codpontodia) ON UPDATE CASCADE ON DELETE CASCADE;

-- os dias que o RH corrigiu (TASK-336) ficam com a correção
UPDATE tblpontodia d
SET correcao = t.alteracao, codusuariocorrecao = t.codusuario
FROM (
  SELECT DISTINCT ON (codpontodia) codpontodia, alteracao, COALESCE(codusuarioalteracao, codusuariocriacao) AS codusuario
  FROM tblpontodiatotalizador
  ORDER BY codpontodia, alteracao DESC
) t
WHERE t.codpontodia = d.codpontodia;

-- ---------------------------------------------------------------------
-- a batida aponta para o dia do ponto
-- ---------------------------------------------------------------------

ALTER TABLE tblbatida
  ADD COLUMN codpontodia bigint,
  ADD CONSTRAINT fk_tblbatida_tblpontodia
    FOREIGN KEY (codpontodia) REFERENCES tblpontodia(codpontodia) ON UPDATE CASCADE ON DELETE SET NULL;

CREATE INDEX ix_tblbatida_codpontodia ON tblbatida (codpontodia) WHERE codpontodia IS NOT NULL;

-- o dono da batida: o colaborador da incluída, ou quem tem o PIS no dia
-- (contratado até o dia e não demitido antes); a de até as 5h é do dia anterior
UPDATE tblbatida b
SET codpontodia = d.codpontodia
FROM tblpontodia d
WHERE d.data = (b.batida - interval '5 hours')::date
  AND d.codcolaborador = COALESCE(b.codcolaborador, (
    SELECT c.codcolaborador
    FROM tblcolaborador c
    JOIN tblpessoa p ON p.codpessoa = c.codpessoa
    WHERE p.pispasep = b.pis
      AND c.contratacao <= (b.batida - interval '5 hours')::date
      AND (c.rescisao IS NULL OR c.rescisao >= (b.batida - interval '5 hours')::date)
    ORDER BY c.contratacao DESC
    LIMIT 1
  ))
  AND b.batida >= (SELECT min(data) FROM tblpontodia);

COMMIT;
