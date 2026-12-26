<?php

namespace Mg\Marca;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Criar e editar a marca (TASK-348): so os campos do formulario. Os numeros
 * calculados da tblmarca (ABC, vendas, faltando/sobrando) nao entram por aqui.
 */
class MarcaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'marca' => [
                'bail',
                'required',
                'string',
                'min:2',
                'max:50',
                // o indice do banco diferencia maiuscula de minuscula; o nome nao pode
                function ($attribute, $value, $fail) {
                    $existe = Marca::whereRaw('lower(marca) = lower(?)', [$value])
                        ->where('codmarca', '<>', (int) $this->route('id'))
                        ->exists();
                    if ($existe) {
                        $fail('Já existe uma marca com esse nome.');
                    }
                },
            ],
            'descricaosite' => 'nullable|string|max:1024',
            'site' => 'required|boolean',
            'controlada' => 'required|boolean',
            'abcignorar' => 'required|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'marca.required' => 'Preencha o nome da marca.',
            'marca.min' => 'O nome da marca precisa de pelo menos 2 letras.',
            'marca.max' => 'O nome da marca passa de 50 letras.',
            'descricaosite.max' => 'A descrição do site passa de 1024 letras.',
        ];
    }
}
