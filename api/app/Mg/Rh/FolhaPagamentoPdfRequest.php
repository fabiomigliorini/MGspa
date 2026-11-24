<?php

namespace Mg\Rh;

use Illuminate\Foundation\Http\FormRequest;

// PDF acrescentado no detalhe do lote da folha (TASK-291). Um por pedido: o
// PHP aceita até 16 MB por arquivo e 20 MB por pedido.
class FolhaPagamentoPdfRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'arquivo' => 'required|file|mimes:pdf|max:16384',
        ];
    }

    public function messages(): array
    {
        return [
            'arquivo.required' => 'Escolha o PDF.',
            'arquivo.file' => 'O arquivo não chegou. Escolha o PDF de novo.',
            'arquivo.mimes' => 'O arquivo precisa ser um PDF.',
            'arquivo.max' => 'O PDF passa de 16 MB.',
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
