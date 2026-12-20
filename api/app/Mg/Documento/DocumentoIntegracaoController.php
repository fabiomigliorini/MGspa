<?php

namespace Mg\Documento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Usuario\Autorizador;

/** A tela "Integrações dos documentos" (TASK-337): o modelo que cada integração usa. */
class DocumentoIntegracaoController extends Controller
{
    public function index()
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        return response()->json(['data' => DocumentoIntegracaoService::listar()]);
    }

    public function update(string $integracao, Request $request)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        $request->validate(
            ['coddocumentomodelo' => 'required|integer'],
            ['coddocumentomodelo.required' => 'Escolha o modelo.']
        );
        DB::transaction(fn () => DocumentoIntegracaoService::salvar($integracao, (int) $request->coddocumentomodelo));
        return response()->json(['data' => DocumentoIntegracaoService::listar()]);
    }
}
