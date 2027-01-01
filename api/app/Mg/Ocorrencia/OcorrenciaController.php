<?php

namespace Mg\Ocorrencia;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Conferencia\ConferenciaAutorizador;

/**
 * Tela Ocorrencias do contas (TASK-205): o livro do que o caixa cancelou,
 * removeu, diminuiu, descontou ou esqueceu aberto, para o gerente conferir.
 */
class OcorrenciaController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'codfilial' => 'nullable|integer',
            'coddispositivo' => 'nullable|integer',
            'coddispositivoperfil' => 'nullable|integer',
            'tipo' => 'nullable|integer',
            'codusuario' => 'nullable|integer',
            'codnegocio' => 'nullable|integer',
            'data_de' => 'nullable|date',
            'data_ate' => 'nullable|date',
            'situacao' => 'nullable|in:pendente,conferida,todas',
            'ordem' => 'nullable|in:recentes,valor',
            // só a aba aberta com a versão antiga da tela pede pelo número da página
            'page' => 'nullable|integer|min:1',
            // onde a página anterior parou: o meta.proxima dela
            'depois' => 'nullable|array',
            'depois.pendente' => 'required_with:depois|boolean',
            'depois.valor' => 'required_with:depois|numeric',
            'depois.criacao' => 'required_with:depois|date',
            'depois.codocorrencia' => 'required_with:depois|integer',
        ]);
        return OcorrenciaService::listagem($filtros, (int) ($filtros['page'] ?? 1));
    }

    private function ocorrencia(int $id): Ocorrencia
    {
        $oc = Ocorrencia::findOrFail($id);
        abort_if(in_array((int) $oc->tipo, OcorrenciaService::TIPOS_PONTO), 404, 'Ocorrência do ponto: o RH confere no Pessoas.');
        ConferenciaAutorizador::autorizar($oc->codfilial);
        return $oc;
    }

    // a ocorrencia com as auditorias amarradas (TASK-209): tela da ocorrencia
    public function show(int $id)
    {
        $oc = $this->ocorrencia($id);
        return ['data' => OcorrenciaService::carregar($oc->codocorrencia)];
    }

    public function conferir(Request $request, int $id)
    {
        $dados = $request->validate(['observacao' => 'nullable|string|max:500']);
        $oc = $this->ocorrencia($id);
        DB::transaction(fn () => OcorrenciaService::conferir($oc, $dados['observacao'] ?? null));
        return ['data' => OcorrenciaService::carregar($oc->codocorrencia)];
    }

    public function reabrir(Request $request, int $id)
    {
        $dados = $request->validate(['justificativa' => 'required|string|min:15|max:300']);
        $oc = $this->ocorrencia($id);
        DB::transaction(fn () => OcorrenciaService::reabrir($oc, $dados['justificativa']));
        return ['data' => OcorrenciaService::carregar($oc->codocorrencia)];
    }
}
