<?php

namespace Mg\Documento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Usuario\Autorizador;

/** Os documentos emitidos (TASK-337, doc-11), no app Pessoas. */
class DocumentoController extends Controller
{
    // No MVP, cadastrar modelos e emitir e cancelar documentos (o Administrador sempre passa)
    const GRUPOS = ['Recursos Humanos', 'Gerente', 'Financeiro'];

    public function index(Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $filtro = $request->only(['situacao', 'codfilial', 'coddocumentomodelo', 'codpessoa', 'de', 'ate']);
        return response()->json(['data' => DocumentoService::listar($filtro)]);
    }

    // Os campos do cadastro que o editor do modelo insere no texto
    public function campos()
    {
        Autorizador::autoriza(static::GRUPOS);
        return response()->json(['data' => DocumentoCampoService::lista()]);
    }

    public function previa(DocumentoEmitirRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        return response()->json(['data' => DocumentoService::previa(
            (int) $request->codfilial,
            (int) $request->coddocumentomodelo,
            (int) $request->codpessoa
        )]);
    }

    public function store(DocumentoEmitirRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $documento = DB::transaction(fn () => DocumentoService::emitir(
            (int) $request->codfilial,
            (int) $request->coddocumentomodelo,
            (int) $request->codpessoa
        ));
        return new DocumentoResource(static::carregar($documento->coddocumento));
    }

    public function show(int $coddocumento)
    {
        Autorizador::autoriza(static::GRUPOS);
        return new DocumentoResource(static::carregar($coddocumento));
    }

    public function cancelar(int $coddocumento, Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $request->validate(
            ['motivo' => 'required|string|min:5|max:500'],
            ['motivo.required' => 'Informe o motivo.', 'motivo.min' => 'Escreva o motivo.']
        );
        DB::transaction(fn () => DocumentoService::cancelar(
            Documento::lockForUpdate()->findOrFail($coddocumento),
            $request->motivo
        ));
        return new DocumentoResource(static::carregar($coddocumento));
    }

    // A filial assina, quando todos já assinaram e a assinatura dela não saiu na hora
    // (o certificado deu erro): o mesmo que roda sozinho depois da última pessoa
    public function concluir(int $coddocumento)
    {
        Autorizador::autoriza(static::GRUPOS);
        DB::transaction(fn () => DocumentoService::concluir(Documento::findOrFail($coddocumento)));
        return new DocumentoResource(static::carregar($coddocumento));
    }

    public function pdf(int $coddocumento)
    {
        Autorizador::autoriza(static::GRUPOS);
        $documento = Documento::findOrFail($coddocumento);
        return response(DocumentoService::pdf($documento), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . DocumentoService::nomeArquivo($documento) . '"',
        ]);
    }

    private static function carregar(int $coddocumento): Documento
    {
        return Documento::with([
            'Filial.Pessoa',
            'DocumentoModelo',
            'UsuarioCancelamento',
            'DocumentoAssinaturaS.Pessoa',
            'DocumentoAssinaturaS.Filial.Pessoa',
            'DocumentoAssinaturaS.RostoConfirmacao',
        ])->findOrFail($coddocumento);
    }
}
