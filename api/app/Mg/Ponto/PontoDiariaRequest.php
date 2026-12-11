<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Diária de CLT com batida (TASK-312): D horas na diária, P no ponto, null desfaz. */
class PontoDiariaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ponto' => 'present|nullable|in:D,P',
        ];
    }
}
