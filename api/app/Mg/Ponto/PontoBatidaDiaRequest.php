<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** O dia do ponto da batida, que o RH muda (TASK-339). */
class PontoBatidaDiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'data' => 'required|date_format:Y-m-d',
        ];
    }
}
