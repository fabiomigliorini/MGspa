<?php

namespace Mg\Rh;

use Illuminate\Foundation\Http\FormRequest;

// Upload do PDF do escritório para pré-preencher o lote da folha (TASK-291).
class FolhaPagamentoImportarPdfRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codfilial' => 'required|integer|exists:tblfilial,codfilial',
            'arquivo' => 'required|file|mimes:pdf|max:20480',
        ];
    }

    public function messages(): array
    {
        return [
            'arquivo.required' => 'Escolha o PDF do escritório.',
            'arquivo.mimes' => 'O arquivo precisa ser um PDF.',
            'arquivo.file' => 'O arquivo não chegou. Escolha o PDF de novo.',
            'arquivo.max' => 'O PDF passa de 20 MB.',
            'codfilial.exists' => 'Filial não encontrada.',
            'codfilial.required' => 'Escolha a filial antes de importar o PDF.',
        ];
    }

    // O tipo pelo nome engana: confere se o conteúdo é mesmo um PDF.
    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $arquivo = $this->file('arquivo');
            if (!$arquivo || !$arquivo->isValid()) {
                return;
            }
            $inicio = (string) file_get_contents($arquivo->getRealPath(), false, null, 0, 1024);
            if (strpos($inicio, '%PDF-') === false) {
                $v->errors()->add('arquivo', 'O arquivo não é um PDF.');
            }
        });
    }
}
