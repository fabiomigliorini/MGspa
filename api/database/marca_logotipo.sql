-- =====================================================================
-- Logotipo da marca (TASK-348)
-- =====================================================================
-- Uma imagem so por marca, no motor midia (TASK-82), publica como o
-- avatar do grupo economico (tblmidia.tipo = 'marca'). Trocar ou tirar o
-- logotipo manda a imagem anterior para a lixeira da midia.
-- A tblmarca.codimagem (imagem antiga, na tblimagem) fica como esta: o
-- quiosque do MGLara ainda le.
-- Idempotente: pode rodar mais de uma vez.
-- =====================================================================

ALTER TABLE tblmarca ADD COLUMN IF NOT EXISTS codmidia bigint;
ALTER TABLE tblmarca DROP CONSTRAINT IF EXISTS fk_tblmarca_tblmidia;
ALTER TABLE tblmarca ADD CONSTRAINT fk_tblmarca_tblmidia
  FOREIGN KEY (codmidia) REFERENCES tblmidia(codmidia)
  ON UPDATE CASCADE ON DELETE SET NULL;
