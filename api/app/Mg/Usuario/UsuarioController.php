<?php

namespace Mg\Usuario;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Mg\MgController;

class UsuarioController extends MgController
{
    // Usuários e os grupos deles são do Administrador e do RH (TASK-99). O Administrador
    // sempre passa no Autorizador; o grupo Administrador só ele dá ou tira (UsuarioService).
    const GRUPOS = ['Recursos Humanos'];

    public function index(Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        [$filter, $sort, $fields] = $this->filtros($request);
        $qry = UsuarioService::pesquisar($filter, $sort, $fields)
            ->with(['Pessoa:codpessoa,pessoa', 'GrupoUsuarioUsuarioS.GrupoUsuario:codgrupousuario,grupousuario']);
        $res = $qry->orderBy('usuario', 'asc')->orderBy('codusuario')->simplePaginate()->appends($request->all());

        return UsuarioListResource::collection($res);
    }

    public function store(Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $request->validate([
            'usuario' => ['required', 'unique:tblusuario', 'min:2'],
        ], [
            'usuario.required' => 'O campo "Usuario" deve ser preenchido!',
            'usuario.unique' => 'Este "Usuario" já esta cadastrado',
            'usuario.min' => 'O campo "Usuario" deve ter no mínimo 2 caracteres.',
        ]);

        $model = new Usuario();
        $model->fill($request->all());
        $model->save();

        return response()->json($model, 201);
    }

    public function show(Request $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        $model = Usuario::findOrFail($id);
        return response()->json($model, 200);
    }

    public function detalhes($id)
    {
        // o próprio usuário vê o seu (a página Meu perfil)
        if ((int) $id !== (int) Auth::user()?->codusuario) {
            Autorizador::autoriza(static::GRUPOS);
        }
        $model = UsuarioService::detalhes($id);
        return new UsuarioResource($model);
    }

    // os cards do topo do detalhe do usuário (TASK-99); o próprio usuário vê o seu (Meu perfil)
    public function resumo($id)
    {
        if ((int) $id !== (int) Auth::user()?->codusuario) {
            Autorizador::autoriza(static::GRUPOS);
        }
        return ['data' => UsuarioService::resumo(Usuario::findOrFail($id))];
    }

    public function update(Request $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        $model = Usuario::findOrFail($id);

        $request->validate([
            'usuario' => [
                'required',
                Rule::unique('tblusuario')->ignore($model->codusuario, 'codusuario'),
                'min:2',
            ],
        ], [
            'usuario.required' => 'O campo "Usuário" deve ser preenchido!',
            'usuario.unique' => 'Este "Usuário" já esta cadastrado',
            'usuario.min' => 'O campo "Usuário" deve ter no mínimo 2 caracteres.',
        ]);

        $model->fill($request->all());
        $model->update();

        return new UsuarioResource($model);
    }

    public function destroy($id)
    {
        Autorizador::autoriza([]);
        $model = Usuario::findOrFail($id);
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
            // a janela do usuario (MgDialogUsuario, TASK-99): desde quando, os grupos e o link do
            // cadastro do usuario, que so o RH e o Administrador abrem
            'criacao' => $model->criacao?->format('Y-m-d H:i:s'),
            'inativo' => $model->inativo?->format('Y-m-d H:i:s'),
            'grupos' => collect(UsuarioService::gruposDoUsuario($model->codusuario))
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'podeabrir' => Autorizador::pode(static::GRUPOS),
        ];
        if (!empty($model->codpessoa)) {
            $res['pessoa'] = $model->Pessoa->pessoa ?? null;
        }

        return response()->json($res, 200);
    }

    public function ativar(Request $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        $model = Usuario::findOrFail($id);
        $model = UsuarioService::ativar($model);

        return new UsuarioResource($model);
    }

    public function inativar(Request $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        $model = Usuario::findOrFail($id);
        $model = UsuarioService::inativar($model);

        return new UsuarioResource($model);
    }

    public function grupos(Request $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        $model = Usuario::findOrFail($id);

        $grupos_usuario = [];
        foreach ($model->GrupoUsuarioUsuarioS as $guu) {
            $grupos_usuario[$guu->codgrupousuario][$guu->codfilial] = $guu->codgrupousuariousuario;
        }

        return response()->json($grupos_usuario, 200);
    }

    public function gruposAdicionar(Request $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        UsuarioService::confereGrupoAdministrador((int) $request->get('codgrupousuario'));
        $model = Usuario::findOrFail($id);
        $grupo_usuario = false;
        if (!$model->GrupoUsuarioUsuarioS()
            ->where('codgrupousuario', $request->get('codgrupousuario'))
            ->where('codfilial', $request->get('codfilial'))
            ->first()) {
            $grupo_usuario = GrupoUsuarioUsuario::create([
                'codusuario' => $model->codusuario,
                'codgrupousuario' => $request->get('codgrupousuario'),
                'codfilial' => $request->get('codfilial'),
            ]);
        }

        return response()->json($grupo_usuario, 201);
    }

    public function gruposRemover(Request $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        UsuarioService::confereGrupoAdministrador((int) $request->get('codgrupousuario'));
        $model = Usuario::findOrFail($id);
        $model->GrupoUsuarioUsuarioS()
            ->where('codgrupousuario', $request->get('codgrupousuario'))
            ->where('codfilial', $request->get('codfilial'))
            ->delete();
        return response()->json($model, 204);
    }

    public function permissoesUsuarios(Request $request)
    {
        $usuario = Auth::user();
        $token = $request->user()->token();
        $expiresAt = $token?->expires_at;
        $expiresIn = $expiresAt ? max(0, Carbon::now()->diffInSeconds($expiresAt, false)) : null;

        return (new UsuarioResource($usuario))->additional([
            'meta' => [
                'expires_in' => $expiresIn,
                'expires_at' => $expiresAt?->toIso8601String(),
            ],
        ]);
    }

    public function gruposAdicionarERemover(UsuarioRequest $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        $usuario = Usuario::findOrFail($id);
        $usuario = UsuarioService::updateUsuario($usuario, $request->all());
        return new UsuarioResource($usuario);
    }

    // A janela do grupo no detalhe do usuário: as filiais dele no grupo, de uma vez (TASK-99)
    public function grupoFiliais(UsuarioGrupoRequest $request, $id, $codgrupousuario)
    {
        Autorizador::autoriza(static::GRUPOS);
        $usuario = Usuario::findOrFail($id);
        GrupoUsuario::findOrFail($codgrupousuario);
        $usuario = DB::transaction(fn () => UsuarioService::definirFiliaisDoGrupo(
            $usuario,
            (int) $codgrupousuario,
            $request->filiais
        ));
        return new UsuarioResource($usuario->fresh());
    }

    // Copiar de outro usuário os grupos, as filiais e os portadores, substituindo (TASK-99)
    public function copiarPermissoes(UsuarioCopiarRequest $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);
        $destino = Usuario::findOrFail($id);
        $origem = Usuario::findOrFail($request->codusuarioorigem);
        $avisos = DB::transaction(fn () => UsuarioService::copiarPermissoes($origem, $destino));
        return (new UsuarioResource($destino->fresh()))->additional(['meta' => ['avisos' => $avisos]]);
    }

    public function novoUsuario(UsuarioRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $usuario = UsuarioService::create($request->all());
        return new UsuarioResource($usuario);
    }

    /**
     * O próprio usuário autenticado altera a sua senha (exige a senha antiga).
     */
    public function alterarMinhaSenha(Request $request)
    {
        $request->validate([
            'senha_antiga' => ['required'],
            'senha' => ['required', 'min:6', 'same:senha_confirmacao'],
            'senha_confirmacao' => ['required'],
        ], [
            'senha_antiga.required' => 'Digite a senha antiga.',
            'senha.required' => 'Digite a nova senha.',
            'senha.min' => 'A nova senha deve ter no mínimo 6 caracteres.',
            'senha.same' => 'A confirmação de senha não confere.',
            'senha_confirmacao.required' => 'Confirme a nova senha.',
        ]);

        $usuario = Auth::user();

        if (!Hash::check($request->senha_antiga, $usuario->senha)) {
            throw ValidationException::withMessages([
                'senha_antiga' => ['Senha antiga não confere.'],
            ]);
        }

        UsuarioService::definirSenha($usuario, $request->senha);

        return response()->json(['message' => 'Senha alterada com sucesso!'], 200);
    }

    /**
     * O Administrador ou o RH altera a senha de outro usuário (não exige a senha antiga);
     * a de um Administrador, só outro Administrador.
     */
    public function alterarSenha(Request $request, $id)
    {
        Autorizador::autoriza(static::GRUPOS);

        $request->validate([
            'senha' => ['required', 'min:6', 'same:senha_confirmacao'],
            'senha_confirmacao' => ['required'],
        ], [
            'senha.required' => 'Digite a nova senha.',
            'senha.min' => 'A nova senha deve ter no mínimo 6 caracteres.',
            'senha.same' => 'A confirmação de senha não confere.',
            'senha_confirmacao.required' => 'Confirme a nova senha.',
        ]);

        $usuario = Usuario::findOrFail($id);
        UsuarioService::confereTrocaDeSenha($usuario);
        UsuarioService::definirSenha($usuario, $request->senha);

        return response()->json(['message' => 'Senha alterada com sucesso!'], 200);
    }
}
