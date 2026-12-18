-- =====================================================================
-- A linha do tempo do atendimento da senha (TASK-331)
--
-- Depende do atendimento_senha.sql (TASK-323), do atendimento_pedido.sql
-- (TASK-324) e do atendimento_balcao.sql (TASK-330).
--
-- O QUE MUDA:
--   tblatendimentosenhanegocio os negocios de cada senha. A senha pode ter
--                              mais de um: o cancelado e o que nasceu no lugar
--                              dele, o duplicado. Substitui a coluna
--                              tblatendimentosenha.codnegocio, que sai depois
--                              de copiada para ca'.
--   tblatendimentoevento       a historia do atendimento, na ordem em que
--                              aconteceu: cada mudanca de situacao (chamou, nao
--                              veio, pronto, entregue, reaberto, cancelado), o
--                              negocio gerado, fechado e cancelado, e as
--                              alteracoes (o pedido montado no balcao, os
--                              arquivos que o cliente mandou, os dados do
--                              cliente). A hora e' a criacao e quem fez e' o
--                              codusuariocriacao, como na tblauditoria; vazio
--                              e' o cliente (ou o totem). As colunas da senha
--                              continuam sendo a situacao de agora, que a fila
--                              e as metas leem.
--
--   Os atendimentos que ja' existem ganham os eventos a partir das colunas da
--   senha, do pedido e do negocio. O vai e volta que ja' se perdeu (o Nao veio
--   antes do ultimo, o pronto desfeito) nao volta.
--
-- Idempotente (IF NOT EXISTS; o historico so' e' montado com a tabela vazia).
-- Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '120s';

-- ---------------------------------------------------------------------
-- Os negocios da senha
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS tblatendimentosenhanegocio (
    codatendimentosenhanegocio bigserial PRIMARY KEY,
    codatendimentosenha bigint NOT NULL
        REFERENCES tblatendimentosenha (codatendimentosenha) ON UPDATE CASCADE ON DELETE CASCADE,
    codnegocio bigint NOT NULL REFERENCES tblnegocio (codnegocio) ON UPDATE CASCADE,
    criacao timestamp(0) without time zone DEFAULT now(),
    codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblatendimentosenhanegocio
    ON tblatendimentosenhanegocio (codatendimentosenha, codnegocio);

-- o card do negocio no PDV: de qual senha ele saiu
CREATE INDEX IF NOT EXISTS idx_tblatendimentosenhanegocio_codnegocio
    ON tblatendimentosenhanegocio (codnegocio);

COMMENT ON TABLE tblatendimentosenhanegocio IS
    'Negocios da senha do atendimento (TASK-331): o cancelado e o que nasceu no lugar dele, o duplicado';

-- a coluna antiga vira a primeira ligacao de cada senha e sai
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'tblatendimentosenha' AND column_name = 'codnegocio'
    ) THEN
        INSERT INTO tblatendimentosenhanegocio (codatendimentosenha, codnegocio, criacao, codusuariocriacao)
        SELECT s.codatendimentosenha, s.codnegocio, coalesce(greatest(n.criacao, s.chamada), now()), n.codusuariocriacao
        FROM tblatendimentosenha s
        INNER JOIN tblnegocio n ON n.codnegocio = s.codnegocio
        WHERE s.codnegocio IS NOT NULL
        ON CONFLICT DO NOTHING;

        DROP INDEX IF EXISTS idx_tblatendimentosenha_codnegocio;
        ALTER TABLE tblatendimentosenha DROP COLUMN codnegocio;
    END IF;
END $$;

-- ---------------------------------------------------------------------
-- A historia do atendimento
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS tblatendimentoevento (
    codatendimentoevento bigserial PRIMARY KEY,
    -- o Devolver do pedido adiantado apaga a senha que o Adiantar criou: o evento fica no pedido
    codatendimentosenha bigint
        REFERENCES tblatendimentosenha (codatendimentosenha) ON UPDATE CASCADE ON DELETE SET NULL,
    codatendimentopedido bigint
        REFERENCES tblatendimentopedido (codatendimentopedido) ON UPDATE CASCADE,
    evento varchar(30) NOT NULL,
    codpdv bigint REFERENCES tblpdv (codpdv) ON UPDATE CASCADE,
    codnegocio bigint REFERENCES tblnegocio (codnegocio) ON UPDATE CASCADE,
    criacao timestamp(0) without time zone NOT NULL DEFAULT now(),
    codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    CONSTRAINT tblatendimentoevento_evento_check CHECK (evento IN (
        'pedido', 'arquivos', 'pedidoalterado', 'cliente', 'chegada', 'senha', 'retirada',
        'naoveio', 'devolvida', 'adiantado', 'chamada', 'assumida',
        'negociogerado', 'negociofechado', 'negociocancelado', 'negocioreaberto',
        'pronto', 'prontodesfeito', 'entregue', 'reaberta', 'cancelada', 'descancelada'
    )),
    CONSTRAINT tblatendimentoevento_negocio_check CHECK (
        (evento LIKE 'negocio%') = (codnegocio IS NOT NULL)
    )
);

CREATE INDEX IF NOT EXISTS idx_tblatendimentoevento_codatendimentosenha
    ON tblatendimentoevento (codatendimentosenha, criacao)
    WHERE codatendimentosenha IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_tblatendimentoevento_codatendimentopedido
    ON tblatendimentoevento (codatendimentopedido, criacao)
    WHERE codatendimentopedido IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_tblatendimentoevento_codnegocio
    ON tblatendimentoevento (codnegocio)
    WHERE codnegocio IS NOT NULL;

COMMENT ON TABLE tblatendimentoevento IS
    'Historia do atendimento da senha e do pedido, na ordem em que aconteceu (TASK-331); a situacao de agora fica nas colunas da senha';
COMMENT ON COLUMN tblatendimentoevento.evento IS
    'O que aconteceu: a mudanca de situacao, o negocio (gerado, fechado, cancelado, reaberto) ou a alteracao (pedidoalterado, arquivos, cliente)';
COMMENT ON COLUMN tblatendimentoevento.criacao IS
    'Quando aconteceu (o clique)';
COMMENT ON COLUMN tblatendimentoevento.codusuariocriacao IS
    'Quem fez; vazio = o cliente ou o totem';
COMMENT ON COLUMN tblatendimentoevento.codpdv IS
    'O PDV (ou o totem) de onde veio';
COMMENT ON COLUMN tblatendimentoevento.codnegocio IS
    'O negocio do evento de negocio';

-- o historico dos atendimentos que ja' existem, tirado das colunas (so' com a tabela vazia). A
-- ordem dos INSERT desempata os eventos do mesmo segundo
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM tblatendimentoevento) THEN
        RETURN;
    END IF;

    -- o pedido (do celular, do WhatsApp ou do balcao)
    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, criacao, codusuariocriacao)
    SELECT p.codatendimentosenha, p.codatendimentopedido, 'pedido', p.criacao, p.codusuariocriacao
    FROM tblatendimentopedido p
    WHERE p.criacao IS NOT NULL;

    -- a senha na fila (o totem guarda o PDV)
    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, codpdv, criacao)
    SELECT s.codatendimentosenha, p.codatendimentopedido, 'senha', s.codpdv, s.emissao
    FROM tblatendimentosenha s
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = s.codatendimentosenha;

    -- o cliente que chegou depois da senha (o adiantado, o pronto)
    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, criacao)
    SELECT s.codatendimentosenha, p.codatendimentopedido, 'chegada', p.chegada
    FROM tblatendimentopedido p
    INNER JOIN tblatendimentosenha s ON s.codatendimentosenha = p.codatendimentosenha
    WHERE p.chegada IS NOT NULL
    AND p.chegada <> s.emissao;

    -- a retirada que veio buscar o pronto
    INSERT INTO tblatendimentoevento (codatendimentosenha, evento, criacao)
    SELECT s.codatendimentosenha, 'retirada', s.emissao
    FROM tblatendimentosenha s
    WHERE s.codatendimentosenhaorigem IS NOT NULL;

    -- o ultimo Nao veio
    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, criacao)
    SELECT s.codatendimentosenha, p.codatendimentopedido, 'naoveio', s.retorno
    FROM tblatendimentosenha s
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = s.codatendimentosenha
    WHERE s.retorno IS NOT NULL;

    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, codpdv, criacao, codusuariocriacao)
    SELECT s.codatendimentosenha, p.codatendimentopedido, 'chamada', s.codpdvchamada, s.chamada, s.codusuariochamada
    FROM tblatendimentosenha s
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = s.codatendimentosenha
    WHERE s.chamada IS NOT NULL;

    -- os negocios: gerado, fechado (o lancamento do fechamento) e cancelado (a ultima alteracao)
    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, codnegocio, codpdv, criacao, codusuariocriacao)
    SELECT sn.codatendimentosenha, p.codatendimentopedido, 'negociogerado', n.codnegocio, n.codpdv,
        coalesce(sn.criacao, n.criacao, now()), n.codusuariocriacao
    FROM tblatendimentosenhanegocio sn
    INNER JOIN tblnegocio n ON n.codnegocio = sn.codnegocio
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = sn.codatendimentosenha;

    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, codnegocio, codpdv, criacao, codusuariocriacao)
    SELECT sn.codatendimentosenha, p.codatendimentopedido, 'negociofechado', n.codnegocio, n.codpdv,
        coalesce(greatest(n.lancamento, sn.criacao), now()), n.codusuario
    FROM tblatendimentosenhanegocio sn
    INNER JOIN tblnegocio n ON n.codnegocio = sn.codnegocio
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = sn.codatendimentosenha
    WHERE n.codnegociostatus = 2;

    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, codnegocio, codpdv, criacao, codusuariocriacao)
    SELECT sn.codatendimentosenha, p.codatendimentopedido, 'negociocancelado', n.codnegocio, n.codpdv,
        coalesce(greatest(n.alteracao, sn.criacao), now()), n.codusuarioalteracao
    FROM tblatendimentosenhanegocio sn
    INNER JOIN tblnegocio n ON n.codnegocio = sn.codnegocio
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = sn.codatendimentosenha
    WHERE n.codnegociostatus = 3;

    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, criacao, codusuariocriacao)
    SELECT s.codatendimentosenha, p.codatendimentopedido, 'pronto', s.pronto, s.codusuariopronto
    FROM tblatendimentosenha s
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = s.codatendimentosenha
    WHERE s.pronto IS NOT NULL;

    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, criacao, codusuariocriacao)
    SELECT s.codatendimentosenha, p.codatendimentopedido, 'entregue', s.atendida, s.codusuarioatendida
    FROM tblatendimentosenha s
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = s.codatendimentosenha
    WHERE s.atendida IS NOT NULL;

    -- o cancelamento: o da senha (com o pedido dela) e o do pedido que nunca ganhou senha
    INSERT INTO tblatendimentoevento (codatendimentosenha, codatendimentopedido, evento, criacao, codusuariocriacao)
    SELECT s.codatendimentosenha, p.codatendimentopedido, 'cancelada', s.cancelada, s.codusuariocancelada
    FROM tblatendimentosenha s
    LEFT JOIN tblatendimentopedido p ON p.codatendimentosenha = s.codatendimentosenha
    WHERE s.cancelada IS NOT NULL;

    INSERT INTO tblatendimentoevento (codatendimentopedido, evento, criacao, codusuariocriacao)
    SELECT p.codatendimentopedido, 'cancelada', p.cancelado, p.codusuariocancelado
    FROM tblatendimentopedido p
    WHERE p.cancelado IS NOT NULL
    AND p.codatendimentosenha IS NULL;
END $$;

COMMIT;
