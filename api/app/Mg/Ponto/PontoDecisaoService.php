<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * As decisões do gerente ou do RH que o ponto pede (TASK-312): Paga ou Folga no
 * domingo e no feriado trabalhados, a folga a mais que compensa, a diária de CLT
 * com batida e o DSR da semana com falta ou atraso. Cada uma grava uma coisa só.
 */
class PontoDecisaoService
{
    /** A folga a mais vem no prazo da convenção, em dias do domingo ou feriado (cl. 32). */
    public static function prazoFolga(?array $convencoes, string $data): int
    {
        return (int) PontoService::convencaoNoDia($convencoes ?? PontoService::convencoes(), $data)->prazofolga;
    }

    private static function escalaDia(int $codescaladia): object
    {
        $d = DB::selectOne('SELECT * FROM tblescaladia WHERE codescaladia = :cod', ['cod' => $codescaladia]);
        abort_unless($d, 404, 'Dia da escala não encontrado.');
        return $d;
    }

    private static function descanso(string $data): ?string
    {
        $feriado = E::feriados(Carbon::parse($data), Carbon::parse($data))[$data] ?? null;
        if ($feriado) {
            return 'o feriado';
        }
        return Carbon::parse($data)->dayOfWeekIso === 7 ? 'o domingo' : null;
    }

    // ------------------------------------------------------------------
    // Domingo e feriado trabalhados
    // ------------------------------------------------------------------

    /** P paga (percentual do domingo ou do feriado), F folga a mais no prazo da convenção, null desfaz. */
    public static function compensacao(int $codescaladia, ?string $compensacao): object
    {
        $d = static::escalaDia($codescaladia);
        PontoService::autorizaAjustar((int) $d->codcolaborador, $d->data);
        PontoService::recusaDiaFechado($d->data);
        abort_unless(static::descanso($d->data), 422, 'Paga ou Folga é só no domingo e no feriado.');
        if ($compensacao !== 'F') {
            $folga = DB::selectOne('
                SELECT data FROM tblescaladia WHERE codescaladiacompensada = :cod LIMIT 1
            ', ['cod' => $codescaladia]);
            if ($folga) {
                abort(422, 'A folga de ' . Carbon::parse($folga->data)->format('d/m')
                    . ' compensa este dia: desfaça lá primeiro.');
            }
        }
        DB::update('UPDATE tblescaladia SET compensacao = :c, alteracao = now(), codusuarioalteracao = :u
            WHERE codescaladia = :cod', ['c' => $compensacao, 'u' => Auth::id(), 'cod' => $codescaladia]);
        return static::escalaDia($codescaladia);
    }

    /** Na folga a mais, o domingo ou feriado marcado como Folga que ela compensa. */
    public static function compensada(int $codescaladia, ?int $codcompensada): object
    {
        $d = static::escalaDia($codescaladia);
        PontoService::autorizaAjustar((int) $d->codcolaborador, $d->data);
        PontoService::recusaDiaFechado($d->data);
        abort_unless($d->tipo === 'F', 422, 'Só a folga compensa o domingo ou o feriado.');
        if ($codcompensada) {
            $ok = collect(static::compensaveis((int) $d->codcolaborador, $d->data, $codescaladia))
                ->contains(fn($c) => $c['codescaladia'] === $codcompensada);
            abort_unless($ok, 422, 'Esta folga não compensa esse dia: tem que ser um domingo ou feriado '
                . 'marcado como Folga, no prazo da convenção, que nenhuma outra folga compensa.');
        }
        DB::update('UPDATE tblescaladia SET codescaladiacompensada = :c, alteracao = now(), codusuarioalteracao = :u
            WHERE codescaladia = :cod', ['c' => $codcompensada, 'u' => Auth::id(), 'cod' => $codescaladia]);
        return static::escalaDia($codescaladia);
    }

    /** Os domingos e feriados marcados como Folga, no prazo da convenção antes da folga, ainda sem folga. */
    public static function compensaveis(int $codcolaborador, string $data, ?int $codescaladia): array
    {
        $linhas = DB::select('
            SELECT d.codescaladia, d.data
            FROM tblescaladia d
            WHERE d.codcolaborador = :col
              AND d.compensacao = \'F\'
              AND d.data < :data AND d.data >= :desde
              AND NOT EXISTS (
                  SELECT 1 FROM tblescaladia o
                  WHERE o.codescaladiacompensada = d.codescaladia
                    AND o.codescaladia <> :cod
              )
            ORDER BY d.data
        ', [
            'col' => $codcolaborador,
            'data' => $data,
            'desde' => Carbon::parse($data)->subDays(static::prazoFolga(null, $data))->toDateString(),
            'cod' => $codescaladia ?? 0,
        ]);
        return array_map(fn($l) => [
            'codescaladia' => (int) $l->codescaladia,
            'data' => $l->data,
            'descanso' => static::descanso($l->data),
        ], $linhas);
    }

    /** O que a janela do dia da escala mostra de Paga ou Folga. */
    public static function noDetalheDaEscala(int $codcolaborador, string $data, ?object $dia): array
    {
        $ret = [
            'descanso' => static::descanso($data),
            'compensacao' => $dia->compensacao ?? null,
            'compensadapor' => null,
            'compensa' => null,
            'opcoes' => [],
            'prazo' => Carbon::parse($data)->addDays(static::prazoFolga(null, $data))->toDateString(),
        ];
        if (!$dia) {
            return $ret;
        }
        if (($dia->compensacao ?? null) === 'F') {
            $ret['compensadapor'] = DB::selectOne('
                SELECT data FROM tblescaladia WHERE codescaladiacompensada = :cod LIMIT 1
            ', ['cod' => $dia->codescaladia])->data ?? null;
        }
        if ($dia->tipo === 'F') {
            if ($dia->codescaladiacompensada) {
                $c = DB::selectOne('SELECT codescaladia, data FROM tblescaladia WHERE codescaladia = :cod',
                    ['cod' => $dia->codescaladiacompensada]);
                $ret['compensa'] = $c ? [
                    'codescaladia' => (int) $c->codescaladia,
                    'data' => $c->data,
                    'descanso' => static::descanso($c->data),
                ] : null;
            }
            $ret['opcoes'] = static::compensaveis($codcolaborador, $data, (int) $dia->codescaladia);
        }
        return $ret;
    }

    // ------------------------------------------------------------------
    // Diária de CLT com batida
    // ------------------------------------------------------------------

    /** D: as horas ficam com a diária; P: entram no ponto; null desfaz. */
    public static function diaria(int $coddiaria, ?string $ponto): object
    {
        $d = DB::selectOne('SELECT * FROM tbldiaria WHERE coddiaria = :cod', ['cod' => $coddiaria]);
        abort_unless($d, 404, 'Diária não encontrada.');
        abort_unless($d->codcolaborador, 422, 'A diária não é de colaborador: não entra no ponto.');
        PontoService::autorizaAjustar((int) $d->codcolaborador, $d->data);
        PontoService::recusaDiaFechado($d->data);
        DB::update('UPDATE tbldiaria SET ponto = :p, alteracao = now(), codusuarioalteracao = :u
            WHERE coddiaria = :cod', ['p' => $ponto, 'u' => Auth::id(), 'cod' => $coddiaria]);
        return DB::selectOne('SELECT * FROM tbldiaria WHERE coddiaria = :cod', ['cod' => $coddiaria]);
    }

    // ------------------------------------------------------------------
    // DSR
    // ------------------------------------------------------------------

    /**
     * Desconta ou mantém o DSR da semana (segunda a domingo). A semana é do
     * período do domingo; a decisão grava as faltas e os atrasos de agora: se
     * mudarem, o ponto pede de novo (TASK-316).
     */
    public static function dsr(int $codcolaborador, string $semana, bool $desconta, ?string $motivo): object
    {
        $seg = E::segunda($semana)->toDateString();
        $dom = Carbon::parse($seg)->addDays(6)->toDateString();
        PontoService::autorizaAjustar($codcolaborador, $dom);
        PontoService::recusaDiaFechado($dom);
        $s = static::semana($codcolaborador, $seg);
        abort_unless($s && ($s['faltas'] || $s['atrasos']), 422,
            'A semana não tem falta nem atraso de mais de 2 h: o DSR não se decide.');
        $motivo = trim((string) $motivo) ?: null;
        DB::insert('
            INSERT INTO tblpontodsr (codcolaborador, semana, desconta, faltas, atrasos, motivo, codusuariocriacao, codusuarioalteracao)
            VALUES (:col, :seg, :d, :f, :a, :m, :u1, :u2)
            ON CONFLICT (codcolaborador, semana) DO UPDATE
            SET desconta = EXCLUDED.desconta, faltas = EXCLUDED.faltas, atrasos = EXCLUDED.atrasos,
                motivo = EXCLUDED.motivo, alteracao = now(), codusuarioalteracao = EXCLUDED.codusuarioalteracao
        ', ['col' => $codcolaborador, 'seg' => $seg, 'd' => $desconta, 'f' => $s['faltas'], 'a' => $s['atrasos'],
            'm' => $motivo, 'u1' => Auth::id(), 'u2' => Auth::id()]);
        return DB::selectOne('SELECT * FROM tblpontodsr WHERE codcolaborador = :col AND semana = :seg',
            ['col' => $codcolaborador, 'seg' => $seg]);
    }

    /** A semana do DSR apurada agora: faltas e atrasos. */
    private static function semana(int $codcolaborador, string $seg): ?array
    {
        $dom = Carbon::parse($seg)->addDays(6);
        $ap = PontoService::apuracoes([$codcolaborador], Carbon::parse($seg), $dom)[$codcolaborador] ?? null;
        return $ap['apuracao']['semanas'][0] ?? null;
    }

    public static function desfazerDsr(int $codcolaborador, string $semana): void
    {
        $seg = E::segunda($semana)->toDateString();
        $dom = Carbon::parse($seg)->addDays(6)->toDateString();
        PontoService::autorizaAjustar($codcolaborador, $dom);
        PontoService::recusaDiaFechado($dom);
        DB::delete('DELETE FROM tblpontodsr WHERE codcolaborador = :col AND semana = :seg',
            ['col' => $codcolaborador, 'seg' => $seg]);
    }
}
