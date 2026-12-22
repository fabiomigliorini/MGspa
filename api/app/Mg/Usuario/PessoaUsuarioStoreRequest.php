<?php

namespace Mg\Usuario;

use Illuminate\Foundation\Http\FormRequest;

class PessoaUsuarioStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Autorizacao e' do Autorizador no controller (padrao Mg\Rh).
        return true;
    }

    public function rules(): array
    {
        // A pessoa vem da rota; quem confere que e' fisica e ainda nao tem usuario e' o
        // UsuarioService::confereGerarDaPessoa.
        return [
            // as mesmas regras do cadastro do usuario (components/usuario/DialogUsuario.vue)
            'usuario' => [
                'required',
                'string',
                'min:4',
                'max:20',
                'regex:/^[a-z0-9_.]+$/',
                'unique:tblusuario,usuario',
            ],
            'senha' => ['required', 'string', 'min:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'usuario.required' => 'Digite o usuário.',
            'usuario.min' => 'O usuário deve ter no mínimo 4 caracteres.',
            'usuario.max' => 'O usuário deve ter no máximo 20 caracteres.',
            'usuario.regex' => 'O usuário só aceita letras minúsculas, números, ponto e sublinhado.',
            'usuario.unique' => 'Este usuário já está cadastrado.',
            'senha.required' => 'Escolha uma das senhas.',
            'senha.min' => 'A senha deve ter no mínimo 6 caracteres.',
        ];
    }
}
