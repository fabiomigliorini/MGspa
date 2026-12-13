<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fechar e reabrir o ponto do período do RH (TASK-312, acertado na TASK-316). Só
 * o RH, em ordem: fecha depois do anterior e reabre antes do seguinte, porque o
 * banco passa de um período para o outro. Fechar recusa enquanto houver batida
 * ímpar ou decisão pendente, ou relógio sem leitura depois do fim do período, e
 * diz o que falta; fechado, a apuração de cada dia fica gravada (tblpontodia),
 * com a lotação do dia, e nada do período muda. Reabrir apaga o gravado e o
 * cálculo volta a ser feito na hora.
 */
class PontoFechamentoService
{
    public static function fechar(int $codperiodo): object
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        [$ini, $fim] = PontoService::limites($p);
        abort_unless($fim->lt(Carbon::today()), 422, 'O ponto do período só fecha depois do dia ' . $fim->format('d/m') . '.');
        abort_if((bool) $p->pontofechado, 422, 'O ponto do período já está fechado.');
        $ant = PontoService::anterior($p);
        if ($ant && $ant->fim >= PontoService::INICIO && !$ant->pontofechado) {
            abort(422, 'Feche antes o ponto do período de '
                . Carbon::parse($ant->inicio)->format('d/m') . ' a ' . Carbon::parse($ant->fim)->format('d/m') . '.');
        }

        // as batidas até as 5h do dia seguinte ao fim são do período
        $semLeitura = DB::select("
            SELECT relogioponto, ultimaleitura FROM tblrelogioponto
            WHERE inativo IS NULL AND (ultimaleitura IS NULL OR ultimaleitura < :limite)
            ORDER BY relogioponto
        ", ['limite' => $fim->copy()->addDay()->toDateString() . ' 05:00:00']);
        if ($semLeitura) {
            abort(422, 'Leia antes o relógio de ' . implode(', ', array_map(fn($r) => $r->relogioponto, $semLeitura))
                . ': a última leitura é de antes do fim do período.');
        }

        $lista = PontoService::colaboradores($ini, $fim);
        $lotacao = [];
        foreach ($lista as $c) {
            $lotacao[(int) $c->codcolaborador] = [
                'codunidadenegocio' => (int) $c->codunidadenegocio,
                'codsetor' => (int) $c->codsetor,
                'setor' => $c->setor,
                'cargo' => $c->cargo,
            ];
        }
        $ap = PontoService::apuracoes(array_keys($lotacao), $ini, $fim);

        // o que falta resolver, por pessoa
        $faltam = [];
        foreach ($ap as $cod => $a) {
            $n = count($a['apuracao']['pendencias']);
            if ($n) {
                $faltam[] = ($a['ctx']['colaborador']->fantasia ?: $a['ctx']['colaborador']->pessoa) . " ({$n})";
            }
        }
        if ($faltam) {
            $texto = implode(', ', array_slice($faltam, 0, 10));
            if (count($faltam) > 10) {
                $texto .= ' e mais ' . (count($faltam) - 10);
            }
            abort(422, 'O período tem pendências, entre batida ímpar, Paga ou Folga, diária e DSR: ' . $texto . '.');
        }

        // a apuração de cada dia, gravada com a lotação e o empregador de quando fechou
        DB::delete('DELETE FROM tblpontodia WHERE codperiodo = :cod', ['cod' => $codperiodo]);
        $linhas = [];
        foreach ($ap as $cod => $a) {
            $col = $a['ctx']['colaborador'];
            $extra = ($lotacao[$cod] ?? []) + [
                'codfilial' => $col->codfilial ? (int) $col->codfilial : null,
                'pis' => $col->pispasep,
            ];
            foreach ($a['apuracao']['dias'] as $d) {
                $d['avisos'] = array_values(array_filter($d['avisos'], fn($x) => empty($x['folga'])));
                $d['lotacao'] = $extra;
                $linhas[] = [
                    'codperiodo' => $codperiodo,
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
            UPDATE tblperiodo
            SET pontofechado = now(), codusuariopontofechamento = :u1, alteracao = now(), codusuarioalteracao = :u2
            WHERE codperiodo = :cod
        ', ['u1' => Auth::id(), 'u2' => Auth::id(), 'cod' => $codperiodo]);

        // o ciente do espelho, para cada um que bate ponto e não saiu antes do fechamento
        $hoje = Carbon::today()->toDateString();
        PontoCienteService::pedir(PontoService::periodo($codperiodo), array_keys(array_filter(
            $ap,
            fn($a) => $a['ctx']['colaborador']->bateponto
                && $a['ctx']['colaborador']->pispasep
                && (!$a['ctx']['colaborador']->rescisao || $a['ctx']['colaborador']->rescisao >= $hoje)
        )));
        return PontoService::periodo($codperiodo);
    }

    public static function reabrir(int $codperiodo): object
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        abort_unless((bool) $p->pontofechado, 422, 'O ponto do período não está fechado.');
        $seg = PontoService::seguinte($p);
        if ($seg && $seg->pontofechado) {
            abort(422, 'Reabra antes o ponto do período de '
                . Carbon::parse($seg->inicio)->format('d/m') . ' a ' . Carbon::parse($seg->fim)->format('d/m') . '.');
        }
        $bancos = DB::select("
            SELECT DISTINCT COALESCE(p.fantasia, p.pessoa) AS nome
            FROM tblbancohoras b
            JOIN tblcolaborador c ON c.codcolaborador = b.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE b.tipo IN ('P', 'D', 'S', 'R') AND b.data >= :ini
            ORDER BY 1
        ", ['ini' => $p->inicio]);
        if ($bancos) {
            abort(422, 'Desfaça antes o fechamento do banco de horas de '
                . implode(', ', array_map(fn($b) => $b->nome, $bancos)) . '.');
        }
        DB::delete('DELETE FROM tblpontodia WHERE codperiodo = :cod', ['cod' => $codperiodo]);
        PontoCienteService::descartarPendentes($codperiodo);
        DB::update('
            UPDATE tblperiodo
            SET pontofechado = NULL, codusuariopontofechamento = NULL, alteracao = now(), codusuarioalteracao = :u
            WHERE codperiodo = :cod
        ', ['u' => Auth::id(), 'cod' => $codperiodo]);
        return PontoService::periodo($codperiodo);
    }

    /**
     * Quem está no ponto do período fechado, pelo gravado (TASK-316): [codcolaborador
     * => lotação do último dia]. O gerente só recebe os da filial dele.
     */
    public static function colaboradoresGravados(int $codperiodo): array
    {
        $ret = [];
        foreach (DB::select("
            SELECT DISTINCT ON (codcolaborador) codcolaborador, dados->'lotacao' AS lotacao
            FROM tblpontodia WHERE codperiodo = :cod
            ORDER BY codcolaborador, data DESC
        ", ['cod' => $codperiodo]) as $l) {
            $ret[(int) $l->codcolaborador] = json_decode($l->lotacao ?? '{}', true) ?: [];
        }
        return $ret;
    }
}
