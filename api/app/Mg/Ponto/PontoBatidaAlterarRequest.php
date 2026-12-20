<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Alterar a batida incluída pelo RH (TASK-336): a hora e o motivo. */
class PontoBatidaAlterarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'batida' => 'required|date_format:Y-m-d H:i',
            'motivo' => 'required|string|max:150',
        ];
    }
}
