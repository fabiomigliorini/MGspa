<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Mg\Escala\EscalaService as E;

/**
 * "Montar rascunho" (doc-10): só segue a fila de cada grupo de rodízio.
 *
 * - Domingo é folga.
 * - Unidade que não abre no sábado (sem abertura especial): sábado é folga de
 *   todos e não tem rodízio na semana.
 * - Grupo de rodízio: cada um folga no dia do grupo que vem depois do dia em
 *   que folgou na semana anterior (a fila continua, inclusive as trocas). A
 *   semana anterior é a última em que o grupo teve rodízio: a de sábado fechado
 *   não conta. Quem não folgou num dia do grupo nessa semana (entrou, voltou de
 *   férias) vai para o dia com menos gente. Os dias ficam com a mesma
 *   quantidade de gente (mais gente que dias = dia com dois): dois que caíram no
 *   mesmo dia se separam.
 * - Feriado: folga se for o dia do rodízio da pessoa; senão "feriado".
 * - Afastado ou fora do contrato: o dia não entra na escala.
 * - Quem não está em grupo fica sem a folga do dia útil (o gerente põe à mão).
 * Furo de cobertura não é resolvido: só aparece destacado na tela.
 */
class EscalaMontagemService
{
    public static function montarSemana(int $codunidadenegocio, string $inicio, bool $refazer = false): EscalaSemana
    {
        E::autorizaEditar($codunidadenegocio);
        $ini = E::segunda($inicio);
        $fim = $ini->copy()->addDays(6);

        $semana = EscalaSemana::firstOrNew([
            'codunidadenegocio' => $codunidadenegocio,
            'inicio' => $ini->toDateString(),
        ]);
        if ($semana->exists && $semana->status === 'P') {
            throw new \Exception('A semana já foi publicada: altere os dias um a um, com o motivo.');
        }
        if ($semana->exists && $semana->EscalaDiaS()->exists()) {
            if (!$refazer) {
                throw new \Exception('A semana já tem escala. Confirme para montar de novo do zero.');
            }
            $semana->EscalaDiaS()->delete();
        }
        if (!$semana->exists) {
            $semana->status = 'R';
            $semana->save();
        }

        $unidade = collect(E::unidades())->firstWhere('codunidadenegocio', $codunidadenegocio);
        $cols = E::colaboradores($ini, $fim, $codunidadenegocio);
        $cods = array_map(fn($c) => $c->codcolaborador, $cols);
        $afast = E::afastamentos($cods, $ini, $fim);
        $feriados = E::feriados($ini, $fim);
        $aberturas = E::aberturas($ini, $fim);
        // quem mudou para esta unidade no RH depois de a escala da unidade antiga ser montada:
        // o rascunho de lá solta a pessoa, e ela é montada aqui
        if ($cods) {
            EscalaDia::whereIn('codcolaborador', $cods)
                ->whereBetween('data', [$ini->toDateString(), $fim->toDateString()])
                ->whereHas('EscalaSemana', fn($q) => $q
                    ->where('status', 'R')
                    ->where('codunidadenegocio', '<>', $codunidadenegocio))
                ->delete();
        }
        // quem já está escalado nesta semana numa semana publicada de outra unidade fica de fora
        // (lá se altera dia a dia)
        $jaGravados = E::diasGravados($cods, $ini, $fim);
        $sabado = $ini->copy()->addDays(5)->toDateString();
        $abreSabado = E::abre($unidade, $sabado, $aberturas);

        $folgaDoRodizio = $abreSabado ? static::rodizio(static::colsDosGrupos($cols, $ini, $fim), $ini, $afast) : [];

        foreach ($cols as $c) {
            if (!empty($jaGravados[$c->codcolaborador])) {
                continue;
            }
            $af = $afast[$c->codcolaborador] ?? [];
            for ($d = 0; $d < 7; $d++) {
                $data = $ini->copy()->addDays($d)->toDateString();
                if (!E::ativo($c, $af, $data)) {
                    continue;
                }
                $dow = $d + 1;
                $horario = null;
                if ($dow === 7) {
                    $tipo = 'F';
                } elseif ($dow === 6 && !$abreSabado) {
                    $tipo = 'F';
                } elseif (($folgaDoRodizio[$c->codcolaborador] ?? null) === $data) {
                    $tipo = 'F';
                } elseif (isset($feriados[$data])) {
                    $tipo = 'H';
                } else {
                    $tipo = 'T';
                    $horario = $c->horario[$dow] ?? [];
                }
                $dia = new EscalaDia([
                    'codescalasemana' => $semana->codescalasemana,
                    'codcolaborador' => $c->codcolaborador,
                    'data' => $data,
                    'tipo' => $tipo,
                    'codunidadenegocio' => $codunidadenegocio,
                    'codsetor' => $c->codsetor,
                    'horario' => $horario ?: null,
                ]);
                $dia->save();
            }
        }

        return $semana->fresh();
    }

    /**
     * Monta o rascunho do mês numa unidade, da semana de $inicio em diante: a
     * semana sem escala é montada e a em rascunho é montada de novo do zero. A
     * publicada e as anteriores a $inicio ficam como estão.
     */
    public static function montarMes(int $codunidadenegocio, int $ano, int $mes, string $inicio): int
    {
        E::autorizaEditar($codunidadenegocio);
        $montadas = 0;
        foreach (E::semanasDoMes($ano, $mes) as $segunda) {
            if ($segunda->copy()->addDays(6)->toDateString() < $inicio) {
                continue;
            }
            $semana = EscalaSemana::where('codunidadenegocio', $codunidadenegocio)
                ->where('inicio', $segunda->toDateString())
                ->first();
            if ($semana && $semana->status === 'P') {
                continue;
            }
            $cols = E::colaboradores($segunda, $segunda->copy()->addDays(6), $codunidadenegocio);
            if (empty($cols)) {
                continue;
            }
            static::montarSemana($codunidadenegocio, $segunda->toDateString(), true);
            $montadas++;
        }
        return $montadas;
    }

    /**
     * Apaga o rascunho de uma semana de uma unidade: a semana e os dias dela. A
     * publicada não se apaga (altera-se dia a dia, com o motivo).
     */
    public static function excluirSemana(EscalaSemana $semana): void
    {
        E::autorizaEditar((int) $semana->codunidadenegocio);
        if ($semana->status === 'P') {
            throw new \Exception('A semana já foi publicada: altere os dias um a um, com o motivo.');
        }
        $semana->EscalaDiaS()->delete();
        $semana->delete();
    }

    /**
     * Apaga o rascunho do mês numa unidade, da primeira semana da tela até a
     * semana de $ate. A publicada e as seguintes ficam como estão.
     */
    public static function excluirMes(int $codunidadenegocio, int $ano, int $mes, string $ate): int
    {
        E::autorizaEditar($codunidadenegocio);
        $ultima = E::segunda($ate)->toDateString();
        $segundas = array_filter(
            array_map(fn($s) => $s->toDateString(), E::semanasDoMes($ano, $mes)),
            fn($s) => $s <= $ultima
        );
        $semanas = EscalaSemana::where('codunidadenegocio', $codunidadenegocio)
            ->whereIn('inicio', $segundas)
            ->where('status', 'R')
            ->get();
        foreach ($semanas as $semana) {
            static::excluirSemana($semana);
        }
        return $semanas->count();
    }

    /**
     * Os colaboradores dos grupos de rodízio de $cols, de qualquer unidade e
     * setor: a fila de um grupo conta todos, para dar o mesmo resultado na
     * montagem de cada unidade.
     */
    public static function colsDosGrupos(array $cols, Carbon $ini, Carbon $fim): array
    {
        $grupos = array_filter(array_unique(array_map(fn($c) => $c->codescalagrupo, $cols)));
        if (empty($grupos)) {
            return [];
        }
        return array_values(array_filter(
            E::colaboradores($ini, $fim),
            fn($c) => in_array($c->codescalagrupo, $grupos, true)
        ));
    }

    /**
     * Folga de dia útil de cada colaborador em grupo, pela fila:
     * [codcolaborador => 'Y-m-d']. $cols traz o grupo inteiro (colsDosGrupos),
     * senão a fila sai diferente em cada unidade.
     */
    public static function rodizio(array $cols, Carbon $ini, array $afast): array
    {
        $grupos = [];
        foreach ($cols as $c) {
            if ($c->codescalagrupo && !empty($c->grupodias)) {
                $grupos[$c->codescalagrupo]['dias'] = array_values(array_map('intval', $c->grupodias));
                // o sábado fechado que suspende o rodízio é o da unidade do setor do grupo
                $grupos[$c->codescalagrupo]['codunidadenegocio'] = $c->grupounidade ?? $c->codunidadenegocio;
                $grupos[$c->codescalagrupo]['cols'][] = $c;
            }
        }
        if (empty($grupos)) {
            return [];
        }

        $unidades = collect(E::unidades())->keyBy('codunidadenegocio');
        $limite = $ini->copy()->subWeeks(52);
        $aberturas = E::aberturas($limite, $ini);

        $ret = [];
        foreach ($grupos as $g) {
            // semana de sábado fechado é folga de todos no sábado, sem rodízio: a
            // fila continua da última semana em que a unidade abriu no sábado
            $unidade = $unidades[$g['codunidadenegocio']] ?? null;
            $ref = $ini->copy()->subWeek();
            while ($unidade && $ref > $limite
                && !E::abre($unidade, $ref->copy()->addDays(5)->toDateString(), $aberturas)) {
                $ref->subWeek();
            }
            $cods = array_map(fn($c) => $c->codcolaborador, $g['cols']);
            $anterior = E::diasGravados($cods, $ref, $ref->copy()->addDays(6));

            $dias = $g['dias'];
            $k = count($dias);
            $qtd = array_fill(0, $k, 0);
            $semPosicao = [];
            $posicao = [];
            foreach ($g['cols'] as $c) {
                $ultima = null;
                foreach ($anterior[$c->codcolaborador] ?? [] as $data => $dia) {
                    if ($dia->tipo !== 'F') {
                        continue;
                    }
                    $idx = array_search(Carbon::parse($data)->dayOfWeekIso, $dias, true);
                    if ($idx !== false && ($ultima === null || $idx > $ultima)) {
                        $ultima = $idx;
                    }
                }
                if ($ultima === null) {
                    $semPosicao[] = $c;
                    continue;
                }
                $p = ($ultima + 1) % $k;
                $posicao[$c->codcolaborador] = $p;
                $qtd[$p]++;
            }
            // fim da fila: o dia com menos gente
            foreach ($semPosicao as $c) {
                $p = array_keys($qtd, min($qtd))[0];
                $posicao[$c->codcolaborador] = $p;
                $qtd[$p]++;
            }
            // mesma quantidade de gente em cada dia: quem folgou no mesmo dia que
            // outro na semana anterior e caiu num dia cheio vai para o mais vazio
            while (max($qtd) - min($qtd) > 1) {
                $de = array_keys($qtd, max($qtd))[0];
                $para = array_keys($qtd, min($qtd))[0];
                $noDia = array_keys($posicao, $de, true);
                $posicao[end($noDia)] = $para;
                $qtd[$de]--;
                $qtd[$para]++;
            }
            foreach ($posicao as $codcolaborador => $p) {
                $data = $ini->copy()->addDays($dias[$p] - 1)->toDateString();
                $col = collect($g['cols'])->firstWhere('codcolaborador', $codcolaborador);
                if (E::ativo($col, $afast[$codcolaborador] ?? [], $data)) {
                    $ret[$codcolaborador] = $data;
                }
            }
        }
        return $ret;
    }
}
