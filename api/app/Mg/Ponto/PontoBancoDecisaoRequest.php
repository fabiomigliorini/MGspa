<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Fechamento do banco de horas do colaborador (TASK-316): na data (o fim de um
 * período fechado, ou a rescisão). Com saldo negativo, D desconta na folha e S
 * passa para o banco seguinte.
 */
class PontoBancoDecisaoRequest extends FormRequest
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
            'negativo' => 'nullable|in:D,S',
        ];
    }
}
