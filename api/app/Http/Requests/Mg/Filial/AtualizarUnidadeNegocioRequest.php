<?php

namespace App\Http\Requests\Mg\Filial;

use Illuminate\Foundation\Http\FormRequest;

class AtualizarUnidadeNegocioRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'descricao' => ['required', 'string', 'max:100'],
            'codfilial' => ['nullable', 'integer', 'exists:tblfilial,codfilial'],
            'abresabado' => ['nullable', 'boolean'],
        ];
    }

    public function messages()
    {
        return [
            'descricao.required' => 'Descricao e obrigatoria.',
            'descricao.max' => 'Descricao deve ter no maximo 100 caracteres.',
            'codfilial.exists' => 'Filial informada nao existe.',
        ];
    }
}
