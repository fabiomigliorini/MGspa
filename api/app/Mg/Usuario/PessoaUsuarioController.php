<?php

namespace Mg\Usuario;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Mg\MgController;
use Mg\Pessoa\Pessoa;

/**
 * Usuário gerado pelo RH na tela da pessoa física (TASK-99).
 */
class PessoaUsuarioController extends MgController
{
    public function sugestao($codpessoa)
    {
        Autorizador::autoriza(['Recursos Humanos']);
        $pessoa = Pessoa::findOrFail($codpessoa);
        return new JsonResource(UsuarioService::sugestaoDaPessoa($pessoa));
    }

    public function store(PessoaUsuarioStoreRequest $request, $codpessoa)
    {
        Autorizador::autoriza(['Recursos Humanos']);
        $pessoa = Pessoa::findOrFail($codpessoa);
        $usuario = DB::transaction(
            fn () => UsuarioService::geraDaPessoa($pessoa, $request->usuario, $request->senha)
        );
        return new UsuarioResource($usuario);
    }
}
