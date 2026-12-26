<?php

namespace Mg\Marca;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Logotipo da marca: vem do editor (MgUpload) ja cortado (TASK-348).
 */
class MarcaLogotipoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'imagem' => 'required|file|mimes:jpeg,png,webp|max:20480',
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
