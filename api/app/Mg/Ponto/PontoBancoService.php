<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Banco de horas por colaborador (TASK-312, acertado na TASK-316). O banco fica
 * aberto desde o dia seguinte ao último fechamento e o RH fecha quando quiser, no
 * último dia de um período com o ponto fechado. O saldo é a soma do banco de cada
 * dia (gravado, no período fechado; apurado na hora, no aberto) e dos lançamentos
 * que não vêm do dia (tblbancohoras):
 *   I saldo inicial e A ajuste, do RH, com motivo;
 *   no fechamento, a sobra é paga na folha (P) e a negativa o RH desconta (D) ou
 *   passa para o banco seguinte (S, e T no dia seguinte, no banco novo);
 *   na rescisão (R) a sobra é paga e a negativa perdoada (cl. 24 G e I).
 * Cada fechamento zera o banco. A convenção dá o prazo do banco: passou, avisa.
 */
class PontoBancoService
{
    const TIPOS = [
        'I' => 'Saldo inicial',
        'A' => 'Ajuste',
        'P' => 'Pago na folha',
        'D' => 'Descontado na folha',
        'S' => 'Passado para o banco seguinte',
        'T' => 'Trazido do banco anterior',
        'R' => 'Rescisão',
    ];

    /** Os lançamentos que fecham o banco. */
    const FECHAMENTOS = ['P', 'D', 'S', 'R'];

    /** Último fechamento do banco do colaborador, até a data (P, D, S ou R). */
    public static function ultimoFechamento(int $codcolaborador, ?string $ate = null): ?object
    {
        return DB::selectOne("
            SELECT b.*, u.usuario
            FROM tblbancohoras b
            LEFT JOIN tblusuario u ON u.codusuario = b.codusuariocriacao
            WHERE b.codcolaborador = :col AND b.tipo IN ('P', 'D', 'S', 'R')
              AND b.data <= :ate
            ORDER BY b.data DESC, b.codbancohoras DESC
            LIMIT 1
        ", ['col' => $codcolaborador, 'ate' => $ate ?? '9999-12-31']);
    }

    /**
     * O banco de cada colaborador até $ate. Com $ini (o início do período da tela),
     * separa o saldo de antes, o extrato do período e o que mexeu no período de
     * antes ($iniAnterior):
     * [cod => [bancohoras, abertodesde, fechamento, saldo, saldoanterior, extrato,
     *   estemes, mespassado, prazo, aviso]]
     */
    public static function bancos(array $codcolaboradores, string $ate, ?string $ini = null, ?string $iniAnterior = null): array
    {
        $codcolaboradores = array_values(array_unique(array_map('intval', $codcolaboradores)));
        if (!$codcolaboradores) {
            return [];
        }
        $in = implode(',', $codcolaboradores);

        $cols = [];
        foreach (DB::select("SELECT codcolaborador, bancohoras FROM tblcolaborador WHERE codcolaborador IN ({$in})") as $c) {
            $cols[(int) $c->codcolaborador] = $c;
        }

        $desde = [];
        $fechamentos = [];
        foreach ($codcolaboradores as $cod) {
            $f = static::ultimoFechamento($cod, $ate);
            $fechamentos[$cod] = $f;
            $desde[$cod] = $f ? Carbon::parse($f->data)->addDay()->toDateString() : PontoService::inicio();
        }

        // os dias dos períodos fechados vêm gravados (o totalizador banco do dia); os dos
        // abertos, apurados na hora
        $fechado = PontoService::ultimoDiaFechado();
        $mov = [];
        if ($fechado) {
            foreach (DB::select("
                SELECT d.codcolaborador, d.data, sum(t.minutos) AS banco
                FROM tblpontodia d
                JOIN tblpontodiatotalizador t ON t.codpontodia = d.codpontodia AND t.totalizador = 'banco'
                WHERE d.codcolaborador IN ({$in}) AND d.data <= :ate AND d.data <= :fechado
                  AND d.data >= :desde
                GROUP BY d.codcolaborador, d.data
                HAVING sum(t.minutos) <> 0
                ORDER BY d.data
            ", ['ate' => $ate, 'fechado' => $fechado, 'desde' => min($desde)]) as $l) {
                if ($l->data >= $desde[(int) $l->codcolaborador]) {
                    $mov[(int) $l->codcolaborador][] = ['data' => $l->data, 'minutos' => (int) $l->banco, 'tipo' => 'dia'];
                }
            }
        }
        $liveIni = max(PontoService::inicio(), $fechado ? Carbon::parse($fechado)->addDay()->toDateString() : '', min($desde));
        if ($liveIni <= $ate) {
            $ap = PontoService::apuracoes($codcolaboradores, Carbon::parse($liveIni), Carbon::parse($ate));
            foreach ($ap as $cod => $a) {
                foreach ($a['apuracao']['dias'] as $d) {
                    if ((int) $d['banco'] !== 0 && $d['data'] >= $desde[$cod]) {
                        $mov[$cod][] = ['data' => $d['data'], 'minutos' => (int) $d['banco'], 'tipo' => 'dia'];
                    }
                }
            }
        }

        foreach (DB::select("
            SELECT b.*, u.usuario
            FROM tblbancohoras b
            LEFT JOIN tblusuario u ON u.codusuario = b.codusuariocriacao
            WHERE b.codcolaborador IN ({$in}) AND b.data >= :desde AND b.data <= :ate
              AND b.tipo NOT IN ('P', 'D', 'S', 'R')
            ORDER BY b.data, b.codbancohoras
        ", ['desde' => min($desde), 'ate' => $ate]) as $l) {
            if ($l->data >= $desde[(int) $l->codcolaborador]) {
                $mov[(int) $l->codcolaborador][] = static::lancamento($l);
            }
        }

        $hoje = Carbon::today()->toDateString();
        $conv = PontoService::convencaoNoDia(PontoService::convencoes(), $hoje);
        $ret = [];
        foreach ($codcolaboradores as $cod) {
            $lista = $mov[$cod] ?? [];
            usort($lista, fn($a, $b) => [$a['data'], $a['tipo'] === 'dia' ? 1 : 0] <=> [$b['data'], $b['tipo'] === 'dia' ? 1 : 0]);
            $saldo = array_sum(array_column($lista, 'minutos'));
            $prazo = Carbon::parse($desde[$cod])->addMonthsNoOverflow((int) $conv->mesesbanco)->toDateString();
            $temBanco = (bool) ($cols[$cod]->bancohoras ?? false);
            $item = [
                'bancohoras' => $temBanco,
                'abertodesde' => $desde[$cod],
                'fechamento' => $fechamentos[$cod] ? static::lancamento($fechamentos[$cod]) : null,
                'saldo' => $saldo,
                'prazo' => $prazo,
                // banco aberto há mais que o prazo da convenção (TASK-316)
                'aviso' => $temBanco && $prazo < $hoje
                    ? 'Banco aberto desde ' . Carbon::parse($desde[$cod])->format('d/m/Y')
                        . ": a convenção dá {$conv->mesesbanco} meses. Feche o banco."
                    : null,
            ];
            if ($ini) {
                $antes = array_filter($lista, fn($m) => $m['data'] < $ini);
                $extrato = array_values(array_filter($lista, fn($m) => $m['data'] >= $ini));
                $item['saldoanterior'] = array_sum(array_column($antes, 'minutos'));
                $item['extrato'] = $extrato;
                $item['estemes'] = array_sum(array_column($extrato, 'minutos'));
                $item['mespassado'] = $iniAnterior
                    ? array_sum(array_column(array_filter($antes, fn($m) => $m['data'] >= $iniAnterior), 'minutos'))
                    : null;
            }
            $ret[$cod] = $item;
        }
        return $ret;
    }

    private static function lancamento(object $l): array
    {
        return [
            'codbancohoras' => (int) $l->codbancohoras,
            'data' => $l->data,
            'tipo' => $l->tipo,
            'nome' => static::TIPOS[$l->tipo] ?? $l->tipo,
            'minutos' => (int) $l->minutos,
            'motivo' => $l->motivo,
            'usuario' => $l->usuario ?? null,
            'criacao' => $l->criacao,
        ];
    }

    private static function colaborador(int $codcolaborador): object
    {
        $c = DB::selectOne('SELECT codcolaborador, bancohoras, rescisao FROM tblcolaborador WHERE codcolaborador = :cod',
            ['cod' => $codcolaborador]);
        abort_unless($c, 404, 'Colaborador não encontrado.');
        return $c;
    }

    // ------------------------------------------------------------------
    // Saldo inicial e ajuste (RH)
    // ------------------------------------------------------------------

    public static function lancar(int $codcolaborador, string $data, string $tipo, int $minutos, string $motivo): object
    {
        PontoService::autorizaRh();
        abort_unless(in_array($tipo, ['I', 'A'], true), 422, 'Daqui só se lança o saldo inicial ou o ajuste.');
        $col = static::colaborador($codcolaborador);
        abort_unless($col->bancohoras, 422, 'O colaborador não tem acordo de banco de horas.');
        PontoService::recusaDiaFechado($codcolaborador, $data);
        $f = static::ultimoFechamento($codcolaborador);
        if ($f && $f->data >= $data) {
            abort(422, 'O banco foi fechado em ' . Carbon::parse($f->data)->format('d/m/Y') . ': lance depois disso.');
        }
        abort_if($minutos === 0, 422, 'O lançamento não pode ser zero.');
        abort_if(trim($motivo) === '', 422, 'Diga o motivo.');
        $cod = DB::table('tblbancohoras')->insertGetId([
            'codcolaborador' => $codcolaborador,
            'data' => $data,
            'tipo' => $tipo,
            'minutos' => $minutos,
            'motivo' => trim($motivo),
            'codusuariocriacao' => Auth::id(),
            'codusuarioalteracao' => Auth::id(),
        ], 'codbancohoras');
        return DB::selectOne('SELECT * FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $cod]);
    }

    public static function excluir(int $codbancohoras): void
    {
        PontoService::autorizaRh();
        $l = DB::selectOne('SELECT * FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $codbancohoras]);
        abort_unless($l, 404, 'Lançamento não encontrado.');
        abort_unless(in_array($l->tipo, ['I', 'A'], true), 422, 'Daqui só se exclui o saldo inicial ou o ajuste.');
        PontoService::recusaDiaFechado((int) $l->codcolaborador, $l->data);
        $f = static::ultimoFechamento((int) $l->codcolaborador);
        abort_if($f && $f->data >= $l->data, 422, 'O banco já foi fechado depois deste lançamento.');
        DB::delete('DELETE FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $codbancohoras]);
    }

    // ------------------------------------------------------------------
    // Fechamento do banco (RH)
    // ------------------------------------------------------------------

    /**
     * Fecha o banco do colaborador na data: o último dia de um período com o
     * ponto fechado, ou o dia da rescisão. A sobra é paga (P); a negativa
     * desconta (D) ou passa (S + T). Na rescisão, R zera o banco: a sobra é paga
     * e a negativa perdoada, sem decisão (cl. 24 I).
     */
    public static function fechar(int $codcolaborador, string $data, ?string $negativo): array
    {
        PontoService::autorizaRh();
        $col = static::colaborador($codcolaborador);
        $f = static::ultimoFechamento($codcolaborador);
        if ($f && $f->data >= $data) {
            abort(422, 'O banco já foi fechado em ' . Carbon::parse($f->data)->format('d/m/Y') . '.');
        }

        $rescisao = $col->rescisao && $col->rescisao === $data;
        if ($rescisao) {
            PontoRelatorioService::recusaPendenciasAte($codcolaborador, $data);
        } else {
            $p = DB::selectOne('
                SELECT codperiodo FROM tblperiodo
                WHERE periodofinal::date = :data AND pontofechado IS NOT NULL
            ', ['data' => $data]);
            abort_unless($p, 422, 'O banco fecha no último dia de um período com o ponto fechado, ou no dia da rescisão.');
        }

        $saldo = static::bancos([$codcolaborador], $data)[$codcolaborador]['saldo'];
        $linhas = [];
        if ($rescisao) {
            $linhas[] = ['tipo' => 'R', 'data' => $data, 'minutos' => -$saldo,
                'motivo' => $saldo >= 0 ? 'Sobra paga na rescisão' : 'Saldo negativo perdoado na rescisão'];
        } elseif ($saldo >= 0) {
            $linhas[] = ['tipo' => 'P', 'data' => $data, 'minutos' => -$saldo, 'motivo' => 'Sobra paga na folha'];
        } else {
            abort_unless(in_array($negativo, ['D', 'S'], true), 422,
                'O saldo é negativo: desconta na folha ou passa para o banco seguinte?');
            if ($negativo === 'D') {
                $linhas[] = ['tipo' => 'D', 'data' => $data, 'minutos' => -$saldo, 'motivo' => 'Saldo negativo descontado na folha'];
            } else {
                $linhas[] = ['tipo' => 'S', 'data' => $data, 'minutos' => -$saldo, 'motivo' => 'Saldo negativo passado para o banco seguinte'];
                $linhas[] = ['tipo' => 'T', 'data' => Carbon::parse($data)->addDay()->toDateString(), 'minutos' => $saldo,
                    'motivo' => 'Saldo negativo do banco anterior'];
            }
        }
        foreach ($linhas as $l) {
            DB::table('tblbancohoras')->insert($l + [
                'codcolaborador' => $codcolaborador,
                'codusuariocriacao' => Auth::id(),
                'codusuarioalteracao' => Auth::id(),
            ]);
        }
        return ['saldo' => $saldo, 'lancamentos' => $linhas];
    }

    /** Desfaz o último fechamento do banco do colaborador. */
    public static function desfazer(int $codbancohoras): void
    {
        PontoService::autorizaRh();
        $l = DB::selectOne('SELECT * FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $codbancohoras]);
        abort_unless($l, 404, 'Lançamento não encontrado.');
        abort_unless(in_array($l->tipo, static::FECHAMENTOS, true), 422, 'O lançamento não é um fechamento do banco.');
        $f = static::ultimoFechamento((int) $l->codcolaborador);
        abort_unless($f && (int) $f->codbancohoras === (int) $l->codbancohoras, 422,
            'Só se desfaz o último fechamento do banco.');
        DB::delete('DELETE FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $codbancohoras]);
        if ($l->tipo === 'S') {
            DB::delete("DELETE FROM tblbancohoras WHERE codcolaborador = :col AND tipo = 'T' AND data = :data", [
                'col' => $l->codcolaborador,
                'data' => Carbon::parse($l->data)->addDay()->toDateString(),
            ]);
        }
    }
}
