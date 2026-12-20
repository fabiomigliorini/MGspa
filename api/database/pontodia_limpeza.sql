-- TASK-342: tira o que o dia do ponto (TASK-339, doc-12) deixou de usar.
--
-- Roda depois do pontodia.sql e do `php artisan ponto:converter-decisoes`, que passa
-- para a correção do dia o Paga ou Folga (tblpontodia.compensacao), a diária
-- (tbldiaria.ponto) e o DSR (tblpontodsr).
--
-- Ficam para depois da assinatura como documento (TASK-337, TASK-341):
-- tblescalasemana, tblescalaciente, tblpontociente e tblpontodia.codescalasemana.

SET search_path TO mgsis;

BEGIN;

-- o histórico das mudanças do dia: o dia guarda a última alteração e quem fez
DROP TABLE tblescalaalteracao;

-- o DSR é o totalizador dsr no domingo
DROP TABLE tblpontodsr;

-- a diária com batida é a correção do dia (horas com a diária = desconsiderado)
ALTER TABLE tbldiaria DROP CONSTRAINT cns_tbldiaria_ponto;
ALTER TABLE tbldiaria DROP COLUMN ponto;

-- o setor e o horário vão para o turno (tblpontodiahorario); Paga ou Folga é a carga
-- do dia; a confirmação do dia saiu
ALTER TABLE tblpontodia DROP CONSTRAINT fk_tblescaladia_tblsetor;
ALTER TABLE tblpontodia DROP CONSTRAINT fk_tblescaladia_tblunidadenegocio;
ALTER TABLE tblpontodia DROP CONSTRAINT cns_tblescaladia_compensacao;
ALTER TABLE tblpontodia
    DROP COLUMN codunidadenegocio,
    DROP COLUMN codsetor,
    DROP COLUMN horario,
    DROP COLUMN compensacao,
    DROP COLUMN confirmada,
    DROP COLUMN confirmacao,
    DROP COLUMN codusuarioconfirmacao;

-- a batida diz de quem é pelo dia (tblbatida.codpontodia): a incluída, a do celular e a
-- do Secullum (número do ponto no lugar do PIS) sempre têm dia. A que ainda não tem
-- ganha o dia (a de antes de 14/12 também: o ponto não conta antes, mas a batida
-- continua sabendo de quem é). A do relógio por PIS sem dia continua pelo PIS.
INSERT INTO tblpontodia (codcolaborador, data, tipo, carga, motivo)
SELECT DISTINCT ON (b.codcolaborador, (b.batida - interval '300 minutes')::date)
    b.codcolaborador, (b.batida - interval '300 minutes')::date, 'T',
    COALESCE((
        SELECT round(cc.cargasemanal * 60 / 5)
        FROM tblcolaboradorcargo cc
        WHERE cc.codcolaborador = b.codcolaborador
          AND cc.inicio <= (b.batida - interval '300 minutes')::date
        ORDER BY cc.inicio DESC
        LIMIT 1
    ), 504),
    'Batida em dia sem escala'
FROM tblbatida b
WHERE b.codpontodia IS NULL AND b.codcolaborador IS NOT NULL
ON CONFLICT (codcolaborador, data) DO NOTHING;

UPDATE tblbatida b
SET codpontodia = d.codpontodia
FROM tblpontodia d
WHERE b.codpontodia IS NULL AND b.codcolaborador IS NOT NULL
  AND d.codcolaborador = b.codcolaborador
  AND d.data = (b.batida - interval '300 minutes')::date;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM tblbatida WHERE codpontodia IS NULL AND (origem IN ('I', 'P') OR codcolaborador IS NOT NULL)) THEN
        RAISE EXCEPTION 'Sobrou batida com colaborador e sem dia';
    END IF;
END $$;

-- a incluída e a do celular nascem no dia; o dia com batida delas não se apaga (o SET NULL
-- da fk esbarra no check)
ALTER TABLE tblbatida DROP CONSTRAINT cns_tblbatida_origem;
ALTER TABLE tblbatida DROP CONSTRAINT cns_tblbatida_repp;
ALTER TABLE tblbatida ADD CONSTRAINT cns_tblbatida_origem CHECK (
    (origem = 'O' AND codrelogioponto IS NOT NULL AND nsr IS NOT NULL AND pis IS NOT NULL)
    OR (origem = 'I' AND motivo IS NOT NULL AND codpontodia IS NOT NULL)
    OR origem = 'P'
);
ALTER TABLE tblbatida ADD CONSTRAINT cns_tblbatida_repp CHECK (
    origem <> 'P' OR (codpdv IS NOT NULL AND codfilial IS NOT NULL AND nsr IS NOT NULL AND codpontodia IS NOT NULL)
);
DROP INDEX ix_tblbatida_codcolaborador;
ALTER TABLE tblbatida DROP CONSTRAINT fk_tblbatida_tblcolaborador;
ALTER TABLE tblbatida DROP COLUMN codcolaborador;

COMMIT;
