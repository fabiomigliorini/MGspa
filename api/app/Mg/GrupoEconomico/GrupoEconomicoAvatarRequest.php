<?php

namespace Mg\GrupoEconomico;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Avatar do grupo economico: vem do editor (MgUpload) ja cortado (TASK-317).
 */
class GrupoEconomicoAvatarRequest extends FormRequest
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
