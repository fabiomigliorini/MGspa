<?php

namespace Mg\Dispositivo;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Editar o dispositivo (TASK-46): cadastro (so' Administrador/Gerente manda) e configuracao.
// A filial nao vem: e' a do local de estoque.
// O proprio dispositivo (o perfil do cabecalho X-Pdv) altera a configuracao dele.
class DispositivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // a funcao que veio ou, de quem nao a altera, a que o dispositivo tem
    private function fazNegocio(): bool
    {
        $dispositivo = Dispositivo::find($this->route('coddispositivo'));
        $tem = fn ($funcao) => $this->has($funcao) ? $this->boolean($funcao) : (bool) $dispositivo?->$funcao;
        return $tem('pdv') || $tem('quiosque');
    }

    public function rules(): array
    {
        // local e natureza so' quem faz negocio usa: PDV e quiosque (TASK-400)
        $obrigatorioNoNegocio = Rule::requiredIf(fn () => $this->fazNegocio());
        return [
            // cadastro
            'apelido' => 'sometimes|required|string|max:100',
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
            'apelido.required' => 'Informe o apelido.',
            'codestoquelocal.required' => 'Informe o local de estoque.',
            'codnaturezaoperacao.required' => 'Informe a natureza de operação.',
            'codsetor.required' => 'Informe o setor.',
            '*.exists' => 'Registro não encontrado: :attribute.',
            'apelido.max' => 'O apelido tem no máximo 100 caracteres.',
            'pdv.boolean' => 'Informe se o dispositivo é PDV.',
            'quiosque.boolean' => 'Informe se o dispositivo consulta preços.',
            'patio.boolean' => 'Informe se o dispositivo é do pátio do Agro.',
            'ponto.boolean' => 'Informe se o dispositivo está habilitado para o ponto.',
            'totem.boolean' => 'Informe se o dispositivo tira as senhas da fila pelo Chrome.',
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
