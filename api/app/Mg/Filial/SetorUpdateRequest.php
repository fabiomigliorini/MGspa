<?php

namespace Mg\Filial;

use Illuminate\Foundation\Http\FormRequest;

class SetorUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'setor' => 'required|string|max:100',
            'codunidadenegocio' => 'required|integer|exists:tblunidadenegocio,codunidadenegocio',
            'codtiposetor' => 'required|integer|exists:tbltiposetor,codtiposetor',
            'indicadorvendedor' => 'boolean',
            'indicadorcaixa' => 'boolean',
            'indicadorcoletivo' => 'boolean',
            // telefones do setor, no orcamento do PDV (TASK-292)
            'telefone' => 'nullable|string|max:50',
            'celular' => 'nullable|string|max:50',
        ];
    }
}
