<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Horário padrão do colaborador: os trechos de cada dia, de segunda (1) a sábado (6). As regras de negócio ficam nos services da escala (doc-10).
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
            'dias' => 'present|array:1,2,3,4,5,6',
            'dias.*' => 'nullable|array',
            'dias.*.*' => 'array|size:2',
        ];
    }
}
