<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Convenção coletiva com vigência (TASK-316). */
class ConvencaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'convencao' => 'required|string|max:150',
            'inicio' => 'required|date_format:Y-m-d',
            'percentualextra' => 'required|numeric|min:50|max:999',
            'percentualdomingo' => 'required|numeric|min:0|max:999',
            'percentualferiado' => 'required|numeric|min:0|max:999',
            'prazofolga' => 'required|integer|min:1|max:365',
            'mesesbanco' => 'required|integer|min:1|max:24',
            'observacoes' => 'nullable|string|max:2000',
        ];
    }
}
