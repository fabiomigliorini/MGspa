<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Gestação da colaboradora (TASK-312): termina no parto ou na perda, nunca nos dois. */
class GestacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codcolaborador' => 'required|integer|exists:tblcolaborador,codcolaborador',
            'inicio' => 'required|date',
            'previsaoparto' => 'nullable|date|after:inicio',
            'parto' => 'nullable|date|after_or_equal:inicio|prohibits:perda',
            'perda' => 'nullable|date|after_or_equal:inicio',
            'semanasperda' => 'nullable|required_with:perda|integer|min:1|max:45',
            'observacoes' => 'nullable|string|max:2000',
        ];
    }
}
