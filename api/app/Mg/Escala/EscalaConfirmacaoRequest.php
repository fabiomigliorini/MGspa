<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Tirou (true) ou não tirou (false) a folga. As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaConfirmacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'confirmada' => 'required|boolean',
        ];
    }
}
