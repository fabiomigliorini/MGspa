<?php

namespace Mg\Titulo;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\MgController;
use Mg\Usuario\Autorizador;

class TituloController extends MgController
{
    // Visualização: qualquer usuário autenticado.
    private const GRUPOS_LEITURA = ['Administrador', 'Financeiro', 'Cobranca', 'Publico', 'Caixa'];
    // Mutação (criar/alterar/estornar): apenas financeiro/cobrança/admin.
    private const GRUPOS_MUTACAO = ['Administrador', 'Financeiro', 'Cobranca'];

    public function index(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS_LEITURA);

        $paginator = TituloListagemService::listar($request->only([
            'codtitulo',
            'numero',
            'fatura',
            'nossonumero',
            'codfilial',
            'codpessoa',
            'codgrupoeconomico',
            'codtipotitulo',
            'codcontacontabil',
            'codportador',
            'codgrupocliente',
            'codusuariocriacao',
            'vencimento_de',
            'vencimento_ate',
            'emissao_de',
            'emissao_ate',
            'criacao_de',
            'criacao_ate',
            'liquidacao_de',
            'liquidacao_ate',
            'valor_de',
            'valor_ate',
            'saldo_de',
            'saldo_ate',
            'status',
            'natureza',
            'gerencial',
            'boleto',
            'pagarreceber',
            'ordem',
        ]));

        return TituloListaResource::collection($paginator);
    }

    public function relatorioListagem(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS_LEITURA);
        $pdf = TituloListagemRelatorioService::pdf($request->all());
        return response($pdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="titulos.pdf"',
        ]);
    }

    public function abertosParaFechamento(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS_LEITURA);
        $rows = TituloAbertosFechamentoService::listar($request->only([
            'codpessoa', 'codgrupoeconomico', 'codfilial',
            'vencimento_de', 'vencimento_ate', 'natureza',
            'codtipotitulo', 'codcontacontabil', 'codportador',
        ]));
        return response()->json(['data' => $rows]);
    }

    public function show($codtitulo)
    {
        Autorizador::autoriza(self::GRUPOS_LEITURA);
        $titulo = TituloService::carregar((int)$codtitulo);
        return new TituloDetalheResource($titulo);
    }

    // o vale de credito (Vale Compras / Contra Vale); sem usuario quando aberto pela termica (rota assinada)
    public function vale(int $codtitulo)
    {
        return response()->make(TituloValeService::pdfTitulos([$codtitulo]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Vale' . $codtitulo . '.pdf"',
        ]);
    }

    public function store(TituloStoreRequest $request)
    {
        Autorizador::autoriza(self::GRUPOS_MUTACAO);

        DB::beginTransaction();
        try {
            $titulo = TituloService::criar($request->validated());
            DB::commit();
            return new TituloDetalheResource($titulo);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    public function update(TituloUpdateRequest $request, $codtitulo)
    {
        Autorizador::autoriza(self::GRUPOS_MUTACAO);

        DB::beginTransaction();
        try {
            $titulo = Titulo::findOrFail($codtitulo);
            $titulo = TituloService::atualizar($titulo, $request->validated());
            DB::commit();
            return new TituloDetalheResource($titulo);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    public function estornar($codtitulo)
    {
        Autorizador::autoriza(self::GRUPOS_MUTACAO);

        // título gerado automaticamente (negócio/agrupamento/maquineta de
        // parceiro) só pode ser estornado pela origem que o criou.
        $titulo = Titulo::findOrFail($codtitulo);
        if ($titulo->CaixaItemAcerto) {
            abort(422, "Título da maquineta {$titulo->CaixaItemAcerto->CaixaItem->item}: cancele o débito na conta corrente da maquineta, que estorna o título.");
        }
        if ($titulo->FolhaPagamento) {
            abort(422, "Título do lote {$titulo->FolhaPagamento->codfolhapagamento} da folha de pagamento: altere ou inative pelo lote, no RH.");
        }
        if ($titulo->geradoAutomaticamente()) {
            throw new \Exception("Título gerado automaticamente não pode ser estornado individualmente!", 1);
        }

        DB::beginTransaction();
        try {
            $titulo = TituloService::estornar($titulo);
            DB::commit();
            return new TituloDetalheResource($titulo);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
