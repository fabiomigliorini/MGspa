<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Domingo ou feriado trabalhado (TASK-312): P paga, F folga a mais, null desfaz. */
class PontoCompensacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'compensacao' => 'present|nullable|in:P,F',
        ];
    }
}
