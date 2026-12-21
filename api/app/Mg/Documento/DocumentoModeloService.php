<?php

namespace Mg\Documento;

use Carbon\Carbon;

/**
 * O cadastro dos modelos de documento (TASK-337, doc-11). No MVP, o modelo é o nome, o
 * texto e como a pessoa assina (no celular ou à mão, no papel); o documento emitido guarda o
 * texto congelado, então mudar o modelo não mexe no que já foi emitido.
 */
class DocumentoModeloService
{
    public static function listar(array $filtro): array
    {
        $q = DocumentoModelo::query()->orderBy('documentomodelo');
        if (($filtro['inativo'] ?? 1) == 1) {
            $q->whereNull('inativo');
        }
        return $q->get()->all();
    }

    public static function criar(array $dados): DocumentoModelo
    {
        return DocumentoModelo::create([
            'documentomodelo' => trim($dados['documentomodelo']),
            'texto' => DocumentoCampoService::limpar((string) ($dados['texto'] ?? '')),
            'papel' => (bool) $dados['papel'],
        ]);
    }

    public static function alterar(DocumentoModelo $modelo, array $dados): DocumentoModelo
    {
        $exigem = DocumentoIntegracaoService::exigemPapel($modelo->coddocumentomodelo);
        abort_if(
            !$dados['papel'] && $exigem,
            422,
            'Este modelo está em ' . implode(' e em ', $exigem) . (count($exigem) > 1 ? ', que se assinam' : ', que se assina')
                . ' à mão: escolha outro modelo em Integrações dos documentos antes.'
        );
        $modelo->update([
            'documentomodelo' => trim($dados['documentomodelo']),
            'texto' => DocumentoCampoService::limpar((string) ($dados['texto'] ?? '')),
            'papel' => (bool) $dados['papel'],
        ]);
        return $modelo;
    }

    public static function inativar(DocumentoModelo $modelo): DocumentoModelo
    {
        abort_if((bool) $modelo->inativo, 409, 'O modelo já está inativo.');
        $modelo->update(['inativo' => Carbon::now()]);
        return $modelo;
    }

    public static function ativar(DocumentoModelo $modelo): DocumentoModelo
    {
        abort_unless((bool) $modelo->inativo, 409, 'O modelo já está ativo.');
        $modelo->update(['inativo' => null]);
        return $modelo;
    }
}
