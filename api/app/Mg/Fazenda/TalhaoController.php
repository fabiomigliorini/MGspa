<?php

namespace Mg\Fazenda;

use App\Http\Requests\Mg\Fazenda\TalhaoStoreRequest;
use App\Http\Requests\Mg\Fazenda\TalhaoUpdateRequest;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Mg\MgController;
use Mg\Usuario\Autorizador;

class TalhaoController extends MgController
{
    private const GRUPOS = ['Administrador', 'Gerente'];

    const WITH = ['Fazenda'];

    public function index(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS);

        [$filter, $sort, $fields] = $this->filtros($request);
        $res = TalhaoService::pesquisar($filter, $sort, $fields)->orderBy('codtalhao')->simplePaginate()->appends($request->all());
        return TalhaoResource::collection($res);
    }

    // Polígonos de todas as fazendas (contexto do mapa). Passe codfazenda p/
    // excluir a fazenda atual e receber só "as outras".
    public function mapa(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS);

        $qry = Talhao::query()
            ->with('Fazenda:codfazenda,fazenda')
            ->whereNotNull('geometria')
            ->whereNull('inativo');

        if ($request->filled('codfazenda')) {
            $qry->where('codfazenda', '!=', $request->codfazenda);
        }

        $res = $qry->get(['codtalhao', 'codfazenda', 'talhao', 'geometria', 'latitude', 'longitude']);
        return response()->json($res->map(function ($t) {
            return [
                'codtalhao' => (int) $t->codtalhao,
                'codfazenda' => (int) $t->codfazenda,
                'talhao' => $t->talhao,
                'geometria' => $t->geometria,
                'latitude' => $t->latitude,
                'longitude' => $t->longitude,
                'Fazenda' => $t->Fazenda,
            ];
        }), 200);
    }

    public function store(TalhaoStoreRequest $request)
    {
        Autorizador::autoriza(self::GRUPOS);

        $model = new Talhao();
        $model->fill($request->validated());
        $model->save();

        return new TalhaoResource($model->fresh(static::WITH));
    }

    public function show(Request $request, $id)
    {
        Autorizador::autoriza(self::GRUPOS);

        return new TalhaoResource(Talhao::with(static::WITH)->findOrFail($id));
    }

    public function update(TalhaoUpdateRequest $request, $id)
    {
        Autorizador::autoriza(self::GRUPOS);

        $model = Talhao::findOrFail($id);
        $model->fill($request->validated());
        $model->update();

        return new TalhaoResource($model->fresh(static::WITH));
    }

    public function destroy($id)
    {
        Autorizador::autoriza(self::GRUPOS);

        $talhao = Talhao::findOrFail($id);
        try {
            $talhao->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23503') {
                abort(409, 'Existem plantios vinculados a este Talhão! Impossível excluir!');
            }
            throw $e;
        }
        return response()->noContent();
    }

    public function inativar(Request $request, $id)
    {
        Autorizador::autoriza(self::GRUPOS);

        $model = Talhao::findOrFail($id);
        TalhaoService::inativar($model);
        return new TalhaoResource($model->fresh(static::WITH));
    }

    public function ativar(Request $request, $id)
    {
        Autorizador::autoriza(self::GRUPOS);

        $model = Talhao::findOrFail($id);
        TalhaoService::ativar($model);
        return new TalhaoResource($model->fresh(static::WITH));
    }
}
