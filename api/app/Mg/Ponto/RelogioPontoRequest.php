<?php

namespace Mg\Ponto;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cadastro do relógio de ponto. Na alteração, senha em branco mantém a gravada.
 * O relógio lido por arquivo (TASK-86) não tem endereço, usuário nem senha, nem
 * unidades que batem nele (TASK-359).
 */
class RelogioPontoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        if (RelogioPontoService::porArquivo($this->input('modelo'))) {
            return [
                'relogioponto' => 'required|string|max:60',
                'codunidadenegocio' => 'required|integer|exists:tblunidadenegocio,codunidadenegocio',
                'modelo' => ['required', Rule::in(array_keys(RelogioPontoService::MODELOS))],
            ];
        }
        // as unidades que batem nele (TASK-359): o lido por arquivo não recebe colaborador
        $criando = $this->route('codrelogioponto') === null;
        return [
            'relogioponto' => 'required|string|max:60',
            'codunidadenegocio' => 'required|integer|exists:tblunidadenegocio,codunidadenegocio',
            'modelo' => ['required', Rule::in(array_keys(RelogioPontoService::MODELOS))],
            'endereco' => 'required|string|max:100',
            'usuario' => 'required|string|max:20',
            'senha' => ($criando ? 'required' : 'nullable') . '|string|max:100',
            'unidades' => 'nullable|array',
            'unidades.*' => 'integer|exists:tblunidadenegocio,codunidadenegocio',
        ];
    }

    /** No lido por arquivo, o que era da rede fica em branco (o relógio pode ter mudado de modelo). */
    public function validated($key = null, $default = null)
    {
        $dados = parent::validated($key, $default);
        if ($key === null && RelogioPontoService::porArquivo($dados['modelo'] ?? null)) {
            $dados += ['endereco' => null, 'usuario' => null, 'senha' => null];
        }
        return $dados;
    }
}
