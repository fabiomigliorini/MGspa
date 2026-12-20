<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Os totalizadores do dia corrigidos pelo RH (TASK-336): uma linha por totalizador. */
class PontoCorrecaoRequest extends FormRequest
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
            'totalizadores' => 'present|array',
            'totalizadores.*.totalizador' => 'required|string|in:banco,extra,falta,atraso,noturno,intervalo',
            'totalizadores.*.percentual' => 'nullable|numeric|min:0',
            'totalizadores.*.minutos' => 'required|integer',
        ];
    }
}
