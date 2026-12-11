<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Gravar o dia de um colaborador. As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaDiaRequest extends FormRequest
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
            'tipo' => 'required|in:T,F,H',
            'horario' => 'nullable|array',
            'horario.*' => 'array|size:2',
            'codunidadenegocio' => 'nullable|integer|exists:tblunidadenegocio,codunidadenegocio',
            'codsetor' => 'nullable|integer|exists:tblsetor,codsetor',
            'motivo' => 'nullable|string|max:500',
        ];
    }
}
