<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Mg\Escala\EscalaService as E;

/**
 * Publicação da semana e ciente do colaborador (doc-10).
 *
 * Publicar pede o ciente de todos da semana. Alterar um dia de semana publicada
 * grava a alteração (antes, depois, motivo) e pede ciente só de quem mudou: se
 * já tem um ciente pendente da mesma semana, a mudança entra nele.
 */
class EscalaPublicacaoService
{
    public static function publicar(EscalaSemana $semana): EscalaSemana
    {
        E::autorizaEditar((int) $semana->codunidadenegocio);
        if ($semana->status === 'P') {
            throw new \Exception('A semana já está publicada.');
        }
        $cods = $semana->EscalaDiaS()->distinct()->pluck('codcolaborador')->all();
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
            if (!$semana->EscalaDiaS()->exists()) {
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

    /**
     * Grava a alteração de um dia. Na semana publicada, pede o ciente. A troca
     * de folga é gravada sempre (quem autorizou e quando), mesmo no rascunho.
     */
    public static function registrarAlteracao(EscalaDia $dia, ?array $antes, array $depois, string $motivo, ?int $codcolaboradortroca = null): void
    {
        $semana = $dia->EscalaSemana;
        if ($semana->status !== 'P' && !$codcolaboradortroca) {
            return;
        }
        (new EscalaAlteracao([
            'codescaladia' => $dia->codescaladia,
            'antes' => $antes,
            'depois' => $depois,
            'motivo' => $motivo,
            'codcolaboradortroca' => $codcolaboradortroca,
        ]))->save();

        if ($semana->status === 'P') {
            static::pedirCiente($semana, (int) $dia->codcolaborador, static::descreve($dia->data, $antes, $depois));
        }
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

    /** "Segunda 14/12: trabalha, 08:00–12:00 e 13:30–17:54 (antes: folga)" */
    public static function descreve($data, ?array $antes, array $depois): string
    {
        $nomes = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'];
        $c = Carbon::parse($data);
        $txt = $nomes[$c->dayOfWeekIso] . ' ' . $c->format('d/m') . ': ' . static::situacao($depois);
        if ($antes) {
            $txt .= ' (antes: ' . static::situacao($antes) . ')';
        }
        return $txt;
    }

    public static function situacao(array $dia): string
    {
        if (($dia['tipo'] ?? null) === 'F') {
            return 'folga';
        }
        if (($dia['tipo'] ?? null) === 'H') {
            return 'feriado';
        }
        $trechos = array_map(fn($t) => $t[0] . '–' . $t[1], $dia['horario'] ?? []);
        $txt = 'trabalha';
        if ($trechos) {
            $ultimo = array_pop($trechos);
            $txt .= ', ' . ($trechos ? implode(', ', $trechos) . ' e ' : '') . $ultimo;
        }
        if (!empty($dia['onde'])) {
            $txt .= ' ' . $dia['onde'];
        }
        return $txt;
    }
}
