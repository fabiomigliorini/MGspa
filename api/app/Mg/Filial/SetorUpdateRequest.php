<?php

namespace Mg\Filial;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            // atende por fila de senhas: libera o totem e o pedido pelo celular (TASK-332)
            'indicadorfila' => 'boolean',
            // telefones do setor, no orcamento do PDV (TASK-292)
            'telefone' => 'nullable|string|max:50',
            'celular' => 'nullable|string|max:50',
            // o nome no endereço das cópias: loja.mgpapelaria.com.br/copias/setor/centro (TASK-367)
            'slug' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('tblsetor', 'slug')->ignore($this->route('codsetor'), 'codsetor')],
        ];
    }

    public function messages(): array
    {
        return [
            'slug.regex' => 'O nome no endereço aceita só letras minúsculas sem acento, números e hífen entre as palavras.',
            'slug.unique' => 'Já existe outro setor com esse nome no endereço.',
            'slug.max' => 'O nome no endereço aceita até 50 caracteres.',
        ];
    }
}
