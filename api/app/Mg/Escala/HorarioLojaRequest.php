<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Horário padrão da loja: os trechos de cada dia, de segunda (1) a sábado (6), e se abre todo
 * sábado. As regras de negócio ficam nos services da escala (doc-10).
 */
class HorarioLojaRequest extends FormRequest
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
            'abresabado' => 'required|boolean',
        ];
    }
}
