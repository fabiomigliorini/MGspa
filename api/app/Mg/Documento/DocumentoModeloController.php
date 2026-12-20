<?php

namespace Mg\Documento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Usuario\Autorizador;

/** Os modelos de documento (TASK-337): o nome e o texto com os campos do cadastro. */
class DocumentoModeloController extends Controller
{
    public function index(Request $request)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        return DocumentoModeloResource::collection(DocumentoModeloService::listar($request->only(['inativo'])));
    }

    public function show(int $coddocumentomodelo)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        return new DocumentoModeloResource(static::carregar($coddocumentomodelo));
    }

    public function store(DocumentoModeloRequest $request)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        $modelo = DB::transaction(fn () => DocumentoModeloService::criar($request->validated()));
        return new DocumentoModeloResource(static::carregar($modelo->coddocumentomodelo));
    }

    public function update(int $coddocumentomodelo, DocumentoModeloRequest $request)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        $modelo = DocumentoModelo::findOrFail($coddocumentomodelo);
        DB::transaction(fn () => DocumentoModeloService::alterar($modelo, $request->validated()));
        return new DocumentoModeloResource(static::carregar($coddocumentomodelo));
    }

    public function inativar(int $coddocumentomodelo)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        $modelo = DocumentoModelo::findOrFail($coddocumentomodelo);
        DocumentoModeloService::inativar($modelo);
        return new DocumentoModeloResource(static::carregar($coddocumentomodelo));
    }

    public function ativar(int $coddocumentomodelo)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        $modelo = DocumentoModelo::findOrFail($coddocumentomodelo);
        DocumentoModeloService::ativar($modelo);
        return new DocumentoModeloResource(static::carregar($coddocumentomodelo));
    }

    // O detalhe leva quantos documentos o modelo já emitiu e quantos estão pendentes
    private static function carregar(int $coddocumentomodelo): DocumentoModelo
    {
        return DocumentoModelo::withCount([
            'DocumentoS as emitidos',
            'DocumentoS as pendentes' => fn ($q) => $q->whereNull('cancelado')->whereNull('concluido'),
        ])->findOrFail($coddocumentomodelo);
    }
}
