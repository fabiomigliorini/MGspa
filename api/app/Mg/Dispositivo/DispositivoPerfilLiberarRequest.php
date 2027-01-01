<?php

namespace Mg\Dispositivo;

use Illuminate\Foundation\Http\FormRequest;

// Liberar o perfil (TASK-401): o dispositivo que ja' existe, ou o apelido e o setor do novo
class DispositivoPerfilLiberarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'coddispositivo' => 'nullable|integer|exists:tbldispositivo,coddispositivo',
            'apelido' => 'required_without:coddispositivo|nullable|string|max:100',
            'codsetor' => 'required_without:coddispositivo|nullable|integer|exists:tblsetor,codsetor',
            'apelidoperfil' => 'nullable|string|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'coddispositivo.exists' => 'Dispositivo não encontrado.',
            'apelido.required_without' => 'Informe o apelido do dispositivo novo.',
            'apelido.max' => 'O apelido do dispositivo tem no máximo 100 caracteres.',
            'codsetor.required_without' => 'Informe o setor do dispositivo novo.',
            'codsetor.exists' => 'Setor não encontrado.',
            'apelidoperfil.max' => 'O apelido do perfil tem no máximo 100 caracteres.',
        ];
    }
}
