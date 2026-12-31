<?php

namespace Mg\Grao;

use App\Http\Requests\Mg\Grao\CargaMotoristaRequest;
use App\Http\Requests\Mg\Grao\CargaSincronizarRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\MgController;
use Mg\Pdv\PdvPessoaService;
use Mg\Usuario\Autorizador;

class CargaController extends MgController
{
    private const GRUPOS = ['Administrador', 'Gerente'];

    public function index(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS);

        [$filter, $sort, $fields] = $this->filtros($request);
        $res = CargaService::pesquisar($filter, $sort, $fields)->orderBy('codcarga')->simplePaginate()->appends($request->all());
        return CargaResource::collection($res);
    }

    /**
     * Listagem de romaneios (tela /cargas do agro) — historico no servidor, com
     * os filtros amplos de CargaService::qryFiltros.
     *
     * Separada do index() de proposito: aquele e o pull do patio offline e nao
     * pode mudar de forma. Aqui o eager load e enxuto (WITH_LISTAGEM) e os
     * totais vem do RECORTE INTEIRO, nao da pagina — quem filtra "setembro" quer
     * o total de setembro, nao o das 50 primeiras linhas.
     */
    public function listagem(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS);

        [$filter, $sort, $fields] = $this->filtros($request);
        $qry = CargaService::pesquisar($filter, $sort, $fields, CargaService::WITH_LISTAGEM);

        $totais = CargaService::totais($filter);

        $res = $qry->orderBy('codcarga')->simplePaginate($request->integer('per_page') ?: null)->appends($request->all());

        return CargaListagemResource::collection($res)->additional(['totais' => $totais]);
    }

    public function show(Request $request, $id)
    {
        Autorizador::autoriza(self::GRUPOS);

        return new CargaResource(Carga::with(CargaService::WITH)->findOrFail($id));
    }

    /**
     * Relatorio PDF dos romaneios do recorte. `?html=1` devolve o HTML cru —
     * e como se ajusta o layout em mm sem re-renderizar PDF a cada tentativa.
     */
    public function relatorio(Request $request)
    {
        Autorizador::autoriza(self::GRUPOS);

        $filtros = $request->all();

        if ($request->boolean('html')) {
            return response(CargaRelatorioService::html($filtros), 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]);
        }

        return response(CargaRelatorioService::pdf($filtros), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="romaneios.pdf"',
        ]);
    }

    /**
     * Sincroniza uma carga criada/editada offline (upsert por uuid). Aceita
     * parcial — pesos/classificacao/pontos chegam ao longo das etapas do patio.
     */
    public function sincronizar(CargaSincronizarRequest $request)
    {
        Autorizador::autoriza(self::GRUPOS);

        $carga = CargaService::sincronizar($request->validated());
        return new CargaResource($carga->load(CargaService::WITH));
    }

    /**
     * Cadastra o motorista (pessoa fisica com telefone e endereco) de dentro do
     * modal de Operacao do patio. Reaproveita o cadastro rapido do PDV, que ja
     * grava pessoa + telefone + endereco de uma vez.
     */
    public function cadastrarMotorista(CargaMotoristaRequest $request)
    {
        Autorizador::autoriza(self::GRUPOS);

        $d = $request->validated();
        // Sempre celular (tipo 2). O novaPessoa espera "(DD) numero" (separa
        // pelo ')').
        $tel = $d['telefone'];
        $telefone = ['tipo' => 2, 'numero' => '(' . substr($tel, 0, 2) . ')' . substr($tel, 2)];
        $pessoa = DB::transaction(fn () => PdvPessoaService::novaPessoa((object) [
            'fisica' => true,
            'cnpj' => $d['cpf'],
            'pessoa' => $d['nome'],
            'fantasia' => mb_substr($d['nome'], 0, 50),
            'emails' => [],
            'telefones' => [$telefone],
            'enderecos' => [[
                'cep' => $d['cep'],
                'endereco' => $d['endereco'],
                'bairro' => $d['bairro'],
                'codcidade' => $d['codcidade'],
            ]],
        ]));

        return [
            'codpessoa' => $pessoa->codpessoa,
            'fantasia' => $pessoa->fantasia,
            'pessoa' => $pessoa->pessoa,
            'cnpj' => $pessoa->cnpj,
            'fisica' => true,
        ];
    }

    public function inativar(Request $request, $id)
    {
        Autorizador::autoriza(self::GRUPOS);

        $model = CargaService::inativar(Carga::findOrFail($id));
        return new CargaResource($model->fresh(CargaService::WITH));
    }

    public function ativar(Request $request, $id)
    {
        Autorizador::autoriza(self::GRUPOS);

        $model = CargaService::ativar(Carga::findOrFail($id));
        return new CargaResource($model->fresh(CargaService::WITH));
    }
}
