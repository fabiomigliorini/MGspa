<?php

namespace Mg\Usuario;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Mg\MgController;

class GrupoUsuarioController extends MgController
{
    public function index(Request $request)
    {
        // a janela do grupo no usuario lista os grupos: o RH tambem (TASK-99)
        Autorizador::autoriza(UsuarioController::GRUPOS);
        [$filter, $sort, $fields] = $this->filtros($request);
        $qry = GrupoUsuarioService::pesquisar($filter, $sort, $fields);
        $res = $qry->paginate()->appends($request->all());

        return GrupoUsuarioResource::collection($res);
    }

    public function store(Request $request)
    {
        Autorizador::autoriza([]);
        $request->validate([
            'grupousuario' => ['required', 'unique:tblgrupousuario', 'min:2'],
        ], [
            'grupousuario.required' => 'O campo "Grupo Usuario" deve ser preenchido!',
            'grupousuario.unique' => 'Este "Grupo Usuario" já esta cadastrado',
            'grupousuario.min' => 'O campo "Grupo Usuario" deve ter no mínimo 2 caracteres.',
        ]);

        $model = new GrupoUsuario();
        $model->fill($request->all());
        $model->save();

        return new GrupoUsuarioResource($model);
    }

    public function show(Request $request, $id)
    {
        Autorizador::autoriza([]);
        $model = GrupoUsuarioService::detalhes($id);
        return new GrupoUsuarioResource($model);
    }

    public function update(Request $request, $id)
    {
        Autorizador::autoriza([]);
        $model = GrupoUsuario::findOrFail($id);

        $request->validate([
            'grupousuario' => [
                'required',
                Rule::unique('tblgrupousuario')->ignore($model->codgrupousuario, 'codgrupousuario'),
                'min:2',
            ],
        ], [
            'grupousuario.required' => 'O campo "Grupo Usuario" deve ser preenchido!',
            'grupousuario.unique' => 'Este "Grupo Usuario" já esta cadastrado',
            'grupousuario.min' => 'O campo "Grupo Usuario" deve ter no mínimo 2 caracteres.',
        ]);

        $model->fill($request->all());
        $model->update();
        return new GrupoUsuarioResource($model);
    }

    public function destroy($id)
    {
        Autorizador::autoriza([]);
        $model = GrupoUsuario::findOrFail($id);
        // A FK é CASCADE: excluir levaria junto os usuários do grupo sem avisar
        if ($model->GrupoUsuarioUsuarioS()->exists()) {
            abort(409, 'Este grupo tem usuários! Tire os usuários do grupo ou inative em vez de excluir!');
        }
        $model->delete();

        return response()->json(['result' => $model], 200);
    }

    public function autor(Request $request, $id)
    {
        $model = Usuario::findOrFail($id);
        $res = [
            'codusuario' => $model->codusuario,
            'usuario' => $model->usuario,
            'pessoa' => null,
            // a foto do autor e' o avatar da pessoa (midia, TASK-82): o MgAvatarPessoa busca pelo codpessoa
            'codpessoa' => $model->codpessoa,
        ];
        if (!empty($model->codpessoa)) {
            $res['pessoa'] = $model->Pessoa->pessoa ?? null;
        }

        return response()->json($res, 200);
    }

    public function ativar(Request $request, $id)
    {
        Autorizador::autoriza([]);
        $model = GrupoUsuario::findOrFail($id);
        $model = GrupoUsuarioService::ativar($model);

        return new GrupoUsuarioResource($model);
    }

    public function inativar(Request $request, $id)
    {
        Autorizador::autoriza([]);
        $model = GrupoUsuario::findOrFail($id);
        $model = GrupoUsuarioService::inativar($model);

        return new GrupoUsuarioResource($model);
    }
}
