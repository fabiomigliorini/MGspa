<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Saldo inicial do banco de horas, lançado pelo RH com motivo (TASK-312). Em minutos, com sinal. */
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
            'data' => 'required|date',
            'minutos' => 'required|integer|not_in:0',
            'motivo' => 'required|string|max:150',
        ];
    }
}
