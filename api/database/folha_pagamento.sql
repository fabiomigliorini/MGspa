-- =====================================================================
-- Modulo RH (Mg\Rh) — Lote da folha de pagamento (TASK-291)
--
-- O escritorio contabil manda holerite, ferias, rescisao e 13o para a empresa
-- pagar. O RH registra o LIQUIDO de cada colaborador num lote e o lote gera UM
-- titulo a pagar, anonimo, com o total: quem acessa o contas a pagar nao ve o
-- salario de ninguem. O Financeiro baixa esse titulo pela tela normal,
-- escolhendo o portador (banco ou cofre) quando o banco paga ou o dinheiro e'
-- separado.
--
-- O QUE MODELA:
--   1. tblfolhapagamento = o LOTE, de UMA filial (a do vinculo dos
--      colaboradores, que e' tambem a do titulo). Identificado por tipo +
--      data de pagamento + observacao. NAO ha' competencia: so' a folha mensal
--      tem uma de verdade (o 13o e' do ano, as ferias do periodo aquisitivo, a
--      rescisao do desligamento), e a folha de novembro paga em 5 de dezembro
--      pareceria de dezembro. O lote se altera ate' o titulo ter qualquer baixa;
--      inativar estorna o titulo.
--   2. tblfolhapagamentocolaborador = as linhas: quem entrou e com quanto.
--      Nao guarda CPF nem conta: o arquivo do BB le' o CPF do cadastro.
--   3. Conta contabil "Folha de Pagamento" (codigo FIXO 1000, constante
--      FolhaPagamentoService::CODCONTACONTABIL) e a 312, da Recarga Bee,
--      renomeada para "Recarga Bee Colaboradores".
--
-- Idempotente (IF NOT EXISTS + guards). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

-- As FKs pegam lock em tbltitulo, tblcolaborador e tblfilial (tabelas
-- quentes): com o lock_timeout o script desiste em 5s em vez de ficar na fila
-- travando a API. E' so' rodar de novo depois.
SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';

-- ---------------------------------------------------------------------
-- 1) Lote da folha (uma filial)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblfolhapagamento (
  codfolhapagamento   bigserial PRIMARY KEY,
  codfilial           bigint NOT NULL,                   -- filial do vinculo; tambem a do titulo
  tipo                smallint NOT NULL,                 -- 1 Folha Mensal, 2 13o 1a parcela, 3 13o 2a parcela, 4 Ferias, 5 Rescisao
  pagamento           date NOT NULL,                     -- "Pagar em" = vencimento do titulo
  valor               numeric(14,2) NOT NULL,            -- soma das linhas = valor do titulo
  codtitulo           bigint NOT NULL,                   -- titulo a pagar anonimo, em nome da filial
  observacao          varchar(500),                      -- o Importar PDF escreve a referencia ("Novembro de 2026")
  inativo             timestamp(0) without time zone,
  criacao             timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao   bigint,
  alteracao           timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao bigint,
  CONSTRAINT fk_tblfolhapagamento_tblfilial
    FOREIGN KEY (codfilial) REFERENCES tblfilial(codfilial) ON UPDATE CASCADE,
  CONSTRAINT fk_tblfolhapagamento_tbltitulo
    FOREIGN KEY (codtitulo) REFERENCES tbltitulo(codtitulo) ON UPDATE CASCADE,
  CONSTRAINT fk_tblfolhapagamento_tblusuario
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblfolhapagamento_tblusuario_0
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT uk_tblfolhapagamento_codtitulo UNIQUE (codtitulo),
  CONSTRAINT cns_tblfolhapagamento_tipo CHECK (tipo BETWEEN 1 AND 5),
  CONSTRAINT cns_tblfolhapagamento_valor CHECK (valor > 0)
);

-- ---------------------------------------------------------------------
-- 2) Linhas do lote — o liquido de cada colaborador
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tblfolhapagamentocolaborador (
  codfolhapagamentocolaborador bigserial PRIMARY KEY,
  codfolhapagamento            bigint NOT NULL,
  codcolaborador               bigint NOT NULL,
  valor                        numeric(14,2) NOT NULL,
  criacao                      timestamp(0) without time zone DEFAULT now(),
  codusuariocriacao            bigint,
  alteracao                    timestamp(0) without time zone DEFAULT now(),
  codusuarioalteracao          bigint,
  CONSTRAINT fk_tblfolhapagamentocolaborador_tblfolhapagamento
    FOREIGN KEY (codfolhapagamento) REFERENCES tblfolhapagamento(codfolhapagamento) ON UPDATE CASCADE,
  CONSTRAINT fk_tblfolhapagamentocolaborador_tblcolaborador
    FOREIGN KEY (codcolaborador) REFERENCES tblcolaborador(codcolaborador) ON UPDATE CASCADE,
  CONSTRAINT fk_tblfolhapagamentocolaborador_tblusuario
    FOREIGN KEY (codusuariocriacao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT fk_tblfolhapagamentocolaborador_tblusuario_0
    FOREIGN KEY (codusuarioalteracao) REFERENCES tblusuario(codusuario) ON UPDATE CASCADE,
  CONSTRAINT uk_tblfolhapagamentocolaborador UNIQUE (codfolhapagamento, codcolaborador),
  CONSTRAINT cns_tblfolhapagamentocolaborador_valor CHECK (valor > 0)
);

-- ---------------------------------------------------------------------
-- 3) Indices: a lista (filial + data) e o historico do colaborador
-- ---------------------------------------------------------------------
CREATE INDEX IF NOT EXISTS idx_folhapagamento_filial_pagamento
  ON tblfolhapagamento(codfilial, pagamento);
CREATE INDEX IF NOT EXISTS idx_folhapagamentocolaborador_colaborador
  ON tblfolhapagamentocolaborador(codcolaborador);

-- ---------------------------------------------------------------------
-- 4) Contas contabeis
--
-- Codigo FIXO porque o codigo da aplicacao aponta para ele
-- (FolhaPagamentoService::CODCONTACONTABIL). 1000 fica longe dos codigos em
-- uso (378 em dev em 21/11/2026). Se ja' existir com outro nome, para tudo.
-- ---------------------------------------------------------------------
INSERT INTO tblcontacontabil (codcontacontabil, contacontabil)
VALUES (1000, 'Folha de Pagamento')
ON CONFLICT (codcontacontabil) DO NOTHING;

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM tblcontacontabil
                 WHERE codcontacontabil = 1000 AND contacontabil = 'Folha de Pagamento') THEN
    RAISE EXCEPTION 'Conta contabil 1000 ja existe com outro nome: escolha outro codigo (e a constante FolhaPagamentoService::CODCONTACONTABIL)';
  END IF;
END $$;

SELECT setval('tblcontacontabil_codcontacontabil_seq',
              GREATEST((SELECT max(codcontacontabil) FROM tblcontacontabil),
                       (SELECT last_value FROM tblcontacontabil_codcontacontabil_seq)));

-- A 312 e' a conta do titulo da Recarga Bee (BeeRecargaService::CODCONTACONTABIL).
UPDATE tblcontacontabil
   SET contacontabil = 'Recarga Bee Colaboradores',
       alteracao = now()
 WHERE codcontacontabil = 312
   AND contacontabil <> 'Recarga Bee Colaboradores';

COMMIT;

-- Conferencia
SELECT codcontacontabil, contacontabil FROM tblcontacontabil WHERE codcontacontabil IN (312, 1000);
SELECT count(*) AS lotes FROM tblfolhapagamento;
