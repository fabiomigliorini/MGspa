-- =====================================================================
-- A senha do papel nao muda de numero (TASK-386)
--
-- Depende do atendimento_tabela_unica.sql (TASK-343).
--
-- O QUE MUDA:
--   tblatendimento.filanumero  nova: a fila do contador que deu o numero (a
--                           letra da senha, N de normal). A fila e' onde a
--                           senha esta': a ordem, a meta, o icone e a
--                           contagem. As duas so' diferem na senha normal do
--                           papel que adianta um pedido pequeno: ela passa
--                           para a fila rapida e continua N003, como no papel.
--   tblatendimento.senhapapel  sai: a senha nao troca mais de numero. As que
--                           ja' trocaram (a N003 que virou R001) voltam para o
--                           numero do papel, na fila rapida.
--   uk_tblatendimento_numero_aberto  o numero em aberto nao se repete na
--                           fila do contador (filanumero), nao mais na fila.
--
-- Idempotente (nao faz nada quando a filanumero ja' existe). Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '300s';

DO $$
DECLARE
    voltaram integer;
    ficaram integer;
BEGIN
    IF EXISTS (
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = current_schema()
        AND table_name = 'tblatendimento'
        AND column_name = 'filanumero'
    ) THEN
        RAISE NOTICE 'Ja migrado: a tblatendimento.filanumero ja existe.';
        RETURN;
    END IF;

    ALTER TABLE tblatendimento ADD COLUMN filanumero varchar(20);

    -- o numero de cada senha saiu do contador da fila dela
    UPDATE tblatendimento
    SET filanumero = fila
    WHERE numero IS NOT NULL;

    -- a senha que trocou de numero volta para o do papel, quando nenhuma outra
    -- em aberto ganhou aquele numero depois do contador zerado
    UPDATE tblatendimento a
    SET filanumero = CASE substr(a.senhapapel, 1, 1)
            WHEN 'P' THEN 'preferencial'
            WHEN 'R' THEN 'rapido'
            WHEN 'N' THEN 'normal'
            WHEN 'T' THEN 'retirada'
        END,
        numero = substr(a.senhapapel, 2)::bigint
    WHERE a.senhapapel ~ '^[PRNT][0-9]+$'
    AND a.numero IS NOT NULL
    AND NOT (
        a.atendida IS NULL
        AND a.cancelada IS NULL
        AND EXISTS (
            SELECT 1
            FROM tblatendimento o
            WHERE o.codsetor = a.codsetor
            AND o.filanumero = CASE substr(a.senhapapel, 1, 1)
                    WHEN 'P' THEN 'preferencial'
                    WHEN 'R' THEN 'rapido'
                    WHEN 'N' THEN 'normal'
                    WHEN 'T' THEN 'retirada'
                END
            AND o.numero = substr(a.senhapapel, 2)::bigint
            AND o.atendida IS NULL
            AND o.cancelada IS NULL
            AND o.codatendimento <> a.codatendimento
        )
    );
    GET DIAGNOSTICS voltaram = ROW_COUNT;

    SELECT count(*) INTO ficaram
    FROM tblatendimento
    WHERE senhapapel IS NOT NULL
    AND filanumero = fila;

    RAISE NOTICE 'Senhas que voltaram ao numero do papel: %. Ficaram com o numero novo (outra em aberto tem o do papel): %.', voltaram, ficaram;

    ALTER TABLE tblatendimento
        ADD CONSTRAINT tblatendimento_filanumero_check CHECK (
            filanumero IS NULL
            OR filanumero::text = ANY (ARRAY['preferencial', 'rapido', 'normal', 'retirada']::text[])
        );

    -- o numero e a fila do contador andam juntos (o adiantado desfeito larga os dois)
    ALTER TABLE tblatendimento
        ADD CONSTRAINT tblatendimento_filanumero_numero_check CHECK ((numero IS NULL) = (filanumero IS NULL));

    DROP INDEX IF EXISTS uk_tblatendimento_numero_aberto;
    CREATE UNIQUE INDEX uk_tblatendimento_numero_aberto
        ON tblatendimento (codsetor, filanumero, numero)
        WHERE numero IS NOT NULL AND atendida IS NULL AND cancelada IS NULL;

    ALTER TABLE tblatendimento DROP COLUMN senhapapel;

    COMMENT ON COLUMN tblatendimento.filanumero IS
        'A fila do contador que deu o numero (a letra da senha). Difere da fila so na senha normal do papel que adiantou um pedido pequeno: ela vai para a fila rapida e continua com o numero do papel';
END $$;

COMMIT;
