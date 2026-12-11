<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Afastamento do colaborador (fora as férias). As regras de negócio ficam nos services da escala (doc-10).
 */
class AfastamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codcolaborador' => 'required|integer|exists:tblcolaborador,codcolaborador',
            'inicio' => 'required|date',
            'fim' => 'required|date|after_or_equal:inicio',
            'motivo' => 'required|string|max:50',
            'observacoes' => 'nullable|string|max:2000',
        ];
    }
}
