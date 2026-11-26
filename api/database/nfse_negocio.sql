-- =====================================================================
-- Nota de servico a partir do negocio (TASK-292, doc-8).
--
--   tblproduto.codnbs / codtributacaonacional — o produto de servico
--                   (codtipoproduto = 9) guarda o NBS e o codigo de
--                   tributacao nacional que a nota de servico leva.
--   tblnegocio.codsetor — setor do PDV na hora da venda: separacao
--                   gerencial (comissoes, permissoes), enquanto a filial
--                   e' a separacao fiscal. Os negocios antigos recebem o
--                   setor atual do PDV deles.
--   tblnotafiscalservico.codnegocio — nota de servico gerada pelo botao
--                   do negocio. A nota consolidada (fechamento do
--                   movimento) e a digitada no notas ficam sem negocio.
--   tblfilial.emitenfe — passa a valer: a NF-e/NFC-e de filial que nao
--                   emite e' recusada no envio, antes de numerar. Liga em
--                   quem autorizou NF-e/NFC-e no ultimo ano e estava
--                   desligado (no dev: Renascer, 402).
--
-- Roda ANTES do deploy (o api passa a ler as colunas). Nao muda nada para
-- o usuario enquanto nenhum produto for servico com NBS.
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '900s';

ALTER TABLE tblproduto ADD COLUMN IF NOT EXISTS codnbs bigint;
ALTER TABLE tblproduto ADD COLUMN IF NOT EXISTS codtributacaonacional bigint;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tblproduto_tblnbs') THEN
        ALTER TABLE tblproduto ADD CONSTRAINT fk_tblproduto_tblnbs
            FOREIGN KEY (codnbs) REFERENCES tblnbs (codnbs);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tblproduto_tbltributacaonacional') THEN
        ALTER TABLE tblproduto ADD CONSTRAINT fk_tblproduto_tbltributacaonacional
            FOREIGN KEY (codtributacaonacional) REFERENCES tbltributacaonacional (codtributacaonacional);
    END IF;
END $$;

ALTER TABLE tblnegocio ADD COLUMN IF NOT EXISTS codsetor bigint;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tblnegocio_tblsetor') THEN
        ALTER TABLE tblnegocio ADD CONSTRAINT fk_tblnegocio_tblsetor
            FOREIGN KEY (codsetor) REFERENCES tblsetor (codsetor);
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_tblnegocio_codsetor ON tblnegocio (codsetor) WHERE codsetor IS NOT NULL;

-- Negocios antigos: o setor atual do PDV (aproximacao: PDV que mudou de setor fica com o de hoje)
UPDATE tblnegocio n
SET codsetor = p.codsetor
FROM tblpdv p
WHERE p.codpdv = n.codpdv
AND n.codsetor IS NULL;

ALTER TABLE tblnotafiscalservico ADD COLUMN IF NOT EXISTS codnegocio bigint;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tblnotafiscalservico_tblnegocio') THEN
        ALTER TABLE tblnotafiscalservico ADD CONSTRAINT fk_tblnotafiscalservico_tblnegocio
            FOREIGN KEY (codnegocio) REFERENCES tblnegocio (codnegocio);
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_tblnotafiscalservico_codnegocio
    ON tblnotafiscalservico (codnegocio) WHERE codnegocio IS NOT NULL;

-- Quem emite de fato tem que estar com o emitenfe ligado, senao para de emitir no deploy
UPDATE tblfilial f
SET emitenfe = true
WHERE NOT f.emitenfe
AND EXISTS (
    SELECT 1 FROM tblnotafiscal nf
    WHERE nf.codfilial = f.codfilial
    AND nf.emitida
    AND nf.nfeautorizacao IS NOT NULL
    AND nf.emissao >= now() - interval '1 year'
);

COMMIT;
