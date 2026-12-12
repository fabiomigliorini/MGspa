<?php

namespace Mg\Pessoa;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Foto da galeria da pessoa: vem do editor (MgUpload) ja cortada.
 */
class PessoaMidiaStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'imagem' => 'required|file|mimes:jpeg,png,webp|max:20480',
            // no girar ou cortar de uma foto de rosto: {assinatura, modelo} da foto nova
            'rosto' => 'nullable|json',
        ];
    }

    public function messages(): array
    {
        return [
            'imagem.required' => 'Escolha uma imagem.',
            'imagem.mimes' => 'A imagem precisa ser JPG, PNG ou WebP.',
            'imagem.max' => 'A imagem passa de 20 MB.',
        ];
    }
}
