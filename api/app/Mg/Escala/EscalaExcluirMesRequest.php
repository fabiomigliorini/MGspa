<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Apagar o rascunho do mês de uma unidade até um dia. As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaExcluirMesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ate' => 'required|date_format:Y-m-d',
        ];
    }
}
