<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Montar o rascunho do mês de uma unidade a partir de um dia. As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaMontarMesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'inicio' => 'required|date_format:Y-m-d',
        ];
    }
}
