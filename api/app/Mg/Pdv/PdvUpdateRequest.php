<?php

namespace Mg\Pdv;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Editar o dispositivo (TASK-46): cadastro (so' Administrador/Gerente manda) e configuracao.
// A filial nao vem: e' a do local de estoque.
// O proprio dispositivo (cabecalho X-Pdv) altera a configuracao dele.
class PdvUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // a funcao que veio ou, de quem nao a altera, a que o dispositivo tem
    private function fazNegocio(): bool
    {
        $pdv = Pdv::find($this->route('codpdv'));
        $tem = fn ($funcao) => $this->has($funcao) ? $this->boolean($funcao) : (bool) $pdv?->$funcao;
        return $tem('pdv') || $tem('quiosque');
    }

    public function rules(): array
    {
        // local e natureza so' quem faz negocio usa: PDV e quiosque (TASK-400)
        $obrigatorioNoNegocio = Rule::requiredIf(fn () => $this->fazNegocio());
        return [
            // cadastro
            'apelido' => 'nullable|string|max:100',
            'codsetor' => 'sometimes|required|integer|exists:tblsetor,codsetor',
            'codportador' => 'nullable|integer|exists:tblportador,codportador',
            'monitoramento' => 'nullable|date',
            'minutosesquecido' => 'nullable|integer',
            'observacoes' => 'nullable|string',
            // funcoes: so' o Administrador altera (TASK-400)
            'pdv' => 'sometimes|boolean',
            'quiosque' => 'sometimes|boolean',
            'ponto' => 'sometimes|boolean',
            'totem' => 'sometimes|boolean',
            'totempos' => 'sometimes|boolean',
            'patio' => 'sometimes|boolean',
            // configuracao
            'codestoquelocal' => [$obrigatorioNoNegocio, 'nullable', 'integer', 'exists:tblestoquelocal,codestoquelocal'],
            'codnaturezaoperacao' => [
                $obrigatorioNoNegocio, 'nullable', 'integer', 'exists:tblnaturezaoperacao,codnaturezaoperacao',
            ],
            'codimpressora' => 'nullable|integer|exists:tblimpressora,codimpressora',
            'codmaquineta' => 'nullable|integer|exists:tblmaquineta,codmaquineta',
            'codportadorpix' => 'nullable|integer|exists:tblportador,codportador',
        ];
    }

    public function messages(): array
    {
        return [
            'codestoquelocal.required' => 'Informe o local de estoque.',
            'codnaturezaoperacao.required' => 'Informe a natureza de operação.',
            'codsetor.required' => 'Informe o setor.',
            '*.exists' => 'Registro não encontrado: :attribute.',
            'apelido.max' => 'O apelido tem no máximo 100 caracteres.',
            'pdv.boolean' => 'Informe se o dispositivo é PDV.',
            'quiosque.boolean' => 'Informe se o dispositivo consulta preços.',
            'patio.boolean' => 'Informe se o dispositivo é do pátio do Agro.',
            'ponto.boolean' => 'Informe se o dispositivo está habilitado para o ponto.',
            'totem.boolean' => 'Informe se o dispositivo tira as senhas da fila pelo navegador.',
            'totempos.boolean' => 'Informe se o dispositivo tira as senhas da fila pelo POS.',
        ];
    }

    public function attributes(): array
    {
        return [
            'codsetor' => 'setor',
            'codportador' => 'portador da gaveta de dinheiro',
            'codestoquelocal' => 'local de estoque',
            'codnaturezaoperacao' => 'natureza de operação',
            'codmaquineta' => 'maquineta padrão',
            'codportadorpix' => 'PIX padrão',
        ];
    }
}
