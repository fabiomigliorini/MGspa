<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Horário padrão do colaborador: trechos de segunda a sexta e do sábado. As regras de negócio ficam nos services da escala (doc-10).
 */
class ColaboradorHorarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'semana' => 'nullable|array',
            'semana.*' => 'array|size:2',
            'sabado' => 'nullable|array',
            'sabado.*' => 'array|size:2',
        ];
    }
}
