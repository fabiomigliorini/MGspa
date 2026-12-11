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
 *   que folgou na semana anterior (a fila continua, inclusive as trocas). Quem
 *   não folgou num dia do grupo na semana anterior (entrou, voltou de férias)
 *   vai para o dia com menos gente.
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
        // quem já está escalado nesta semana por outra unidade fica de fora
        $jaGravados = E::diasGravados($cods, $ini, $fim);
        $sabado = $ini->copy()->addDays(5)->toDateString();
        $abreSabado = E::abre($unidade, $sabado, $aberturas);

        $folgaDoRodizio = $abreSabado ? static::rodizio($cols, $ini, $afast) : [];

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
                    $horario = $dow === 6
                        ? ($c->horario['sabado'] ?: $c->horario['semana'])
                        : $c->horario['semana'];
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
     * Monta as semanas do mês que ainda não têm escala, nas unidades que o
     * usuário altera, da semana de $inicio em diante. As anteriores ficam como estão.
     */
    public static function montarMes(int $ano, int $mes, string $inicio): int
    {
        $montadas = 0;
        foreach (E::semanasDoMes($ano, $mes) as $segunda) {
            if ($segunda->copy()->addDays(6)->toDateString() < $inicio) {
                continue;
            }
            foreach (E::unidades() as $u) {
                if (!E::podeEditar((int) $u->codunidadenegocio)) {
                    continue;
                }
                $semana = EscalaSemana::where('codunidadenegocio', $u->codunidadenegocio)
                    ->where('inicio', $segunda->toDateString())
                    ->first();
                if ($semana && $semana->EscalaDiaS()->exists()) {
                    continue;
                }
                $cols = E::colaboradores($segunda, $segunda->copy()->addDays(6), (int) $u->codunidadenegocio);
                if (empty($cols)) {
                    continue;
                }
                static::montarSemana((int) $u->codunidadenegocio, $segunda->toDateString());
                $montadas++;
            }
        }
        return $montadas;
    }

    /**
     * Folga de dia útil de cada colaborador em grupo, pela fila:
     * [codcolaborador => 'Y-m-d'].
     */
    public static function rodizio(array $cols, Carbon $ini, array $afast): array
    {
        $grupos = [];
        foreach ($cols as $c) {
            if ($c->codescalagrupo && !empty($c->grupodias)) {
                $grupos[$c->codescalagrupo]['dias'] = array_values(array_map('intval', $c->grupodias));
                $grupos[$c->codescalagrupo]['cols'][] = $c;
            }
        }
        if (empty($grupos)) {
            return [];
        }

        $cods = array_map(fn($c) => $c->codcolaborador, $cols);
        $anterior = E::diasGravados($cods, $ini->copy()->subWeek(), $ini->copy()->subDay());

        $ret = [];
        foreach ($grupos as $g) {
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
