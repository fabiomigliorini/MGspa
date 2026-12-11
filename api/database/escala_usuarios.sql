-- Escala de folgas (doc-10): usuário para cada colaborador ativo que ainda não tem,
-- para ele ver a escala e dar o ciente no Meu Painel (Minha escala).
--
-- Login: o primeiro nome, minúsculo e sem acento ("ingrid"). Se já existe ou se repete no
-- lote, primeiro.último ("ingrid.ferreira"); se ainda assim repete, com o codpessoa no fim.
--
-- Senha: fica em branco, e ninguém entra com senha em branco. O banco não tem o pgcrypto
-- para gerar o bcrypt aqui: a senha inicial de cada um é definida depois (Usuários, botão
-- da chave, ou um script em PHP com a regra que for decidida).
--
-- Meu Painel é de qualquer usuário autenticado: não precisa de grupo.
--
-- Conferir antes o que vai ser criado: rodar só o SELECT do fim, trocando o INSERT.

WITH col AS (
    SELECT DISTINCT ON (c.codpessoa)
        c.codpessoa,
        c.codfilial,
        regexp_replace(lower(unaccent(split_part(trim(p.pessoa), ' ', 1))), '[^a-z]', '', 'g') AS primeiro,
        regexp_replace(lower(unaccent(regexp_replace(trim(p.pessoa), '^.* ', ''))), '[^a-z]', '', 'g') AS ultimo
    FROM tblcolaborador c
    JOIN tblpessoa p ON p.codpessoa = c.codpessoa
    WHERE c.contratacao <= current_date
      AND (c.rescisao IS NULL OR c.rescisao >= current_date)
      AND NOT EXISTS (SELECT 1 FROM tblusuario u WHERE u.codpessoa = c.codpessoa)
    ORDER BY c.codpessoa, c.contratacao DESC
),
cand AS (
    SELECT col.*,
        CASE
            WHEN EXISTS (SELECT 1 FROM tblusuario u WHERE lower(u.usuario) = col.primeiro)
              OR count(*) OVER (PARTITION BY col.primeiro) > 1
            THEN col.primeiro || '.' || col.ultimo
            ELSE col.primeiro
        END AS login
    FROM col
),
final AS (
    SELECT cand.*,
        CASE
            WHEN EXISTS (SELECT 1 FROM tblusuario u WHERE lower(u.usuario) = cand.login)
              OR count(*) OVER (PARTITION BY cand.login) > 1
            THEN cand.login || cand.codpessoa
            ELSE cand.login
        END AS usuario
    FROM cand
)
INSERT INTO tblusuario (usuario, codpessoa, codfilial)
SELECT usuario, codpessoa, codfilial
FROM final
ORDER BY usuario;
