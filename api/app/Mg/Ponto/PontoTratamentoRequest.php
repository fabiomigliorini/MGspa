<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Tratamento da batida do relógio (TASK-312): desconsiderada true (com motivo),
 * false (entre as repetidas, vale esta) ou null (volta ao automático).
 */
class PontoTratamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'desconsiderada' => 'present|nullable|boolean',
            'motivo' => 'nullable|required_if:desconsiderada,true|string|max:150',
        ];
    }
}
