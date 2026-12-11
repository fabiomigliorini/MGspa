<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Batida incluída pelo gerente ou o RH, sempre com o motivo (TASK-312). */
class PontoBatidaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codcolaborador' => 'required|integer|exists:tblcolaborador,codcolaborador',
            'batida' => 'required|date_format:Y-m-d H:i',
            'motivo' => 'required|string|max:150',
        ];
    }
}
