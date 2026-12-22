<?php

namespace Mg\Usuario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar e editar usuário pela janela do cadastro (components/usuario/DialogUsuario.vue,
 * TASK-99): as mesmas regras da tela, para a API não aceitar o que a janela recusa.
 */
class UsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Autorizacao e' do Autorizador no controller (padrao Mg\Rh).
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('id');
        $atual = $id ? Usuario::whereKey($id)->value('usuario') : null;
        $usuario = [
            'required',
            'string',
            Rule::unique('tblusuario', 'usuario')->ignore($id, 'codusuario'),
        ];
        // o nome que ja existia (edi, eva) continua valendo; nome novo segue a regra da tela
        if ($this->input('usuario') !== $atual) {
            $usuario = array_merge($usuario, ['min:4', 'max:20', 'regex:/^[a-z0-9_.]+$/']);
        }
        $rules = [
            'usuario' => $usuario,
            'codpessoa' => ['required', 'integer', 'exists:tblpessoa,codpessoa'],
            'codfilial' => ['nullable', 'integer', 'exists:tblfilial,codfilial'],
        ];
        // a senha so ao criar; depois, a chave do detalhe
        if (!$id) {
            $rules['senha'] = ['required', 'string', 'min:6'];
        }
        return $rules;
    }

    public function messages(): array
    {
        return [
            'usuario.required' => 'Digite o usuário.',
            'usuario.min' => 'O usuário deve ter no mínimo 4 caracteres.',
            'usuario.max' => 'O usuário deve ter no máximo 20 caracteres.',
            'usuario.regex' => 'O usuário só aceita letras minúsculas, números, ponto e sublinhado.',
            'usuario.unique' => 'Este usuário já está cadastrado.',
            'codpessoa.required' => 'Escolha a pessoa.',
            'senha.required' => 'Digite a senha.',
            'senha.min' => 'A senha deve ter no mínimo 6 caracteres.',
        ];
    }
}
