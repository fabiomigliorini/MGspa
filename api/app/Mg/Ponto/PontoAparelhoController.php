<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Ocorrencia\OcorrenciaService;

/**
 * Ponto pelo aparelho da loja, o REP-P (TASK-313): a tela do aparelho (só com o
 * dispositivo, sem ninguém logado), o comprovante da batida, as ocorrências do ponto
 * do RH e o AFD. A transação fica aqui; a regra, nos services.
 */
class PontoAparelhoController extends Controller
{
    // ------------------------------------------------------------------
    // O aparelho (middleware pdv, sem login)
    // ------------------------------------------------------------------

    public function aparelho(Request $request)
    {
        return ['data' => PontoAparelhoService::aparelho($request->attributes->get('pdv'))];
    }

    // so' o dispositivo que o Administrador habilitou bate o ponto (tblpdv.ponto)
    private static function habilitado(Request $request): void
    {
        abort_unless(
            $request->attributes->get('pdv')->ponto,
            403,
            'Este dispositivo não está habilitado para o ponto. Peça ao Administrador.'
        );
    }

    public function reconhecer(Request $request)
    {
        static::habilitado($request);
        $dados = $request->validate([
            'assinatura' => 'required|array',
            'modelo' => 'required|string|max:30',
        ]);
        return ['data' => PontoAparelhoService::reconhecer($dados['assinatura'], $dados['modelo'])];
    }

    public function bater(Request $request)
    {
        static::habilitado($request);
        $dados = $request->validate([
            'codcolaborador' => 'required|integer',
            'assinatura' => 'required|array',
            'modelo' => 'required|string|max:30',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'precisao' => 'nullable|numeric',
        ]);
        $pdv = $request->attributes->get('pdv');
        $ret = DB::transaction(fn() => PontoAparelhoService::bater($pdv, (int) $dados['codcolaborador'],
            $dados['assinatura'], $dados['modelo'], $dados));
        return response()->json(['data' => $ret], $ret['repetida'] ? 200 : 201);
    }

    public function baterComSenha(Request $request)
    {
        static::habilitado($request);
        $dados = $request->validate([
            'usuario' => 'required|string|max:50',
            'senha' => 'required|string|max:100',
            'foto' => 'nullable|file|image|max:8192',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'precisao' => 'nullable|numeric',
        ]);
        $pdv = $request->attributes->get('pdv');
        $ret = DB::transaction(fn() => PontoAparelhoService::baterComSenha($pdv, $dados['usuario'], $dados['senha'],
            $request->file('foto'), $dados));
        return response()->json(['data' => $ret], $ret['repetida'] ? 200 : 201);
    }

    // ------------------------------------------------------------------
    // Comprovante (Meu Painel)
    // ------------------------------------------------------------------

    public function meusComprovantes()
    {
        return ['data' => PontoComprovanteService::meus()];
    }

    public function comprovante(int $codbatida)
    {
        $b = PontoComprovanteService::dados($codbatida);
        PontoComprovanteService::autoriza($b);
        $nome = 'comprovante-ponto-' . Carbon::parse($b->batida)->format('Ymd-Hi') . '.pdf';
        return response(PontoComprovanteService::pdf($codbatida), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $nome . '"',
        ]);
    }

    // ------------------------------------------------------------------
    // Ocorrências do ponto (RH)
    // ------------------------------------------------------------------

    public function ocorrencias(Request $request)
    {
        $filtros = $request->validate([
            'codfilial' => 'nullable|integer',
            'situacao' => 'nullable|in:pendente,conferida,rejeitada,todas',
            'page' => 'nullable|integer|min:1',
        ]);
        return PontoOcorrenciaService::listagem($filtros, (int) ($filtros['page'] ?? 1));
    }

    public function ocorrencia(int $id)
    {
        PontoOcorrenciaService::ocorrencia($id);
        return ['data' => PontoOcorrenciaService::carregar($id)];
    }

    public function conferir(Request $request, int $id)
    {
        $dados = $request->validate(['observacao' => 'nullable|string|max:500']);
        $oc = PontoOcorrenciaService::ocorrencia($id);
        PontoOcorrenciaService::recusaRejeitada($oc);
        DB::transaction(fn() => OcorrenciaService::conferir($oc, $dados['observacao'] ?? null));
        return ['data' => PontoOcorrenciaService::carregar($id)];
    }

    public function reabrir(Request $request, int $id)
    {
        $dados = $request->validate(['justificativa' => 'required|string|min:15|max:300']);
        $oc = PontoOcorrenciaService::ocorrencia($id);
        DB::transaction(fn() => OcorrenciaService::reabrir($oc, $dados['justificativa']));
        return ['data' => PontoOcorrenciaService::carregar($id)];
    }

    // ------------------------------------------------------------------
    // AFD do REP-P (RH)
    // ------------------------------------------------------------------

    public function afd(Request $request, int $codfilial)
    {
        $dados = $request->validate([
            'inicio' => 'required|date_format:Y-m-d',
            'fim' => 'required|date_format:Y-m-d',
        ]);
        [$nome, $zip] = PontoRepService::afd($codfilial, Carbon::parse($dados['inicio']), Carbon::parse($dados['fim']));
        return response($zip, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="' . $nome . '"',
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }
}
