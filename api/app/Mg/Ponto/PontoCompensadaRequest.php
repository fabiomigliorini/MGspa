<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Folga a mais (TASK-312): o domingo ou feriado que ela compensa, ou null. */
class PontoCompensadaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codescaladiacompensada' => 'present|nullable|integer',
        ];
    }
}
