-- TASK-367: o nome do setor no endereço do pedido de cópias pelo celular, no lugar do número:
-- loja.mgpapelaria.com.br/copias/setor/centro. Preenchido no cadastro do setor (pessoas,
-- Empresas). Letras minúsculas sem acento, números e hífen; não se repete.

ALTER TABLE tblsetor ADD COLUMN IF NOT EXISTS slug varchar(50);

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblsetor_slug ON tblsetor (slug);

-- os setores de cópias
UPDATE tblsetor SET slug = 'botanico' WHERE codsetor = 2 AND slug IS NULL;
UPDATE tblsetor SET slug = 'centro' WHERE codsetor = 5 AND slug IS NULL;
UPDATE tblsetor SET slug = 'imperial' WHERE codsetor = 8 AND slug IS NULL;
UPDATE tblsetor SET slug = 'andre-maggi' WHERE codsetor = 11 AND slug IS NULL;
