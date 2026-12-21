-- TASK-337 (Centralizar a assinatura eletrônica de documentos): o documento concluído vai,
-- com o PDF assinado, para o e-mail marcado "Documentos" de cada pessoa que assinou.
-- A marca segue a regra da NF-e e da Cobrança: pelo menos um e-mail ativo de cada pessoa
-- tem a marca (PessoaEmailService::descobreEmailNfeCobranca).

ALTER TABLE tblpessoaemail ADD COLUMN IF NOT EXISTS documento boolean NOT NULL DEFAULT false;

-- quem ainda não tem nenhum e-mail ativo marcado: o primeiro ativo, pela ordem
UPDATE tblpessoaemail pe
SET documento = true
WHERE pe.codpessoaemail IN (
    SELECT DISTINCT ON (e.codpessoa) e.codpessoaemail
    FROM tblpessoaemail e
    WHERE e.inativo IS NULL
      AND NOT EXISTS (
          SELECT 1 FROM tblpessoaemail o
          WHERE o.codpessoa = e.codpessoa AND o.documento AND o.inativo IS NULL
      )
    ORDER BY e.codpessoa, e.ordem, e.codpessoaemail
);
