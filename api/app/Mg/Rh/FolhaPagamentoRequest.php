<?php

namespace Mg\Rh;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validação de forma do lote da folha (criar e alterar). As regras de negócio
 * (colaborador da filial, título sem baixa) ficam no FolhaPagamentoService.
 *
 * `itens` traz só as linhas com valor; a filial só vale na criação (o
 * alterar recusa trocar).
 */
class FolhaPagamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codfilial' => 'required|integer|exists:tblfilial,codfilial',
            'tipo' => 'required|integer|in:' . implode(',', array_keys(FolhaPagamento::TIPO_DESCRICAO)),
            'pagamento' => 'required|date',
            'observacao' => 'nullable|string|max:500',
            'itens' => 'required|array|min:1',
            'itens.*.codcolaborador' => 'required|integer|exists:tblcolaborador,codcolaborador',
            'itens.*.valor' => 'required|numeric|min:0.01',
            // PDFs importados na tela, guardados no lote ao gravar
            'pdfs' => 'nullable|array',
            'pdfs.*.temporario' => ['required', 'string', 'regex:' . FolhaPagamentoArquivoService::REGEX_TEMPORARIO],
            'pdfs.*.nome' => 'required|string|max:200',
        ];
    }

    public function messages(): array
    {
        return [
            'codfilial.required' => 'Escolha a filial.',
            'codfilial.exists' => 'Filial não encontrada.',
            'tipo.required' => 'Informe o tipo do lote.',
            'tipo.in' => 'Tipo do lote inválido.',
            'pagamento.required' => 'Informe a data de pagamento.',
            'pagamento.date' => 'Data de pagamento inválida.',
            'observacao.max' => 'A observação aceita até 500 letras.',
            'itens.required' => 'Nenhum colaborador com valor no lote.',
            'itens.min' => 'Nenhum colaborador com valor no lote.',
            'itens.*.codcolaborador.required' => 'Colaborador não informado numa das linhas.',
            'itens.*.codcolaborador.exists' => 'Colaborador não encontrado numa das linhas.',
            'itens.*.valor.required' => 'Valor não informado numa das linhas.',
            'itens.*.valor.numeric' => 'Valor inválido numa das linhas.',
            'itens.*.valor.min' => 'Valor tem que ser maior que zero.',
            'pdfs.*.temporario.regex' => 'PDF importado inválido. Importe de novo.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $itens = $this->input('itens');
            if (!is_array($itens)) {
                return;
            }
            $cods = array_column($itens, 'codcolaborador');
            if (count($cods) !== count(array_unique($cods))) {
                $v->errors()->add('itens', 'Colaborador repetido no lote.');
            }
        });
    }
}
