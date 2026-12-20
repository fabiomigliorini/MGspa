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
            // cada turno: [entrada, saida] ou [entrada, saida, codsetor] (TASK-339)
            // com regra no setor, o validated() só devolve as posições que têm regra: as três precisam
            'horario.*' => 'array|min:2|max:3',
            'horario.*.0' => 'required|string',
            'horario.*.1' => 'required|string',
            'horario.*.2' => 'nullable|integer|exists:tblsetor,codsetor',
            'codsetor' => 'nullable|integer|exists:tblsetor,codsetor',
            'motivo' => 'nullable|string|max:500',
        ];
    }
}
