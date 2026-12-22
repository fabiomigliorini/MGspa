<?php

namespace Mg\Usuario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UsuarioCopiarRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Autorizacao e' do Autorizador no controller (padrao Mg\Rh).
        return true;
    }

    public function rules(): array
    {
        // de quem copiar os grupos, as filiais e os portadores; nunca do proprio usuario
        return [
            'codusuarioorigem' => [
                'required',
                'integer',
                'exists:tblusuario,codusuario',
                Rule::notIn([(int) $this->route('id')]),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'codusuarioorigem.required' => 'Escolha de quem copiar.',
            'codusuarioorigem.not_in' => 'Escolha outro usuário.',
        ];
    }
}
