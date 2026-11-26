<?php

namespace Mg\Conferencia;

use Mg\Negocio\NegocioService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Negocio\Negocio;
use Mg\Pagamento\Pagamento;

/**
 * Conferencia do que o caixa movimentou (M9 doc-3): venda desbalanceada,
 * cheque e vale, com as correcoes. Rotas v1/conferencia. As pendencias
 * aparecem no painel da filial (TASK-203). A sessao da gaveta fecha na tela
 * do caixa (v1/caixa, M13); o periodo da maquineta, na tela da maquineta
 * (MaquinetaPeriodoController, M9.8).
 */
class ConferenciaController extends Controller
{
    // ---- venda desbalanceada ----

    private function negocio(int $id): Negocio
    {
        $negocio = Negocio::findOrFail($id);
        ConferenciaAutorizador::autorizar(NegocioService::filialGerencial($negocio)); // setor, nao filial fiscal (TASK-292)
        return $negocio;
    }

    public function showVenda(int $id)
    {
        return ['data' => VendaConferenciaService::detalhe($this->negocio($id))];
    }

    public function incluirPagamento(Request $request, int $id)
    {
        $dados = $request->validate([
            'meio' => 'required|integer',
            'principal' => 'required|numeric|gt:0',
            'codmaquineta' => 'nullable|integer|exists:tblmaquineta,codmaquineta',
            'bandeira' => 'nullable|integer',
            'autorizacao' => 'nullable|string|max:40',
            'parcelas' => 'nullable|integer|min:1',
            'justificativa' => 'required|string|min:5|max:300',
        ]);
        $negocio = $this->negocio($id);
        DB::transaction(fn () => PagamentoCorrecaoService::incluir($negocio, $dados, $dados['justificativa']));
        return ['data' => VendaConferenciaService::detalhe($negocio->fresh())];
    }

    // ---- pagamento: correcao, registro indevido, cheque e vale ----

    private function pagamento(int $id): Pagamento
    {
        $pag = Pagamento::findOrFail($id);
        PagamentoCorrecaoService::autorizar($pag);
        return $pag;
    }

    public function corrigirPagamento(Request $request, int $id)
    {
        $dados = $request->validate([
            'meio' => 'nullable|integer',
            'principal' => 'nullable|numeric|gt:0',
            'codmaquineta' => 'nullable|integer|exists:tblmaquineta,codmaquineta',
            'bandeira' => 'nullable|integer',
            'autorizacao' => 'nullable|string|max:40',
            'parcelas' => 'nullable|integer|min:1',
            'justificativa' => 'required|string|min:5|max:300',
        ]);
        $pag = $this->pagamento($id);
        $pag = DB::transaction(fn () => PagamentoCorrecaoService::corrigir(
            $pag,
            $request->only(['meio', 'principal', 'codmaquineta', 'bandeira', 'autorizacao', 'parcelas']),
            $dados['justificativa']
        ));
        return new ConferenciaPagamentoResource($pag);
    }

    public function indevido(Request $request, int $id)
    {
        $dados = $request->validate(['justificativa' => 'required|string|min:5|max:300']);
        $pag = $this->pagamento($id);
        $pag = DB::transaction(fn () => PagamentoCorrecaoService::indevido($pag, $dados['justificativa']));
        return new ConferenciaPagamentoResource($pag);
    }

    public function conferirPagamento(int $id)
    {
        $pag = $this->pagamento($id);
        return new ConferenciaPagamentoResource(ConferenciaService::conferirPagamento($pag));
    }

    public function reabrirPagamento(int $id)
    {
        $pag = $this->pagamento($id);
        return new ConferenciaPagamentoResource(ConferenciaService::reabrirPagamento($pag));
    }
}
