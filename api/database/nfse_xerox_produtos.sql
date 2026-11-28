-- =====================================================================
-- Conversao dos produtos do xerox em servico (TASK-292, doc-8).
--
-- PROPOSTA para o Fabio/contabilidade aprovarem antes de rodar. Roda so na
-- CONVERSAO (quando chegarem as POS Safra da FDF), junto com a mudanca dos
-- PDVs de xerox para a FDF — nunca no deploy.
--
-- Os 63 produtos ativos com setor Xerox (codtiposetor = 2) passam a
-- Servicos (codtipoproduto = 9) com NBS e codigo de tributacao nacional.
-- O par NBS + codigo tem que estar na correlacao oficial (tblnbsitem).
--
--   Grupo                          NBS            Codigo     Situacao
--   Impressos A3/A4, carteira,     1.1806.51.00   13.04.01   proposta
--     escaneamento, perfuracao,    (fotocopias e  (reprografia,
--     "Impresso Mg X Servico"      reproducao)    digitalizacao)
--   Revelacao fotografica          1.1408.20.00   13.03.01   proposta
--   Ajuste de foto                 1.1408.15.00   13.03.01   proposta
--   Encadernacao e plastificacao   1.2101.22.00   14.08.01   a confirmar a plastificacao
--   CD/DVD gravado                 1.2101.23.00   13.03.01   a confirmar
--   Ajuste de planilha/documento   1.1806.53.00   17.02.01   a confirmar
--   Acesso a internet              -              -          SEM correlacao no Anexo
--                                                            VIII: fica servico sem NBS
--                                                            (a nota recusa ate definir)
--
-- Idempotente. Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';

CREATE TEMP TABLE xerox_servico (codproduto bigint, nbs text, codigo text) ON COMMIT DROP;

INSERT INTO xerox_servico (codproduto, nbs, codigo) VALUES
    -- impressos A3
    (900200, '118065100', '130401'), (900225, '118065100', '130401'), (900250, '118065100', '130401'),
    (900600, '118065100', '130401'), (900700, '118065100', '130401'), (900799, '118065100', '130401'),
    (900800, '118065100', '130401'), (900900, '118065100', '130401'), (901000, '118065100', '130401'),
    -- impressos A4
    (910035, '118065100', '130401'), (910040, '118065100', '130401'), (910050, '118065100', '130401'),
    (910065, '118065100', '130401'), (910070, '118065100', '130401'), (910075, '118065100', '130401'),
    (910080, '118065100', '130401'), (910099, '118065100', '130401'), (910100, '118065100', '130401'),
    (910125, '118065100', '130401'), (910130, '118065100', '130401'), (910140, '118065100', '130401'),
    (910150, '118065100', '130401'), (910175, '118065100', '130401'), (910200, '118065100', '130401'),
    (910230, '118065100', '130401'), (910240, '118065100', '130401'), (910250, '118065100', '130401'),
    (910275, '118065100', '130401'), (910300, '118065100', '130401'),
    -- encadernacao
    (920500, '121012200', '140801'), (920700, '121012200', '140801'), (920800, '121012200', '140801'),
    (921200, '121012200', '140801'), (921300, '121012200', '140801'), (921999, '121012200', '140801'),
    (922000, '121012200', '140801'),
    -- plastificacao (a confirmar)
    (930400, '121012200', '140801'), (930499, '121012200', '140801'), (930500, '121012200', '140801'),
    (930600, '121012200', '140801'), (930700, '121012200', '140801'), (930800, '121012200', '140801'),
    (931800, '121012200', '140801'), (932000, '121012200', '140801'),
    -- CD/DVD gravado (a confirmar)
    (941000, '121012300', '130301'),
    -- carteira de estudante
    (951000, '118065100', '130401'),
    -- revelacao fotografica
    (960500, '114082000', '130301'), (960600, '114082000', '130301'), (961000, '114082000', '130301'),
    (961200, '114082000', '130301'), (962000, '114082000', '130301'),
    -- escaneamento
    (970030, '118065100', '130401'), (970035, '118065100', '130401'), (970045, '118065100', '130401'),
    (970070, '118065100', '130401'), (970095, '118065100', '130401'),
    -- ajustes: foto; planilha e documento (a confirmar)
    (980100, '114081500', '130301'),
    (980500, '118065300', '170201'), (980600, '118065300', '170201'),
    -- "Impresso Mg X Servico" e perfuracao
    (990100, '118065100', '130401'), (990300, '118065100', '130401'),
    -- acesso a internet: sem NBS (sem correlacao no Anexo VIII)
    (990250, NULL, NULL), (990500, NULL, NULL);

-- o par proposto tem que estar na correlacao oficial
DO $$
DECLARE
    fora text;
BEGIN
    SELECT string_agg(x.codproduto::text, ', ') INTO fora
    FROM xerox_servico x
    WHERE x.nbs IS NOT NULL
    AND NOT EXISTS (
        SELECT 1
        FROM tblnbs n
        JOIN tblnbsitem ni ON ni.codnbs = n.codnbs
        JOIN tbltributacaonacional t ON t.item = ni.item
        WHERE n.codigo = x.nbs AND t.codigo = x.codigo
    );
    IF fora IS NOT NULL THEN
        RAISE EXCEPTION 'NBS + codigo fora da correlacao oficial: %', fora;
    END IF;
END $$;

UPDATE tblproduto p
SET codtipoproduto = 9,
    codnbs = (SELECT n.codnbs FROM tblnbs n WHERE n.codigo = x.nbs),
    codtributacaonacional = (SELECT t.codtributacaonacional FROM tbltributacaonacional t WHERE t.codigo = x.codigo)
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
