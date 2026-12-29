<?php

namespace Mg\Portador;

use Illuminate\Foundation\Http\FormRequest;

class PortadorUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'portador' => 'required|string|max:50',
            'tipo' => 'required|in:E,B,A,C,O,I',
            // investimento e cartao de credito: a conta corrente (TASK-301)
            'codportadorvinculado' => 'nullable|integer|exists:tblportador,codportador',
            'codbanco' => 'nullable|integer|exists:tblbanco,codbanco',
            'codfilial' => 'nullable|integer|exists:tblfilial,codfilial',
            'agencia' => 'nullable|integer',
            'agenciadigito' => 'nullable|integer',
            'conta' => 'nullable|integer',
            'contadigito' => 'nullable|integer',
            'emiteboleto' => 'boolean',
            'convenio' => 'nullable|numeric',
            'carteira' => 'nullable|integer',
            'carteiravariacao' => 'nullable|integer',
            'pixdict' => 'nullable|string|max:77',
            // a conta do QR PIX das notas a prazo, uma por empresa (TASK-389)
            'recebepixnota' => 'boolean',
            'tolerancia' => 'nullable|numeric|min:0',
        ];
    }
}
