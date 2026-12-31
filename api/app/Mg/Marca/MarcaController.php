<?php

namespace Mg\Marca;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\MgController;

use Mg\Estoque\MinimoMaximo\ComprasService;
use Mg\Estoque\MinimoMaximo\DistribuicaoService;

class MarcaController extends MgController
{
    public function index(Request $request)
    {
        [$filter] = $this->filtros($request);
        $res = MarcaService::pesquisarComProdutos($filter)->orderBy('codmarca')->simplePaginate();
        return MarcaResource::collection($res);
    }

    public function store(MarcaRequest $request)
    {
        $model = DB::transaction(fn () => MarcaService::salvar(new Marca(), $request->validated()));
        return (new MarcaResource($model))->response()->setStatusCode(201);
    }

    public function show(Request $request, $id)
    {
        $model = Marca::findOrFail($id);
        return new MarcaResource($model);
    }

    public function detalhes($id)
    {
        return new MarcaResource(MarcaService::detalhes((int) $id));
    }

    public function update(MarcaRequest $request, $id)
    {
        $model = Marca::findOrFail($id);
        $model = DB::transaction(fn () => MarcaService::salvar($model, $request->validated()));
        return new MarcaResource($model);
    }

    public function destroy($id)
    {
        $model = Marca::findOrFail($id);
        // o logotipo vai para a lixeira junto (TASK-348)
        try {
            DB::transaction(fn () => MarcaService::excluir($model));
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) !== '23503') {
                throw $e;
            }
            abort(409, str_contains($e->getMessage(), 'tblproduto_')
                ? 'A marca tem produtos cadastrados: inative em vez de excluir.'
                : 'Existem registros ligados a esta marca: inative em vez de excluir.');
        }
        return response()->noContent();
    }

    // Fornecedores da marca (TASK-348): rota propria, para nao segurar o detalhe
    public function fornecedores(Request $request, $id)
    {
        $request->validate(['anos' => 'nullable|integer|in:1,2']);
        $model = Marca::findOrFail($id);
        $anos = $request->filled('anos') ? (int) $request->anos : null;
        return response()->json(['data' => MarcaService::fornecedores($model, $anos)]);
    }

    // Logotipo da marca (TASK-348), no molde do avatar do grupo economico
    public function logotipo(Request $request, $id)
    {
        $model = Marca::findOrFail($id);
        return response()->json(MarcaLogotipoService::logotipo($model));
    }

    public function incluirLogotipo(MarcaLogotipoRequest $request, $id)
    {
        $model = Marca::findOrFail($id);
        $model = DB::transaction(
            fn () => MarcaLogotipoService::incluir($model, $request->file('imagem')->getRealPath())
        );
        return response()->json(MarcaLogotipoService::logotipo($model));
    }

    public function tirarLogotipo(Request $request, $id)
    {
        $model = Marca::findOrFail($id);
        $model = DB::transaction(fn () => MarcaLogotipoService::tirar($model));
        return response()->json(MarcaLogotipoService::logotipo($model));
    }

    public function ativar(Request $request, $id)
    {
        $model = Marca::findOrFail($id);
        $model = MarcaService::ativar($model);
        return new MarcaResource($model);
    }

    public function inativar(Request $request, $id)
    {
        $model = Marca::findOrFail($id);
        $model = MarcaService::inativar($model);
        return new MarcaResource($model);
    }

    public function autor(Request $request, $id)
    {
        $model = Marca::findOrFail($id);
        $res = [
            'codusuario' => $model->codusuario,
            'usuario' => $model->usuario,
            'pessoa' => null,
            'imagem' => null,
        ];
        if (!empty($model->codpessoa)) {
            $res['pessoa'] = $model->Pessoa->pessoa;
        }
        if (!empty($model->codimagem)) {
            $res['imagem'] = $model->Imagem->url;
        }

        return response()->json($res, 200);
    }

    public function autocompletar(Request $request)
    {
        $res = MarcaService::autocompletar($request->all());
        return response()->json($res, 200);
    }

    public function criarPlanilhaPedido(Request $request, $id)
    {
        $model = Marca::findOrFail($id);
        $res = ComprasService::criarPlanilhaPedido($model);
        return response()->json($res, 200);
    }

    public function criarPlanilhaDistribuicaoSaldoDeposito(Request $request, $id)
    {
        $model = Marca::findOrFail($id);
        $res = DistribuicaoService::criarPlanilhaDistribuicaoSaldoDeposito($model);
        return response()->json($res, 200);
    }
}
