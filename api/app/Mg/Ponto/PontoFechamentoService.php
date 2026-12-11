<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fechar e reabrir o mês do ponto, de 26 a 25 (TASK-312). Só o RH. Fechar recusa
 * enquanto houver batida ímpar ou decisão pendente e diz o que falta; fechado, a
 * apuração de cada dia fica gravada (tblpontodia) e nada do mês muda. Reabrir
 * apaga o gravado e o cálculo volta a ser feito na hora.
 */
class PontoFechamentoService
{
    public static function fechar(int $ano, int $mes): object
    {
        PontoService::autorizaRh();
        [$ini, $fim] = PontoService::periodo($ano, $mes);
        abort_unless($fim->lt(Carbon::today()), 422, 'O mês do ponto só fecha depois do dia ' . $fim->format('d/m') . '.');
        $pm = PontoService::pontoMes($ini);
        abort_if($pm && $pm->fechado, 422, 'O mês do ponto já está fechado.');

        $lista = PontoService::colaboradores($ini, $fim);
        $cods = array_map(fn($c) => (int) $c->codcolaborador, $lista);
        $ctxs = PontoService::contexto($cods, $ini, $fim);
        [, $sFim] = PontoService::semestre($fim->toDateString());
        $bancos = $sFim->equalTo($fim) ? PontoBancoService::semestre($cods, $fim->toDateString()) : [];

        // o que falta resolver, por pessoa
        $apuracoes = [];
        $faltam = [];
        foreach ($cods as $cod) {
            $ctx = $ctxs[$cod] ?? null;
            if (!$ctx) {
                continue;
            }
            $ap = PontoApuracaoService::apurar($ctx, $ini, $fim);
            $apuracoes[$cod] = $ap;
            $n = count($ap['pendencias']) + (($bancos[$cod]['pendente'] ?? false) ? 1 : 0);
            if ($n) {
                $faltam[] = ($ctx['colaborador']->fantasia ?: $ctx['colaborador']->pessoa) . " ({$n})";
            }
        }
        if ($faltam) {
            $texto = implode(', ', array_slice($faltam, 0, 10));
            if (count($faltam) > 10) {
                $texto .= ' e mais ' . (count($faltam) - 10);
            }
            abort(422, 'O mês tem pendências, entre batida ímpar, Paga ou Folga, diária, DSR e '
                . "saldo do banco: {$texto}.");
        }

        if (!$pm) {
            $cod = DB::table('tblpontomes')->insertGetId([
                'inicio' => $ini->toDateString(),
                'fim' => $fim->toDateString(),
                'codusuariocriacao' => Auth::id(),
                'codusuarioalteracao' => Auth::id(),
            ], 'codpontomes');
            $pm = DB::table('tblpontomes')->where('codpontomes', $cod)->first();
        }

        // a apuração de cada dia, gravada
        DB::delete('DELETE FROM tblpontodia WHERE codpontomes = :cod', ['cod' => $pm->codpontomes]);
        $linhas = [];
        foreach ($apuracoes as $cod => $ap) {
            foreach ($ap['dias'] as $d) {
                $linhas[] = [
                    'codpontomes' => $pm->codpontomes,
                    'codcolaborador' => $cod,
                    'data' => $d['data'],
                    'banco' => (int) $d['banco'],
                    'dados' => json_encode($d, JSON_UNESCAPED_UNICODE),
                    'codusuariocriacao' => Auth::id(),
                ];
            }
        }
        foreach (array_chunk($linhas, 500) as $lote) {
            DB::table('tblpontodia')->insert($lote);
        }

        DB::update('
            UPDATE tblpontomes
            SET fechado = now(), codusuariofechamento = :u1, alteracao = now(), codusuarioalteracao = :u2
            WHERE codpontomes = :cod
        ', ['u1' => Auth::id(), 'u2' => Auth::id(), 'cod' => $pm->codpontomes]);

        // o ciente do espelho, para cada um que bate ponto
        PontoCienteService::pedir($pm, array_keys(array_filter(
            $ctxs,
            fn($ctx, $cod) => isset($apuracoes[$cod]) && $ctx['colaborador']->bateponto,
            ARRAY_FILTER_USE_BOTH
        )));
        return DB::table('tblpontomes')->where('codpontomes', $pm->codpontomes)->first();
    }

    public static function reabrir(int $ano, int $mes): object
    {
        PontoService::autorizaRh();
        [$ini] = PontoService::periodo($ano, $mes);
        $pm = PontoService::pontoMes($ini);
        abort_unless($pm && $pm->fechado, 422, 'O mês do ponto não está fechado.');
        DB::delete('DELETE FROM tblpontodia WHERE codpontomes = :cod', ['cod' => $pm->codpontomes]);
        PontoCienteService::descartarPendentes((int) $pm->codpontomes);
        DB::update('
            UPDATE tblpontomes
            SET fechado = NULL, codusuariofechamento = NULL, alteracao = now(), codusuarioalteracao = :u
            WHERE codpontomes = :cod
        ', ['u' => Auth::id(), 'cod' => $pm->codpontomes]);
        return DB::table('tblpontomes')->where('codpontomes', $pm->codpontomes)->first();
    }

    /** No mês fechado, os dias gravados: [codcolaborador => [dia, ...]]. */
    public static function diasGravados(int $codpontomes, array $codcolaboradores): array
    {
        if (!$codcolaboradores) {
            return [];
        }
        $in = implode(',', array_map('intval', $codcolaboradores));
        $ret = [];
        foreach (DB::select("
            SELECT codcolaborador, dados FROM tblpontodia
            WHERE codpontomes = :cod AND codcolaborador IN ({$in})
            ORDER BY codcolaborador, data
        ", ['cod' => $codpontomes]) as $l) {
            $ret[(int) $l->codcolaborador][] = json_decode($l->dados, true);
        }
        return $ret;
    }
}
