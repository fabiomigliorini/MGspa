-- =====================================================================
-- Acerto com o parceiro da maquineta (TASK-305): a conta corrente da
-- maquineta de parceiro anda por periodos de acerto a acerto, nao por semana.
--
--   tblcaixaitemcorte   — os cortes da conta corrente: o periodo vai do corte
--                         anterior (exclusive) ate' o corte (inclusive); o
--                         ultimo, do ultimo corte ate' hoje. Sem status
--                         (aberto/fechado): Dividir cria o corte, Juntar o
--                         apaga. `saldo` = o que deviamos ao parceiro no
--                         corte, recalculado a cada lancamento da maquineta.
--   tblcaixaitem        — comissao (% sugerido no Gerar titulo) e prazo (dias
--                         do vencimento sugerido, a partir da data do titulo).
--   tblcaixaitemacerto  — o titulo grava a comissao e os "outros" (taxa de
--                         fechamento, com a descricao): titulo = valor -
--                         comissao + outros; o debito na conta continua o
--                         valor cheio.
--
-- Go-live: um corte na data de cada titulo ja' gerado e nao cancelado, com o
-- saldo calculado.
--
-- Idempotente. Transacional. Roda no go-live depois do caixa_item_saldo.sql.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '120s';

-- ---------------------------------------------------------------------
-- 1. Comissao e prazo no cadastro da maquineta
-- ---------------------------------------------------------------------
ALTER TABLE tblcaixaitem
    ADD COLUMN IF NOT EXISTS comissao numeric(5,2),
    ADD COLUMN IF NOT EXISTS prazo smallint;

ALTER TABLE tblcaixaitem DROP CONSTRAINT IF EXISTS tblcaixaitem_acerto_check;
ALTER TABLE tblcaixaitem ADD CONSTRAINT tblcaixaitem_acerto_check CHECK (
    (comissao IS NULL OR comissao BETWEEN 0 AND 100)
    AND (prazo IS NULL OR prazo BETWEEN 0 AND 365)
    AND (modo = 'M' OR (comissao IS NULL AND prazo IS NULL))
);

-- ---------------------------------------------------------------------
-- 2. Comissao e outros no titulo da conta corrente
-- ---------------------------------------------------------------------
ALTER TABLE tblcaixaitemacerto
    ADD COLUMN IF NOT EXISTS comissao numeric(14,2),
    ADD COLUMN IF NOT EXISTS outros numeric(14,2),
    ADD COLUMN IF NOT EXISTS outrosdescricao character varying(100);

ALTER TABLE tblcaixaitemacerto DROP CONSTRAINT IF EXISTS tblcaixaitemacerto_titulo_check;
ALTER TABLE tblcaixaitemacerto ADD CONSTRAINT tblcaixaitemacerto_titulo_check CHECK (
    (tipo = 'T' OR (comissao IS NULL AND outros IS NULL AND outrosdescricao IS NULL))
    AND (comissao IS NULL OR comissao >= 0)
    AND (coalesce(outros, 0) = 0) = (outrosdescricao IS NULL)
);

-- ---------------------------------------------------------------------
-- 3. Os cortes da conta corrente
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblcaixaitemcorte (
    codcaixaitemcorte bigserial NOT NULL,
    codcaixaitem bigint NOT NULL,
    corte timestamp(0) without time zone NOT NULL,
    saldo numeric(14,2) NOT NULL DEFAULT 0,
    criacao timestamp(0) without time zone DEFAULT now(),
    codusuariocriacao bigint,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint,
    CONSTRAINT pk_tblcaixaitemcorte PRIMARY KEY (codcaixaitemcorte),
    CONSTRAINT uk_tblcaixaitemcorte UNIQUE (codcaixaitem, corte),
    CONSTRAINT fk_tblcaixaitemcorte_tblcaixaitem FOREIGN KEY (codcaixaitem) REFERENCES tblcaixaitem(codcaixaitem) ON UPDATE CASCADE,
    CONSTRAINT fk_tblcaixaitemcorte_usuariocriacao FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
    CONSTRAINT fk_tblcaixaitemcorte_usuarioalteracao FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);

-- ---------------------------------------------------------------------
-- 4. Go-live: um corte em cada titulo ja' gerado e nao cancelado
-- ---------------------------------------------------------------------
INSERT INTO tblcaixaitemcorte (codcaixaitem, corte)
SELECT DISTINCT a.codcaixaitem, a.transacao
FROM tblcaixaitemacerto a
WHERE a.tipo = 'T'
AND a.cancelamento IS NULL
AND NOT EXISTS (
    SELECT 1 FROM tblcaixaitemcorte c
    WHERE c.codcaixaitem = a.codcaixaitem AND c.corte = a.transacao
);

-- o saldo de cada corte: borderos que valem + acertos nao cancelados ate' o
-- corte, inclusive (o mesmo do CaixaItemContaService::recalcularCortes)
UPDATE tblcaixaitemcorte c SET saldo =
    coalesce((
        SELECT sum(m.valor) FROM tblportadormovimento m
        WHERE m.codcaixaitem = c.codcaixaitem AND m.tipo = 'M' AND m.estado <> 'C'
        AND m.transacao <= c.corte
    ), 0)
    + coalesce((
        SELECT sum(a.valor) FROM tblcaixaitemacerto a
        WHERE a.codcaixaitem = c.codcaixaitem AND a.cancelamento IS NULL
        AND a.transacao <= c.corte
    ), 0);

COMMIT;
