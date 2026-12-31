-- TASK-398: a lista de Notas Fiscais filtrada por emissão antiga lia a tabela inteira (26 s no dev).
-- O idx_tblnotafiscal_emissao só vale com filial, modelo e notas emitidas por nós.
-- CONCURRENTLY não trava a emissão de notas e não pode rodar dentro de transação.
CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tblnotafiscal_emissao_data
    ON tblnotafiscal (emissao);
