<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Saldo inicial (I) ou ajuste (A) do banco de horas, do RH com motivo (TASK-312, TASK-316). Em minutos, com sinal. */
class PontoBancoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codcolaborador' => 'required|integer|exists:tblcolaborador,codcolaborador',
            'data' => 'required|date_format:Y-m-d',
            'tipo' => 'required|in:I,A',
            'minutos' => 'required|integer|not_in:0',
            'motivo' => 'required|string|max:150',
        ];
    }
}
