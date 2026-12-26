-- TASK-363: a lista de Pagamentos do contas e do PDV (v1/pagamento, v1/pdv/pagamento) sai pelo
-- índice, sem ler a tblpagamento inteira. CONCURRENTLY: não trava a gravação de pagamento
-- enquanto o índice é criado (não roda dentro de transação).

-- a lista abre na filial do usuário, a mais recente primeiro
CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tblpagamento_codfilial_transacao
    ON tblpagamento (codfilial, transacao, codpagamento);

-- sem filial, e o período sem filial
CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tblpagamento_transacao
    ON tblpagamento (transacao, codpagamento);

-- filtro de pessoa: a pessoa do pagamento (a da venda vem pelo tblnegocio.codpessoa)
CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tblpagamento_codpessoa
    ON tblpagamento (codpessoa) WHERE codpessoa IS NOT NULL;

-- filtro Documento: número do título que contém o texto (numero ilike '%texto%')
CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_tbltitulo_numero_trgm
    ON tbltitulo USING gin (numero gin_trgm_ops);

ANALYZE tblpagamento;
ANALYZE tbltitulo;
