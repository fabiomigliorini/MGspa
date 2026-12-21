-- TASK-356 (Cadastro aceita o mesmo PIS em duas pessoas): o ponto acha o dono da batida pelo
-- PIS, e com ele repetido as batidas de um caem no ponto do outro. O PessoaService recusa o
-- PIS de outra pessoa dizendo de quem é; o índice único garante também fora da tela.
--
-- Numa transação só: se já houver PIS repetido o CREATE falha e o índice antigo fica. Os
-- repetidos aparecem com:
--   SELECT pispasep, string_agg(codpessoa::text, ', ') FROM tblpessoa
--   WHERE pispasep IS NOT NULL GROUP BY pispasep HAVING count(*) > 1;

BEGIN;

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblpessoa_pispasep
    ON tblpessoa (pispasep) WHERE pispasep IS NOT NULL;

DROP INDEX IF EXISTS ix_tblpessoa_pispasep;

COMMIT;
