<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Diária: quem, quando, onde, horário e valor cheio. As regras de negócio ficam nos services da escala (doc-10).
 */
class DiariaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codpessoa' => 'required|integer|exists:tblpessoa,codpessoa',
            'data' => 'required|date',
            'codunidadenegocio' => 'required|integer|exists:tblunidadenegocio,codunidadenegocio',
            'codsetor' => 'nullable|integer|exists:tblsetor,codsetor',
            'horario' => 'nullable|array',
            'horario.*' => 'array|size:2',
            'valor' => 'nullable|numeric|min:0.01',
            'observacao' => 'nullable|string|max:500',
        ];
    }
}
