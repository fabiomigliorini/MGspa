-- =====================================================================
-- PDV vira Dispositivo e Perfil (TASK-401)
--
-- O QUE MUDA:
--   tbldispositivo (nova)     o computador: apelido, setor, funcoes e toda a
--                             configuracao. Limpar o Chrome nao perde mais nada.
--   tblpdv                 -> tbldispositivoperfil: o perfil do Chrome, com o
--                             uuid (a senha dele), o navegador e a sincronizacao.
--                             Aponta para o dispositivo; vazio = falta liberar.
--   tblpdvlocalizacao      -> tbldispositivoperfillocalizacao
--   codpdv                 -> coddispositivoperfil em todas as tabelas, com os
--                             mesmos numeros
--
--   So' entra quem tem o perfil E o dispositivo ativos.
--
-- Os cadastros de antes sao juntados pelo apelido, sem ligar para maiuscula,
-- acento, espaco, ordem das palavras nem zero a esquerda. A configuracao vem do
-- perfil ativo usado por ultimo (sem ativo, do ultimo usado); as observacoes, de
-- todos. Sem apelido: o ativo vira um dispositivo; o inativo fica sem.
--
-- Sobe junto com a api e as telas. Tudo numa transacao: ou muda tudo, ou nada.
-- Rodar de novo para com "ja rodou", sem mexer em nada.
-- =====================================================================

BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '5min';

DO $$
BEGIN
    IF to_regclass('tbldispositivo') IS NOT NULL THEN
        RAISE EXCEPTION 'dispositivo_perfil.sql ja rodou: a tbldispositivo existe.';
    END IF;
END $$;

-- ---------------------------------------------------------------------
-- 1. O dispositivo
-- ---------------------------------------------------------------------
CREATE TABLE tbldispositivo (
    coddispositivo bigserial NOT NULL,
    apelido varchar(100) NOT NULL,
    codsetor bigint NOT NULL,
    observacoes text,
    alocacao char(1) NOT NULL DEFAULT 'C',
    -- funcoes
    pdv boolean NOT NULL DEFAULT false,
    quiosque boolean NOT NULL DEFAULT false,
    ponto boolean NOT NULL DEFAULT false,
    totem boolean NOT NULL DEFAULT false,
    totempos boolean NOT NULL DEFAULT false,
    patio boolean NOT NULL DEFAULT false,
    -- configuracao
    codestoquelocal bigint,
    codnaturezaoperacao bigint,
    codimpressora bigint,
    codportador bigint,
    codmaquineta bigint,
    codportadorpix bigint,
    monitoramento date,
    minutosesquecido integer NOT NULL DEFAULT 120,
    inativo timestamp(0),
    criacao timestamp(0) DEFAULT now(),
    codusuariocriacao bigint,
    alteracao timestamp(0) DEFAULT now(),
    codusuarioalteracao bigint,
    CONSTRAINT pk_tbldispositivo PRIMARY KEY (coddispositivo),
    CONSTRAINT fk_tbldispositivo_tblsetor FOREIGN KEY (codsetor) REFERENCES tblsetor (codsetor) ON UPDATE CASCADE,
    CONSTRAINT fk_tbldispositivo_tblestoquelocal FOREIGN KEY (codestoquelocal) REFERENCES tblestoquelocal (codestoquelocal) ON UPDATE CASCADE,
    CONSTRAINT fk_tbldispositivo_tblnaturezaoperacao FOREIGN KEY (codnaturezaoperacao) REFERENCES tblnaturezaoperacao (codnaturezaoperacao) ON UPDATE CASCADE,
    CONSTRAINT fk_tbldispositivo_tblimpressora FOREIGN KEY (codimpressora) REFERENCES tblimpressora (codimpressora) ON UPDATE CASCADE,
    CONSTRAINT fk_tbldispositivo_tblportador FOREIGN KEY (codportador) REFERENCES tblportador (codportador) ON UPDATE CASCADE,
    CONSTRAINT fk_tbldispositivo_tblmaquineta FOREIGN KEY (codmaquineta) REFERENCES tblmaquineta (codmaquineta) ON UPDATE CASCADE,
    CONSTRAINT fk_tbldispositivo_tblportador_pix FOREIGN KEY (codportadorpix) REFERENCES tblportador (codportador) ON UPDATE CASCADE,
    CONSTRAINT fk_tbldispositivo_tblusuario_criacao FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario (codusuario) ON UPDATE CASCADE,
    CONSTRAINT fk_tbldispositivo_tblusuario_alteracao FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario (codusuario) ON UPDATE CASCADE
);

CREATE INDEX idx_tbldispositivo_codimpressora ON tbldispositivo (codimpressora) WHERE codimpressora IS NOT NULL;
CREATE INDEX idx_tbldispositivo_codportador ON tbldispositivo (codportador) WHERE codportador IS NOT NULL;

COMMENT ON TABLE tbldispositivo IS
    'O computador, tablet ou POS, com as funcoes e a configuracao (TASK-401). Os perfis do navegador ficam na tbldispositivoperfil';
COMMENT ON COLUMN tbldispositivo.inativo IS
    'Inativo corta todos os perfis do dispositivo; ativar de novo nao ativa o perfil que estava inativo';
COMMENT ON COLUMN tbldispositivo.pdv IS
    'Dispositivo que vende (TASK-400); so o Administrador altera';
COMMENT ON COLUMN tbldispositivo.quiosque IS
    'Dispositivo que consulta precos e faz orcamento, sem pagamento nem fechamento (TASK-400); so o Administrador altera';
COMMENT ON COLUMN tbldispositivo.ponto IS
    'Dispositivo que bate o ponto (TASK-313); so o Administrador altera';
COMMENT ON COLUMN tbldispositivo.totem IS
    'Dispositivo que tira as senhas da fila pelo navegador (PWA); so o Administrador altera';
COMMENT ON COLUMN tbldispositivo.totempos IS
    'Dispositivo que tira as senhas da fila pelo app do POS, o MGpos (TASK-400); so o Administrador altera';
COMMENT ON COLUMN tbldispositivo.patio IS
    'Dispositivo que abre o patio de cargas do Agro sem login (TASK-400); so o Administrador altera';

-- ---------------------------------------------------------------------
-- 2. tblpdv vira tbldispositivoperfil; codpdv vira coddispositivoperfil
-- ---------------------------------------------------------------------
ALTER TABLE tblpdv RENAME TO tbldispositivoperfil;
ALTER TABLE tbldispositivoperfil RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER SEQUENCE tblpdv_codpdv_seq RENAME TO tbldispositivoperfil_coddispositivoperfil_seq;
ALTER TABLE tbldispositivoperfil RENAME CONSTRAINT pk_tblpdv TO pk_tbldispositivoperfil;
ALTER TABLE tbldispositivoperfil RENAME CONSTRAINT fk_tblpdv_tblusuario TO fk_tbldispositivoperfil_tblusuario_criacao;
ALTER TABLE tbldispositivoperfil RENAME CONSTRAINT fk_tblpdv_tblusuario_0 TO fk_tbldispositivoperfil_tblusuario_alteracao;

ALTER TABLE tblpdvlocalizacao RENAME TO tbldispositivoperfillocalizacao;
ALTER TABLE tbldispositivoperfillocalizacao RENAME COLUMN codpdvlocalizacao TO coddispositivoperfillocalizacao;
ALTER TABLE tbldispositivoperfillocalizacao RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER SEQUENCE tblpdvlocalizacao_codpdvlocalizacao_seq RENAME TO tbldispositivoperfillocalizacao_seq;
ALTER TABLE tbldispositivoperfillocalizacao RENAME CONSTRAINT pk_tblpdvlocalizacao TO pk_tbldispositivoperfillocalizacao;
ALTER TABLE tbldispositivoperfillocalizacao RENAME CONSTRAINT fk_tblpdvlocalizacao_tblpdv TO fk_tbldispositivoperfillocalizacao_tbldispositivoperfil;
ALTER TABLE tbldispositivoperfillocalizacao RENAME CONSTRAINT fk_tblpdvlocalizacao_tblusuario TO fk_tbldispositivoperfillocalizacao_tblusuario_criacao;
ALTER TABLE tbldispositivoperfillocalizacao RENAME CONSTRAINT fk_tblpdvlocalizacao_tblusuario_0 TO fk_tbldispositivoperfillocalizacao_tblusuario_alteracao;
ALTER INDEX idx_tblpdvlocalizacao_codpdv RENAME TO idx_tbldispositivoperfillocalizacao_perfil;

ALTER TABLE tblnegocio RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblnegocio RENAME CONSTRAINT fk_tblnegocio_tblpdv TO fk_tblnegocio_tbldispositivoperfil;
ALTER INDEX idx_tblnegocio_codpdv RENAME TO idx_tblnegocio_coddispositivoperfil;
ALTER INDEX idx_tblnegocio_codpdv_lancamento RENAME TO idx_tblnegocio_coddispositivoperfil_lancamento;

ALTER TABLE tblpagamento RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblpagamento RENAME CONSTRAINT fk_tblpagamento_tblpdv TO fk_tblpagamento_tbldispositivoperfil;
ALTER INDEX idx_tblpagamento_codpdv_transacao RENAME TO idx_tblpagamento_coddispositivoperfil_transacao;

ALTER TABLE tblocorrencia RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblocorrencia RENAME CONSTRAINT fk_tblocorrencia_tblpdv TO fk_tblocorrencia_tbldispositivoperfil;
ALTER INDEX idx_tblocorrencia_codpdv_criacao RENAME TO idx_tblocorrencia_coddispositivoperfil_criacao;

ALTER TABLE tblbatida RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblbatida RENAME CONSTRAINT fk_tblbatida_tblpdv TO fk_tblbatida_tbldispositivoperfil;
ALTER INDEX ix_tblbatida_codpdv RENAME TO ix_tblbatida_coddispositivoperfil;

ALTER TABLE tblbatidatentativa RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblbatidatentativa RENAME CONSTRAINT tblbatidatentativa_codpdv_fkey TO fk_tblbatidatentativa_tbldispositivoperfil;

ALTER TABLE tblatendimento RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblatendimento RENAME COLUMN codpdvchamada TO coddispositivoperfilchamada;
ALTER TABLE tblatendimento RENAME CONSTRAINT tblatendimento_codpdv_fkey TO fk_tblatendimento_tbldispositivoperfil;
ALTER TABLE tblatendimento RENAME CONSTRAINT tblatendimento_codpdvchamada_fkey TO fk_tblatendimento_tbldispositivoperfil_chamada;

ALTER TABLE tblatendimentoevento RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblatendimentoevento RENAME CONSTRAINT tblatendimentoevento_codpdv_fkey TO fk_tblatendimentoevento_tbldispositivoperfil;

ALTER TABLE tblpix RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblpix RENAME CONSTRAINT fk_tblpix_tblpdv TO fk_tblpix_tbldispositivoperfil;

ALTER TABLE tblpixcob RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblpixcob RENAME CONSTRAINT fk_tblpixcob_tblpdv TO fk_tblpixcob_tbldispositivoperfil;

ALTER TABLE tblpagarmepagamento RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblpagarmepagamento RENAME CONSTRAINT fk_tblpagarmepagamento_tblpdv TO fk_tblpagarmepagamento_tbldispositivoperfil;

ALTER TABLE tblpagarmepedido RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblpagarmepedido RENAME CONSTRAINT fk_tblpagarmepedido_tblpdv TO fk_tblpagarmepedido_tbldispositivoperfil;

ALTER TABLE tblrequisicao RENAME COLUMN codpdv TO coddispositivoperfil;
ALTER TABLE tblrequisicao RENAME CONSTRAINT fk_tblrequisicao_tblpdv TO fk_tblrequisicao_tbldispositivoperfil;

-- a visao acompanha a tabela, menos o nome da coluna dela
ALTER VIEW tblliquidacaotitulo RENAME COLUMN codpdv TO coddispositivoperfil;

-- as funcoes do sistema antigo citam a coluna no texto (so' calculam negocio sem PDV)
DO $$
DECLARE
    f oid;
BEGIN
    FOR f IN
        SELECT p.oid FROM pg_proc p
        WHERE p.pronamespace = current_schema()::regnamespace
        AND p.prokind = 'f'
        AND p.prosrc ~* '\mcodpdv\M'
    LOOP
        EXECUTE regexp_replace(pg_get_functiondef(f), '\mcodpdv\M', 'coddispositivoperfil', 'gi');
    END LOOP;
END $$;

-- ---------------------------------------------------------------------
-- 3. Junta os cadastros pelo apelido
-- ---------------------------------------------------------------------
CREATE TEMP TABLE tmp_perfil ON COMMIT DROP AS
SELECT
    p.*,
    NULL::text AS letra,
    CASE
        -- a letra mudava a cada recadastro do mesmo caixa
        WHEN p.apelido ~* '^\s*centro\s+caixa\s+06\s+[a-e]\s*$' THEN '6 caixa centro'
        -- sem apelido: o ativo e' um dispositivo sozinho; o inativo fica sem
        WHEN btrim(coalesce(p.apelido, '')) = '' THEN
            CASE WHEN p.inativo IS NULL THEN '#' || p.coddispositivoperfil END
        ELSE (
            SELECT string_agg(palavra, ' ' ORDER BY palavra)
            FROM (
                SELECT coalesce(nullif(ltrim(m[1], '0'), ''), '0') AS palavra
                FROM regexp_matches(lower(unaccent(p.apelido)), '[a-z]+|[0-9]+', 'g') m
            ) x
        )
    END AS chave,
    greatest(
        (SELECT max(n.lancamento) FROM tblnegocio n WHERE n.coddispositivoperfil = p.coddispositivoperfil),
        (SELECT max(l.alteracao) FROM tbldispositivoperfillocalizacao l WHERE l.coddispositivoperfil = p.coddispositivoperfil),
        p.sincronizacaocompleta
    ) AS uso
FROM tbldispositivoperfil p;

UPDATE tmp_perfil SET letra = upper(right(btrim(apelido), 1))
WHERE apelido ~* '^\s*centro\s+caixa\s+06\s+[a-e]\s*$';
-- o E perdeu a letra do apelido antes da conversao
UPDATE tmp_perfil SET letra = 'E'
WHERE coddispositivoperfil = 497 AND chave = '6 caixa centro' AND letra IS NULL;

-- de quem vem a configuracao: um por dispositivo
CREATE TEMP TABLE tmp_fonte ON COMMIT DROP AS
SELECT DISTINCT ON (chave)
    nextval('tbldispositivo_coddispositivo_seq') AS coddispositivo, *
FROM (
    SELECT * FROM tmp_perfil WHERE chave IS NOT NULL AND chave <> ''
    ORDER BY chave, (inativo IS NULL) DESC, uso DESC NULLS LAST, coddispositivoperfil DESC
) t
ORDER BY chave, (inativo IS NULL) DESC, uso DESC NULLS LAST, coddispositivoperfil DESC;

INSERT INTO tbldispositivo (
    coddispositivo, apelido, codsetor, observacoes, alocacao,
    pdv, quiosque, ponto, totem, totempos, patio,
    codestoquelocal, codnaturezaoperacao, codimpressora, codportador, codmaquineta, codportadorpix,
    monitoramento, minutosesquecido, inativo,
    criacao, codusuariocriacao, alteracao, codusuarioalteracao
)
SELECT
    f.coddispositivo,
    CASE
        WHEN f.chave = '6 caixa centro' THEN 'Centro Caixa 06'
        WHEN f.chave LIKE '#%' THEN '#' || lpad(f.coddispositivoperfil::text, 8, '0')
        ELSE btrim(regexp_replace(f.apelido, '\s+', ' ', 'g'))
    END,
    f.codsetor,
    (
        SELECT string_agg(o.observacoes, E'\n' ORDER BY o.uso DESC NULLS LAST)
        FROM (
            SELECT btrim(p.observacoes) AS observacoes, max(p.uso) AS uso
            FROM tmp_perfil p
            WHERE p.chave = f.chave AND btrim(coalesce(p.observacoes, '')) <> ''
            GROUP BY btrim(p.observacoes)
        ) o
    ),
    f.alocacao,
    f.pdv, f.quiosque, f.ponto, f.totem, f.totempos, f.patio,
    f.codestoquelocal, f.codnaturezaoperacao, f.codimpressora, f.codportador, f.codmaquineta, f.codportadorpix,
    f.monitoramento, f.minutosesquecido, f.inativo,
    (SELECT min(p.criacao) FROM tmp_perfil p WHERE p.chave = f.chave),
    f.codusuariocriacao, f.alteracao, f.codusuarioalteracao
FROM tmp_fonte f;

ALTER TABLE tbldispositivoperfil ADD COLUMN coddispositivo bigint;

UPDATE tbldispositivoperfil p
SET coddispositivo = f.coddispositivo
FROM tmp_perfil t
INNER JOIN tmp_fonte f ON (f.chave = t.chave)
WHERE t.coddispositivoperfil = p.coddispositivoperfil;

-- o apelido passa a ser o do perfil: so' a letra do Caixa 06. O dispositivo tem o dele
UPDATE tbldispositivoperfil p
SET apelido = t.letra
FROM tmp_perfil t
WHERE t.coddispositivoperfil = p.coddispositivoperfil
AND p.coddispositivo IS NOT NULL;

-- confere antes de apagar as colunas: ninguem que estava ativo pode ficar de fora
DO $$
DECLARE
    fora integer;
BEGIN
    SELECT count(*) INTO fora
    FROM tbldispositivoperfil p
    LEFT JOIN tbldispositivo d ON (d.coddispositivo = p.coddispositivo)
    WHERE p.inativo IS NULL AND (d.coddispositivo IS NULL OR d.inativo IS NOT NULL);
    IF fora > 0 THEN
        RAISE EXCEPTION '% perfil(is) ativo(s) sem dispositivo ativo: nada foi mudado.', fora;
    END IF;
END $$;

-- ---------------------------------------------------------------------
-- 4. A configuracao sai do perfil (as FKs e os indices dela vao junto)
-- ---------------------------------------------------------------------
-- a observacao do perfil que ficou sem dispositivo nao tem para onde ir: vira o apelido dele
UPDATE tbldispositivoperfil
SET apelido = left(btrim(observacoes), 100)
WHERE coddispositivo IS NULL AND btrim(coalesce(observacoes, '')) <> '';

ALTER TABLE tbldispositivoperfil
    DROP COLUMN codsetor,
    DROP COLUMN observacoes,
    DROP COLUMN alocacao,
    DROP COLUMN pdv,
    DROP COLUMN quiosque,
    DROP COLUMN ponto,
    DROP COLUMN totem,
    DROP COLUMN totempos,
    DROP COLUMN patio,
    DROP COLUMN codestoquelocal,
    DROP COLUMN codnaturezaoperacao,
    DROP COLUMN codimpressora,
    DROP COLUMN codportador,
    DROP COLUMN codmaquineta,
    DROP COLUMN codportadorpix,
    DROP COLUMN monitoramento,
    DROP COLUMN minutosesquecido;

ALTER TABLE tbldispositivoperfil
    ADD CONSTRAINT fk_tbldispositivoperfil_tbldispositivo
    FOREIGN KEY (coddispositivo) REFERENCES tbldispositivo (coddispositivo) ON UPDATE CASCADE;
CREATE INDEX idx_tbldispositivoperfil_coddispositivo ON tbldispositivoperfil (coddispositivo);
CREATE INDEX idx_tbldispositivoperfil_uuid ON tbldispositivoperfil (uuid);

COMMENT ON TABLE tbldispositivoperfil IS
    'O perfil do navegador de um dispositivo, antiga tblpdv (TASK-401). E quem vende, bate o ponto e sincroniza; a configuracao e a do dispositivo';
COMMENT ON COLUMN tbldispositivoperfil.coddispositivo IS
    'De que dispositivo e; vazio = cadastrado e ainda nao liberado';
COMMENT ON COLUMN tbldispositivoperfil.apelido IS
    'Opcional, para separar os perfis do mesmo dispositivo';
COMMENT ON COLUMN tbldispositivoperfil.uuid IS
    'A senha do perfil (TASK-197): nao aparece em tela nem em resposta da api';

COMMIT;
