-- =====================================================================
-- Funcoes do dispositivo (TASK-400)
--
-- O QUE MUDA:
--   tblpdv.pdv             o dispositivo vende: exige local de estoque e
--                          natureza de operacao, e sincroniza os cadastros do
--                          PDV. Sem ela, a API recusa as rotas do PDV.
--   tblpdv.quiosque        consulta precos e faz orcamento: cria o negocio,
--                          lanca os itens e emite a comanda, sem pagamento nem
--                          fechamento. Exige e sincroniza o mesmo que o PDV.
--   tblpdv.totempos        tira as senhas da fila no app do POS (MGpos no
--                          Gertec). O tblpdv.totem fica so' com a tela de
--                          senhas do navegador (PWA). O Gertec que ja' tirava
--                          senha passa do totem para o totempos.
--   tblpdv.patio           o patio de cargas do Agro abre sem login no
--                          dispositivo.
--
--   Somam-se a tblpdv.ponto e tblpdv.totem: o dispositivo pode ter mais de
--   uma. So' o Administrador marca. O dispositivo novo nasce sem nenhuma; os
--   que ja' existem entram como PDV, que e' o que eram.
--
-- Idempotente: a coluna nasce com default true (vale para as linhas de antes)
-- e o default passa a false em seguida. Rodar de novo nao remarca ninguem.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

ALTER TABLE tblpdv ADD COLUMN IF NOT EXISTS pdv boolean NOT NULL DEFAULT true;
ALTER TABLE tblpdv ALTER COLUMN pdv SET DEFAULT false;
ALTER TABLE tblpdv ADD COLUMN IF NOT EXISTS quiosque boolean NOT NULL DEFAULT false;
ALTER TABLE tblpdv ADD COLUMN IF NOT EXISTS patio boolean NOT NULL DEFAULT false;

-- so' na criacao da coluna: rodar de novo nao mexe no que o Administrador marcou
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'tblpdv' AND column_name = 'totempos'
    ) THEN
        ALTER TABLE tblpdv ADD COLUMN totempos boolean NOT NULL DEFAULT false;
        UPDATE tblpdv SET totempos = true, totem = false
        WHERE totem AND plataforma ILIKE '%gertec%';
    END IF;
END $$;

COMMENT ON COLUMN tblpdv.pdv IS
    'Dispositivo que vende (TASK-400); so o Administrador altera';
COMMENT ON COLUMN tblpdv.quiosque IS
    'Dispositivo que consulta precos e faz orcamento, sem pagamento nem fechamento (TASK-400); so o Administrador altera';
COMMENT ON COLUMN tblpdv.totem IS
    'Dispositivo que tira as senhas da fila pelo navegador (PWA); so o Administrador altera';
COMMENT ON COLUMN tblpdv.totempos IS
    'Dispositivo que tira as senhas da fila pelo app do POS, o MGpos (TASK-400); so o Administrador altera';
COMMENT ON COLUMN tblpdv.patio IS
    'Dispositivo que abre o patio de cargas do Agro sem login (TASK-400); so o Administrador altera';

COMMIT;
