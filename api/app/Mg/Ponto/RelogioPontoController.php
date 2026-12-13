<?php

namespace Mg\Ponto;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Relógios de ponto e batidas importadas (TASK-307). Só o RH.
 */
class RelogioPontoController extends Controller
{
    public function dia(string $data)
    {
        RelogioPontoService::autoriza();
        return response()->json(['data' => RelogioPontoService::dia(\Mg\Escala\EscalaService::dataDoEndereco($data))]);
    }

    public function criar(RelogioPontoRequest $request)
    {
        RelogioPontoService::autoriza();
        $relogio = RelogioPonto::create($request->validated());
        return new RelogioPontoResource($relogio->fresh());
    }

    public function alterar(RelogioPontoRequest $request, int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        $dados = $request->validated();
        // a senha gravada não vai para outro endereço sem quem altera digitá-la de novo
        if ($dados['endereco'] !== $relogio->endereco && empty($dados['senha'])) {
            return response()->json(['message' => 'Trocou o endereço do relógio: digite a senha de novo.',
                'errors' => ['senha' => ['Digite a senha de novo para o endereço novo.']]], 422);
        }
        if (empty($dados['senha'])) {
            unset($dados['senha']);
        }
        $relogio->fill($dados)->save();
        return new RelogioPontoResource($relogio->fresh());
    }

    public function inativar(int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        return new RelogioPontoResource(RelogioPontoService::inativar(RelogioPonto::findOrFail($codrelogioponto)));
    }

    public function ativar(int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        try {
            $relogio = RelogioPontoService::ativar(RelogioPonto::findOrFail($codrelogioponto));
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return new RelogioPontoResource($relogio);
    }

    public function importar(Request $request, int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $request->validate(['desde' => 'required|date']);
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        set_time_limit(300);

        try {
            $numero = RelogioPontoService::driver($relogio)->numeroFabricacao();
            $relogio = DB::transaction(fn() => RelogioPontoService::aparelho($relogio, $numero));
            $batidas = RelogioPontoService::baixar($relogio, $request->input('desde'));
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        DB::beginTransaction();
        try {
            $ret = RelogioPontoService::gravar($relogio, $batidas);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
        return response()->json(['data' => $ret]);
    }
}
