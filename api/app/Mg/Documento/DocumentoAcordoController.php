<?php

namespace Mg\Documento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Colaborador;
use Mg\Usuario\Autorizador;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** O acordo 5x2 (TASK-337, fase 3): a tela "Acordo 5x2" e o card do colaborador. */
class DocumentoAcordoController extends Controller
{
    public function index(Request $request)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        return response()->json(['data' => DocumentoAcordoService::listar($request->only(['codfilial', 'situacao']))]);
    }

    public function show(int $codcolaborador)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        return response()->json(['data' => DocumentoAcordoService::doColaborador($codcolaborador)]);
    }

    // Emite o acordo para os colaboradores marcados, cada um por si: o que não pode sai com o
    // motivo e não segura os outros
    public function store(Request $request)
    {
        Autorizador::autoriza(DocumentoController::GRUPOS);
        $request->validate(
            ['codcolaborador' => 'required|array|min:1|max:300', 'codcolaborador.*' => 'integer'],
            ['codcolaborador.required' => 'Marque quem recebe o acordo.']
        );
        $ret = [];
        foreach (array_unique($request->codcolaborador) as $codcolaborador) {
            $item = [
                'codcolaborador' => (int) $codcolaborador,
                'pessoa' => Colaborador::with('Pessoa:codpessoa,pessoa')->find($codcolaborador)?->Pessoa?->pessoa,
                'coddocumento' => null,
                'erro' => null,
            ];
            try {
                $documento = DB::transaction(fn () => DocumentoAcordoService::emitir((int) $codcolaborador));
                $item['coddocumento'] = $documento->coddocumento;
            } catch (HttpException $e) {
                $item['erro'] = $e->getMessage();
            }
            $ret[] = $item;
        }
        return response()->json(['data' => $ret]);
    }
}
