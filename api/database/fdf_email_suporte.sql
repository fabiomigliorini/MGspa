-- =====================================================================
-- E-mail de contato da FDF Serviços (pessoa da filial 201): suporte@ no
-- lugar do nfe@mgpapelaria.com.br.
--
-- O AEJ do ponto leva esse e-mail no registro 08 (a desenvolvedora do
-- programa), e ele tem que bater com o atestado técnico. O MDF-e da FDF
-- também lê esse campo.
--
-- Idempotente. Transacional.
-- =====================================================================

\set ON_ERROR_STOP on
BEGIN;

UPDATE tblpessoa
SET email = 'suporte@mgpapelaria.com.br', alteracao = now()
WHERE codpessoa = (SELECT codpessoa FROM tblfilial WHERE codfilial = 201)
  AND email IS DISTINCT FROM 'suporte@mgpapelaria.com.br';

COMMIT;
