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

-- Telefones do setor, no orcamento do PDV: o orcamento mostra a unidade e o setor, nao a filial
ALTER TABLE tblsetor ADD COLUMN IF NOT EXISTS telefone varchar(50);
ALTER TABLE tblsetor ADD COLUMN IF NOT EXISTS celular varchar(50);

-- Telefone errado da filial Imperial (104): o 3515-0101 e' do Botanico. Sai antes de preencher os
-- setores, e os campos legado da pessoa (telefone1..3, que a NFS-e e o Dominio leem) sao refeitos
-- como o PessoaService::atualizaCamposLegado faz: os 3 primeiros ativos pela ordem
DELETE FROM tblpessoatelefone pt
USING tblfilial f
WHERE f.codfilial = 104
AND pt.codpessoa = f.codpessoa
AND regexp_replace(pt.telefone, '\D', '', 'g') = '35150101';

UPDATE tblpessoa p
SET telefone1 = (SELECT '(' || pt.ddd::text || ') ' || pt.telefone FROM tblpessoatelefone pt
                 WHERE pt.codpessoa = p.codpessoa AND pt.inativo IS NULL
                 ORDER BY pt.ordem, pt.codpessoatelefone OFFSET 0 LIMIT 1),
    telefone2 = (SELECT '(' || pt.ddd::text || ') ' || pt.telefone FROM tblpessoatelefone pt
                 WHERE pt.codpessoa = p.codpessoa AND pt.inativo IS NULL
                 ORDER BY pt.ordem, pt.codpessoatelefone OFFSET 1 LIMIT 1),
    telefone3 = (SELECT '(' || pt.ddd::text || ') ' || pt.telefone FROM tblpessoatelefone pt
                 WHERE pt.codpessoa = p.codpessoa AND pt.inativo IS NULL
                 ORDER BY pt.ordem, pt.codpessoatelefone OFFSET 2 LIMIT 1)
FROM tblfilial f
WHERE f.codfilial = 104
AND p.codpessoa = f.codpessoa;

-- Telefones do setor vindos da filial da unidade dele: o primeiro fixo (tipo 1) e o primeiro
-- celular (tipo 2) ativos da pessoa da filial, no formato das mascaras do cadastro de setores.
-- So' preenche o que esta' vazio: o que alguem ja' digitou no cadastro fica
WITH fone AS (
    SELECT DISTINCT ON (pt.codpessoa, pt.tipo)
        pt.codpessoa,
        pt.tipo,
        CASE WHEN pt.ddd IS NULL THEN '' ELSE '(' || pt.ddd::text || ') ' END ||
        CASE length(d.numero)
            WHEN 8 THEN substr(d.numero, 1, 4) || '-' || substr(d.numero, 5)
            WHEN 9 THEN substr(d.numero, 1, 5) || '-' || substr(d.numero, 6)
            ELSE d.numero
        END AS numero
    FROM tblpessoatelefone pt
    CROSS JOIN LATERAL (SELECT regexp_replace(pt.telefone, '\D', '', 'g') AS numero) d
    WHERE pt.inativo IS NULL
    AND pt.tipo IN (1, 2)
    ORDER BY pt.codpessoa, pt.tipo, pt.ordem, pt.codpessoatelefone
)
UPDATE tblsetor s
SET telefone = COALESCE(s.telefone, (SELECT fone.numero FROM fone WHERE fone.codpessoa = f.codpessoa AND fone.tipo = 1)),
    celular = COALESCE(s.celular, (SELECT fone.numero FROM fone WHERE fone.codpessoa = f.codpessoa AND fone.tipo = 2))
FROM tblunidadenegocio u
INNER JOIN tblfilial f ON (f.codfilial = u.codfilial)
WHERE u.codunidadenegocio = s.codunidadenegocio
AND (s.telefone IS NULL OR s.celular IS NULL);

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
