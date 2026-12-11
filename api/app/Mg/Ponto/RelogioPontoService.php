<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Usuario\Autorizador;

/**
 * Relógios de ponto e batidas importadas (TASK-307, fase 4 do doc-10).
 * Importação mínima: baixa o AFD do relógio, grava as batidas (tipo 3) sem
 * duplicar o NSR e mostra o dia cruzado com o colaborador (pelo PIS) e a escala.
 */
class RelogioPontoService
{
    /** modelo => nome. Cada modelo tem o seu driver em driver(). */
    const MODELOS = [
        'henry_superfacil' => 'Henry SuperFácil',
    ];

    public static function autoriza(): void
    {
        Autorizador::autoriza(['Recursos Humanos']);
    }

    public static function driver(RelogioPonto $relogio)
    {
        return match ($relogio->modelo) {
            'henry_superfacil' => new HenrySuperFacil($relogio),
            default => throw new Exception("O modelo {$relogio->modelo} não tem driver."),
        };
    }

    // ------------------------------------------------------------------
    // Importação
    // ------------------------------------------------------------------

    /**
     * Baixa do relógio as batidas de $desde (00:00) até agora. Fica fora da
     * transação: a conversa com o relógio pode levar minutos.
     */
    public static function baixar(RelogioPonto $relogio, string $desde): array
    {
        if ($relogio->inativo) {
            throw new Exception('Relógio inativo.');
        }
        $ini = Carbon::parse($desde)->startOfDay();
        $agora = Carbon::now();
        if ($ini->gt($agora)) {
            throw new Exception('A data de início está no futuro.');
        }
        return static::batidasDoAfd(static::driver($relogio)->baixar($ini, $agora));
    }

    /**
     * Registros de marcação de ponto (tipo 3) do AFD da Portaria 1510:
     * NSR (9), tipo "3", DDMMAAAA, HHMM, PIS (12) = 34 caracteres.
     * Os outros tipos (cabeçalho, ajuste do relógio, cadastro de empregado) ficam de fora.
     */
    public static function batidasDoAfd(string $afd): array
    {
        $ret = [];
        foreach (preg_split('/\r\n|\n|\r/', $afd) as $linha) {
            if (!preg_match('/^(\d{9})3(\d{2})(\d{2})(\d{4})(\d{2})(\d{2})(\d{12})$/', trim($linha), $m)) {
                continue;
            }
            [, $nsr, $dia, $mes, $ano, $hora, $minuto, $pis] = $m;
            if (!checkdate((int) $mes, (int) $dia, (int) $ano) || $hora > 23 || $minuto > 59) {
                continue;
            }
            $ret[] = [
                'nsr' => (int) $nsr,
                'batida' => "{$ano}-{$mes}-{$dia} {$hora}:{$minuto}:00",
                'pis' => $pis,
            ];
        }
        return $ret;
    }

    /**
     * Grava as batidas baixadas e marca a leitura. Importar de novo o mesmo
     * período não duplica: o NSR é único no relógio.
     */
    public static function gravar(RelogioPonto $relogio, array $batidas): array
    {
        $codusuario = Auth::user()->codusuario ?? null;
        $novas = 0;
        foreach (array_chunk($batidas, 500) as $lote) {
            $valores = [];
            $params = [];
            foreach ($lote as $b) {
                $valores[] = '(?, ?, ?, ?, ?)';
                array_push($params, $relogio->codrelogioponto, $b['nsr'], $b['batida'], $b['pis'], $codusuario);
            }
            $novas += DB::affectingStatement('
                INSERT INTO tblbatida (codrelogioponto, nsr, batida, pis, codusuariocriacao)
                VALUES ' . implode(', ', $valores) . '
                ON CONFLICT (codrelogioponto, nsr) DO NOTHING
            ', $params);
        }

        $relogio->ultimaleitura = Carbon::now();
        $relogio->save();

        return [
            'lidas' => count($batidas),
            'novas' => $novas,
            'ultimaleitura' => $relogio->ultimaleitura->format('Y-m-d H:i:s'),
        ];
    }

    // ------------------------------------------------------------------
    // O dia
    // ------------------------------------------------------------------

    /**
     * As batidas do dia em cada relógio ativo, por pessoa. O colaborador sai do
     * PIS (tblpessoa.pispasep) e a escala do dia vem ao lado, para conferir a folga.
     */
    public static function dia(string $data): array
    {
        $c0 = Carbon::parse($data)->startOfDay();
        $data = $c0->toDateString();

        $relogios = RelogioPonto::ativo()
            ->with('UnidadeNegocio')
            ->get()
            ->sortBy(fn($r) => [$r->UnidadeNegocio->descricao ?? '', $r->relogioponto])
            ->values();

        $linhas = DB::select("
            WITH b AS (
                SELECT b.codrelogioponto, b.pis,
                    json_agg(to_char(b.batida, 'HH24:MI') ORDER BY b.batida) AS horas
                FROM tblbatida b
                WHERE b.batida >= :ini AND b.batida < :fim
                GROUP BY b.codrelogioponto, b.pis
            )
            SELECT b.codrelogioponto, b.pis, b.horas,
                pe.codpessoa, pe.pessoa, pe.codcolaborador,
                d.codescaladia, d.tipo, d.confirmada
            FROM b
            LEFT JOIN LATERAL (
                SELECT p.codpessoa, p.pessoa, c.codcolaborador
                FROM tblpessoa p
                LEFT JOIN tblcolaborador c ON c.codpessoa = p.codpessoa
                    AND c.contratacao <= :data
                    AND (c.rescisao IS NULL OR c.rescisao >= :data)
                WHERE p.pispasep = b.pis
                ORDER BY c.codcolaborador IS NULL, c.contratacao DESC, p.codpessoa
                LIMIT 1
            ) pe ON true
            LEFT JOIN tblescaladia d ON d.codcolaborador = pe.codcolaborador AND d.data = :data
            ORDER BY pe.pessoa NULLS LAST, b.pis
        ", [
            'ini' => $data,
            'fim' => $c0->copy()->addDay()->toDateString(),
            'data' => $data,
        ]);

        $porRelogio = [];
        $resumo = ['pessoas' => 0, 'batidas' => 0, 'semcolaborador' => 0, 'folgacombatida' => 0];
        foreach ($linhas as $l) {
            $horas = json_decode($l->horas, true);
            $folgaComBatida = $l->tipo === 'F';
            $porRelogio[$l->codrelogioponto][] = [
                'pis' => $l->pis,
                'codpessoa' => $l->codpessoa ? (int) $l->codpessoa : null,
                'pessoa' => $l->pessoa,
                'codcolaborador' => $l->codcolaborador ? (int) $l->codcolaborador : null,
                'horas' => $horas,
                'escala' => $l->codescaladia ? [
                    'codescaladia' => (int) $l->codescaladia,
                    'tipo' => $l->tipo,
                    'confirmada' => $l->confirmada,
                ] : null,
                'folgacombatida' => $folgaComBatida,
            ];
            $resumo['pessoas']++;
            $resumo['batidas'] += count($horas);
            $resumo['semcolaborador'] += $l->codcolaborador ? 0 : 1;
            $resumo['folgacombatida'] += $folgaComBatida ? 1 : 0;
        }

        return [
            'data' => $data,
            'resumo' => $resumo,
            'relogios' => $relogios->map(fn($r) => [
                'relogio' => (new RelogioPontoResource($r))->resolve(),
                'pessoas' => $porRelogio[$r->codrelogioponto] ?? [],
            ])->all(),
        ];
    }
}
