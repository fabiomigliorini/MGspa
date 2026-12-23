-- =====================================================================
-- Remove as tabelas da meta antiga (TASK-21).
--
-- As metas e comissoes de hoje sao as do RH (tblperiodo, tblindicador e
-- tblindicadorlancamento). A meta antiga parou em 25/02/2026 e saiu do
-- codigo: a tela Metas do pessoas, as rotas v1/meta/*, o Mg\Meta do api e
-- a tela de metas do MGLara.
--
-- Nenhuma tabela de fora aponta para estas (as chaves estrangeiras saem
-- delas para tblpessoa, tblfilial, tblnegocio etc.), e nenhuma view ou
-- funcao le estas tabelas. As sequences sao das colunas e saem junto.
--
-- ORDEM: depois da publicacao do api, do pessoas e do MGLara; o codigo
-- anterior ainda le as tabelas.
--
-- Reaplicavel (IF EXISTS). Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '120s';

-- filhas primeiro
DROP TABLE IF EXISTS tblbonificacaoevento;
DROP TABLE IF EXISTS tblmetaunidadenegociopessoafixo;
DROP TABLE IF EXISTS tblmetaunidadenegociopessoa;
DROP TABLE IF EXISTS tblmetaunidadenegocio;
DROP TABLE IF EXISTS tblmetavendedor;
DROP TABLE IF EXISTS tblmetafilialpessoa;
DROP TABLE IF EXISTS tblmetafilial;
DROP TABLE IF EXISTS tblmeta;

COMMIT;
