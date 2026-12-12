<?php

namespace Mg\Ponto;

use Illuminate\Support\Facades\DB;

/**
 * O que as telas do ponto mostram (TASK-312): o ponto do colaborador no mês e a
 * lista do mês. Com o mês aberto, a apuração é feita na hora.
 */
class PontoVisaoService
{
    /** O ponto do colaborador no mês do ponto (26 a 25). */
    public static function colaborador(int $ano, int $mes, int $codcolaborador, bool $ajusta): array
    {
        [$ini, $fim] = PontoService::periodo($ano, $mes);
        $ctx = PontoService::contexto([$codcolaborador], $ini, $fim)[$codcolaborador] ?? null;
        abort_unless($ctx, 404, 'Colaborador não encontrado.');

        $pm = PontoService::pontoMes($ini);
        $apuracao = static::apuracao($pm, $ctx, $ini, $fim);
        $col = $ctx['colaborador'];

        // o banco do semestre até o fim deste mês; no último mês, o saldo negativo pede decisão
        $banco = PontoBancoService::semestre([$codcolaborador], $fim->toDateString())[$codcolaborador] ?? null;
        if ($banco && $banco['pendente']) {
            $apuracao['pendencias'][] = [
                'data' => $banco['fim'],
                'tipo' => 'banco',
                'texto' => PontoApuracaoService::textoPendencia('banco'),
            ];
        }
        $cargo = PontoApuracaoService::cargaNoDia($ctx['cargos'], $fim->toDateString());

        return [
            'mes' => [
                'ano' => $ano,
                'mes' => $mes,
                'inicio' => $ini->toDateString(),
                'fim' => $fim->toDateString(),
                'fechado' => $pm->fechado ?? null,
                'inicioponto' => PontoService::INICIO,
            ],
            'colaborador' => [
                'codcolaborador' => (int) $col->codcolaborador,
                'codpessoa' => (int) $col->codpessoa,
                'pessoa' => $col->pessoa,
                'fantasia' => $col->fantasia,
                'filial' => $col->filial,
                'cargo' => $cargo['cargo'],
                'carga' => (int) $cargo['carga'],
                'pis' => $col->pispasep,
                'bateponto' => (bool) $col->bateponto,
                'bancohoras' => (bool) $col->bancohoras,
                'contratacao' => $col->contratacao,
                'rescisao' => $col->rescisao,
            ],
            'dias' => $apuracao['dias'],
            'semanas' => $apuracao['semanas'],
            'totais' => $apuracao['totais'],
            'pendencias' => $apuracao['pendencias'],
            'banco' => $banco,
            'ciente' => static::ciente($pm, $codcolaborador),
            'ajusta' => $ajusta && !($pm->fechado ?? null),
            'rh' => $ajusta && PontoService::ehRh(),
        ];
    }

    /**
     * A apuração do mês: no mês fechado, os dias gravados no fechamento; no aberto,
     * calculada na hora. $gravados vem pronto quando a lista já leu de uma vez.
     */
    /** No mês fechado, o ciente do espelho: assinado ou não. */
    private static function ciente(?object $pm, int $codcolaborador): ?array
    {
        if (!($pm->fechado ?? null)) {
            return null;
        }
        $c = PontoCienteService::doMes((int) $pm->codpontomes, $codcolaborador);
        return $c ? ['codpontociente' => (int) $c->codpontociente, 'assinado' => $c->assinado] : null;
    }

    private static function apuracao(?object $pm, array $ctx, $ini, $fim, ?array $gravados = null): array
    {
        if ($pm && $pm->fechado) {
            $cod = (int) $ctx['colaborador']->codcolaborador;
            $gravados ??= PontoFechamentoService::diasGravados($pm->codpontomes, [$cod])[$cod] ?? null;
            if ($gravados) {
                return PontoApuracaoService::resumir($ctx, $gravados);
            }
        }
        return PontoApuracaoService::apurar($ctx, $ini, $fim);
    }

    /**
     * O mês de todos: cada colaborador com os totais e as pendências, na ordem
     * da escala (unidade, setor, grupo, nome). O gerente só vê os da filial dele.
     */
    public static function mes(int $ano, int $mes): array
    {
        [$ini, $fim] = PontoService::periodo($ano, $mes);
        $lista = PontoService::colaboradores($ini, $fim);
        $ctxs = PontoService::contexto(array_map(fn($c) => $c->codcolaborador, $lista), $ini, $fim);
        $pm = PontoService::pontoMes($ini);

        // no último mês do semestre, o saldo negativo do banco pede decisão
        [, $sFim] = PontoService::semestre($fim->toDateString());
        $bancos = $sFim->equalTo($fim)
            ? PontoBancoService::semestre(array_map(fn($c) => $c->codcolaborador, $lista), $fim->toDateString())
            : [];

        // no mês fechado vale o gravado no fechamento
        $gravados = ($pm->fechado ?? null)
            ? PontoFechamentoService::diasGravados($pm->codpontomes, array_map(fn($c) => $c->codcolaborador, $lista))
            : [];

        $unidades = [];
        foreach (DB::select('SELECT codunidadenegocio, descricao FROM tblunidadenegocio') as $u) {
            $unidades[(int) $u->codunidadenegocio] = $u->descricao;
        }

        $colaboradores = [];
        foreach ($lista as $c) {
            $ctx = $ctxs[$c->codcolaborador] ?? null;
            if (!$ctx) {
                continue;
            }
            $col = $ctx['colaborador'];
            $ap = static::apuracao($pm, $ctx, $ini, $fim, $gravados[$c->codcolaborador] ?? null);
            $colaboradores[] = [
                'codcolaborador' => (int) $c->codcolaborador,
                'codpessoa' => (int) $c->codpessoa,
                'pessoa' => $c->pessoa,
                'fantasia' => $c->fantasia,
                'cargo' => $c->cargo,
                'setor' => $c->setor,
                'codunidadenegocio' => (int) $c->codunidadenegocio,
                'unidade' => $unidades[(int) $c->codunidadenegocio] ?? null,
                'bateponto' => (bool) $col->bateponto,
                'sempis' => (bool) $col->bateponto && !$col->pispasep,
                'bancohoras' => (bool) $col->bancohoras,
                'contratacao' => $col->contratacao,
                'rescisao' => $col->rescisao,
                'totais' => $ap['totais'],
                'pendencias' => count($ap['pendencias']) + (($bancos[$c->codcolaborador]['pendente'] ?? false) ? 1 : 0),
            ];
        }

        return [
            'mes' => [
                'ano' => $ano,
                'mes' => $mes,
                'inicio' => $ini->toDateString(),
                'fim' => $fim->toDateString(),
                'fechado' => $pm->fechado ?? null,
                'inicioponto' => PontoService::INICIO,
            ],
            'colaboradores' => $colaboradores,
            'rh' => PontoService::ehRh(),
        ];
    }
}
