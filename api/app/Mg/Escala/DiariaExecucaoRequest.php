<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Percentual executado da diária (meia diária = 50). As regras de negócio ficam nos services da escala (doc-10).
 */
class DiariaExecucaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'percentual' => 'required|numeric|min:1|max:100',
        ];
    }
}
