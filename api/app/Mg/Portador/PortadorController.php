<?php

namespace Mg\Portador;

use App\Mg\Portador\ExtratoBbService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use Mg\MgController;
use Mg\Usuario\Autorizador;

class PortadorController extends MgController
{

    public function index(Request $request)
    {
        if ($request->boolean('paginar')) {
            $paginator = PortadorService::listar($request->only([
                'codportador', 'portador', 'tipo', 'codbanco', 'codfilial', 'emiteboleto', 'inativo',
            ]));
            return PortadorResource::collection($paginator);
        }

        $portadores = Portador::ativo()->orderBy('portador')->get();
        return PortadorResource::collection($portadores);
    }

    // so' os portadores em que o usuario e' operador ou gestor
    public function painel(Request $request)
    {
        $request->validate([
            'codfilial' => 'nullable|integer',
            'inativos' => 'nullable|boolean',
        ]);
        return ['data' => PortadorService::painel(
            $request->codfilial ? (int) $request->codfilial : null,
            $request->boolean('inativos')
        )];
    }

    public function show(Request $request, $codportador)
    {
        $portador = Portador::findOrFail($codportador);
        return new PortadorResource($portador);
    }

    public function store(PortadorStoreRequest $request)
    {
        Autorizador::autoriza(['Financeiro']);
        DB::beginTransaction();
        try {
            $portador = PortadorService::criar($request->validated());
            DB::commit();
            return new PortadorResource($portador);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function update(PortadorUpdateRequest $request, $codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        DB::beginTransaction();
        try {
            $portador = Portador::findOrFail($codportador);
            $portador = PortadorService::atualizar($portador, $request->validated());
            DB::commit();
            return new PortadorResource($portador);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function inativar($codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        DB::beginTransaction();
        try {
            $portador = Portador::findOrFail($codportador);
            $portador = PortadorService::inativar($portador);
            DB::commit();
            return new PortadorResource($portador);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function ativar($codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        DB::beginTransaction();
        try {
            $portador = Portador::findOrFail($codportador);
            $portador = PortadorService::ativar($portador);
            DB::commit();
            return new PortadorResource($portador);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function destroy($codportador)
    {
        Autorizador::autoriza(['Financeiro']);
        DB::beginTransaction();
        try {
            $portador = Portador::findOrFail($codportador);
            PortadorService::excluir($portador);
            DB::commit();
            return response()->json(['ok' => true]);
        } catch (\RuntimeException $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function info(Request $request, $codportador)
    {
        $portador = Portador::findOrFail($codportador);

        return response()->json([
            'codportador'=>  $portador->codportador,
            'portador'=>  $portador->portador,
            'codfilial' => $portador->codfilial,
            'filial' => optional($portador->Filial)->filial,
            'codbanco' => $portador->codbanco,
            'banco' => optional($portador->Banco)->banco,
        ]);
    }

    public function importarOfx(Request $request)
    {
        Autorizador::autoriza(['Financeiro']);
        $request->validate([
            'arquivos' => 'required',
            'arquivos.*' => 'required|mimes:txt,ofx'
        ],[
            'arquivos.required' => 'Nenhum arquivo enviado!',
            'arquivos.*.required' => 'Envie um arquivo!',
            'arquivos.*.mimes' => 'Somente arquivos OFX aceitos!',
        ]);

        return DB::transaction(function () use ($request) {
            $ret = [];
            foreach ($request->arquivos as $arquivo) {
                $ofx = file_get_contents($arquivo->getRealPath());
                foreach (ExtratoOfxService::importar($ofx) as $conta) {
                    $ret[] = ['arquivo' => $arquivo->getClientOriginalName()] + $conta;
                }
            }
            return $ret;
        });
    }

    public function consultaExtrato(Request $request, $codportador)
    {

        $homologacao = false;
        $mes = $request->mes;
        $ano = $request->ano;

        $portador = Portador::findOrFail($codportador);

        if($homologacao){
            $portador->bbdevappkey = 'd1fa18b4902e4deab7107b2450e21995';
            $portador->bbclientid = 'eyJpZCI6ImY5MzRhZTktNDdhZi0iLCJjb2RpZ29QdWJsaWNhZG9yIjowLCJjb2RpZ29Tb2Z0d2FyZSI6MTM0MDM5LCJzZXF1ZW5jaWFsSW5zdGFsYWNhbyI6MX0';
            $portador->bbclientsecret = 'eyJpZCI6IiIsImNvZGlnb1B1YmxpY2Fkb3IiOjAsImNvZGlnb1NvZnR3YXJlIjoxMzQwMzksInNlcXVlbmNpYWxJbnN0YWxhY2FvIjoxLCJzZXF1ZW5jaWFsQ3JlZGVuY2lhbCI6MSwiYW1iaWVudGUiOiJob21vbG9nYWNhbyIsImlhdCI6MTc0NTY3NDY0MzE0OH0';
            $portador->agencia = '1505';
            $portador->conta = '1348';
        }

        $dataInicial = Carbon::create($ano, $mes, 1)->startOfDay();
        $dataFinal   = Carbon::create($ano, $mes, 1)->endOfMonth()->endOfDay();

        return ExtratoBbService::consultarExtrato($portador, $dataInicial, $dataFinal);
    }

    public function listaExtratos(Request $request, $codportador){
        //$per_page = $request->limit??50;
        $mes = $request->mes;
        $ano = $request->ano;

        $dataInicial = Carbon::create($ano, $mes, 1)->startOfDay();
        $dataFinal   = Carbon::create($ano, $mes, 1)->endOfMonth()->endOfDay();

        $extratosPage = PortadorService::listaMovimentacoes($codportador, $dataInicial, $dataFinal);

        return $extratosPage;
    }

    public function getIntervaloSaldos(){
        return PortadorService::getIntervaloTotalExtratos();
    }

    public function listaSaldosPortador(Request $request, $codportador){
        $mes = $request->mes;
        $ano = $request->ano;

        $dataInicial = Carbon::create($ano, $mes, 1)->startOfDay();
        $dataFinal   = Carbon::create($ano, $mes, 1)->endOfMonth()->endOfDay();

        $dados = PortadorService::listaSaldosPortador($codportador, $dataInicial, $dataFinal);

        return $dados;
    }
}
