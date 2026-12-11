<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Copiar o horário padrão de um colaborador para outros: os colaboradores que recebem. As regras de negócio ficam nos services da escala (doc-10).
 */
class CopiarHorarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codcolaboradores' => 'required|array|min:1',
            'codcolaboradores.*' => 'integer',
        ];
    }
}
