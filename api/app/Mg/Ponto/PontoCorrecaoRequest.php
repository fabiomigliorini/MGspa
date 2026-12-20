<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** A carga e os totalizadores do dia corrigidos pelo RH (TASK-336, TASK-339): uma linha por totalizador. */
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
            'carga' => 'nullable|integer|min:0|max:1440',
            'totalizadores' => 'present|array',
            'totalizadores.*.totalizador' => 'required|string|in:' . implode(',', PontoApuracaoService::TOTALIZADORES),
            'totalizadores.*.percentual' => 'nullable|numeric|min:0',
            'totalizadores.*.minutos' => 'required|integer',
        ];
    }
}
