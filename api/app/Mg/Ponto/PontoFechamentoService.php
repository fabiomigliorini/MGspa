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
 * diz o que falta. Fechar grava a conta do ponto nos dias que o RH não corrigiu
 * (carga e totalizadores do tblpontodia) e trava: nada do período muda. Reabrir só
 * destrava (TASK-339).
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
        if ($ant && $ant->fim >= PontoService::inicio() && !$ant->pontofechado) {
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

        $cods = array_map(fn($c) => (int) $c->codcolaborador, PontoService::colaboradores($ini, $fim));
        $ap = PontoService::apuracoes($cods, $ini, $fim);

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
            abort(422, 'O período tem pendências, entre batida ímpar, Paga ou Folga e diária: ' . $texto . '.');
        }

        // a conta de cada dia que o RH não corrigiu fica gravada como está agora
        PontoDiaService::regravar($cods, $ini->toDateString(), $fim->toDateString(), true);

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
        PontoCienteService::descartarPendentes($codperiodo);
        DB::update('
            UPDATE tblperiodo
            SET pontofechado = NULL, codusuariopontofechamento = NULL, alteracao = now(), codusuarioalteracao = :u
            WHERE codperiodo = :cod
        ', ['u' => Auth::id(), 'cod' => $codperiodo]);
        return PontoService::periodo($codperiodo);
    }

    /**
     * Quem está no ponto do período fechado: os que têm dia do ponto no período,
     * com a lotação do cadastro do RH (tblperiodocolaborador): [codcolaborador =>
     * [codunidadenegocio, codsetor, setor, cargo, codfilial]].
     */
    public static function colaboradoresGravados(int $codperiodo): array
    {
        [$ini, $fim] = PontoService::limites(PontoService::periodoDoPonto($codperiodo));
        $comDia = array_flip(array_map(fn($l) => (int) $l->codcolaborador, DB::select('
            SELECT DISTINCT codcolaborador FROM tblpontodia WHERE data BETWEEN :ini AND :fim
        ', ['ini' => $ini->toDateString(), 'fim' => $fim->toDateString()])));
        $ret = [];
        foreach (\Mg\Escala\EscalaService::colaboradores($ini, $fim) as $c) {
            if (isset($comDia[(int) $c->codcolaborador])) {
                $ret[(int) $c->codcolaborador] = [
                    'codunidadenegocio' => (int) $c->codunidadenegocio,
                    'codsetor' => (int) $c->codsetor,
                    'setor' => $c->setor,
                    'cargo' => $c->cargo,
                    'codfilial' => $c->codfilial ? (int) $c->codfilial : null,
                ];
            }
        }
        return $ret;
    }
}
