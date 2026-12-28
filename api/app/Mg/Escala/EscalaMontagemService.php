<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Ponto\PontoDia;
use Mg\Ponto\PontoDiaService;
use Mg\Ponto\PontoService;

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
        if ($semana->exists && $semana->PontoDiaS()->exists()) {
            if (!$refazer) {
                throw new \Exception('A semana já tem escala. Confirme para montar de novo do zero.');
            }
            static::apagarDias($semana->codescalasemana);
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
            static::apagarDias(null, $cods, $ini->toDateString(), $fim->toDateString(), $codunidadenegocio);
        }
        // quem já está escalado nesta semana numa semana publicada de outra unidade fica de fora
        // (lá se altera dia a dia); o dia que ficou (com batida ou corrigido pelo RH) também fica
        $jaGravados = E::diasGravados($cods, $ini, $fim);
        $sabado = $ini->copy()->addDays(5)->toDateString();
        $abreSabado = E::abre($unidade, $sabado, $aberturas);

        // o grupo pode ter gente de outra unidade (TASK-314): os afastamentos dela também contam
        $colsGrupos = static::colsDosGrupos($cols, $ini, $fim);
        $deFora = array_diff(array_map(fn($c) => $c->codcolaborador, $colsGrupos), $cods);
        $afastGrupos = $afast + E::afastamentos(array_values($deFora), $ini, $fim);
        $folgaDoRodizio = $abreSabado ? static::rodizio($colsGrupos, $ini, $afastGrupos) : [];

        foreach ($cols as $c) {
            $outraSemana = array_filter(
                $jaGravados[$c->codcolaborador] ?? [],
                fn($d) => $d->codescalasemana !== null && $d->codescalasemana !== (int) $semana->codescalasemana
            );
            if ($outraSemana) {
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
                // o ponto fechado não ganha dia (TASK-379)
                if (isset($jaGravados[$c->codcolaborador][$data])
                    || PontoService::diaFechado((int) $c->codcolaborador, $data)) {
                    continue;
                }
                $dia = new PontoDia([
                    'codescalasemana' => $semana->codescalasemana,
                    'codcolaborador' => $c->codcolaborador,
                    'data' => $data,
                    'tipo' => $tipo,
                    'carga' => $tipo === 'T' ? (int) round($c->cargasemanal * 60 / 5) : 0,
                ]);
                $dia->save();
                if ($horario) {
                    PontoDiaService::salvarTurnos($dia->codpontodia, $data, $horario, $c->codsetor);
                }
                PontoDiaService::ligarBatidas($data, $data, [$c->codcolaborador]);
            }
        }

        return $semana->fresh();
    }

    /**
     * Monta o rascunho do mês numa unidade, da semana de $inicio em diante: a
     * semana sem escala é montada e a em rascunho é montada de novo do zero. A
     * publicada e as anteriores a $inicio ficam como estão.
     */
    public static function montarMes(int $codunidadenegocio, int $codperiodo, string $inicio): int
    {
        E::autorizaEditar($codunidadenegocio);
        $p = E::periodo($codperiodo);
        $montadas = 0;
        foreach (E::semanasDoPeriodo($p->inicio, $p->fim) as $segunda) {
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
        static::apagarDias($semana->codescalasemana);
        // o dia que ficou (com batida ou corrigido) sai da semana
        DB::update('UPDATE tblpontodia SET codescalasemana = NULL WHERE codescalasemana = :sem',
            ['sem' => $semana->codescalasemana]);
        $semana->delete();
    }

    /**
     * Apaga os dias do rascunho: os da semana, ou os dos colaboradores no rascunho
     * de outra unidade. Fica o dia com batida, o corrigido pelo RH, o do ponto fechado
     * e a folga que compensa um domingo ou feriado trabalhado.
     */
    private static function apagarDias(?int $codescalasemana, array $cods = [], ?string $ini = null,
        ?string $fim = null, ?int $codunidadeFora = null): void
    {
        if ($codescalasemana) {
            $onde = 'd.codescalasemana = :sem';
            $params = ['sem' => $codescalasemana];
        } else {
            $onde = 'd.codcolaborador IN (' . implode(',', array_map('intval', $cods)) . ')
                AND d.data BETWEEN :ini AND :fim
                AND s.status = \'R\' AND s.codunidadenegocio <> :uni';
            $params = ['ini' => $ini, 'fim' => $fim, 'uni' => $codunidadeFora];
        }
        $dias = DB::select("
            SELECT d.codpontodia, d.codcolaborador, d.data, d.correcao IS NOT NULL OR d.codpontodiacompensada IS NOT NULL
                OR EXISTS (SELECT 1 FROM tblbatida b WHERE b.codpontodia = d.codpontodia) AS fica
            FROM tblpontodia d
            JOIN tblescalasemana s ON s.codescalasemana = d.codescalasemana
            WHERE {$onde}
        ", $params);
        $apaga = array_map(fn($d) => (int) $d->codpontodia, array_filter($dias,
            fn($d) => !$d->fica && !PontoService::diaFechado((int) $d->codcolaborador, $d->data)));
        if ($apaga) {
            DB::delete('DELETE FROM tblpontodia WHERE codpontodia IN (' . implode(',', $apaga) . ')');
        }
    }

    /**
     * Apaga o rascunho do mês numa unidade, da primeira semana da tela até a
     * semana de $ate. A publicada e as seguintes ficam como estão.
     */
    public static function excluirMes(int $codunidadenegocio, int $codperiodo, string $ate): int
    {
        E::autorizaEditar($codunidadenegocio);
        $p = E::periodo($codperiodo);
        $ultima = E::segunda($ate)->toDateString();
        $segundas = array_filter(
            array_map(fn($s) => $s->toDateString(), E::semanasDoPeriodo($p->inicio, $p->fim)),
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
     * senão a fila sai diferente em cada unidade. Grupo com número de quantos vêm
     * em algum dia (tblescalagrupo.vem): rodizioComNumero.
     */
    public static function rodizio(array $cols, Carbon $ini, array $afast): array
    {
        $ret = [];
        foreach (static::grupos($cols) as $g) {
            $ret += static::rodizioDoGrupo($g, $ini, $afast)['folgas'];
        }
        return $ret;
    }

    /**
     * O rodízio de um grupo na semana de $ini: ['folgas' => [codcolaborador => 'Y-m-d'],
     * 'ordem' => [codcolaborador...]]. A ordem é a da fila: pelo dia da folga.
     * $cols: só os do grupo.
     */
    public static function filaDoGrupo(array $cols, Carbon $ini, array $afast): array
    {
        $g = static::grupos($cols)[0] ?? null;
        return $g ? static::rodizioDoGrupo($g, $ini, $afast) : ['folgas' => [], 'ordem' => []];
    }

    /** Os grupos de $cols, com os colaboradores na ordem do rodízio. */
    private static function grupos(array $cols): array
    {
        $grupos = [];
        foreach ($cols as $c) {
            if ($c->codescalagrupo && !empty($c->grupodias)) {
                $grupos[$c->codescalagrupo]['dias'] = array_values(array_map('intval', $c->grupodias));
                $grupos[$c->codescalagrupo]['vem'] = $c->grupovem ?? [];
                $grupos[$c->codescalagrupo]['cols'][] = $c;
            }
        }
        foreach ($grupos as &$g) {
            $g['cols'] = static::ordemDoGrupo($g['cols']);
        }
        unset($g);
        return array_values($grupos);
    }

    private static function rodizioDoGrupo(array $g, Carbon $ini, array $afast): array
    {
        // semana de sábado fechado é folga de todos no sábado, sem rodízio. O grupo pode ter gente
        // de mais de uma unidade (TASK-314): a semana sem rodízio é a de sábado fechado em todas
        // elas, e a fila continua da última semana em que alguma abriu no sábado
        $limite = $ini->copy()->subWeeks(52);
        $unidades = collect(E::unidades())->keyBy('codunidadenegocio');
        $aberturas = E::aberturas($limite, $ini->copy()->addDays(5));
        $abre = fn(int $codunidade, Carbon $segunda) => !isset($unidades[$codunidade])
            || E::abre($unidades[$codunidade], $segunda->copy()->addDays(5)->toDateString(), $aberturas);
        $codunidades = array_values(array_unique(array_map(fn($c) => $c->codunidadenegocio, $g['cols'])));
        $fechada = fn(Carbon $segunda) => !array_filter($codunidades, fn($u) => $abre($u, $segunda));

        // se alguma unidade do grupo abre neste sábado, quem é de unidade fechada folga no
        // sábado, fora do rodízio, e os outros revezam entre si
        $foraDaVez = [];
        if (!$fechada($ini)) {
            $foraDaVez = array_values(array_filter($g['cols'], fn($c) => !$abre($c->codunidadenegocio, $ini)));
            $g['cols'] = array_values(array_filter($g['cols'], fn($c) => $abre($c->codunidadenegocio, $ini)));
        }
        $ret = !empty($g['vem'])
            ? static::rodizioComNumero($g, $ini, $afast, $fechada)
            : static::rodizioSemNumero($g, $ini, $afast, $fechada, $limite);
        $sabado = $ini->copy()->addDays(5)->toDateString();
        foreach ($foraDaVez as $c) {
            if (E::ativo($c, $afast[$c->codcolaborador] ?? [], $sabado)) {
                $ret['folgas'][$c->codcolaborador] = $sabado;
                $ret['ordem'][] = $c->codcolaborador;
            }
        }
        return $ret;
    }

    /** Sem número: cada um folga no dia do grupo seguinte ao da última semana com rodízio. */
    private static function rodizioSemNumero(array $g, Carbon $ini, array $afast, \Closure $fechada, Carbon $limite): array
    {
        $ref = $ini->copy()->subWeek();
        while ($ref > $limite && $fechada($ref)) {
            $ref->subWeek();
        }

        $cods = array_map(fn($c) => $c->codcolaborador, $g['cols']);
        $anterior = E::diasGravados($cods, $ref, $ref->copy()->addDays(6));
        $dias = $g['dias'];
        $ultima = [];
        foreach ($g['cols'] as $c) {
            foreach ($anterior[$c->codcolaborador] ?? [] as $data => $dia) {
                if ($dia->tipo !== 'F') {
                    continue;
                }
                $idx = array_search(Carbon::parse($data)->dayOfWeekIso, $dias, true);
                if ($idx !== false && $idx > ($ultima[$c->codcolaborador] ?? -1)) {
                    $ultima[$c->codcolaborador] = $idx;
                }
            }
        }
        $folgas = [];
        foreach (static::posicoes($g['cols'], $ultima, count($dias)) as $codcolaborador => $p) {
            $data = $ini->copy()->addDays($dias[$p] - 1)->toDateString();
            $col = collect($g['cols'])->firstWhere('codcolaborador', $codcolaborador);
            if (E::ativo($col, $afast[$codcolaborador] ?? [], $data)) {
                $folgas[$codcolaborador] = $data;
            }
        }
        $ordem = array_keys($folgas);
        usort($ordem, fn($a, $b) => strcmp($folgas[$a], $folgas[$b]));
        return ['folgas' => $folgas, 'ordem' => $ordem];
    }

    /** Os colaboradores de um grupo na ordem do rodízio (tblescalagrupocolaborador.ordem), e pelo nome. */
    public static function ordemDoGrupo(array $cols): array
    {
        usort($cols, fn($a, $b) => [$a->grupoordem ?? PHP_INT_MAX, $a->pessoa]
            <=> [$b->grupoordem ?? PHP_INT_MAX, $b->pessoa]);
        return $cols;
    }

    /**
     * Posição de cada um nos $k dias do giro: o dia seguinte ao da última folga
     * ($ultima[codcolaborador], índice no giro). Quem não tem posição vai para o
     * dia com menos gente (o fim da fila), na ordem de $cols, e os dias ficam com
     * a mesma quantidade de gente: quem folgou no mesmo dia que outro e caiu num
     * dia cheio vai para o mais vazio. [codcolaborador => índice]
     */
    private static function posicoes(array $cols, array $ultima, int $k): array
    {
        $qtd = array_fill(0, $k, 0);
        $posicao = [];
        $semPosicao = [];
        foreach ($cols as $c) {
            if (!isset($ultima[$c->codcolaborador])) {
                $semPosicao[] = $c;
                continue;
            }
            $p = ($ultima[$c->codcolaborador] + 1) % $k;
            $posicao[$c->codcolaborador] = $p;
            $qtd[$p]++;
        }
        foreach ($semPosicao as $c) {
            $p = array_keys($qtd, min($qtd))[0];
            $posicao[$c->codcolaborador] = $p;
            $qtd[$p]++;
        }
        while (max($qtd) - min($qtd) > 1) {
            $de = array_keys($qtd, max($qtd))[0];
            $para = array_keys($qtd, min($qtd))[0];
            $noDia = array_keys($posicao, $de, true);
            $posicao[end($noDia)] = $para;
            $qtd[$de]--;
            $qtd[$para]++;
        }
        return $posicao;
    }

    /**
     * Rodízio com número (tblescalagrupo.vem = {dia: quantos vêm}, TASK-314). Cada
     * um folga um dia do grupo por semana. No dia com número folgam os ativos menos
     * os que vêm; os dias sem número dividem por igual quem sobra.
     *
     * As vagas da semana (cada dia com número é uma vaga por folga; os dias sem
     * número, juntos, ficam com a sobra) se distribuem de uma vez, pela espera: cada
     * vaga vai para quem está há mais tempo sem folgar naquele dia (nos dias sem
     * número, em qualquer um deles), a maior espera atendida primeiro. No
     * depósito (segunda livre, 1 vem no sábado) isso é a fila exata: vem no sábado
     * quem veio há mais tempo, e convocação não conta (ninguém folgou no dia útil).
     * Quem vai para os dias sem número folga no que está há mais tempo sem folgar, e
     * esses dias ficam com a mesma quantidade de gente. A data em que a pessoa entrou
     * no grupo conta como folga em todos os dias, então quem entra vai para o fim; no
     * empate, sai primeiro no dia mais disputado quem vem antes na ordem do grupo. A
     * semana de sábado fechado (sem rodízio) fica fora da conta, e a semana em que a
     * pessoa esteve afastada num dia do grupo também (a vez dela continua). No dia com
     * número, quem está afastado nele não conta: vêm os outros.
     */
    private static function rodizioComNumero(array $g, Carbon $ini, array $afast, \Closure $fechada): array
    {
        $dias = $g['dias'];
        $k = count($dias);
        $dataDe = fn(int $i) => $ini->copy()->addDays($dias[$i] - 1)->toDateString();

        // quem entra na conta: ativo em algum dia do grupo na semana
        $col = [];
        foreach ($g['cols'] as $c) {
            for ($i = 0; $i < $k; $i++) {
                if (E::ativo($c, $afast[$c->codcolaborador] ?? [], $dataDe($i))) {
                    $col[$c->codcolaborador] = $c;
                    break;
                }
            }
        }
        $n = count($col);
        if (!$n) {
            return ['folgas' => [], 'ordem' => []];
        }
        $cods = array_keys($col);
        $ativo = fn(int $cod, int $i) => E::ativo($col[$cod], $afast[$cod] ?? [], $dataDe($i));
        $ordemGrupo = array_flip($cods);

        // as classes de vaga: cada dia com número (os ativos no dia menos os que vêm; quem
        // está afastado no dia não conta) e os dias sem número juntos (a sobra)
        $classes = [];
        $livres = [];
        foreach ($dias as $i => $d) {
            if (isset($g['vem'][$d])) {
                $ativos = count(array_filter($cods, fn($cod) => $ativo($cod, $i)));
                $classes[] = ['dias' => [$i], 'vagas' => max(0, $ativos - $g['vem'][$d])];
            } else {
                $livres[] = $i;
            }
        }
        // mais folga nos dias com número do que gente: vem mais gente que o pedido
        while (array_sum(array_column($classes, 'vagas')) > $n) {
            $vagas = array_column($classes, 'vagas');
            $classes[array_keys($vagas, max($vagas))[0]]['vagas']--;
        }
        $sobra = $n - array_sum(array_column($classes, 'vagas'));
        if ($livres) {
            $classes[] = ['dias' => $livres, 'vagas' => $sobra];
        } else {
            // todos os dias com número (o salvar não deixa): a sobra vai para o primeiro
            $classes[0]['vagas'] += $sobra;
        }

        // a última folga de cada um em cada dia do grupo, num ano
        $linhas = DB::select("
            SELECT codcolaborador, data, date_trunc('week', data)::date AS semana
            FROM tblpontodia
            WHERE codcolaborador IN (" . implode(',', array_map('intval', $cods)) . ")
              AND tipo = 'F'
              AND data BETWEEN :ini AND :fim
              AND extract(isodow FROM data) IN (" . implode(',', array_map('intval', $dias)) . ")
        ", ['ini' => $ini->copy()->subWeeks(52)->toDateString(), 'fim' => $ini->copy()->subDay()->toDateString()]);
        $afastAno = E::afastamentos($cods, $ini->copy()->subWeeks(52), $ini->copy()->subDay());
        $folgou = [];
        $semRodizio = [];
        $afastado = [];
        foreach ($linhas as $l) {
            // semana de sábado fechado (folga de todos no sábado, sem rodízio) não conta
            $semRodizio[$l->semana] ??= $fechada(Carbon::parse($l->semana));
            if ($semRodizio[$l->semana]) {
                continue;
            }
            $cod = (int) $l->codcolaborador;
            // semana em que a pessoa esteve afastada num dia do grupo (férias que começam no
            // sábado, atestado) não conta: a vez dela continua
            if (!isset($afastado[$cod][$l->semana])) {
                $afastado[$cod][$l->semana] = false;
                foreach ($dias as $d) {
                    $data = Carbon::parse($l->semana)->addDays($d - 1)->toDateString();
                    if (E::afastamentoNoDia($afastAno[$cod] ?? [], $data)) {
                        $afastado[$cod][$l->semana] = true;
                        break;
                    }
                }
            }
            if ($afastado[$cod][$l->semana]) {
                continue;
            }
            $dia = array_search(Carbon::parse($l->data)->dayOfWeekIso, $dias, true);
            $folgou[$cod][$dia] = max($folgou[$cod][$dia] ?? '', $l->data);
        }
        // a última folga em algum dos dias, e a entrada no grupo conta como folga
        $ultima = function (int $cod, array $dosDias) use ($folgou, $col) {
            $u = $col[$cod]->grupoentrada ?? '';
            foreach ($dosDias as $i) {
                $u = max($u, $folgou[$cod][$i] ?? '');
            }
            return $u;
        };
        // semanas de espera (sem folga nenhuma no ano: 53)
        $espera = fn(string $data) => $data === ''
            ? 53
            : (int) round(Carbon::parse($data)->startOfWeek()->diffInDays($ini, true) / 7);

        // a semana inteira de uma vez, a maior espera primeiro: cada par (pessoa, classe) em
        // ordem de espera (no empate, a classe com menos vagas e quem vem antes na ordem do
        // grupo); o par fica se ainda dá para todo mundo ter uma vaga. É a fila: quem espera
        // há mais tempo é atendido, sem trocar a espera de um pela de outro
        $pode = [];
        $pares = [];
        foreach ($cods as $j => $cod) {
            foreach ($classes as $ci => $cl) {
                if ($cl['vagas'] > 0 && array_filter($cl['dias'], fn($i) => $ativo($cod, $i))) {
                    $pode[$cod][] = $ci;
                    $pares[] = [$espera($ultima($cod, $cl['dias'])), $cl['vagas'], $j, $cod, $ci];
                }
            }
        }
        usort($pares, fn($a, $b) => [$b[0], $a[1], $a[2]] <=> [$a[0], $b[1], $b[2]]);
        $resto = array_column($classes, 'vagas');
        $classeDe = [];
        $cabem = static::emparelha($cods, $pode, $resto);
        foreach ($pares as [, , , $cod, $ci]) {
            if (isset($classeDe[$cod]) || $resto[$ci] === 0) {
                continue;
            }
            $resto[$ci]--;
            $outros = array_values(array_filter($cods, fn($c) => $c !== $cod && !isset($classeDe[$c])));
            if (count($classeDe) + 1 + static::emparelha($outros, $pode, $resto) === $cabem) {
                $classeDe[$cod] = $ci;
            } else {
                $resto[$ci]++;
            }
        }
        $pos = [];
        foreach ($classeDe as $cod => $ci) {
            // dia sem número: escolhido abaixo
            $pos[$cod] = count($classes[$ci]['dias']) === 1 ? $classes[$ci]['dias'][0] : null;
        }

        // nos dias sem número, cada um no dia em que está há mais tempo sem folgar,
        // e os dias com a mesma quantidade de gente (uma rodada por pessoa em cada dia)
        $resta = array_keys(array_filter($pos, fn($i) => $i === null));
        $noDia = function (int $i) use (&$pos) {
            return count(array_keys($pos, $i, true));
        };
        $teto = 1;
        while ($resta) {
            $melhor = null;
            $algum = false;
            foreach ($livres as $i) {
                foreach ($resta as $cod) {
                    if (!$ativo($cod, $i)) {
                        continue;
                    }
                    $algum = true;
                    $chave = [$ultima($cod, [$i]), $ordemGrupo[$cod]];
                    if ($noDia($i) < $teto && ($melhor === null || $chave < $melhor[2])) {
                        $melhor = [$cod, $i, $chave];
                    }
                }
            }
            if ($melhor === null && $algum) {
                $teto++;
                continue;
            }
            // afastado em todos os dias que sobraram: fica sem folga
            $melhor ??= [$resta[0], $livres[0]];
            $pos[$melhor[0]] = $melhor[1];
            $resta = array_values(array_diff($resta, [$melhor[0]]));
        }

        $folgas = [];
        foreach ($pos as $cod => $i) {
            if ($ativo($cod, $i)) {
                $folgas[$cod] = $dataDe($i);
            }
        }
        // a fila: pela data da folga e, no mesmo dia, pela ordem do grupo
        $ordem = array_keys($pos);
        usort($ordem, fn($a, $b) => [$dias[$pos[$a]], $ordemGrupo[$a]] <=> [$dias[$pos[$b]], $ordemGrupo[$b]]);
        return ['folgas' => $folgas, 'ordem' => $ordem];
    }

    /**
     * Quantos de $cods cabem nas classes ao mesmo tempo ($pode: [cod => [classe...]],
     * $vagas: [classe => vagas]): emparelhamento máximo, por caminhos aumentantes.
     */
    private static function emparelha(array $cods, array $pode, array $vagas): int
    {
        $em = array_fill_keys(array_keys($vagas), []);
        $tenta = function (int $cod, array &$visto) use (&$tenta, &$em, $pode, $vagas): bool {
            foreach ($pode[$cod] ?? [] as $ci) {
                if (isset($visto[$ci])) {
                    continue;
                }
                $visto[$ci] = true;
                if (count($em[$ci]) < $vagas[$ci]) {
                    $em[$ci][] = $cod;
                    return true;
                }
                foreach ($em[$ci] as $k => $outro) {
                    if ($tenta($outro, $visto)) {
                        $em[$ci][$k] = $cod;
                        return true;
                    }
                }
            }
            return false;
        };
        $total = 0;
        foreach ($cods as $cod) {
            $visto = [];
            if ($tenta($cod, $visto)) {
                $total++;
            }
        }
        return $total;
    }
}
