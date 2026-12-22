<?php

namespace Mg\Portador;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Usuario\Autorizador;
use Mg\Usuario\Usuario;
use Mg\Usuario\UsuarioController;

/**
 * Os portadores de um usuário e o papel em cada um: o card Portadores no detalhe do usuário
 * (TASK-99). A tela é do Administrador e do RH, e a lista também do próprio usuário (Meu
 * perfil); o papel, altera o gestor do portador ou o Administrador, como no detalhe do portador.
 * Rotas v1/usuario/{id}/portador.
 */
class UsuarioPortadorController extends Controller
{
    public function index(int $codusuario)
    {
        // o próprio usuário vê os seus (Meu perfil)
        if ($codusuario !== (int) Auth::user()?->codusuario) {
            Autorizador::autoriza(UsuarioController::GRUPOS);
        }
        Usuario::findOrFail($codusuario);
        return ['data' => PortadorUsuarioService::doUsuario($codusuario)];
    }

    public function update(UsuarioPortadorRequest $request, int $codusuario, int $codportador)
    {
        Autorizador::autoriza(UsuarioController::GRUPOS);
        Usuario::findOrFail($codusuario);
        $portador = Portador::findOrFail($codportador);
        DB::transaction(
            fn () => PortadorUsuarioService::definirPapel($portador, $codusuario, $request->papel)
        );
        return ['data' => PortadorUsuarioService::doUsuario($codusuario)];
    }

    public function destroy(int $codusuario, int $codportador)
    {
        Autorizador::autoriza(UsuarioController::GRUPOS);
        Usuario::findOrFail($codusuario);
        $portador = Portador::findOrFail($codportador);
        DB::transaction(fn () => PortadorUsuarioService::tirar($portador, $codusuario));
        return ['data' => PortadorUsuarioService::doUsuario($codusuario)];
    }
}
