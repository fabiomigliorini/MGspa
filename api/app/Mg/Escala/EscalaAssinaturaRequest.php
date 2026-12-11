<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Assinatura desenhada do ciente (SVG). As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaAssinaturaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'assinatura' => 'required|string|max:200000',
        ];
    }
}
