<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Abertura especial da unidade num sábado ou domingo. As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaAberturaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codunidadenegocio' => 'required|integer|exists:tblunidadenegocio,codunidadenegocio',
            'data' => 'required|date',
            'observacao' => 'nullable|string|max:200',
        ];
    }
}
