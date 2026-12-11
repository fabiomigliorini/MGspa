<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;

/** Atestado ou abono (TASK-312). Vem em multipart, com a foto ou o PDF opcional. */
class AtestadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codcolaborador' => 'required|integer|exists:tblcolaborador,codcolaborador',
            'tipo' => 'required|in:' . implode(',', array_keys(PontoApuracaoService::TIPOS_ATESTADO)),
            'inicio' => 'required|date',
            'fim' => 'required|date|after_or_equal:inicio',
            'horainicio' => 'nullable|required_with:horafim|date_format:H:i',
            'horafim' => 'nullable|required_with:horainicio|date_format:H:i|after:horainicio',
            'emissao' => 'nullable|date',
            'medico' => 'nullable|string|max:100',
            'crm' => 'nullable|string|max:20',
            'cid' => 'nullable|string|max:10',
            'motivo' => 'nullable|required_if:tipo,abono|string|max:150',
            'observacoes' => 'nullable|string|max:2000',
            'arquivo' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ];
    }
}
