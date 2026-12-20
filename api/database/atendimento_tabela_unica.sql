-- =====================================================================
-- Senha e pedido do atendimento numa tabela so' (TASK-343)
--
-- Depende do atendimento_senha.sql (TASK-323), do atendimento_pedido.sql
-- (TASK-324), do atendimento_balcao.sql (TASK-330) e do
-- atendimento_linha_do_tempo.sql (TASK-331).
--
-- O QUE MUDA:
--   tblatendimento          o atendimento inteiro numa linha: a vez na fila
--                           (fila, numero, chamada, pronto, entregue,
--                           cancelada) e o que o cliente pediu (nome,
--                           celular, arquivos, valor, observacoes). Substitui
--                           a tblatendimentosenha e a tblatendimentopedido.
--                           O numero vazio e' o pedido de quem ainda esta'
--                           fora da loja: a fila ja' fica gravada no envio e
--                           o numero sai quando ele entra na fila. A coluna
--                           preferencial sai: e' a fila.
--   tblatendimentoarquivo   era a tblatendimentopedidoarquivo
--   tblatendimentofoto      era a tblatendimentopedidofoto
--   tblatendimentonegocio   era a tblatendimentosenhanegocio
--   tblatendimentoevento    aponta so' o atendimento (codatendimento): saem o
--                           codatendimentosenha e o codatendimentopedido.
--   tblatendimentonumero    nova: o ultimo numero de cada fila por setor. O
--                           numero da senha nao reaproveita o que ficou para
--                           tras, e o PDV zera o contador de uma fila.
--   tblatendimento.senhapapel  nova: a senha impressa no papel, quando ela
--                           muda depois (a normal que passa para a rapida).
--
--   O codatendimento e' o codatendimentosenha de antes. O pedido que nunca
--   ganhou senha (e o antigo cuja senha foi cancelada com o pedido valendo)
--   vira um atendimento novo, sem numero, com codigo depois do ultimo. Os
--   codigos dos arquivos e das fotos nao mudam (os links assinados continuam
--   valendo).
--
--   Cada atendimento fica com o link que o cliente tem: a senha impressa no
--   totem fica com o token do papel; o pedido pelo celular, o do WhatsApp e o
--   adiantado ficam com o token do pedido.
--
-- Idempotente (nao faz nada quando a tblatendimentopedido ja' nao existe).
-- Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '300s';

DO $$
DECLARE
    -- o ATENDIMENTO_RAPIDO_PAGINAS do .env: acima disso (todas as copias) o
    -- pedido sem acabamento vai para o normal
    rapido_paginas integer := 50;
    ultimo bigint;
    orfaos integer;
BEGIN
    IF to_regclass('tblatendimentopedido') IS NULL THEN
        RAISE NOTICE 'Ja migrado: a tblatendimentopedido nao existe mais.';
        RETURN;
    END IF;

    -- -----------------------------------------------------------------
    -- A tabela do atendimento
    -- -----------------------------------------------------------------

    CREATE TABLE tblatendimento (
        codatendimento bigserial PRIMARY KEY,
        codsetor bigint NOT NULL REFERENCES tblsetor (codsetor) ON UPDATE CASCADE,
        token uuid NOT NULL DEFAULT gen_random_uuid(),
        fila varchar(20) NOT NULL,
        numero bigint,
        codpdv bigint REFERENCES tblpdv (codpdv) ON UPDATE CASCADE,
        emissao timestamp(0) without time zone,
        retorno timestamp(0) without time zone,
        chegada timestamp(0) without time zone,
        chamada timestamp(0) without time zone,
        codusuariochamada bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        codpdvchamada bigint REFERENCES tblpdv (codpdv) ON UPDATE CASCADE,
        pronto timestamp(0) without time zone,
        codusuariopronto bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        atendida timestamp(0) without time zone,
        codusuarioatendida bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        cancelada timestamp(0) without time zone,
        codusuariocancelada bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        codatendimentoorigem bigint REFERENCES tblatendimento (codatendimento) ON UPDATE CASCADE,
        nome varchar(100),
        celular varchar(20),
        cnpj varchar(14),
        fisica boolean,
        indicadorwhatsapp boolean NOT NULL DEFAULT false,
        paginas integer,
        valor numeric(14,2),
        observacoes varchar(500),
        observacoesatendimento varchar(500),
        criacao timestamp(0) without time zone DEFAULT now(),
        codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        alteracao timestamp(0) without time zone DEFAULT now(),
        codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        CONSTRAINT tblatendimento_fila_check
            CHECK (fila IN ('preferencial', 'rapido', 'normal', 'retirada')),
        -- o numero e a emissao saem juntos, quando ele entra na fila
        CONSTRAINT tblatendimento_numero_check CHECK ((numero IS NULL) = (emissao IS NULL)),
        CONSTRAINT tblatendimento_chamada_check CHECK (atendida IS NULL OR chamada IS NOT NULL),
        CONSTRAINT tblatendimento_pronto_check CHECK (pronto IS NULL OR chamada IS NOT NULL)
    );

    COMMENT ON TABLE tblatendimento IS
        'Atendimento de copias (TASK-343): a vez na fila e o que o cliente pediu, numa linha. Sem numero, o pedido de quem ainda esta fora da loja';
    COMMENT ON COLUMN tblatendimento.token IS
        'O endereco publico do atendimento no app Atendimento: o QR do papel ou o link do celular';
    COMMENT ON COLUMN tblatendimento.fila IS
        'preferencial, rapido, normal ou retirada. No pedido pelo celular, gravada no envio';
    COMMENT ON COLUMN tblatendimento.numero IS
        'O numero da senha, continuo por setor e fila. Vazio: o pedido de quem ainda esta fora da loja';
    COMMENT ON COLUMN tblatendimento.codpdv IS 'O totem que emitiu a senha';
    COMMENT ON COLUMN tblatendimento.emissao IS 'Quando entrou na fila (a espera conta daqui)';
    COMMENT ON COLUMN tblatendimento.retorno IS 'A volta para a fila pelo Nao veio (a espera conta daqui)';
    COMMENT ON COLUMN tblatendimento.chegada IS
        'Quando o cliente chegou na loja. Vazio: o pedido de fora da loja, o adiantado e o do WhatsApp';
    COMMENT ON COLUMN tblatendimento.codatendimentoorigem IS
        'A senha de retirada: o atendimento pronto que o cliente veio buscar';
    COMMENT ON COLUMN tblatendimento.paginas IS 'As paginas dos arquivos do pedido (vazio sem arquivo)';
    COMMENT ON COLUMN tblatendimento.valor IS 'A estimativa do envio: o atendente confere no balcao';
    COMMENT ON COLUMN tblatendimento.observacoes IS 'O recado do cliente no Confira o pedido';
    COMMENT ON COLUMN tblatendimento.observacoesatendimento IS 'A anotacao da loja: o cliente nao ve';

    CREATE UNIQUE INDEX uk_tblatendimento_token ON tblatendimento (token);
    -- o contador zerado no PDV faz o numero voltar: ele so' nao se repete
    -- entre os atendimentos em aberto
    CREATE UNIQUE INDEX uk_tblatendimento_numero_aberto ON tblatendimento (codsetor, fila, numero)
        WHERE numero IS NOT NULL AND atendida IS NULL AND cancelada IS NULL;
    CREATE INDEX idx_tblatendimento_codsetor_aberto
        ON tblatendimento (codsetor) WHERE atendida IS NULL AND cancelada IS NULL;
    CREATE INDEX idx_tblatendimento_codsetor_criacao ON tblatendimento (codsetor, criacao);
    CREATE INDEX idx_tblatendimento_codsetor_emissao ON tblatendimento (codsetor, emissao);
    CREATE INDEX idx_tblatendimento_codsetor_encerrada
        ON tblatendimento (codsetor, COALESCE(cancelada, atendida))
        WHERE atendida IS NOT NULL OR cancelada IS NOT NULL;
    CREATE INDEX idx_tblatendimento_codatendimentoorigem
        ON tblatendimento (codatendimentoorigem) WHERE codatendimentoorigem IS NOT NULL;

    -- -----------------------------------------------------------------
    -- Qual atendimento cada pedido vira: o da senha dele. O pedido sem
    -- senha, e o antigo cuja senha foi cancelada com o pedido valendo,
    -- viram um atendimento novo depois do ultimo
    -- -----------------------------------------------------------------

    CREATE TEMP TABLE _pedido ON COMMIT DROP AS
    SELECT
        p.codatendimentopedido,
        CASE
            WHEN s.codatendimentosenha IS NOT NULL
                AND NOT (s.cancelada IS NOT NULL AND p.cancelado IS NULL)
            THEN s.codatendimentosenha
        END AS codatendimento
    FROM tblatendimentopedido p
    LEFT JOIN tblatendimentosenha s ON s.codatendimentosenha = p.codatendimentosenha;

    SELECT greatest(
        (SELECT coalesce(max(codatendimentosenha), 0) FROM tblatendimentosenha),
        (SELECT last_value FROM tblatendimentosenha_codatendimentosenha_seq)
    ) INTO ultimo;

    UPDATE _pedido m
    SET codatendimento = ultimo + n.ordem
    FROM (
        SELECT codatendimentopedido, row_number() OVER (ORDER BY codatendimentopedido) AS ordem
        FROM _pedido
        WHERE codatendimento IS NULL
    ) n
    WHERE n.codatendimentopedido = m.codatendimentopedido;

    -- -----------------------------------------------------------------
    -- As senhas, com o pedido delas
    -- -----------------------------------------------------------------

    INSERT INTO tblatendimento (
        codatendimento, codsetor, token, fila, numero, codpdv, emissao, retorno, chegada,
        chamada, codusuariochamada, codpdvchamada, pronto, codusuariopronto,
        atendida, codusuarioatendida, cancelada, codusuariocancelada, codatendimentoorigem,
        nome, celular, cnpj, fisica, indicadorwhatsapp, paginas, valor,
        observacoes, observacoesatendimento,
        criacao, codusuariocriacao, alteracao, codusuarioalteracao
    )
    SELECT
        s.codatendimentosenha, s.codsetor,
        -- o papel do totem fica com o token dele; o resto, com o do pedido
        CASE WHEN p.codatendimentopedido IS NULL OR s.codpdv IS NOT NULL THEN s.token ELSE p.token END,
        s.fila, s.numero, s.codpdv, s.emissao, s.retorno,
        -- a senha sem pedido nasceu na loja (o totem, o sem senha, a retirada)
        CASE WHEN p.codatendimentopedido IS NULL THEN s.emissao ELSE p.chegada END,
        s.chamada, s.codusuariochamada, s.codpdvchamada, s.pronto, s.codusuariopronto,
        s.atendida, s.codusuarioatendida,
        coalesce(s.cancelada, p.cancelado),
        CASE WHEN s.cancelada IS NOT NULL THEN s.codusuariocancelada ELSE p.codusuariocancelado END,
        s.codatendimentosenhaorigem,
        p.nome, p.celular, p.cnpj, p.fisica, coalesce(p.indicadorwhatsapp, false),
        -- o pedido vazio (so' o nome, o WhatsApp) nao tem pagina nem valor
        CASE WHEN p.paginas > 0 THEN p.paginas END,
        CASE WHEN p.paginas > 0 THEN p.valor END,
        p.observacoes, p.observacoesatendimento,
        least(s.criacao, p.criacao),
        CASE WHEN p.criacao < s.criacao THEN p.codusuariocriacao ELSE s.codusuariocriacao END,
        greatest(s.alteracao, p.alteracao),
        CASE WHEN p.alteracao > s.alteracao THEN p.codusuarioalteracao ELSE s.codusuarioalteracao END
    FROM tblatendimentosenha s
    LEFT JOIN _pedido m ON m.codatendimento = s.codatendimentosenha
    LEFT JOIN tblatendimentopedido p ON p.codatendimentopedido = m.codatendimentopedido;

    -- -----------------------------------------------------------------
    -- Os pedidos sem senha: fora da loja, com a fila que teriam
    -- (preferencial se marcou; normal com acabamento ou acima do limite
    -- de impressoes; senao rapido)
    -- -----------------------------------------------------------------

    INSERT INTO tblatendimento (
        codatendimento, codsetor, token, fila, chegada, cancelada, codusuariocancelada,
        nome, celular, cnpj, fisica, indicadorwhatsapp, paginas, valor,
        observacoes, observacoesatendimento,
        criacao, codusuariocriacao, alteracao, codusuarioalteracao
    )
    SELECT
        m.codatendimento, p.codsetor, p.token,
        CASE
            WHEN p.preferencial THEN 'preferencial'
            WHEN p.indicadorwhatsapp THEN 'normal'
            WHEN coalesce(a.acabamento, false) OR coalesce(a.impressoes, 0) > rapido_paginas THEN 'normal'
            ELSE 'rapido'
        END,
        p.chegada, p.cancelado, p.codusuariocancelado,
        p.nome, p.celular, p.cnpj, p.fisica, p.indicadorwhatsapp,
        CASE WHEN p.paginas > 0 THEN p.paginas END,
        CASE WHEN p.paginas > 0 THEN p.valor END,
        p.observacoes, p.observacoesatendimento,
        p.criacao, p.codusuariocriacao, p.alteracao, p.codusuarioalteracao
    FROM tblatendimentopedido p
    JOIN _pedido m ON m.codatendimentopedido = p.codatendimentopedido
    LEFT JOIN LATERAL (
        SELECT
            sum(x.paginas * greatest(1, coalesce(x.copias, 1))) AS impressoes,
            bool_or(coalesce(x.encadernacao, false) OR coalesce(x.plastificacao, false)) AS acabamento
        FROM tblatendimentopedidoarquivo x
        WHERE x.codatendimentopedido = p.codatendimentopedido
    ) a ON true
    WHERE NOT EXISTS (SELECT 1 FROM tblatendimento t WHERE t.codatendimento = m.codatendimento);

    PERFORM setval(
        'tblatendimento_codatendimento_seq',
        greatest(ultimo, (SELECT coalesce(max(codatendimento), 0) FROM tblatendimento), 1)
    );

    -- -----------------------------------------------------------------
    -- Os arquivos, as fotos e os negocios: o mesmo codigo, a chave nova
    -- -----------------------------------------------------------------

    CREATE TABLE tblatendimentoarquivo (
        codatendimentoarquivo bigserial PRIMARY KEY,
        codatendimento bigint REFERENCES tblatendimento (codatendimento) ON UPDATE CASCADE,
        codsetor bigint NOT NULL REFERENCES tblsetor (codsetor) ON UPDATE CASCADE,
        token uuid NOT NULL DEFAULT gen_random_uuid(),
        nome varchar(200) NOT NULL,
        arquivo varchar(200) NOT NULL,
        tipo varchar(10) NOT NULL,
        paginas integer NOT NULL,
        tamanho bigint NOT NULL,
        apagado timestamp(0) without time zone,
        papel varchar(20),
        cor boolean,
        paginascor text,
        frenteverso boolean,
        copias integer,
        encadernacao boolean,
        encadernacaoanterior boolean,
        plastificacao boolean,
        fotos integer,
        valor numeric(14,2),
        codatendimentoarquivooriginal bigint
            REFERENCES tblatendimentoarquivo (codatendimentoarquivo) ON UPDATE CASCADE,
        selecao text,
        montagem jsonb,
        ordem integer,
        criacao timestamp(0) without time zone DEFAULT now(),
        codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        alteracao timestamp(0) without time zone DEFAULT now(),
        codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        CONSTRAINT tblatendimentoarquivo_tipo_check CHECK (tipo IN ('pdf', 'imagem')),
        CONSTRAINT tblatendimentoarquivo_copias_check CHECK (copias >= 1 AND copias <= 100)
    );

    COMMENT ON TABLE tblatendimentoarquivo IS
        'Arquivo do pedido de copias (TASK-324): sobe antes do pedido (sem atendimento) e o envio amarra, com as opcoes e o valor';

    INSERT INTO tblatendimentoarquivo (
        codatendimentoarquivo, codatendimento, codsetor, token, nome, arquivo, tipo, paginas,
        tamanho, apagado, papel, cor, paginascor, frenteverso, copias, encadernacao,
        encadernacaoanterior, plastificacao, fotos, valor, codatendimentoarquivooriginal,
        selecao, montagem, ordem, criacao, codusuariocriacao, alteracao, codusuarioalteracao
    )
    SELECT
        a.codatendimentopedidoarquivo, m.codatendimento, a.codsetor, a.token, a.nome, a.arquivo,
        a.tipo, a.paginas, a.tamanho, a.apagado, a.papel, a.cor, a.paginascor, a.frenteverso,
        a.copias, a.encadernacao, a.encadernacaoanterior, a.plastificacao, a.fotos, a.valor,
        a.codatendimentopedidoarquivooriginal, a.selecao, a.montagem, a.ordem, a.criacao,
        a.codusuariocriacao, a.alteracao, a.codusuarioalteracao
    FROM tblatendimentopedidoarquivo a
    LEFT JOIN _pedido m ON m.codatendimentopedido = a.codatendimentopedido;

    PERFORM setval(
        'tblatendimentoarquivo_codatendimentoarquivo_seq',
        greatest(
            (SELECT last_value FROM tblatendimentopedidoarquivo_codatendimentopedidoarquivo_seq),
            (SELECT coalesce(max(codatendimentoarquivo), 0) FROM tblatendimentoarquivo),
            1
        )
    );

    CREATE INDEX idx_tblatendimentoarquivo_codatendimento ON tblatendimentoarquivo (codatendimento);
    CREATE INDEX idx_tblatendimentoarquivo_original
        ON tblatendimentoarquivo (codatendimentoarquivooriginal)
        WHERE codatendimentoarquivooriginal IS NOT NULL;
    CREATE UNIQUE INDEX uk_tblatendimentoarquivo_token ON tblatendimentoarquivo (token);

    CREATE TABLE tblatendimentofoto (
        codatendimentofoto bigserial PRIMARY KEY,
        codatendimentoarquivo bigint
            REFERENCES tblatendimentoarquivo (codatendimentoarquivo) ON UPDATE CASCADE,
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

    COMMENT ON TABLE tblatendimentofoto IS
        'Foto da montagem do pedido de copias (TASK-330): o balcao reabre a montagem com ela';

    INSERT INTO tblatendimentofoto (
        codatendimentofoto, codatendimentoarquivo, codsetor, token, chave, ordem, nome, arquivo,
        tamanho, apagado, criacao, codusuariocriacao, alteracao, codusuarioalteracao
    )
    SELECT
        f.codatendimentopedidofoto, f.codatendimentopedidoarquivo, f.codsetor, f.token, f.chave,
        f.ordem, f.nome, f.arquivo, f.tamanho, f.apagado, f.criacao, f.codusuariocriacao,
        f.alteracao, f.codusuarioalteracao
    FROM tblatendimentopedidofoto f;

    PERFORM setval(
        'tblatendimentofoto_codatendimentofoto_seq',
        greatest(
            (SELECT last_value FROM tblatendimentopedidofoto_codatendimentopedidofoto_seq),
            (SELECT coalesce(max(codatendimentofoto), 0) FROM tblatendimentofoto),
            1
        )
    );

    CREATE INDEX idx_tblatendimentofoto_codatendimentoarquivo ON tblatendimentofoto (codatendimentoarquivo);
    CREATE INDEX idx_tblatendimentofoto_criacao ON tblatendimentofoto (criacao) WHERE apagado IS NULL;
    CREATE UNIQUE INDEX uk_tblatendimentofoto_token ON tblatendimentofoto (token);

    CREATE TABLE tblatendimentonegocio (
        codatendimentonegocio bigserial PRIMARY KEY,
        codatendimento bigint NOT NULL
            REFERENCES tblatendimento (codatendimento) ON UPDATE CASCADE ON DELETE CASCADE,
        codnegocio bigint NOT NULL REFERENCES tblnegocio (codnegocio) ON UPDATE CASCADE,
        criacao timestamp(0) without time zone DEFAULT now(),
        codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
        alteracao timestamp(0) without time zone DEFAULT now(),
        codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE
    );

    COMMENT ON TABLE tblatendimentonegocio IS
        'Os negocios do atendimento (TASK-331): o cancelado e o que nasceu no lugar dele, o duplicado';

    INSERT INTO tblatendimentonegocio (
        codatendimentonegocio, codatendimento, codnegocio, criacao, codusuariocriacao, alteracao,
        codusuarioalteracao
    )
    SELECT
        sn.codatendimentosenhanegocio, sn.codatendimentosenha, sn.codnegocio, sn.criacao,
        sn.codusuariocriacao, sn.alteracao, sn.codusuarioalteracao
    FROM tblatendimentosenhanegocio sn;

    PERFORM setval(
        'tblatendimentonegocio_codatendimentonegocio_seq',
        greatest(
            (SELECT last_value FROM tblatendimentosenhanegocio_codatendimentosenhanegocio_seq),
            (SELECT coalesce(max(codatendimentonegocio), 0) FROM tblatendimentonegocio),
            1
        )
    );

    CREATE UNIQUE INDEX uk_tblatendimentonegocio ON tblatendimentonegocio (codatendimento, codnegocio);
    CREATE INDEX idx_tblatendimentonegocio_codnegocio ON tblatendimentonegocio (codnegocio);

    -- -----------------------------------------------------------------
    -- Os eventos: so' o atendimento
    -- -----------------------------------------------------------------

    ALTER TABLE tblatendimentoevento ADD COLUMN codatendimento bigint;

    UPDATE tblatendimentoevento e
    SET codatendimento = coalesce(
        e.codatendimentosenha,
        (SELECT m.codatendimento FROM _pedido m WHERE m.codatendimentopedido = e.codatendimentopedido)
    );

    -- o evento que perdeu a senha e o pedido nao tem atendimento: nao deveria existir
    DELETE FROM tblatendimentoevento WHERE codatendimento IS NULL;
    GET DIAGNOSTICS orfaos = ROW_COUNT;
    IF orfaos > 0 THEN
        RAISE NOTICE 'Eventos sem senha nem pedido apagados: %', orfaos;
    END IF;

    ALTER TABLE tblatendimentoevento
        ALTER COLUMN codatendimento SET NOT NULL,
        ADD CONSTRAINT tblatendimentoevento_codatendimento_fkey
            FOREIGN KEY (codatendimento) REFERENCES tblatendimento (codatendimento) ON UPDATE CASCADE,
        DROP COLUMN codatendimentosenha,
        DROP COLUMN codatendimentopedido;

    CREATE INDEX idx_tblatendimentoevento_codatendimento ON tblatendimentoevento (codatendimento, criacao);

    COMMENT ON COLUMN tblatendimentoevento.codatendimento IS
        'O atendimento do evento (a senha de retirada tem os dela)';

    -- -----------------------------------------------------------------
    -- As tabelas de antes
    -- -----------------------------------------------------------------

    DROP TABLE tblatendimentopedidofoto;
    DROP TABLE tblatendimentopedidoarquivo;
    DROP TABLE tblatendimentosenhanegocio;
    DROP TABLE tblatendimentopedido;
    DROP TABLE tblatendimentosenha;
END
$$;

-- ---------------------------------------------------------------------
-- O ultimo numero de cada fila por setor. O numero da senha segue o
-- contador e nao reaproveita o que ficou para tras: a senha normal do papel
-- que passa para a fila rapida e o adiantado desfeito largam o numero, e o
-- proximo nao pode ser um segundo papel com o mesmo numero. O PDV zera o
-- contador de uma fila; dai' o numero volta, pulando o que ainda esta' em
-- aberto. Fora do bloco acima: roda tambem onde a tabela unica ja' existe.
-- ---------------------------------------------------------------------

DROP INDEX IF EXISTS uk_tblatendimento_numero;
CREATE UNIQUE INDEX IF NOT EXISTS uk_tblatendimento_numero_aberto ON tblatendimento (codsetor, fila, numero)
    WHERE numero IS NOT NULL AND atendida IS NULL AND cancelada IS NULL;

CREATE TABLE IF NOT EXISTS tblatendimentonumero (
    codsetor bigint NOT NULL REFERENCES tblsetor (codsetor) ON UPDATE CASCADE,
    fila varchar(20) NOT NULL
        CHECK (fila IN ('preferencial', 'rapido', 'normal', 'retirada')),
    numero bigint NOT NULL,
    PRIMARY KEY (codsetor, fila)
);

COMMENT ON TABLE tblatendimentonumero IS
    'O ultimo numero de senha de cada fila por setor (TASK-343); o PDV zera o de uma fila';

INSERT INTO tblatendimentonumero (codsetor, fila, numero)
SELECT codsetor, fila, max(numero)
FROM tblatendimento
WHERE numero IS NOT NULL
GROUP BY codsetor, fila
ON CONFLICT (codsetor, fila) DO NOTHING;

-- ---------------------------------------------------------------------
-- A senha impressa no papel, quando ela muda depois: a normal do papel que
-- adianta o pedido e passa para a fila rapida ganha uma R, e o cliente
-- precisa saber que a do papel nao vale mais. Nula quando nao mudou.
-- ---------------------------------------------------------------------

ALTER TABLE tblatendimento ADD COLUMN IF NOT EXISTS senhapapel varchar(4);

COMMENT ON COLUMN tblatendimento.senhapapel IS
    'A senha impressa no papel, quando ela mudou depois (a normal que passou para a fila rapida); nula quando nao mudou';

COMMIT;
