-- =====================================================================
-- Fila de senhas do xerox (TASK-323)
--
-- O QUE MUDA:
--   tblpdv.totem               o dispositivo e' o totem de senhas da entrada
--                              (a tela /totem do Negocios). Nasce desligado em
--                              todos: o Administrador habilita no cadastro do
--                              dispositivo. O setor do dispositivo diz de qual
--                              xerox e' a fila; a impressora dele, a termica da
--                              senha.
--   tblatendimentosenha        a senha: a fila, o numero (continuo por setor e
--                              fila, nunca recomeca), quando foi emitida,
--                              chamada, ficou pronta e foi atendida, por quem,
--                              e o negocio que saiu dela. Nao vence: fica na
--                              fila ate' ser atendida ou cancelada. O "Nao veio"
--                              devolve a chamada para a fila (retorno: a espera
--                              conta dali). A senha de retirada aponta para a do
--                              servico pronto que ela vem buscar.
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

ALTER TABLE tblpdv ADD COLUMN IF NOT EXISTS totem boolean NOT NULL DEFAULT false;

COMMENT ON COLUMN tblpdv.totem IS
    'Dispositivo e o totem de senhas do atendimento (TASK-323); so o Administrador altera';

CREATE TABLE IF NOT EXISTS tblatendimentosenha (
    codatendimentosenha bigserial PRIMARY KEY,
    codsetor bigint NOT NULL REFERENCES tblsetor (codsetor) ON UPDATE CASCADE,
    fila varchar(20) NOT NULL,
    numero bigint NOT NULL,
    token uuid NOT NULL DEFAULT gen_random_uuid(),
    codpdv bigint REFERENCES tblpdv (codpdv) ON UPDATE CASCADE,
    emissao timestamp(0) without time zone NOT NULL DEFAULT now(),
    chamada timestamp(0) without time zone,
    codusuariochamada bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    codpdvchamada bigint REFERENCES tblpdv (codpdv) ON UPDATE CASCADE,
    atendida timestamp(0) without time zone,
    codusuarioatendida bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    codnegocio bigint REFERENCES tblnegocio (codnegocio) ON UPDATE CASCADE,
    retorno timestamp(0) without time zone,
    pronto timestamp(0) without time zone,
    codusuariopronto bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    cancelada timestamp(0) without time zone,
    codusuariocancelada bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    codatendimentosenhaorigem bigint REFERENCES tblatendimentosenha (codatendimentosenha) ON UPDATE CASCADE,
    criacao timestamp(0) without time zone DEFAULT now(),
    codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    CONSTRAINT tblatendimentosenha_fila_check
        CHECK (fila IN ('preferencial', 'rapido', 'normal', 'retirada')),
    CONSTRAINT tblatendimentosenha_chamada_check
        CHECK (atendida IS NULL OR chamada IS NOT NULL),
    CONSTRAINT tblatendimentosenha_pronto_check
        CHECK (pronto IS NULL OR chamada IS NOT NULL)
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblatendimentosenha_numero
    ON tblatendimentosenha (codsetor, fila, numero);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblatendimentosenha_token
    ON tblatendimentosenha (token);

-- a listagem de atendimentos de cada setor, por periodo
CREATE INDEX IF NOT EXISTS idx_tblatendimentosenha_codsetor_emissao
    ON tblatendimentosenha (codsetor, emissao);

-- a tela da fila: as que esperam, as chamadas e as prontas, de qualquer dia
CREATE INDEX IF NOT EXISTS idx_tblatendimentosenha_codsetor_aberta
    ON tblatendimentosenha (codsetor)
    WHERE atendida IS NULL AND cancelada IS NULL;

-- as Ultimas da tela da fila: as que o setor encerrou por ultimo (atendida ou cancelada)
CREATE INDEX IF NOT EXISTS idx_tblatendimentosenha_codsetor_encerrada
    ON tblatendimentosenha (codsetor, (coalesce(cancelada, atendida)))
    WHERE atendida IS NOT NULL OR cancelada IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_tblatendimentosenha_codatendimentosenhaorigem
    ON tblatendimentosenha (codatendimentosenhaorigem)
    WHERE codatendimentosenhaorigem IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_tblatendimentosenha_codnegocio
    ON tblatendimentosenha (codnegocio) WHERE codnegocio IS NOT NULL;

COMMENT ON TABLE tblatendimentosenha IS
    'Senha da fila de atendimento de copias (TASK-323): fica na fila ate ser atendida ou cancelada';
COMMENT ON COLUMN tblatendimentosenha.fila IS
    'preferencial, rapido, normal ou retirada; a ordem de chamada sai da meta de espera de cada fila (.env)';
COMMENT ON COLUMN tblatendimentosenha.numero IS
    'Continuo por setor e fila, nunca recomeca (ex.: N1523)';
COMMENT ON COLUMN tblatendimentosenha.token IS
    'Endereco publico da senha no app Atendimento (o QR da senha)';
COMMENT ON COLUMN tblatendimentosenha.codpdv IS
    'Totem que emitiu a senha';
COMMENT ON COLUMN tblatendimentosenha.chamada IS
    'Quando o atendente chamou (ou assumiu, ou adiantou o pedido); o Nao veio limpa e a senha volta para a fila';
COMMENT ON COLUMN tblatendimentosenha.retorno IS
    'O Nao veio devolveu a senha chamada para a fila: a espera conta daqui (a emissao e a do papel)';
COMMENT ON COLUMN tblatendimentosenha.pronto IS
    'O servico ficou pronto e espera o cliente buscar (grupo Prontos da tela da fila)';
COMMENT ON COLUMN tblatendimentosenha.cancelada IS
    'Saiu da fila: o atendente cancelou ou o pedido do celular foi cancelado';
COMMENT ON COLUMN tblatendimentosenha.codusuariocancelada IS
    'Atendente que cancelou; vazio = o cliente cancelou o pedido';
COMMENT ON COLUMN tblatendimentosenha.codatendimentosenhaorigem IS
    'Senha de retirada: a senha do servico pronto que o cliente veio buscar (TASK-324)';

COMMIT;
