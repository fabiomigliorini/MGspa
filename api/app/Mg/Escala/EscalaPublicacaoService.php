<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mg\Escala\EscalaService as E;

/**
 * Publicação da semana e ciente do colaborador (doc-10).
 *
 * Publicar pede o ciente de todos da semana. Alterar o dia depois não grava
 * histórico nem pede ciente (TASK-339): o colaborador vê a escala ao vivo, e a
 * escala assinada vira documento (TASK-341).
 */
class EscalaPublicacaoService
{
    public static function publicar(EscalaSemana $semana): EscalaSemana
    {
        E::autorizaEditar((int) $semana->codunidadenegocio);
        if ($semana->status === 'P') {
            throw new \Exception('A semana já está publicada.');
        }
        $cods = $semana->PontoDiaS()->distinct()->pluck('codcolaborador')->all();
        if (empty($cods)) {
            throw new \Exception('A semana não tem escala: monte o rascunho antes de publicar.');
        }
        $semana->status = 'P';
        $semana->publicacao = Carbon::now();
        $semana->codusuariopublicacao = Auth::user()->codusuario ?? null;
        $semana->save();

        $descricao = 'Semana de ' . static::periodo($semana) . ' publicada em ' . Carbon::now()->format('d/m');
        foreach ($cods as $codcolaborador) {
            static::pedirCiente($semana, (int) $codcolaborador, $descricao);
        }
        return $semana->fresh();
    }

    /** Publica as semanas em rascunho do mês, numa unidade. */
    public static function publicarMes(int $codunidadenegocio, int $codperiodo): int
    {
        E::autorizaEditar($codunidadenegocio);
        $p = E::periodo($codperiodo);
        $segundas = array_map(fn($s) => $s->toDateString(), E::semanasDoPeriodo($p->inicio, $p->fim));
        $publicadas = 0;
        $semanas = EscalaSemana::where('codunidadenegocio', $codunidadenegocio)
            ->whereIn('inicio', $segundas)
            ->where('status', 'R')
            ->orderBy('inicio')
            ->get();
        foreach ($semanas as $semana) {
            if (!$semana->PontoDiaS()->exists()) {
                continue;
            }
            static::publicar($semana);
            $publicadas++;
        }
        return $publicadas;
    }

    public static function periodo(EscalaSemana $semana): string
    {
        $ini = Carbon::parse($semana->inicio);
        $fim = $ini->copy()->addDays(6);
        return $ini->month === $fim->month
            ? $ini->format('d') . ' a ' . $fim->format('d/m')
            : $ini->format('d/m') . ' a ' . $fim->format('d/m');
    }

    public static function pedirCiente(EscalaSemana $semana, int $codcolaborador, string $descricao): EscalaCiente
    {
        $ciente = EscalaCiente::where('codescalasemana', $semana->codescalasemana)
            ->where('codcolaborador', $codcolaborador)
            ->whereNull('assinado')
            ->first();
        if ($ciente) {
            $ciente->descricao = trim($ciente->descricao . "\n" . $descricao);
        } else {
            $ciente = new EscalaCiente([
                'codescalasemana' => $semana->codescalasemana,
                'codcolaborador' => $codcolaborador,
                'descricao' => $descricao,
            ]);
        }
        $ciente->save();
        return $ciente;
    }
}
