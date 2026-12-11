<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Montar o rascunho de uma semana. As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaMontarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codunidadenegocio' => 'required|integer|exists:tblunidadenegocio,codunidadenegocio',
            'inicio' => 'required|date',
            'refazer' => 'nullable|boolean',
        ];
    }
}
