<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Horário da loja numa data. As regras de negócio ficam nos services da escala (doc-10).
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
            // [["07:30", "12:00"], ...]: a data sem horário é a do padrão (o DELETE)
            'horario' => 'required|array|min:1',
            'horario.*' => 'array|size:2',
        ];
    }
}
