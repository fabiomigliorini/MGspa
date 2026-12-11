<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Saldo negativo no fim do semestre (TASK-312): D desconta na folha, S passa para o seguinte. */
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
            'fim' => 'required|date_format:Y-m-d',
            'decisao' => 'required|in:D,S',
        ];
    }
}
