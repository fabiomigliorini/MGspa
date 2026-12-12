<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Assinatura desenhada (SVG) dos cientes de um colaborador, todos de uma vez. As regras de negócio ficam nos services da escala (doc-10).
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
            'cientes' => 'required|array|min:1|max:60',
            'cientes.*' => 'integer',
            'assinatura' => 'required|string|max:200000',
        ];
    }
}
