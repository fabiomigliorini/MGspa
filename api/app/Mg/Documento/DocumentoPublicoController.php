<?php

namespace Mg\Documento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A página de assinar (TASK-337), no app loja: pelo token do link, sem login. O token
 * é a senha da pessoa para aquele documento.
 */
class DocumentoPublicoController extends Controller
{
    public function show(string $token)
    {
        return response()->json(['data' => DocumentoService::publico(DocumentoService::doToken($token))]);
    }

    // O desafio da selfie, antes de assinar
    public function selfie(string $token)
    {
        $voce = DocumentoService::doToken($token);
        return response()->json(['data' => DB::transaction(fn () => DocumentoService::pedirSelfie($voce))]);
    }

    public function assinar(string $token, Request $request)
    {
        $request->validate([
            'assinatura' => 'required|string|max:500000',
            'codigo' => 'required|string|size:40',
        ], [
            'assinatura.required' => 'Assine no quadro antes de confirmar.',
            'codigo.required' => 'Confirme com a selfie antes de assinar.',
        ]);
        $voce = DocumentoService::doToken($token);
        DB::transaction(fn () => DocumentoService::assinar(
            $voce,
            $request->assinatura,
            $request->codigo,
            $request->ip(),
            $request->userAgent()
        ));

        // A assinatura da pessoa já está gravada. Se foi a última, a filial assina agora; se
        // o certificado der erro, o documento espera e o RH conclui pelo detalhe.
        $documento = Documento::findOrFail($voce->coddocumento);
        if (DocumentoService::prontoParaConcluir($documento)) {
            try {
                DB::transaction(fn () => DocumentoService::concluir($documento));
            } catch (\Throwable $e) {
                Log::error('Documento ' . $documento->coddocumento . ': a filial não assinou. ' . $e->getMessage());
            }
        }

        return response()->json(['data' => DocumentoService::publico(DocumentoService::doToken($token))]);
    }

    // O PDF que a pessoa vê e assina, no documento que é um PDF (o espelho do ponto)
    public function original(string $token)
    {
        $documento = DocumentoService::doToken($token)->Documento;
        return response(DocumentoService::original($documento), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . \Illuminate\Support\Str::slug($documento->titulo) . '.pdf"',
        ]);
    }

    // O PDF final, assinado: só depois de concluído
    public function pdf(string $token)
    {
        $voce = DocumentoService::doToken($token);
        $documento = $voce->Documento;
        abort_if((bool) $documento->cancelado, 422, 'O documento foi cancelado.');
        abort_unless(
            DocumentoService::situacao($documento) === DocumentoService::SITUACAO_CONCLUIDO,
            422,
            'O PDF fica pronto quando todos assinarem.'
        );
        return response(DocumentoService::pdf($documento), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . DocumentoService::nomeArquivo($documento) . '"',
        ]);
    }
}
