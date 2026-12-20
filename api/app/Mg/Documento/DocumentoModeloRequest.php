<?php

namespace Mg\Documento;

use Illuminate\Foundation\Http\FormRequest;

class DocumentoModeloRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'documentomodelo' => 'required|string|max:100',
            'texto' => 'nullable|string|max:200000',
            'papel' => 'required|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'documentomodelo.required' => 'Informe o nome do modelo.',
            'documentomodelo.max' => 'O nome do modelo tem no máximo 100 letras.',
            'texto.max' => 'O texto do modelo está grande demais.',
            'papel.required' => 'Escolha como a pessoa assina.',
        ];
    }
}
