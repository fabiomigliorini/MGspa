-- =====================================================================
-- Pedido do xerox pelo celular (TASK-324)
--
-- Depende do atendimento_senha.sql (TASK-323).
--
-- O QUE MUDA:
--   tblunidadenegocio.latitude/longitude
--                              onde fica a loja: a pagina inicial do celular
--                              ordena os setores pela distancia e o passo a
--                              passo pede para confirmar a loja quando o
--                              cliente esta' longe. A posicao de cada loja
--                              com copias foi conferida no Google Maps; a
--                              loja sem posicao fica no fim da lista.
--   tblatendimentopedido       o pedido: a loja (setor do xerox), o cliente
--                              (nome, celular, CPF/CNPJ opcional), se e'
--                              preferencial, o total de paginas e o valor
--                              estimado, a chegada na loja (a senha que ela
--                              gerou) e o cancelamento. O pedido pelo WhatsApp
--                              (indicadorwhatsapp) e' o atendente guardando o
--                              lugar na fila so' com o nome e o celular, sem
--                              arquivo.
--   tblatendimentopedidoarquivo
--                              os arquivos (PDF ou foto), cada um com as
--                              paginas e as suas opcoes de impressao (papel,
--                              cor, frente e verso, copias, encadernacao e
--                              plastificacao) e o
--                              valor. A montagem das fotos sobe como um PDF
--                              e guarda quantas fotos tem (fotos). Sobe antes do pedido (sem
--                              codatendimentopedido e sem opcoes) para a
--                              conta de paginas sair na hora; o envio do
--                              pedido amarra e grava as opcoes.
--                              A rotina diaria apaga o arquivo do disco N
--                              dias depois do pedido atendido ou cancelado
--                              (apagado preenchido); o registro fica.
--
-- Idempotente (IF NOT EXISTS). Transacional.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

ALTER TABLE tblunidadenegocio ADD COLUMN IF NOT EXISTS latitude double precision;
ALTER TABLE tblunidadenegocio ADD COLUMN IF NOT EXISTS longitude double precision;

COMMENT ON COLUMN tblunidadenegocio.latitude IS
    'Posicao da loja (TASK-324): o pedido pelo celular ordena os setores pela distancia';
COMMENT ON COLUMN tblunidadenegocio.longitude IS
    'Posicao da loja (TASK-324): o pedido pelo celular ordena os setores pela distancia';

-- a posicao de cada loja, conferida no Google Maps (15/12/2026). Nao sai da localizacao dos
-- PDVs: o PDV configurado no escritorio leva a loja para la' (o Andre Maggi ficava a 59 m do
-- escritorio)
UPDATE tblunidadenegocio u
SET latitude = x.latitude, longitude = x.longitude
FROM (VALUES
    (1, -11.86985, -55.50562),     -- Botanico
    (2, -11.85710, -55.50236),     -- Centro
    (3, -11.84122, -55.51322),     -- Imperial
    (4, -11.8369198, -55.5179268)  -- Andre Maggi
) AS x (codunidadenegocio, latitude, longitude)
WHERE x.codunidadenegocio = u.codunidadenegocio;

CREATE TABLE IF NOT EXISTS tblatendimentopedido (
    codatendimentopedido bigserial PRIMARY KEY,
    codsetor bigint NOT NULL REFERENCES tblsetor (codsetor) ON UPDATE CASCADE,
    token uuid NOT NULL DEFAULT gen_random_uuid(),
    nome varchar(100) NOT NULL,
    celular varchar(20) NOT NULL,
    cnpj varchar(14),
    fisica boolean,
    preferencial boolean NOT NULL DEFAULT false,
    indicadorwhatsapp boolean NOT NULL DEFAULT false,
    paginas integer NOT NULL,
    valor numeric(14, 2) NOT NULL,
    codatendimentosenha bigint REFERENCES tblatendimentosenha (codatendimentosenha) ON UPDATE CASCADE,
    chegada timestamp(0) without time zone,
    cancelado timestamp(0) without time zone,
    codusuariocancelado bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    criacao timestamp(0) without time zone DEFAULT now(),
    codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblatendimentopedido_token
    ON tblatendimentopedido (token);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblatendimentopedido_codatendimentosenha
    ON tblatendimentopedido (codatendimentosenha)
    WHERE codatendimentosenha IS NOT NULL;

-- os pedidos em aberto de cada loja (a tela da fila)
CREATE INDEX IF NOT EXISTS idx_tblatendimentopedido_codsetor_aberto
    ON tblatendimentopedido (codsetor, criacao)
    WHERE cancelado IS NULL;

-- as Ultimas da tela da fila: o pedido cancelado antes de o cliente chegar
CREATE INDEX IF NOT EXISTS idx_tblatendimentopedido_codsetor_cancelado
    ON tblatendimentopedido (codsetor, cancelado)
    WHERE cancelado IS NOT NULL AND codatendimentosenha IS NULL;

COMMENT ON TABLE tblatendimentopedido IS
    'Pedido do xerox pelo celular (TASK-324): o cliente manda o arquivo e escolhe as opcoes; '
    'ao chegar na loja (Ja estou na loja) vira uma senha da fila';
COMMENT ON COLUMN tblatendimentopedido.indicadorwhatsapp IS
    'O atendente guardou o lugar na fila de quem pediu pelo WhatsApp: so nome e celular, sem arquivo';
COMMENT ON COLUMN tblatendimentopedido.paginas IS 'Soma das paginas dos arquivos (uma copia)';
COMMENT ON COLUMN tblatendimentopedido.valor IS 'Valor estimado no envio do pedido; o atendente confere no balcao';
COMMENT ON COLUMN tblatendimentopedido.codatendimentosenha IS
    'A senha do pedido: a da chegada (o envio feito na loja pelo QR do totem, ou o Ja estou na loja), '
    'a do papel do totem (o pedido feito pelo QR da senha), a do adiantamento ou a do WhatsApp';
COMMENT ON COLUMN tblatendimentopedido.chegada IS
    'Quando chegou na loja: a leitura do QR do totem (a vaga na fila conta dali) ou o Ja estou na loja';
COMMENT ON COLUMN tblatendimentopedido.codusuariocancelado IS 'Atendente que cancelou; vazio = o cliente cancelou';

CREATE TABLE IF NOT EXISTS tblatendimentopedidoarquivo (
    codatendimentopedidoarquivo bigserial PRIMARY KEY,
    codatendimentopedido bigint REFERENCES tblatendimentopedido (codatendimentopedido) ON UPDATE CASCADE,
    codsetor bigint NOT NULL REFERENCES tblsetor (codsetor) ON UPDATE CASCADE,
    token uuid NOT NULL DEFAULT gen_random_uuid(),
    nome varchar(200) NOT NULL,
    arquivo varchar(200) NOT NULL,
    tipo varchar(10) NOT NULL,
    paginas integer NOT NULL,
    tamanho bigint NOT NULL,
    papel varchar(20),
    cor boolean,
    paginascor text,
    frenteverso boolean,
    copias integer,
    encadernacao boolean,
    encadernacaoanterior boolean,
    plastificacao boolean,
    fotos integer,
    valor numeric(14, 2),
    apagado timestamp(0) without time zone,
    criacao timestamp(0) without time zone DEFAULT now(),
    codusuariocriacao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    alteracao timestamp(0) without time zone DEFAULT now(),
    codusuarioalteracao bigint REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    CONSTRAINT tblatendimentopedidoarquivo_tipo_check CHECK (tipo IN ('pdf', 'imagem')),
    CONSTRAINT tblatendimentopedidoarquivo_copias_check CHECK (copias BETWEEN 1 AND 100)
);

-- a tabela que ja' existia antes do colorido so' nas paginas coloridas e da encadernacao junto
ALTER TABLE tblatendimentopedidoarquivo ADD COLUMN IF NOT EXISTS paginascor text;
ALTER TABLE tblatendimentopedidoarquivo ADD COLUMN IF NOT EXISTS encadernacaoanterior boolean;
-- e antes de a montagem guardar quantas fotos tem
ALTER TABLE tblatendimentopedidoarquivo ADD COLUMN IF NOT EXISTS fotos integer;

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblatendimentopedidoarquivo_token
    ON tblatendimentopedidoarquivo (token);

CREATE INDEX IF NOT EXISTS idx_tblatendimentopedidoarquivo_codatendimentopedido
    ON tblatendimentopedidoarquivo (codatendimentopedido);

COMMENT ON TABLE tblatendimentopedidoarquivo IS
    'Arquivo do pedido do xerox pelo celular (TASK-324): PDF ou foto, com as paginas';
COMMENT ON COLUMN tblatendimentopedidoarquivo.codatendimentopedido IS
    'Vazio enquanto o pedido nao foi enviado; a rotina diaria apaga o que sobrou sem pedido';
COMMENT ON COLUMN tblatendimentopedidoarquivo.nome IS 'Nome do arquivo no celular do cliente';
COMMENT ON COLUMN tblatendimentopedidoarquivo.arquivo IS 'Caminho no disco atendimento (ATENDIMENTO_ARQUIVO_PATH)';
COMMENT ON COLUMN tblatendimentopedidoarquivo.papel IS
    'Papel do catalogo (config mg.atendimento.papeis): a4, a4-cartao, a4-foto, a3, a3-cartao, a3-foto; '
    'as opcoes ficam vazias ate o envio do pedido';
COMMENT ON COLUMN tblatendimentopedidoarquivo.cor IS 'Colorido; so o papel que tem preto e branco e colorido usa';
COMMENT ON COLUMN tblatendimentopedidoarquivo.paginascor IS
    'Com cor, so estas paginas saem coloridas (ex.: 2-4, 9) e as outras em preto e branco; nulo = todas';
COMMENT ON COLUMN tblatendimentopedidoarquivo.encadernacaoanterior IS
    'Encaderna junto com o arquivo anterior do pedido: uma encadernacao so, o kit pela soma das folhas';
COMMENT ON COLUMN tblatendimentopedidoarquivo.fotos IS
    'A montagem das fotos (o PDF das folhas montadas no celular): quantas fotos tem; nulo = documento';
COMMENT ON COLUMN tblatendimentopedidoarquivo.valor IS
    'Valor estimado do arquivo no envio (a faixa sai do total do mesmo produto no pedido)';
COMMENT ON COLUMN tblatendimentopedidoarquivo.apagado IS 'A rotina diaria apagou o arquivo do disco';

COMMIT;
