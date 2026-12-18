-- =====================================================================
-- O pedido da senha no balcão (TASK-330)
--
-- Depende do atendimento_pedido.sql (TASK-324).
--
-- O QUE MUDA:
--   tblatendimentopedido.nome/celular
--                              passam a poder ficar vazios: o colaborador monta
--                              o pedido da senha sem preencher nada.
--   tblatendimentopedido.observacoes
--                              o que o cliente escreve no Confira o pedido.
--   tblatendimentopedido.observacoesatendimento
--                              a anotação interna do colaborador, no PDV; o
--                              cliente nunca vê.
--   tblatendimentopedidoarquivo.codatendimentopedidoarquivooriginal / selecao
--                              o PDF inteiro de onde saíram as páginas do Só
--                              algumas e quais foram: o balcão reabre com as
--                              páginas marcadas. O PDF inteiro fica sem pedido
--                              (não vai para o balcão imprimir).
--   tblatendimentopedidoarquivo.ordem
--                              a ordem do arquivo no pedido: o que o balcão
--                              troca no meio (corta páginas, remonta as fotos)
--                              sobe de novo e não pode ir para o fim.
--   tblatendimentopedidoarquivo.montagem
--                              o jeito que as folhas da montagem de fotos
--                              ficaram (o estado do MgMontagemFotos, com a
--                              versão e a folha): o balcão reabre como estava.
--   tblatendimentopedidofoto   as fotos da montagem, que o celular sobe enquanto
--                              o cliente monta (a maior que o necessário para
--                              um A3 a 300 dpi, reduzida). Sem montagem, a
--                              rotina diária apaga no dia seguinte; com ela, a
--                              foto sai junto com o arquivo da montagem.
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

ALTER TABLE tblatendimentopedido ALTER COLUMN nome DROP NOT NULL;
ALTER TABLE tblatendimentopedido ALTER COLUMN celular DROP NOT NULL;
ALTER TABLE tblatendimentopedido ADD COLUMN IF NOT EXISTS observacoes varchar(500);
ALTER TABLE tblatendimentopedido ADD COLUMN IF NOT EXISTS observacoesatendimento varchar(500);

COMMENT ON COLUMN tblatendimentopedido.nome IS
    'Nome do cliente; vazio no pedido que o colaborador montou no balcao sem preencher (TASK-330)';
COMMENT ON COLUMN tblatendimentopedido.celular IS
    'Celular do cliente; vazio no pedido que o colaborador montou no balcao sem preencher (TASK-330)';
COMMENT ON COLUMN tblatendimentopedido.observacoes IS
    'O que o cliente escreveu no Confira o pedido (TASK-330)';
COMMENT ON COLUMN tblatendimentopedido.observacoesatendimento IS
    'Anotacao interna do colaborador, no PDV; o cliente nunca ve (TASK-330)';

ALTER TABLE tblatendimentopedidoarquivo ADD COLUMN IF NOT EXISTS codatendimentopedidoarquivooriginal bigint
    REFERENCES tblatendimentopedidoarquivo (codatendimentopedidoarquivo) ON UPDATE CASCADE;
ALTER TABLE tblatendimentopedidoarquivo ADD COLUMN IF NOT EXISTS selecao text;
ALTER TABLE tblatendimentopedidoarquivo ADD COLUMN IF NOT EXISTS montagem jsonb;
ALTER TABLE tblatendimentopedidoarquivo ADD COLUMN IF NOT EXISTS ordem integer;

CREATE INDEX IF NOT EXISTS idx_tblatendimentopedidoarquivo_original
    ON tblatendimentopedidoarquivo (codatendimentopedidoarquivooriginal)
    WHERE codatendimentopedidoarquivooriginal IS NOT NULL;

COMMENT ON COLUMN tblatendimentopedidoarquivo.codatendimentopedidoarquivooriginal IS
    'O PDF inteiro de onde sairam as paginas deste (o So algumas): o balcao reabre com elas marcadas (TASK-330)';
COMMENT ON COLUMN tblatendimentopedidoarquivo.selecao IS
    'As paginas do PDF inteiro que viraram este arquivo (ex.: 10-20, 30-35) (TASK-330)';
COMMENT ON COLUMN tblatendimentopedidoarquivo.ordem IS
    'A ordem do arquivo no pedido; vazio nos pedidos de antes, que seguem a ordem do envio (TASK-330)';
COMMENT ON COLUMN tblatendimentopedidoarquivo.montagem IS
    'A montagem de fotos como ficou: { versao, folha, estado } do MgMontagemFotos; o balcao reabre (TASK-330)';

CREATE TABLE IF NOT EXISTS tblatendimentopedidofoto (
    codatendimentopedidofoto bigserial PRIMARY KEY,
    codatendimentopedidoarquivo bigint REFERENCES tblatendimentopedidoarquivo (codatendimentopedidoarquivo) ON UPDATE CASCADE,
    codsetor bigint NOT NULL REFERENCES tblsetor (codsetor) ON UPDATE CASCADE,
    token uuid NOT NULL DEFAULT gen_random_uuid(),
    chave varchar(40),
    ordem integer,
    nome varchar(200) NOT NULL,
    arquivo varchar(200) NOT NULL,
    tamanho bigint NOT NULL,
    apagado timestamp(0) without time zone,
    criacao timestamp(0) without time zone DEFAULT now(),
    codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblatendimentopedidofoto_token
    ON tblatendimentopedidofoto (token);

CREATE INDEX IF NOT EXISTS idx_tblatendimentopedidofoto_codatendimentopedidoarquivo
    ON tblatendimentopedidofoto (codatendimentopedidoarquivo);

-- a rotina diaria: as fotos que ainda estao no disco
CREATE INDEX IF NOT EXISTS idx_tblatendimentopedidofoto_criacao
    ON tblatendimentopedidofoto (criacao)
    WHERE apagado IS NULL;

COMMENT ON TABLE tblatendimentopedidofoto IS
    'Foto da montagem do pedido de copias (TASK-330): o balcao reabre a montagem com elas';
COMMENT ON COLUMN tblatendimentopedidofoto.codatendimentopedidoarquivo IS
    'O arquivo da montagem (o PDF das folhas); vazio enquanto o pedido nao foi enviado';
COMMENT ON COLUMN tblatendimentopedidofoto.chave IS
    'A chave da foto no estado da montagem (tblatendimentopedidoarquivo.montagem)';
COMMENT ON COLUMN tblatendimentopedidofoto.ordem IS 'A ordem da foto na montagem';
COMMENT ON COLUMN tblatendimentopedidofoto.nome IS 'Nome da foto no celular do cliente';
COMMENT ON COLUMN tblatendimentopedidofoto.arquivo IS 'Caminho no disco atendimento (ATENDIMENTO_ARQUIVO_PATH)';
COMMENT ON COLUMN tblatendimentopedidofoto.apagado IS 'Quando a rotina diaria apagou do disco; o registro fica';

COMMIT;
