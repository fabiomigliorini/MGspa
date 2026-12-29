<?php

namespace Mg\Portador;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\MgController;
use Mg\Usuario\Autorizador;

/**
 * Conciliacao bancaria (TASK-301): a tela de um portador num periodo e as
 * acoes dela. Tudo so' do grupo Financeiro. Cada acao devolve a tela do
 * mesmo periodo (de, ate).
 */
class ConciliacaoController extends MgController
{
    private function periodo(Request $request): array
    {
        $dados = $request->validate([
            'de' => 'nullable|date',
            'ate' => 'nullable|date',
        ]);
        $de = !empty($dados['de']) ? Carbon::parse($dados['de']) : Carbon::now()->startOfMonth();
        $ate = !empty($dados['ate']) ? Carbon::parse($dados['ate']) : Carbon::now();
        if ($ate->lt($de)) {
            abort(422, 'A data final é anterior à inicial.');
        }
        return [$de, $ate];
    }

    // a tela de `de` a `ate`; o portador banco carrega de 100 em 100 (TASK-390):
    // com `limite`, os dias mais novos ate' juntar as linhas; com `desde`, a
    // mesma janela que ja' esta' na tela (as acoes)
    private function tela(Request $request, Portador $portador): array
    {
        [$de, $ate] = $this->periodo($request);
        $dados = $request->validate([
            'desde' => 'nullable|date',
            'limite' => 'nullable|integer|min:1|max:100000',
        ]);
        return ConciliacaoService::tela(
            $portador->fresh(),
            $de,
            $ate,
            !empty($dados['desde']) ? Carbon::parse($dados['desde']) : null,
            $dados['limite'] ?? null
        );
    }

    private function linhas(Request $request): array
    {
        $dados = $request->validate([
            'extratos' => 'nullable|array',
            'extratos.*' => 'integer',
            'movimentos' => 'nullable|array',
            'movimentos.*' => 'integer',
        ]);
        return [$dados['extratos'] ?? [], $dados['movimentos'] ?? []];
    }

    public function index(Request $request, int $codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        return $this->tela($request, Portador::findOrFail($codportador));
    }

    public function casar(Request $request, int $codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        $portador = Portador::findOrFail($codportador);
        [$extratos, $movimentos] = $this->linhas($request);
        DB::transaction(fn () => ConciliacaoService::casar($portador, $extratos, $movimentos));
        return $this->tela($request, $portador);
    }

    public function automatico(Request $request, int $codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        $portador = Portador::findOrFail($codportador);
        $n = DB::transaction(fn () => ConciliacaoService::automatico($portador));
        return ['conciliados' => $n] + $this->tela($request, $portador);
    }

    public function diferenca(Request $request, int $codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        $portador = Portador::findOrFail($codportador);
        [$extratos, $movimentos] = $this->linhas($request);
        $dados = $request->validate([
            'tipo' => 'required|in:' . implode(',', array_keys(ConciliacaoService::TIPOS_DIFERENCA)),
            'codportadoroutro' => 'nullable|integer',
            'observacoes' => 'nullable|string|max:300',
        ]);
        DB::transaction(fn () => ConciliacaoService::diferenca(
            $portador,
            $extratos,
            $movimentos,
            $dados['tipo'],
            $dados['codportadoroutro'] ?? null,
            $dados['observacoes'] ?? null
        ));
        return $this->tela($request, $portador);
    }

    public function desfazer(Request $request, int $codconciliacao)
    {
        Autorizador::autoriza(['Financeiro']);
        $conciliacao = Conciliacao::findOrFail($codconciliacao);
        $portador = $conciliacao->Portador;
        DB::transaction(fn () => ConciliacaoService::desfazer($conciliacao));
        return $this->tela($request, $portador);
    }

    public function ignorar(Request $request, int $codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        $portador = Portador::findOrFail($codportador);
        [$extratos] = $this->linhas($request);
        $request->validate(['ignorar' => 'required|boolean']);
        DB::transaction(fn () => ConciliacaoService::ignorar($portador, $extratos, $request->boolean('ignorar')));
        return $this->tela($request, $portador);
    }

    public function saldo(Request $request, int $codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        $portador = Portador::findOrFail($codportador);
        $dados = $request->validate([
            'dia' => 'required|date',
            'saldobancario' => 'nullable|numeric',
        ]);
        DB::transaction(fn () => ConciliacaoService::informarSaldo(
            $portador,
            Carbon::parse($dados['dia']),
            isset($dados['saldobancario']) ? (float) $dados['saldobancario'] : null
        ));
        return $this->tela($request, $portador);
    }
}
