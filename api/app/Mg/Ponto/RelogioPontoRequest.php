<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cadastro do relógio de ponto. Na alteração, senha em branco mantém a gravada.
 */
class RelogioPontoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $criando = $this->route('codrelogioponto') === null;
        return [
            'relogioponto' => 'required|string|max:60',
            'codunidadenegocio' => 'required|integer|exists:tblunidadenegocio,codunidadenegocio',
            'modelo' => ['required', Rule::in(array_keys(RelogioPontoService::MODELOS))],
            'endereco' => 'required|string|max:100',
            'usuario' => 'required|string|max:20',
            'senha' => ($criando ? 'required' : 'nullable') . '|string|max:100',
        ];
    }
}
