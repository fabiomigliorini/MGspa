<?php

namespace Mg\Rh;

use Illuminate\Foundation\Http\FormRequest;

// "Corrigir código": código do escritório no cadastro do colaborador (TASK-291).
class FolhaPagamentoCodigoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'numerocontabilidade' => 'nullable|string|max:20',
        ];
    }

    public function messages(): array
    {
        return [
            'numerocontabilidade.max' => 'O código aceita até 20 caracteres.',
        ];
    }
}
