-- TASK-395: chaves estrangeiras consultadas o tempo todo e sem índice. Sem ele, cada consulta lê
-- a tabela inteira e ainda abre de 2 a 4 processos paralelos, que gastam a memória compartilhada
-- do banco (/dev/shm). Medido na produção em 30/12/2026.
--
-- Sem CONCURRENTLY de propósito: antes da 14.4 o Postgres pode criar o índice faltando linhas,
-- sem dar erro. As tabelas são pequenas (a maior tem 875 mil linhas).

-- venda: pedidos e pagamentos da maquineta
CREATE INDEX IF NOT EXISTS idx_tblsauruspedido_codnegocio
    ON tblsauruspedido (codnegocio);
CREATE INDEX IF NOT EXISTS idx_tblsauruspagamento_codsauruspedido
    ON tblsauruspagamento (codsauruspedido);
CREATE INDEX IF NOT EXISTS idx_tblpagarmepagamento_codpagarmepedido
    ON tblpagarmepagamento (codpagarmepedido);

-- nota fiscal: pagamentos da nota (emissão, validação e detalhe)
CREATE INDEX IF NOT EXISTS idx_tblnotafiscalpagamento_codnotafiscal
    ON tblnotafiscalpagamento (codnotafiscal);

-- pessoa: contatos
CREATE INDEX IF NOT EXISTS idx_tblpessoatelefone_codpessoa
    ON tblpessoatelefone (codpessoa);
CREATE INDEX IF NOT EXISTS idx_tblpessoaemail_codpessoa
    ON tblpessoaemail (codpessoa);
CREATE INDEX IF NOT EXISTS idx_tblpessoaendereco_codpessoa
    ON tblpessoaendereco (codpessoa);
