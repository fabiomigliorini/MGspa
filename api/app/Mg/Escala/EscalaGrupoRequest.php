<?php

namespace Mg\Escala;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Grupo de rodízio: setor, nome, dias de folga, quantos vêm em cada dia e quem está nele, na ordem do rodízio. As regras de negócio ficam nos services da escala (doc-10).
 */
class EscalaGrupoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codsetor' => 'required|integer|exists:tblsetor,codsetor',
            'grupo' => 'required|string|max:100',
            'dias' => 'required|array|min:1',
            'dias.*' => 'integer|between:1,6',
            'vem' => 'nullable|array',
            'vem.*' => 'nullable|integer|min:1|max:99',
            'colaboradores' => 'nullable|array',
            'colaboradores.*' => 'integer|exists:tblcolaborador,codcolaborador',
        ];
    }
}
