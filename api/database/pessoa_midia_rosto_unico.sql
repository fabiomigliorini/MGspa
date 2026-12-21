-- TASK-337 (doc-11): o rosto é uma foto só por pessoa, a impressa no termo de adesão, e vira
-- rosto quando o papel assinado é anexado. A galeria não marca mais rosto.

-- Sai o rosto das fotos que não são a foto de um termo de adesão assinado e não cancelado
-- (as marcadas à mão na galeria).
UPDATE tblpessoamidia pm
SET assinaturarosto = NULL, modelorosto = NULL
WHERE pm.assinaturarosto IS NOT NULL
  AND NOT EXISTS (
    SELECT 1
    FROM tbldocumentoassinatura a
    JOIN tbldocumento d ON d.coddocumento = a.coddocumento
    WHERE a.codpessoamidia = pm.codpessoamidia
      AND d.integracao = 'termo-adesao'
      AND d.concluido IS NOT NULL
      AND d.cancelado IS NULL
  );

CREATE UNIQUE INDEX IF NOT EXISTS uk_tblpessoamidia_rosto
  ON tblpessoamidia (codpessoa) WHERE assinaturarosto IS NOT NULL;
