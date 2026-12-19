-- TASK-86: relógio lido por arquivo, o Secullum Ponto Virtual do Centro e do André Maggi.
-- O RH sobe o AFD gerado no Secullum; o relógio não tem endereço na rede, usuário nem senha.

ALTER TABLE tblrelogioponto ALTER COLUMN endereco DROP NOT NULL;

-- um relógio só para os equipamentos virtuais do Secullum: ele numera os dois numa sequência
-- só (NSR). A unidade (2 = Centro) só aparece na tela; o relógio serve qualquer unidade.
INSERT INTO tblrelogioponto (relogioponto, codunidadenegocio, modelo)
SELECT 'Secullum Legado', 2, 'secullum_arquivo'
WHERE NOT EXISTS (
    SELECT 1 FROM tblrelogioponto r WHERE r.relogioponto = 'Secullum Legado'
);
