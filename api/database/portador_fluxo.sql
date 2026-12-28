-- TASK-276: o fluxo do dinheiro entre os portadores em especie. Cada portador
-- em especie tem a lista dos destinos para onde pode mandar dinheiro, com
-- sentido (A -> B nao da' B -> A); a transferencia que sai de um portador em
-- especie so' vai para um destino da lista, e o destino da lista nao pede o
-- papel de depositante. Mantida pelo Financeiro no detalhe do portador.
-- Idempotente.

CREATE TABLE IF NOT EXISTS tblportadorfluxo (
    codportadorfluxo bigserial NOT NULL,
    codportador bigint NOT NULL,
    codportadordestino bigint NOT NULL,
    criacao timestamp(0) without time zone DEFAULT now(),
    codusuariocriacao bigint,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint,
    CONSTRAINT pk_tblportadorfluxo PRIMARY KEY (codportadorfluxo),
    CONSTRAINT uk_tblportadorfluxo UNIQUE (codportador, codportadordestino),
    CONSTRAINT tblportadorfluxo_destino_check CHECK (codportador <> codportadordestino),
    CONSTRAINT fk_tblportadorfluxo_tblportador FOREIGN KEY (codportador) REFERENCES tblportador(codportador) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tblportadorfluxo_destino FOREIGN KEY (codportadordestino) REFERENCES tblportador(codportador) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tblportadorfluxo_usuariocriacao FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
    CONSTRAINT fk_tblportadorfluxo_usuarioalteracao FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tblportadorfluxo_codportadordestino ON tblportadorfluxo (codportadordestino);

-- a lista nasce da tabela do Fabio (22/12/2026), so' na primeira vez (com a
-- tabela vazia): o que o Financeiro tirou depois nao volta. Entre os
-- portadores ativos, a classe pelo cadastro: gaveta = em especie com PDV
-- apontando; Troco e Central pelo nome; Caixa Financeiro = 100; Matriz = a
-- filial 101 (Deposito: Bb Matriz e Sicredi MIG).
--   gaveta  -> Central e Troco da loja; gaveta <-> as outras gavetas da loja
--   Troco   -> gavetas da loja; Troco <-> todos os Trocos, de todas as lojas
--   Central <-> Troco da loja; Central -> gavetas da loja, Caixa Financeiro e
--             bancos da filial dele ou da Matriz
WITH c AS (
    SELECT p.codportador, p.codfilial,
        CASE
            WHEN EXISTS (SELECT 1 FROM tblpdv v WHERE v.codportador = p.codportador) THEN 'gaveta'
            WHEN p.portador ILIKE 'troco%' THEN 'troco'
            WHEN p.portador ILIKE '%central%' THEN 'central'
            WHEN p.codportador = 100 THEN 'financeiro'
        END AS classe
    FROM tblportador p
    WHERE p.tipo = 'E' AND p.inativo IS NULL
),
banco AS (
    SELECT codportador, codfilial FROM tblportador WHERE tipo = 'B' AND inativo IS NULL
),
par AS (
    SELECT o.codportador AS origem, d.codportador AS destino
      FROM c o JOIN c d ON d.codfilial = o.codfilial AND d.classe IN ('central', 'troco', 'gaveta')
     WHERE o.classe = 'gaveta'
    UNION
    SELECT o.codportador, d.codportador
      FROM c o JOIN c d ON (d.classe IN ('gaveta', 'central') AND d.codfilial = o.codfilial) OR d.classe = 'troco'
     WHERE o.classe = 'troco'
    UNION
    SELECT o.codportador, d.codportador
      FROM c o JOIN c d ON (d.classe IN ('troco', 'gaveta') AND d.codfilial = o.codfilial) OR d.classe = 'financeiro'
     WHERE o.classe = 'central'
    UNION
    SELECT o.codportador, b.codportador
      FROM c o JOIN banco b ON b.codfilial IN (o.codfilial, 101)
     WHERE o.classe = 'central'
)
INSERT INTO tblportadorfluxo (codportador, codportadordestino)
SELECT origem, destino
  FROM par
 WHERE origem <> destino
   AND NOT EXISTS (SELECT 1 FROM tblportadorfluxo)
 ORDER BY origem, destino;
