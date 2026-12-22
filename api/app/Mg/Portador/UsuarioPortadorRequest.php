<?php

namespace Mg\Portador;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UsuarioPortadorRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Autorizacao e' do Autorizador e do PortadorAutorizador (UsuarioPortadorController).
        return true;
    }

    public function rules(): array
    {
        return [
            'papel' => ['required', Rule::in(array_keys(PortadorUsuario::PAPEIS))],
        ];
    }

    public function messages(): array
    {
        return [
            'papel.required' => 'Escolha o papel.',
            'papel.in' => 'Papel inválido.',
        ];
    }
}
