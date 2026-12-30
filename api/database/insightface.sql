-- TASK-396: reconhecimento facial pelo InsightFace Server (modelo w600k_r50, prova de vida e
-- gesto conferidos no servidor). Rodar uma vez; pode rodar de novo.

-- O modelo de cada nota de semelhança: as notas de modelos diferentes não se comparam (com o
-- faceres, a pessoa certa ficava perto de 0,6 a 0,8; com o w600k_r50, perto de 0,5 a 0,75).
ALTER TABLE tblbatida ADD COLUMN IF NOT EXISTS modelorosto varchar(30);
ALTER TABLE tblrostoconfirmacao ADD COLUMN IF NOT EXISTS modelorosto varchar(30);

-- Cada tentativa de bater o ponto pelo rosto, com ou sem sucesso: só os números, sem a foto e
-- sem a assinatura. Mostra se o reconhecimento funciona (quem ficou em 1º e em 2º, com as
-- notas, a prova de vida, o gesto) e ajusta as réguas.
CREATE TABLE IF NOT EXISTS tblbatidatentativa (
    codbatidatentativa bigserial PRIMARY KEY,
    codpdv bigint NOT NULL REFERENCES tblpdv (codpdv) ON UPDATE CASCADE,
    modelorosto varchar(30) NOT NULL,
    -- reconhecido | desconhecido | afastar | vivo | semrosto
    resultado varchar(20) NOT NULL,
    vivo numeric(5,4),
    codpessoa bigint REFERENCES tblpessoa (codpessoa) ON UPDATE CASCADE,
    semelhanca numeric(5,4),
    codpessoasegundo bigint REFERENCES tblpessoa (codpessoa) ON UPDATE CASCADE,
    semelhancasegundo numeric(5,4),
    -- o gesto sorteado (esquerda, direita, cima), as fotos mandadas para ele, a última medida
    -- do gesto e a semelhança dela com a foto de frente, e quando o servidor conferiu
    gesto varchar(10),
    gestofotos smallint NOT NULL DEFAULT 0,
    gestomedida numeric(5,4),
    gestosemelhanca numeric(5,4),
    gestoconferido timestamp(0) without time zone,
    codbatida bigint REFERENCES tblbatida (codbatida) ON UPDATE CASCADE ON DELETE SET NULL,
    criacao timestamp(0) without time zone NOT NULL DEFAULT now(),
    alteracao timestamp(0) without time zone NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS ix_tblbatidatentativa_criacao ON tblbatidatentativa (criacao);
CREATE INDEX IF NOT EXISTS ix_tblbatidatentativa_codpessoa
    ON tblbatidatentativa (codpessoa) WHERE codpessoa IS NOT NULL;
CREATE INDEX IF NOT EXISTS ix_tblbatidatentativa_codbatida
    ON tblbatidatentativa (codbatida) WHERE codbatida IS NOT NULL;

COMMENT ON TABLE tblbatidatentativa IS 'Tentativas de bater o ponto pelo rosto (TASK-396): só os números, sem foto nem assinatura.';
