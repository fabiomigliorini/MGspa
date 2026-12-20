<?php

namespace Mg\Rosto;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\MgController;

/**
 * Confirmar com selfie as operações delicadas (TASK-320). Pedir e acompanhar: o
 * usuário logado. Ver o desafio e conferir o rosto: pelo código, sem login (o
 * celular que leu o QR code).
 */
class RostoConfirmacaoController extends MgController
{
    public function pedir(Request $request)
    {
        $request->validate(['operacao' => 'required|string|max:30']);
        return response()->json(DB::transaction(fn () => RostoConfirmacaoService::pedir($request->operacao)));
    }

    public function situacao(string $codigo)
    {
        return response()->json(RostoConfirmacaoService::situacao(RostoConfirmacaoService::doUsuario($codigo)));
    }

    public function desafio(string $codigo)
    {
        return response()->json(RostoConfirmacaoService::desafio($codigo));
    }

    public function conferir(Request $request, string $codigo)
    {
        $request->validate([
            'assinatura' => 'required|array|size:1024',
            'assinatura.*' => 'numeric',
            'modelo' => 'required|string|max:30',
            // a selfie de quem assina documento sem rosto marcado (TASK-337)
            'foto' => 'nullable|string|max:2800000',
        ]);
        $ret = DB::transaction(fn () => RostoConfirmacaoService::conferir(
            $codigo,
            $request->assinatura,
            $request->modelo,
            $request->userAgent(),
            $request->ip(),
            $request->foto
        ));
        // o rosto que não conferiu volta 422 com a mensagem, depois de contar a tentativa
        return response()->json($ret, $ret['confirmado'] ? 200 : 422);
    }
}
