<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fechar e reabrir o ponto (TASK-312, TASK-316, TASK-379). São dois fechamentos, só do RH:
 *
 * - O do colaborador no período (tblpontofechamento): conferiu, fecha, e nada do ponto dele
 *   muda. Recusa com batida ímpar ou decisão pendente, com relógio sem leitura depois do fim
 *   do período e com o período anterior dele aberto. Grava a conta do ponto nos dias que o
 *   RH não corrigiu (carga e totalizadores do tblpontodia).
 * - O do período (tblperiodo.pontofechado): só com todos os que batem ponto fechados, e em
 *   ordem, porque o banco passa de um período para o outro.
 *
 * Fechar não envia o espelho: quem envia é o PontoCienteService::enviar. Reabrir só
 * destrava (TASK-339); o período reaberto deixa os colaboradores fechados.
 */
class PontoFechamentoService
{
    // ------------------------------------------------------------------
    // O colaborador no período
    // ------------------------------------------------------------------

    public static function fecharColaborador(int $codperiodo, int $codcolaborador): void
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        [$ini, $fim] = PontoService::limites($p);
        static::recusaPeriodoEmCurso($fim);
        abort_if((bool) PontoService::fechamentoDoColaborador($p, $codcolaborador), 422,
            'O ponto do colaborador já está fechado neste período.');
        $c = DB::selectOne('SELECT contratacao, bateponto FROM tblcolaborador WHERE codcolaborador = :cod',
            ['cod' => $codcolaborador]);
        abort_unless($c, 404, 'Colaborador não encontrado.');
        abort_unless($c->bateponto, 422, 'O colaborador não bate ponto.');
        $ant = PontoService::anterior($p);
        if ($ant && $ant->fim >= PontoService::inicio() && $c->contratacao <= $ant->fim
            && !PontoService::fechamentoDoColaborador($ant, $codcolaborador)) {
            abort(422, 'Feche antes o ponto do colaborador no período de ' . static::textoPeriodo($ant) . '.');
        }
        static::recusaRelogioSemLeitura($fim);
        $faltam = static::pendencias([$codcolaborador], $ini, $fim);
        abort_if((bool) $faltam, 422,
            'O ponto tem pendência, entre batida ímpar, Paga ou Folga e diária: resolva antes de fechar.');

        // a conta de cada dia que o RH não corrigiu fica gravada como está agora
        PontoDiaService::regravar([$codcolaborador], $ini->toDateString(), $fim->toDateString(), true);
        DB::insert('
            INSERT INTO tblpontofechamento (codperiodo, codcolaborador, codusuariocriacao, codusuarioalteracao)
            VALUES (:per, :col, :u1, :u2)
        ', ['per' => $codperiodo, 'col' => $codcolaborador, 'u1' => Auth::id(), 'u2' => Auth::id()]);
    }

    public static function reabrirColaborador(int $codperiodo, int $codcolaborador): void
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        abort_if((bool) $p->pontofechado, 422, 'O período está fechado: reabra antes o ponto do período.');
        abort_unless((bool) PontoService::fechamentoDoColaborador($p, $codcolaborador), 422,
            'O ponto do colaborador não está fechado.');
        $seg = PontoService::seguinte($p);
        if ($seg && PontoService::fechamentoDoColaborador($seg, $codcolaborador)) {
            abort(422, 'Reabra antes o ponto do colaborador no período de ' . static::textoPeriodo($seg) . '.');
        }
        static::recusaBancoFechado($p->inicio, $codcolaborador);
        PontoCienteService::descartarPendentes($codperiodo, $codcolaborador);
        DB::delete('DELETE FROM tblpontofechamento WHERE codperiodo = :per AND codcolaborador = :col',
            ['per' => $codperiodo, 'col' => $codcolaborador]);
    }

    // ------------------------------------------------------------------
    // O período
    // ------------------------------------------------------------------

    public static function fechar(int $codperiodo): object
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        [$ini, $fim] = PontoService::limites($p);
        static::recusaPeriodoEmCurso($fim);
        abort_if((bool) $p->pontofechado, 422, 'O ponto do período já está fechado.');
        $ant = PontoService::anterior($p);
        if ($ant && $ant->fim >= PontoService::inicio() && !$ant->pontofechado) {
            abort(422, 'Feche antes o ponto do período de ' . static::textoPeriodo($ant) . '.');
        }

        $cods = array_map(fn($c) => (int) $c->codcolaborador, PontoService::colaboradores($ini, $fim));
        $fechados = array_flip(array_map(fn($l) => (int) $l->codcolaborador, DB::select(
            'SELECT codcolaborador FROM tblpontofechamento WHERE codperiodo = :cod', ['cod' => $codperiodo]
        )));
        $abertos = array_values(array_filter($cods, fn($cod) => !isset($fechados[$cod])));
        if ($abertos) {
            $faltam = array_map(fn($l) => $l->nome, DB::select('
                SELECT COALESCE(p.fantasia, p.pessoa) AS nome
                FROM tblcolaborador c
                JOIN tblpessoa p ON p.codpessoa = c.codpessoa
                WHERE c.bateponto AND c.codcolaborador IN (' . implode(',', $abertos) . ')
                ORDER BY 1
            '));
            abort_if((bool) $faltam, 422, 'Falta fechar o ponto de ' . static::lista($faltam) . '.');

            // quem não bate ponto não se fecha um a um: a conta dele grava aqui
            $pend = static::pendencias($abertos, $ini, $fim);
            abort_if((bool) $pend, 422, 'O período tem pendências, entre batida ímpar, Paga ou Folga e diária: '
                . static::lista($pend) . '.');
            PontoDiaService::regravar($abertos, $ini->toDateString(), $fim->toDateString(), true);
        }

        DB::update('
            UPDATE tblperiodo
            SET pontofechado = now(), codusuariopontofechamento = :u1, alteracao = now(), codusuarioalteracao = :u2
            WHERE codperiodo = :cod
        ', ['u1' => Auth::id(), 'u2' => Auth::id(), 'cod' => $codperiodo]);
        return PontoService::periodo($codperiodo);
    }

    public static function reabrir(int $codperiodo): object
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        abort_unless((bool) $p->pontofechado, 422, 'O ponto do período não está fechado.');
        $seg = PontoService::seguinte($p);
        if ($seg && $seg->pontofechado) {
            abort(422, 'Reabra antes o ponto do período de ' . static::textoPeriodo($seg) . '.');
        }
        static::recusaBancoFechado($p->inicio);
        DB::update('
            UPDATE tblperiodo
            SET pontofechado = NULL, codusuariopontofechamento = NULL, alteracao = now(), codusuarioalteracao = :u
            WHERE codperiodo = :cod
        ', ['u' => Auth::id(), 'cod' => $codperiodo]);
        return PontoService::periodo($codperiodo);
    }

    // ------------------------------------------------------------------
    // O que impede
    // ------------------------------------------------------------------

    private static function textoPeriodo(object $p): string
    {
        return Carbon::parse($p->inicio)->format('d/m') . ' a ' . Carbon::parse($p->fim)->format('d/m');
    }

    /** Os 10 primeiros nomes, e quantos mais. */
    private static function lista(array $nomes): string
    {
        $texto = implode(', ', array_slice($nomes, 0, 10));
        return count($nomes) > 10 ? $texto . ' e mais ' . (count($nomes) - 10) : $texto;
    }

    private static function recusaPeriodoEmCurso(Carbon $fim): void
    {
        abort_unless($fim->lt(Carbon::today()), 422, 'O ponto do período só fecha depois do dia ' . $fim->format('d/m') . '.');
    }

    /** As batidas até as 5h do dia seguinte ao fim são do período: o relógio precisa ter sido lido depois. */
    private static function recusaRelogioSemLeitura(Carbon $fim): void
    {
        $semLeitura = DB::select("
            SELECT relogioponto FROM tblrelogioponto
            WHERE inativo IS NULL AND (ultimaleitura IS NULL OR ultimaleitura < :limite)
            ORDER BY relogioponto
        ", ['limite' => $fim->copy()->addDay()->toDateString() . ' 05:00:00']);
        if ($semLeitura) {
            abort(422, 'Leia antes o relógio de ' . implode(', ', array_map(fn($r) => $r->relogioponto, $semLeitura))
                . ': a última leitura é de antes do fim do período.');
        }
    }

    /** Quem tem batida ímpar ou decisão pendente: ["Nome (2)", ...]. */
    private static function pendencias(array $codcolaboradores, Carbon $ini, Carbon $fim): array
    {
        $ret = [];
        foreach (PontoService::apuracoes($codcolaboradores, $ini, $fim) as $a) {
            if ($n = count($a['apuracao']['pendencias'])) {
                $ret[] = ($a['ctx']['colaborador']->fantasia ?: $a['ctx']['colaborador']->pessoa) . " ({$n})";
            }
        }
        return $ret;
    }

    /** O banco de horas fechado desde o início do período segura a reabertura. */
    private static function recusaBancoFechado(string $inicio, ?int $codcolaborador = null): void
    {
        $filtro = $codcolaborador ? 'AND b.codcolaborador = ' . $codcolaborador : '';
        $bancos = DB::select("
            SELECT DISTINCT COALESCE(p.fantasia, p.pessoa) AS nome
            FROM tblbancohoras b
            JOIN tblcolaborador c ON c.codcolaborador = b.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE b.tipo IN ('P', 'D', 'S', 'R') AND b.data >= :ini {$filtro}
            ORDER BY 1
        ", ['ini' => $inicio]);
        if ($bancos) {
            abort(422, 'Desfaça antes o fechamento do banco de horas de '
                . implode(', ', array_map(fn($b) => $b->nome, $bancos)) . '.');
        }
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
