<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Banco de horas por semestre (TASK-312): 26/12 a 25/06 e 26/06 a 25/12. O saldo
 * é a soma do banco de cada dia (apurado na hora; gravado, no mês fechado) e dos
 * lançamentos que não vêm do dia (tblbancohoras): I saldo inicial (RH), D
 * descontado na folha e S passado para o semestre seguinte. No fim do semestre a
 * sobra positiva vai à folha com 60% e o banco zera; a negativa o gerente ou o RH
 * decide: desconta (D, no último dia) ou passa (S, no primeiro dia do seguinte).
 */
class PontoBancoService
{
    const TIPOS = [
        'I' => 'Saldo inicial',
        'D' => 'Descontado na folha',
        'S' => 'Passado do semestre anterior',
    ];

    /**
     * O banco no semestre de $ate, até $ate, por colaborador:
     * [cod => ['inicio', 'fim', 'dias', 'lancamentos', 'saldo', 'fimsemestre', 'pagar', 'decisao']]
     */
    public static function semestre(array $codcolaboradores, string $ate): array
    {
        $codcolaboradores = array_values(array_unique(array_map('intval', $codcolaboradores)));
        if (!$codcolaboradores) {
            return [];
        }
        [$sIni, $sFim] = PontoService::semestre($ate);
        $ateC = Carbon::parse($ate)->startOfDay();
        $proximo = $sFim->copy()->addDay()->toDateString();
        $in = implode(',', $codcolaboradores);

        // o dia gravado no fechamento vale mais que o apurado na hora
        $gravados = [];
        foreach (DB::select("
            SELECT d.codcolaborador, d.data, d.banco
            FROM tblpontodia d
            JOIN tblpontomes m ON m.codpontomes = d.codpontomes
            WHERE m.fechado IS NOT NULL AND d.codcolaborador IN ({$in})
              AND d.data BETWEEN :ini AND :ate
        ", ['ini' => $sIni->toDateString(), 'ate' => $ateC->toDateString()]) as $l) {
            $gravados[(int) $l->codcolaborador][$l->data] = (int) $l->banco;
        }

        $lancamentos = [];
        foreach (DB::select("
            SELECT b.*, u.usuario
            FROM tblbancohoras b
            LEFT JOIN tblusuario u ON u.codusuario = b.codusuariocriacao
            WHERE b.codcolaborador IN ({$in}) AND b.data BETWEEN :ini AND :prox
            ORDER BY b.data, b.codbancohoras
        ", ['ini' => $sIni->toDateString(), 'prox' => $proximo]) as $l) {
            $lancamentos[(int) $l->codcolaborador][] = $l;
        }

        $ctxs = PontoService::contexto($codcolaboradores, $sIni, $ateC);
        $ret = [];
        foreach ($codcolaboradores as $cod) {
            $ctx = $ctxs[$cod] ?? null;
            if (!$ctx) {
                continue;
            }
            $dias = 0;
            foreach (PontoApuracaoService::apurar($ctx, $sIni, $ateC)['dias'] as $d) {
                $dias += $gravados[$cod][$d['data']] ?? (int) $d['banco'];
            }
            $lanc = 0;
            $decisao = null;
            $lista = [];
            foreach ($lancamentos[$cod] ?? [] as $l) {
                // a decisão do fim deste semestre: D no último dia ou S no primeiro do seguinte
                if (($l->tipo === 'D' && $l->data === $sFim->toDateString()) || ($l->tipo === 'S' && $l->data === $proximo)) {
                    $decisao = $l;
                }
                if ($l->data > $ateC->toDateString()) {
                    continue;
                }
                $lanc += (int) $l->minutos;
                $lista[] = static::lancamento($l);
            }
            $saldo = $dias + $lanc;
            $fimSemestre = $ateC->toDateString() === $sFim->toDateString();
            // o saldo negativo só se decide depois que o semestre acaba
            $encerrado = $fimSemestre && $sFim->lt(Carbon::today());
            // a decisão cobre o saldo de quando foi tomada: se o saldo mudou depois, decide de novo
            $antes = $saldo - ($fimSemestre && $decisao && $decisao->tipo === 'D' ? (int) $decisao->minutos : 0);
            $desatualizada = $fimSemestre && $decisao
                && (int) $decisao->minutos !== ($decisao->tipo === 'D' ? -$antes : $antes);
            $ret[$cod] = [
                'inicio' => $sIni->toDateString(),
                'fim' => $sFim->toDateString(),
                'dias' => $dias,
                'lancamentos' => $lista,
                'saldo' => $saldo,
                'fimsemestre' => $fimSemestre,
                'encerrado' => $encerrado,
                // no fim do semestre a sobra positiva vai à folha com 60%
                'pagar' => $fimSemestre && $saldo > 0 ? $saldo : 0,
                'decisao' => $decisao ? static::lancamento($decisao) + ['desatualizada' => $desatualizada] : null,
                'pendente' => $encerrado && (($antes < 0 && !$decisao) || $desatualizada),
            ];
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

    // ------------------------------------------------------------------
    // Saldo inicial (RH)
    // ------------------------------------------------------------------

    public static function lancarInicial(int $codcolaborador, string $data, int $minutos, string $motivo): object
    {
        PontoService::autorizaRh();
        PontoService::recusaMesFechado($data);
        abort_if($minutos === 0, 422, 'O saldo inicial não pode ser zero.');
        $cod = DB::table('tblbancohoras')->insertGetId([
            'codcolaborador' => $codcolaborador,
            'data' => $data,
            'tipo' => 'I',
            'minutos' => $minutos,
            'motivo' => trim($motivo),
            'codusuariocriacao' => Auth::id(),
            'codusuarioalteracao' => Auth::id(),
        ], 'codbancohoras');
        return DB::selectOne('SELECT * FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $cod]);
    }

    public static function excluirInicial(int $codbancohoras): void
    {
        PontoService::autorizaRh();
        $l = DB::selectOne('SELECT * FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $codbancohoras]);
        abort_unless($l, 404, 'Lançamento não encontrado.');
        abort_unless($l->tipo === 'I', 422, 'Daqui só se exclui o saldo inicial.');
        PontoService::recusaMesFechado($l->data);
        DB::delete('DELETE FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $codbancohoras]);
    }

    // ------------------------------------------------------------------
    // Saldo negativo no fim do semestre (gerente ou RH)
    // ------------------------------------------------------------------

    /** D desconta na folha; S passa para o semestre seguinte. $fim = o último dia do semestre. */
    public static function decidirNegativo(int $codcolaborador, string $fim, string $decisao): object
    {
        [, $sFim] = PontoService::semestre($fim);
        abort_unless($sFim->toDateString() === $fim, 422, 'O semestre termina em 25/06 ou 25/12.');
        abort_unless($sFim->lt(Carbon::today()), 422, 'O semestre do banco vai até ' . $sFim->format('d/m/Y')
            . ': o saldo negativo se decide depois.');
        PontoService::autorizaAjustar($codcolaborador, $fim);
        PontoService::recusaMesFechado($fim);
        $b = static::semestre([$codcolaborador], $fim)[$codcolaborador] ?? null;
        abort_unless($b, 404, 'Colaborador não encontrado.');
        abort_if((bool) $b['decisao'], 422, 'O saldo deste semestre já foi decidido. Desfaça antes.');
        abort_unless($b['saldo'] < 0, 422, 'O saldo do semestre não é negativo.');

        $cod = DB::table('tblbancohoras')->insertGetId([
            'codcolaborador' => $codcolaborador,
            'data' => $decisao === 'D' ? $fim : $sFim->copy()->addDay()->toDateString(),
            'tipo' => $decisao,
            // D zera o banco no último dia; S leva o negativo para o primeiro dia do seguinte
            'minutos' => $decisao === 'D' ? -$b['saldo'] : $b['saldo'],
            'motivo' => $decisao === 'D' ? 'Saldo negativo do semestre descontado na folha'
                : 'Saldo negativo do semestre anterior',
            'codusuariocriacao' => Auth::id(),
            'codusuarioalteracao' => Auth::id(),
        ], 'codbancohoras');
        return DB::selectOne('SELECT * FROM tblbancohoras WHERE codbancohoras = :cod', ['cod' => $cod]);
    }

    public static function desfazerNegativo(int $codcolaborador, string $fim): void
    {
        [, $sFim] = PontoService::semestre($fim);
        abort_unless($sFim->toDateString() === $fim, 422, 'O semestre termina em 25/06 ou 25/12.');
        PontoService::autorizaAjustar($codcolaborador, $fim);
        PontoService::recusaMesFechado($fim);
        $proximo = $sFim->copy()->addDay()->toDateString();
        PontoService::recusaMesFechado($proximo);
        DB::delete("
            DELETE FROM tblbancohoras
            WHERE codcolaborador = :col
              AND ((tipo = 'D' AND data = :fim) OR (tipo = 'S' AND data = :prox))
        ", ['col' => $codcolaborador, 'fim' => $fim, 'prox' => $proximo]);
    }
}
