<?php

namespace Mg\Caixa;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Portador\PortadorPeriodoResource;
use Mg\Usuario\Autorizador;

/**
 * Cadastro dos itens do caixa (doc-4, "Itens do caixa"), rotas v1/caixa-item: o
 * financeiro mantem; a listagem serve tambem aos filtros (qualquer um).
 */
class CaixaItemController extends Controller
{
    private const GRUPOS = ['Administrador', 'Financeiro'];

    public function index(Request $request)
    {
        return CaixaItemResource::collection(CaixaItemService::listar($request->only(['item', 'inativo', 'modo'])));
    }

    public function show(int $id)
    {
        return new CaixaItemResource(CaixaItem::findOrFail($id));
    }

    // quanto tem do item em cada caixa (a ultima contagem de caixa fechado)
    public function saldos(int $id)
    {
        $item = CaixaItem::findOrFail($id);
        CaixaItemService::exigirCedula($item);
        return ['data' => array_map(fn ($s) => static::comDetalhe($s), CaixaItemService::saldos($item))];
    }

    // os periodos de um caixa em que o item mexeu, do mais novo para o mais
    // antigo: abertura, entradas, fechamento e diferenca; na primeira pagina,
    // em meta.totais, o total dos periodos fechados (todas as paginas)
    public function fechamentos(int $id, int $codportador)
    {
        $item = CaixaItem::findOrFail($id);
        CaixaItemService::exigirCedula($item);
        $pagina = CaixaItemService::fechamentos($item, $codportador)->through(fn ($f) => array_merge($f, [
            'abertura' => static::comDetalhe($f['abertura']),
            'fechamento' => $f['fechamento'] ? static::comDetalhe($f['fechamento']) : null,
            'lancamentos' => array_map(fn ($l) => static::comDetalhe($l), $f['lancamentos']),
        ]));
        return [
            'data' => $pagina->items(),
            'meta' => [
                'current_page' => $pagina->currentPage(),
                'per_page' => $pagina->perPage(),
                // so' para a aba aberta com a versao antiga da tela
                'last_page' => $pagina->currentPage() + ($pagina->hasMorePages() ? 1 : 0),
                'totais' => $pagina->currentPage() == 1
                    ? CaixaItemService::totaisFechamentos($item, $codportador)
                    : null,
            ],
        ];
    }

    // as descricoes dos tipos com saldo em algum caixa, para o typeahead da
    // entrada
    public function descricoes(Request $request, int $id)
    {
        $request->validate(['busca' => 'nullable|string|max:50']);
        $item = CaixaItem::findOrFail($id);
        CaixaItemService::exigirCedula($item);
        return ['data' => CaixaItemService::descricoes($item, $request->busca)];
    }

    // os tipos do item com saldo em algum caixa: descricao + preco distintos
    public function tipos(int $id)
    {
        $item = CaixaItem::findOrFail($id);
        CaixaItemService::exigirCedula($item);
        return ['data' => CaixaItemService::tipos($item)];
    }

    // troca a descricao de um tipo (descricao + preco) em tudo
    public function renomearTipo(Request $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $dados = $request->validate([
            'preco' => 'required|numeric|min:0.01',
            'descricao' => 'nullable|string|max:50',
            'nova' => 'required|string|max:50',
        ]);
        $item = CaixaItem::findOrFail($id);
        CaixaItemService::exigirCedula($item);
        $alterados = DB::transaction(fn () => CaixaItemService::renomearTipo(
            $item,
            (float) $dados['preco'],
            $dados['descricao'] ?? null,
            $dados['nova']
        ));
        return ['alterados' => $alterados, 'data' => CaixaItemService::tipos($item)];
    }

    // ==== conta corrente da maquineta de parceiro ====
    // todas devolvem o extrato do periodo pedido ja' com o que mudou

    // o periodo da tela (TASK-305): `corte` = o codcaixaitemcorte do fim do
    // periodo; sem ele, o periodo em aberto
    private function extrato(Request $request, CaixaItem $item, ?int $corte = null): array
    {
        $request->validate(['corte' => 'nullable|integer']);
        $corte = func_num_args() > 2 ? $corte : ($request->input('corte') ? (int) $request->input('corte') : null);
        return ['data' => CaixaItemContaService::extrato($item, $corte)];
    }

    public function conta(Request $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $item = CaixaItem::findOrFail($id);
        CaixaItemContaService::exigirMaquineta($item);
        return $this->extrato($request, $item);
    }

    public function gerarTitulo(Request $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $dados = $request->validate([
            'valor' => 'required|numeric|min:0.01',
            'comissao' => 'nullable|numeric|min:0',
            'outros' => 'nullable|numeric',
            'outrosdescricao' => 'nullable|string|max:100',
            'vencimento' => 'required|date',
            'observacoes' => 'nullable|string|max:200',
            'transacao' => 'nullable|date',
        ]);
        $item = CaixaItem::findOrFail($id);
        DB::transaction(fn () => CaixaItemContaService::gerarTitulo(
            $item,
            (float) $dados['valor'],
            Carbon::parse($dados['vencimento']),
            $dados['observacoes'] ?? null,
            !empty($dados['transacao']) ? Carbon::parse($dados['transacao']) : null,
            (float) ($dados['comissao'] ?? 0),
            (float) ($dados['outros'] ?? 0),
            $dados['outrosdescricao'] ?? null
        ));
        return $this->extrato($request, $item);
    }

    // valor com sinal: positivo aumenta o que devemos ao parceiro
    public function ajustarConta(Request $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $dados = $request->validate([
            'valor' => 'required|numeric|not_in:0',
            'observacoes' => 'required|string|min:3|max:300',
            'transacao' => 'nullable|date',
        ]);
        $item = CaixaItem::findOrFail($id);
        DB::transaction(fn () => CaixaItemContaService::ajustar(
            $item,
            (float) $dados['valor'],
            $dados['observacoes'],
            !empty($dados['transacao']) ? Carbon::parse($dados['transacao']) : null
        ));
        return $this->extrato($request, $item);
    }

    // Dividir numa data: devolve o extrato do periodo que termina no corte novo
    public function dividirConta(Request $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $dados = $request->validate(['data' => 'required|date']);
        $item = CaixaItem::findOrFail($id);
        $corte = DB::transaction(fn () => CaixaItemContaService::dividir($item, Carbon::parse($dados['data'])));
        return $this->extrato($request, $item, $corte->codcaixaitemcorte);
    }

    // Juntar ao anterior: apaga o corte; devolve o extrato do periodo que ficou
    public function juntarConta(Request $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $corte = CaixaItemCorte::findOrFail($id);
        $item = $corte->CaixaItem;
        $seguinte = DB::transaction(fn () => CaixaItemContaService::juntar($corte));
        return $this->extrato($request, $item, $seguinte);
    }

    public function cancelarAcerto(Request $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $request->validate(['justificativa' => 'required|string|min:5|max:300']);
        $acerto = CaixaItemAcerto::findOrFail($id);
        DB::transaction(fn () => CaixaItemContaService::cancelar($acerto, $request->justificativa));
        return $this->extrato($request, $acerto->CaixaItem);
    }

    // o Editar da linha (como o do portador, TASK-248): a data, com a justificativa, no ajuste e
    // no titulo (o titulo a pagar muda junto); o motivo, so' no ajuste. Vem so' o que mudou
    public function editarAcerto(Request $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $dados = $request->validate([
            'transacao' => 'nullable|date',
            'justificativa' => 'required_with:transacao|nullable|string|min:5|max:300',
            'observacoes' => 'nullable|string|max:300',
        ]);
        $acerto = CaixaItemAcerto::findOrFail($id);
        DB::transaction(function () use ($acerto, $dados) {
            if (array_key_exists('observacoes', $dados)) {
                CaixaItemContaService::alterarMotivo($acerto, $dados['observacoes'] ?? '');
            }
            if (!empty($dados['transacao'])) {
                CaixaItemContaService::alterarData(
                    $acerto,
                    Carbon::parse($dados['transacao']),
                    $dados['justificativa']
                );
            }
        });
        return $this->extrato($request, $acerto->CaixaItem);
    }

    // "1 × 25,00 Claro · 2 × 30,00 Oi"
    private static function comDetalhe(array $r): array
    {
        return $r + ['detalhe' => PortadorPeriodoResource::textoLinhas($r['linhas'])];
    }

    public function store(CaixaItemRequest $request)
    {
        Autorizador::autoriza(self::GRUPOS);
        $item = DB::transaction(fn () => CaixaItemService::salvar(new CaixaItem(), $request->validated()));
        return new CaixaItemResource($item);
    }

    public function update(CaixaItemRequest $request, int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $item = CaixaItem::findOrFail($id);
        $item = DB::transaction(fn () => CaixaItemService::salvar($item, $request->validated()));
        return new CaixaItemResource($item);
    }

    public function inativar(int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        return new CaixaItemResource(CaixaItemService::inativar(CaixaItem::findOrFail($id)));
    }

    public function ativar(int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        return new CaixaItemResource(CaixaItemService::ativar(CaixaItem::findOrFail($id)));
    }

    // o saldo gravado de todos os itens (go-live, ou para corrigir); devolve a lista
    public function recalcularSaldos(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS);
        DB::transaction(fn () => CaixaItemService::recalcularSaldos());
        return $this->index($request);
    }

    public function recalcularSaldo(int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        $item = CaixaItem::findOrFail($id);
        DB::transaction(fn () => CaixaItemService::recalcularSaldo($item));
        return new CaixaItemResource($item->fresh());
    }

    public function destroy(int $id)
    {
        Autorizador::autoriza(self::GRUPOS);
        DB::transaction(fn () => CaixaItemService::excluir(CaixaItem::findOrFail($id)));
        return response()->json(['ok' => true]);
    }
}
