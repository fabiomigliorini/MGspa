<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** O dia desconta ou não desconta o DSR da semana (TASK-375). */
class PontoDsrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codcolaborador' => 'required|integer|exists:tblcolaborador,codcolaborador',
            'data' => 'required|date',
            'desconta' => 'required|boolean',
        ];
    }
}
