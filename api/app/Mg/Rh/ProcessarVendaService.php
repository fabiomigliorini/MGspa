<?php

namespace Mg\Rh;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Colaborador;
use Mg\Filial\Setor;
use Mg\NaturezaOperacao\Operacao;
use Mg\Negocio\Negocio;
use Mg\Negocio\NegocioService;
use Mg\Produto\ProdutoBarra;

class ProcessarVendaService
{
    const TIPO_UNIDADE = 'U';
    const TIPO_SETOR = 'S';
    const TIPO_VENDEDOR = 'V';
    const TIPO_CAIXA = 'C';

    const TIPO_DESCRICAO = [
        self::TIPO_UNIDADE => 'Unidade',
        self::TIPO_SETOR => 'Setor',
        self::TIPO_VENDEDOR => 'Vendedor',
        self::TIPO_CAIXA => 'Caixa',
    ];

    public static function processar(int $codnegocio): void
    {
        $negocio = Negocio::with('NegocioProdutoBarraS')->findOrFail($codnegocio);

        // IDs de lançamentos automáticos existentes para este negócio. O que não for tocado sai
        // no fim; a venda que deixou de contar (reaberta e trocada para uma natureza que não é
        // venda, por exemplo) sai inteira nos returns abaixo (TASK-8)
        $idsExistentes = IndicadorLancamento::where('codnegocio', $codnegocio)
            ->where('manual', false)
            ->pluck('codindicadorlancamento')
            ->all();

        // Filtra por natureza de operação
        $natureza = $negocio->NaturezaOperacao;
        if (!$natureza || (!$natureza->venda && !$natureza->vendadevolucao)) {
            static::limparLancamentosOrfaos($idsExistentes);
            return;
        }

        // Valida status
        if (!in_array($negocio->codnegociostatus, [NegocioService::STATUS_FECHADO, NegocioService::STATUS_CANCELADO])) {
            static::limparLancamentosOrfaos($idsExistentes);
            return;
        }

        $cancelado = ($negocio->codnegociostatus == NegocioService::STATUS_CANCELADO);

        // Sinal base: saída (venda) = positivo, entrada (devolução/outros) = negativo
        $sinalBase = $natureza->codoperacao === Operacao::SAIDA ? 1 : -1;

        // Setor do negocio, gravado do PDV na hora da venda (TASK-292). O nome $setorPdv ficou:
        // e' o setor de onde a venda saiu, contra o setor destino de cada item
        if (empty($negocio->codsetor)) {
            static::limparLancamentosOrfaos($idsExistentes);
            return;
        }

        $setorPdv = Setor::find($negocio->codsetor);
        if (!$setorPdv) {
            static::limparLancamentosOrfaos($idsExistentes);
            return;
        }

        $dataVenda = $negocio->lancamento;
        $periodo = static::resolverPeriodo($dataVenda);

        // Resolve colaboradores uma vez
        $codcolaboradorVendedor = $negocio->codpessoavendedor
            ? static::resolverColaboradorPorPessoa($negocio->codpessoavendedor, $dataVenda)
            : null;

        $codcolaboradorCaixa = $negocio->codusuario
            ? static::resolverColaboradorPorUsuario($negocio->codusuario, $dataVenda)
            : null;

        // Cache: quantidade de setores ativos por unidade (para evitar indicador SETOR duplicado)
        $setoresAtivosCache = [];

        // Acumula totais por indicador em memória antes de persistir
        $totais = []; // [codindicador => float]

        foreach ($negocio->NegocioProdutoBarraS as $item) {

            // Pular item inativo
            if ($item->inativo) {
                continue;
            }

            // Resolve Produto
            $produtoBarra = ProdutoBarra::find($item->codprodutobarra);
            if (!$produtoBarra) {
                continue;
            }

            // Resolve Setor destino
            $setorDestino = $setorPdv;
            if ($produtoBarra->Produto && $produtoBarra->Produto->codtiposetor) {
                $setorPorTipo = Setor::where('codunidadenegocio', $setorPdv->codunidadenegocio)
                    ->where('codtiposetor', $produtoBarra->Produto->codtiposetor)
                    ->first();
                if ($setorPorTipo) {
                    $setorDestino = $setorPorTipo;
                }
            }

            $codunidadenegocio = $setorDestino->codunidadenegocio;

            // Calcula valor base do item (sempre positivo pra venda, negativo pra devolução)
            $valorBase = ($item->valorprodutos - ($item->valordesconto ?? 0)) * $sinalBase;

            // Monta lista de indicadores a acumular
            $indicadores = [];

            // a) Indicador da UNIDADE (sempre)
            $indicadores[] = [self::TIPO_UNIDADE, $codunidadenegocio, null, null];

            // b) Indicador do SETOR (coletivo) — só se a unidade tem mais de 1 setor ativo
            if ($setorDestino->indicadorcoletivo) {
                if (!isset($setoresAtivosCache[$codunidadenegocio])) {
                    $setoresAtivosCache[$codunidadenegocio] = Setor::where('codunidadenegocio', $codunidadenegocio)
                        ->whereNull('inativo')
                        ->count();
                }
                if ($setoresAtivosCache[$codunidadenegocio] > 1) {
                    $indicadores[] = [self::TIPO_SETOR, $codunidadenegocio, $setorDestino->codsetor, null];
                }
            }

            // c) Indicador do VENDEDOR
            if ($setorDestino->indicadorvendedor && $codcolaboradorVendedor) {
                $indicadores[] = [self::TIPO_VENDEDOR, $codunidadenegocio, $setorDestino->codsetor, $codcolaboradorVendedor];
            }

            // d) Indicador do CAIXA (somente se setor destino = setor do PDV)
            if ($setorDestino->indicadorcaixa && $codcolaboradorCaixa && $setorDestino->codsetor === $setorPdv->codsetor) {
                $indicadores[] = [self::TIPO_CAIXA, $codunidadenegocio, $setorDestino->codsetor, $codcolaboradorCaixa];
            }

            foreach ($indicadores as [$tipo, $codun, $codset, $codcol]) {
                $indicador = static::findOrCreateIndicador($periodo->codperiodo, $tipo, $codun, $codset, $codcol);
                $totais[$indicador->codindicador] = ($totais[$indicador->codindicador] ?? 0.0) + $valorBase;
            }
        }

        // Persiste um lançamento por negócio por indicador
        $idsTocados = [];
        foreach ($totais as $codindicador => $valor) {
            $idsTocados[] = static::acumularIndicador($codindicador, $valor, $codnegocio, false);
            if ($cancelado) {
                $idsTocados[] = static::acumularIndicador($codindicador, $valor * -1, $codnegocio, true);
            }
        }

        // Exclui lançamentos órfãos (indicador antigo que não foi tocado)
        static::limparLancamentosOrfaos(array_diff($idsExistentes, $idsTocados));
    }

    protected static function acumularIndicador(
        int $codindicador,
        float $valor,
        int $codnegocio,
        bool $estorno
    ): int {
        $indicador = Indicador::findOrFail($codindicador);

        // Idempotência: chave = (codindicador, codnegocio, estorno) — lançamentos automáticos
        $lancamento = IndicadorLancamento::where('codindicador', $codindicador)
            ->where('codnegocio', $codnegocio)
            ->where('estorno', $estorno)
            ->whereNull('codnegocioprodutobarra')
            ->first();

        if ($lancamento) {
            // Já existe: subtrai valor antigo, atualiza com novo
            $indicador->valoracumulado -= $lancamento->valor;
            $lancamento->valor = $valor;
            $lancamento->save();
        } else {
            $lancamento = IndicadorLancamento::create([
                'codindicador' => $codindicador,
                'codnegocio' => $codnegocio,
                'codnegocioprodutobarra' => null,
                'valor' => $valor,
                'estorno' => $estorno,
                'manual' => false,
            ]);
        }

        $indicador->valoracumulado += $valor;
        $indicador->save();

        return $lancamento->codindicadorlancamento;
    }

    protected static function limparLancamentosOrfaos(array $ids): void
    {
        if (empty($ids)) {
            return;
        }
        $lancamentos = IndicadorLancamento::whereIn('codindicadorlancamento', $ids)->get();
        foreach ($lancamentos as $lancamento) {
            $indicador = Indicador::find($lancamento->codindicador);
            if ($indicador) {
                $indicador->valoracumulado -= $lancamento->valor;
                $indicador->save();
            }
            $lancamento->delete();
        }
    }

    protected static function findOrCreateIndicador(
        int $codperiodo,
        string $tipo,
        ?int $codunidadenegocio,
        ?int $codsetor,
        ?int $codcolaborador
    ): Indicador {
        return Indicador::firstOrCreate(
            [
                'codperiodo' => $codperiodo,
                'tipo' => $tipo,
                'codunidadenegocio' => $codunidadenegocio,
                'codsetor' => $codsetor,
                'codcolaborador' => $codcolaborador,
            ],
            [
                'meta' => null,
                'valoracumulado' => 0,
            ]
        );
    }

    protected static function resolverColaboradorPorPessoa(int $codpessoa, Carbon $dataVenda): ?int
    {
        return Colaborador::where('codpessoa', $codpessoa)
            ->where(function ($q) use ($dataVenda) {
                $q->whereNull('rescisao')
                    ->orWhere('rescisao', '>=', $dataVenda->toDateString());
            })
            ->orderBy('codcolaborador')
            ->value('codcolaborador');
    }

    protected static function resolverColaboradorPorUsuario(int $codusuario, Carbon $dataVenda): ?int
    {
        return Colaborador::join('tblusuario', 'tblusuario.codpessoa', '=', 'tblcolaborador.codpessoa')
            ->where('tblusuario.codusuario', $codusuario)
            ->where(function ($q) use ($dataVenda) {
                $q->whereNull('tblcolaborador.rescisao')
                    ->orWhere('tblcolaborador.rescisao', '>=', $dataVenda->toDateString());
            })
            ->orderBy('tblcolaborador.codcolaborador')
            ->value('tblcolaborador.codcolaborador');
    }

    protected static function resolverPeriodo(Carbon $data): Periodo
    {
        // 1. Período que contém a data e está aberto
        $periodo = Periodo::where('periodoinicial', '<=', $data)
            ->where('periodofinal', '>=', $data)
            ->where('status', PeriodoService::STATUS_ABERTO)
            ->first();

        if ($periodo) {
            return $periodo;
        }

        // 2. Próximo período aberto
        $periodo = Periodo::where('periodoinicial', '>', $data)
            ->where('status', PeriodoService::STATUS_ABERTO)
            ->orderBy('periodoinicial')
            ->first();

        if ($periodo) {
            return $periodo;
        }

        // 3. Cria automaticamente baseado no último período. Com a trava, a
        // chamada que chegar junto espera e acha o período que a outra criou
        // (TASK-316: chamadas em paralelo criavam o mesmo período várias vezes).
        return DB::transaction(function () use ($data) {
            PeriodoService::travar();
            $periodo = Periodo::where('periodofinal', '>=', $data)
                ->where('status', PeriodoService::STATUS_ABERTO)
                ->orderBy('periodoinicial')
                ->first();
            if ($periodo) {
                return $periodo;
            }

            $ultimo = Periodo::orderBy('periodofinal', 'desc')->first();
            if ($ultimo) {
                return PeriodoService::duplicarDoAnterior($ultimo->codperiodo);
            }

            // Sem nenhum período: cria para o mês da data
            return PeriodoService::criar([
                'periodoinicial' => $data->copy()->startOfMonth()->format('Y-m-d'),
                'periodofinal' => $data->copy()->endOfMonth()->format('Y-m-d'),
                'diasuteis' => 22,
            ]);
        });
    }
}
