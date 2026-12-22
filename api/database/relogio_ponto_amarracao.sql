-- =====================================================================
-- Quem bate em qual relógio de ponto (TASK-359)
--
-- O Sincronizar da tela Relógios de Ponto (TASK-358) mandava todo colaborador que
-- bate ponto para todos os relógios da rede, inclusive quem trabalha na fazenda.
--
-- O QUE MUDA:
--   tblrelogiopontounidadenegocio  as unidades de negócio que batem em cada relógio
--                                  (o Administrativo bate no relógio do Depósito).
--   tblcolaboradorrelogioponto     os relógios em que cada colaborador bate: os da
--                                  unidade entram sozinhos quando ele entra na unidade
--                                  (setor do período); saem sozinhos só quando ele é
--                                  desligado; o RH inclui e tira à mão.
--
-- Carga inicial:
--   - cada relógio da rede com a unidade dele, mais Depósito e Administrativo juntos
--     (o relógio do Depósito está na unidade Administrativo na produção) e o Sinopel
--     no do Botânico. Os códigos das unidades são os mesmos no dev e na produção;
--   - cada colaborador ativo com os relógios da unidade do setor dele no período atual.
--
-- Idempotente (IF NOT EXISTS, ON CONFLICT). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) As unidades que batem em cada relógio
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblrelogiopontounidadenegocio (
  codrelogiopontounidadenegocio bigserial PRIMARY KEY,
  codrelogioponto     bigint NOT NULL,
  codunidadenegocio   bigint NOT NULL,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT uk_tblrelogiopontounidadenegocio UNIQUE (codrelogioponto, codunidadenegocio),
  CONSTRAINT fk_tblrelogiopontounidadenegocio_tblrelogioponto
    FOREIGN KEY (codrelogioponto) REFERENCES tblrelogioponto(codrelogioponto) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblrelogiopontounidadenegocio_tblunidadenegocio
    FOREIGN KEY (codunidadenegocio) REFERENCES tblunidadenegocio(codunidadenegocio) ON UPDATE CASCADE,
  CONSTRAINT fk_tblrelogiopontounidadenegocio_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblrelogiopontounidadenegocio_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_tblrelogiopontounidadenegocio_unidade
  ON tblrelogiopontounidadenegocio (codunidadenegocio);

-- ---------------------------------------------------------------------
-- 2) Os relógios em que cada colaborador bate
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblcolaboradorrelogioponto (
  codcolaboradorrelogioponto bigserial PRIMARY KEY,
  codcolaborador      bigint NOT NULL,
  codrelogioponto     bigint NOT NULL,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT uk_tblcolaboradorrelogioponto UNIQUE (codcolaborador, codrelogioponto),
  CONSTRAINT fk_tblcolaboradorrelogioponto_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblcolaboradorrelogioponto_tblrelogioponto
    FOREIGN KEY (codrelogioponto) REFERENCES tblrelogioponto(codrelogioponto) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_tblcolaboradorrelogioponto_tblusuario_criacao
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblcolaboradorrelogioponto_tblusuario_alteracao
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_tblcolaboradorrelogioponto_relogio
  ON tblcolaboradorrelogioponto (codrelogioponto);

-- ---------------------------------------------------------------------
-- 3) Carga: as unidades de cada relógio da rede (o lido por arquivo, o Secullum
--    legado, não recebe colaborador e fica de fora)
--    6 Administrativo e 7 Depósito batem no mesmo relógio; 5 Sinopel bate no do 1 Botânico
-- ---------------------------------------------------------------------
INSERT INTO tblrelogiopontounidadenegocio (codrelogioponto, codunidadenegocio)
SELECT r.codrelogioponto, u.codunidadenegocio
FROM tblrelogioponto r
CROSS JOIN LATERAL unnest(CASE r.codunidadenegocio
    WHEN 6 THEN ARRAY[6, 7]::bigint[]
    WHEN 7 THEN ARRAY[6, 7]::bigint[]
    WHEN 1 THEN ARRAY[1, 5]::bigint[]
    ELSE ARRAY[r.codunidadenegocio]
  END) AS u(codunidadenegocio)
WHERE r.modelo <> 'secullum_arquivo'
ON CONFLICT (codrelogioponto, codunidadenegocio) DO NOTHING;

-- ---------------------------------------------------------------------
-- 4) Carga: cada colaborador ativo com os relógios da unidade do setor dele no
--    período atual
-- ---------------------------------------------------------------------
INSERT INTO tblcolaboradorrelogioponto (codcolaborador, codrelogioponto)
SELECT DISTINCT pc.codcolaborador, ru.codrelogioponto
FROM tblperiodocolaborador pc
JOIN tblperiodo p ON p.codperiodo = pc.codperiodo
JOIN tblcolaborador c ON c.codcolaborador = pc.codcolaborador
JOIN tblsetor s ON s.codsetor = pc.codsetor
JOIN tblrelogiopontounidadenegocio ru ON ru.codunidadenegocio = s.codunidadenegocio
JOIN tblrelogioponto r ON r.codrelogioponto = ru.codrelogioponto
WHERE current_date BETWEEN p.periodoinicial::date AND p.periodofinal::date
  AND (c.rescisao IS NULL OR c.rescisao >= current_date)
  AND r.inativo IS NULL
ON CONFLICT (codcolaborador, codrelogioponto) DO NOTHING;

COMMIT;
