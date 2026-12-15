-- =====================================================================
-- Setores de copias: "Xerox" sai do nome (TASK-324)
--
-- Xerox e' marca registrada; o nome do servico e' Copias. "Xerox Botanico"
-- vira "Copias Botanico". Rodar depois do setor_fila.sql, que marca a fila
-- pelos setores com "Xerox" no nome.
--
-- Idempotente (so' troca o que ainda tem "Xerox"). Transacional.
-- =====================================================================

BEGIN;

UPDATE tblsetor SET setor = replace(setor, 'Xerox', 'Cópias') WHERE setor LIKE '%Xerox%';

COMMIT;
