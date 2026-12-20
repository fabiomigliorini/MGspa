<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** DSR da semana com falta ou atraso (TASK-312): desconta ou não desconta. */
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
            'semana' => 'required|date',
            'desconta' => 'required|boolean',
            'motivo' => 'nullable|string|max:150',
        ];
    }
}
