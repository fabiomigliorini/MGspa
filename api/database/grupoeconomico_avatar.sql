-- =====================================================================
-- Avatar do grupo economico (TASK-317)
-- =====================================================================
-- Uma imagem so por grupo, no motor midia (TASK-82), publica como o
-- logotipo da pessoa juridica (tblmidia.tipo = 'grupoeconomico'). Trocar ou
-- tirar o avatar manda a imagem anterior para a lixeira da midia.
-- Idempotente: pode rodar mais de uma vez.
-- =====================================================================

ALTER TABLE tblgrupoeconomico ADD COLUMN IF NOT EXISTS codmidia bigint;
ALTER TABLE tblgrupoeconomico DROP CONSTRAINT IF EXISTS fk_tblgrupoeconomico_tblmidia;
ALTER TABLE tblgrupoeconomico ADD CONSTRAINT fk_tblgrupoeconomico_tblmidia
  FOREIGN KEY (codmidia) REFERENCES tblmidia(codmidia)
  ON UPDATE CASCADE ON DELETE SET NULL;
