-- =====================================================================
-- Conversao dos produtos do xerox em servico (TASK-292, doc-8).
--
-- Roda so na CONVERSAO (quando chegarem as POS Safra da FDF), junto com a
-- mudanca dos PDVs de xerox para a FDF — nunca no deploy.
--
-- Os 63 produtos ativos com setor Xerox (codtiposetor = 2) passam a
-- Servicos (codtipoproduto = 9), TODOS com o mesmo NBS e codigo de
-- tributacao nacional, para o negocio e o consolidado sairem numa nota so
-- (decisao do Fabio, 30/11/2026):
--
--   NBS    1.1806.51.00  Servicos de fotocopias e outros servicos de
--                        reproducao de documentos
--   Codigo 13.04.01      Reprografia, microfilmagem e digitalizacao
--
-- O par tem que estar na correlacao oficial (tblnbsitem).
--
-- Idempotente. Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';

CREATE TEMP TABLE xerox_servico (codproduto bigint) ON COMMIT DROP;

INSERT INTO xerox_servico (codproduto) VALUES
    -- impressos A3
    (900200), (900225), (900250), (900600), (900700), (900799), (900800), (900900), (901000),
    -- impressos A4
    (910035), (910040), (910050), (910065), (910070), (910075), (910080), (910099), (910100),
    (910125), (910130), (910140), (910150), (910175), (910200), (910230), (910240), (910250),
    (910275), (910300),
    -- encadernacao
    (920500), (920700), (920800), (921200), (921300), (921999), (922000),
    -- plastificacao
    (930400), (930499), (930500), (930600), (930700), (930800), (931800), (932000),
    -- CD/DVD gravado
    (941000),
    -- carteira de estudante
    (951000),
    -- revelacao fotografica
    (960500), (960600), (961000), (961200), (962000),
    -- escaneamento
    (970030), (970035), (970045), (970070), (970095),
    -- ajustes: foto, planilha e documento
    (980100), (980500), (980600),
    -- "Impresso Mg X Servico" e perfuracao
    (990100), (990300),
    -- acesso a internet
    (990250), (990500);

-- o par tem que estar na correlacao oficial
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM tblnbs n
        JOIN tblnbsitem ni ON ni.codnbs = n.codnbs
        JOIN tbltributacaonacional t ON t.item = ni.item
        WHERE n.codigo = '118065100' AND t.codigo = '130401'
    ) THEN
        RAISE EXCEPTION 'NBS 1.1806.51.00 + codigo 13.04.01 fora da correlacao oficial';
    END IF;
END $$;

UPDATE tblproduto p
SET codtipoproduto = 9,
    codnbs = (SELECT n.codnbs FROM tblnbs n WHERE n.codigo = '118065100'),
    codtributacaonacional = (SELECT t.codtributacaonacional FROM tbltributacaonacional t WHERE t.codigo = '130401')
FROM xerox_servico x
WHERE x.codproduto = p.codproduto;

-- conferencia: produto ativo do xerox que ficou de fora da lista
SELECT p.codproduto, p.produto
FROM tblproduto p
WHERE p.codtiposetor = 2 AND p.inativo IS NULL
AND NOT EXISTS (SELECT 1 FROM xerox_servico x WHERE x.codproduto = p.codproduto);

-- O local Fdf, dos PDVs do xerox, nao controla estoque: o fechamento do negocio recusa mercadoria
-- nele (PdvNegocioService::validarMercadoriaSemEstoque); servico passa
UPDATE tblestoquelocal SET controlaestoque = false
WHERE codestoquelocal = 201001 AND controlaestoque;

COMMIT;
