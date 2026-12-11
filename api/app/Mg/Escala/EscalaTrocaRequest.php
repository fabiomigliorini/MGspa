<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Trocar a folga de dois colaboradores na semana. As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaTrocaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codcolaborador' => 'required|integer|exists:tblcolaborador,codcolaborador',
            'data' => 'required|date',
            'codcolaboradortroca' => 'required|integer|different:codcolaborador|exists:tblcolaborador,codcolaborador',
            'motivo' => 'required|string|max:500',
        ];
    }
}
