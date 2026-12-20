<?php

namespace Mg\Documento;

use Illuminate\Foundation\Http\FormRequest;

/** A filial, o modelo e a pessoa: a prévia e o emitir recebem os mesmos três. */
class DocumentoEmitirRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codfilial' => 'required|integer|exists:tblfilial,codfilial',
            'coddocumentomodelo' => 'required|integer|exists:tbldocumentomodelo,coddocumentomodelo',
            'codpessoa' => 'required|integer|exists:tblpessoa,codpessoa',
        ];
    }

    public function messages(): array
    {
        return [
            'codfilial.required' => 'Informe a filial.',
            'coddocumentomodelo.required' => 'Informe o modelo.',
            'codpessoa.required' => 'Informe quem assina.',
        ];
    }
}
