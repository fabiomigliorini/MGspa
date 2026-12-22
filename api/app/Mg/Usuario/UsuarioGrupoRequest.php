<?php

namespace Mg\Usuario;

use Illuminate\Foundation\Http\FormRequest;

class UsuarioGrupoRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Autorizacao e' do Autorizador no controller (padrao Mg\Rh).
        return true;
    }

    public function rules(): array
    {
        // As filiais do usuario no grupo, de uma vez; vazio tira o usuario do grupo.
        return [
            'filiais' => ['present', 'array'],
            'filiais.*' => ['integer', 'distinct', 'exists:tblfilial,codfilial'],
        ];
    }
}
