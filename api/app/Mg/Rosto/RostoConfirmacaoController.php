<?php

namespace Mg\Rosto;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\MgController;

/**
 * Confirmar com selfie as operações delicadas (TASK-320). Pedir e acompanhar: o
 * usuário logado. Ver o desafio e mandar as fotos de cada passo: pelo código, sem
 * login (o celular que leu o QR code).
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

    // uma foto do desafio (TASK-396): o passo (frente, um gesto, final) e a foto da câmera
    public function quadro(Request $request, string $codigo)
    {
        $request->validate([
            'passo' => 'required|string|max:10',
            'foto' => 'required|file|mimetypes:image/jpeg|max:1950',
        ], [
            'foto.*' => 'A foto não chegou. Tente de novo.',
        ]);
        $ret = DB::transaction(fn () => RostoConfirmacaoService::quadro(
            $codigo,
            $request->passo,
            (string) file_get_contents($request->file('foto')->getRealPath()),
            $request->userAgent(),
            $request->ip()
        ));
        // a foto que não deu volta 422 com a mensagem (e a tentativa já contada, se contou)
        return response()->json($ret, $ret['mensagem'] ? 422 : 200);
    }

    // o aplicativo de antes mandava a assinatura do rosto: agora manda as fotos (TASK-396)
    public function conferir()
    {
        abort(422, RostoConfirmacaoService::MENSAGEM_ATUALIZAR);
    }
}
