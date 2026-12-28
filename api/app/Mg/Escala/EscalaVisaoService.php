<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * Os três degraus da tela da escala (doc-10): mês, semana e dia. Cada um
 * devolve uma tabela por unidade, agrupada por setor.
 */
class EscalaVisaoService
{
    // ------------------------------------------------------------------
    // Mês
    // ------------------------------------------------------------------

    /** O mês da escala é o período do RH (TASK-316): as semanas que encostam nele. */
    public static function mes(int $codperiodo): array
    {
        $p = \Mg\Ponto\PontoService::periodo($codperiodo);
        $segundas = E::semanasDoPeriodo($p->inicio, $p->fim);
        $ini = $segundas[0]->copy();
        $fim = end($segundas)->copy()->addDays(6);
        $hoje = Carbon::today()->toDateString();

        $cols = E::colaboradores($ini, $fim);
        $cods = array_map(fn($c) => $c->codcolaborador, $cols);
        $dias = E::diasGravados($cods, $ini, $fim);
        $afast = E::afastamentos($cods, $ini, $fim);
        $feriados = E::feriados($ini, $fim);
        $semanasGravadas = E::semanasGravadas($ini, $fim);
        $cientes = E::cientes($cods, $ini, $fim);
        $diarias = E::diarias($ini, $fim);

        $semanas = [];
        foreach ($segundas as $s) {
            $sf = $s->copy()->addDays(6);
            $fer = [];
            foreach ($feriados as $data => $nome) {
                if ($data >= $s->toDateString() && $data <= $sf->toDateString()) {
                    $fer[] = ['data' => $data, 'feriado' => $nome];
                }
            }
            $semanas[] = [
                'inicio' => $s->toDateString(),
                'fim' => $sf->toDateString(),
                // a primeira e a última semana podem ter dias de fora do período
                'de' => max($s->toDateString(), $p->inicio),
                'ate' => min($sf->toDateString(), $p->fim),
                'feriados' => $fer,
            ];
        }

        $unidades = [];

        // cada unidade é uma aba da tela, com o resumo dela
        foreach (E::unidades() as $u) {
            $colsU = array_values(array_filter($cols, fn($c) => $c->codunidadenegocio == $u->codunidadenegocio));
            if (empty($colsU)) {
                continue;
            }
            $resumo = ['rascunho' => [], 'cientependente' => [], 'acompensar' => 0, 'diarias' => 0, 'diariasvalor' => 0.0];
            $situacao = [];
            foreach ($segundas as $s) {
                $g = $semanasGravadas[$u->codunidadenegocio][$s->toDateString()] ?? null;
                $situacao[] = $g ? $g['status'] : null;
                if ($g && $g['status'] === 'R') {
                    $resumo['rascunho'][] = $s->toDateString();
                }
            }
            $setores = [];
            foreach ($colsU as $c) {
                if (!isset($setores[$c->codsetor])) {
                    $setores[$c->codsetor] = [
                        'codsetor' => $c->codsetor,
                        'setor' => $c->setor,
                        'cor' => E::CORES_TIPO_SETOR[$c->codtiposetor] ?? 'grey-6',
                        // folgas do setor em cada semana, o domingo junto (como a coluna Folgas)
                        'folgas' => array_fill(0, count($segundas), 0),
                        'colaboradores' => [],
                    ];
                }
                $linha = [
                    'codcolaborador' => $c->codcolaborador,
                    'codpessoa' => (int) $c->codpessoa,
                    'nome' => $c->pessoa,
                    'cargo' => $c->cargo,
                    'codescalagrupo' => $c->codescalagrupo,
                    'grupo' => $c->grupo,
                    'semanas' => [],
                    'tiradas' => 0,
                    'devidas' => 0,
                    'ciente' => null,
                ];
                $af = $afast[$c->codcolaborador] ?? [];
                foreach ($segundas as $i => $s) {
                    $cel = ['folgas' => [], 'afastamento' => null, 'alerta' => false, 'montada' => false, 'fixo' => false];
                    $temLinha = false;
                    $folgaUtil = 0;
                    $afastados = 0;
                    for ($d = 0; $d < 7; $d++) {
                        $data = $s->copy()->addDays($d)->toDateString();
                        $mot = E::afastamentoNoDia($af, $data);
                        if ($mot) {
                            $afastados++;
                            $cel['afastamento'] = $mot;
                        }
                        $dia = $dias[$c->codcolaborador][$data] ?? null;
                        if (!$dia) {
                            continue;
                        }
                        $temLinha = true;
                        if ($dia->tipo === 'F' && !$mot) {
                            $linha['tiradas']++;
                            if ($d < 6) {
                                $folgaUtil++;
                            }
                            // a célula lista as folgas da semana, o domingo junto: 5x2 são duas
                            $cel['folgas'][] = [
                                'data' => $data,
                                'texto' => E::textoDia($data),
                                'passou' => $data < $hoje,
                                'feriado' => isset($feriados[$data]),
                            ];
                        }
                    }
                    if ($afastados < 7) {
                        $cel['afastamento'] = $afastados ? $cel['afastamento'] . ' (parte)' : null;
                    }
                    $cel['montada'] = $temLinha;
                    if ($temLinha) {
                        $devidas = E::folgasDevidas($c, $af, $s);
                        $linha['devidas'] += $devidas;
                        if ($folgaUtil === 0 && $devidas >= 2) {
                            $cel['alerta'] = true;
                        }
                        $setores[$c->codsetor]['folgas'][$i] += count($cel['folgas']);
                        // folga fixa no sábado de unidade que não abre
                        if (!$u->abresabado && $folgaUtil === 1
                            && Carbon::parse($cel['folgas'][0]['data'])->dayOfWeekIso === 6) {
                            $cel['fixo'] = true;
                        }
                    }
                    $cel['situacao'] = $situacao[$i];
                    $linha['semanas'][] = $cel;
                    $ci = $cientes[$c->codcolaborador][$s->toDateString()] ?? null;
                    if ($ci === 'pendente') {
                        $linha['ciente'] = 'pendente';
                    } elseif ($ci === 'ok' && $linha['ciente'] === null) {
                        $linha['ciente'] = 'ok';
                    }
                }
                if ($linha['ciente'] === 'pendente') {
                    $resumo['cientependente'][] = explode(' ', $c->pessoa)[0];
                }
                $resumo['acompensar'] += max(0, $linha['devidas'] - $linha['tiradas']);
                $setores[$c->codsetor]['colaboradores'][] = $linha;
            }
            foreach ($diarias as $d) {
                if ($d->codunidadenegocio == $u->codunidadenegocio) {
                    $resumo['diarias']++;
                    $resumo['diariasvalor'] += $d->valorpagar;
                }
            }
            $unidades[] = [
                'codunidadenegocio' => (int) $u->codunidadenegocio,
                'descricao' => $u->descricao,
                'abresabado' => (bool) $u->abresabado,
                'podeeditar' => E::podeEditar((int) $u->codunidadenegocio),
                'situacao' => $situacao,
                'setores' => array_values($setores),
                'resumo' => $resumo,
            ];
        }

        return [
            'periodo' => \Mg\Ponto\PontoVisaoService::periodo(\Mg\Ponto\PontoService::periodo($codperiodo)),
            'semanas' => $semanas,
            'unidades' => $unidades,
        ];
    }

    // ------------------------------------------------------------------
    // Semana
    // ------------------------------------------------------------------

    public static function semana(string $inicio): array
    {
        $ini = E::segunda($inicio);
        $fim = $ini->copy()->addDays(6);
        $hoje = Carbon::today()->toDateString();
        $datas = [];
        for ($d = 0; $d < 7; $d++) {
            $datas[] = $ini->copy()->addDays($d)->toDateString();
        }

        $cols = E::colaboradores($ini, $fim);
        $cods = array_map(fn($c) => $c->codcolaborador, $cols);
        // um dia antes, para o aviso de descanso entre jornadas da segunda
        $dias = E::diasGravados($cods, $ini->copy()->subDay(), $fim);
        $afast = E::afastamentos($cods, $ini, $fim);
        $feriados = E::feriados($ini, $fim);
        $aberturas = E::aberturas($ini, $fim);
        $horariosData = EscalaLojaService::horariosData($ini, $fim);
        $semanasGravadas = E::semanasGravadas($ini, $ini);
        $cientes = E::cientes($cods, $ini, $ini);
        $diarias = E::diarias($ini, $fim);
        $batidas = E::batidas(array_map(fn($c) => $c->codpessoa, $cols), $ini, $fim);

        $unidades = [];
        $nomeUnidade = [];
        foreach (E::unidades() as $u) {
            $nomeUnidade[$u->codunidadenegocio] = $u->descricao;
        }

        // quem trabalha numa unidade que não é a dele aparece também na aba de lá, nos dias
        // em que está lá: [codunidadenegocio => [codcolaborador => linha]]
        $visitas = [];
        foreach ($cols as $c) {
            foreach ($datas as $i => $data) {
                $dia = $dias[$c->codcolaborador][$data] ?? null;
                if (!$dia || $dia->tipo !== 'T' || E::afastamentoNoDia($afast[$c->codcolaborador] ?? [], $data)) {
                    continue;
                }
                // cada turno no seu setor (TASK-339): os turnos de fora, por unidade
                $porUnidade = [];
                foreach ($dia->turnos as $t) {
                    if ($t['codunidadenegocio'] != $c->codunidadenegocio) {
                        $porUnidade[$t['codunidadenegocio']][] = $t;
                    }
                }
                foreach ($porUnidade as $cu => $turnos) {
                if (!isset($visitas[$cu][$c->codcolaborador])) {
                    $visitas[$cu][$c->codcolaborador] = [
                        'codcolaborador' => $c->codcolaborador,
                        'codpessoa' => (int) $c->codpessoa,
                        'nome' => $c->pessoa,
                        'cargo' => $c->cargo,
                        'origem' => $nomeUnidade[$c->codunidadenegocio] ?? null,
                        'dias' => array_fill(0, 7, null),
                        'minutos' => 0,
                    ];
                }
                $horario = array_map(fn($t) => [$t['entrada'], $t['saida']], $turnos);
                $visitas[$cu][$c->codcolaborador]['dias'][$i] = [
                    'data' => $data,
                    'horario' => $horario,
                    'setor' => implode(' / ', array_unique(array_map(fn($t) => $t['setor'], $turnos))),
                ];
                $visitas[$cu][$c->codcolaborador]['minutos'] += E::minutos($horario);
                }
            }
        }

        // o feriado no dia do rodízio conta como folga; só a folga movida para o feriado é destacada.
        // A fila conta o grupo inteiro, que pode ter gente de mais de uma unidade.
        $rodizio = EscalaMontagemService::rodizio($cols, $ini, $afast);

        // cada unidade é uma aba da tela, com o resumo dela
        foreach (E::unidades() as $u) {
            $colsU = array_values(array_filter($cols, fn($c) => $c->codunidadenegocio == $u->codunidadenegocio));
            $diariasU = array_values(array_filter($diarias, fn($d) => $d->codunidadenegocio == $u->codunidadenegocio));
            $visitasU = array_values($visitas[$u->codunidadenegocio] ?? []);
            if (empty($colsU) && empty($diariasU) && empty($visitasU)) {
                continue;
            }
            $resumo = ['cientependente' => [], 'diarias' => 0, 'diariasvalor' => 0.0, 'abaixocarga' => []];
            $abre = [];
            foreach ($datas as $data) {
                $abre[] = E::abre($u, $data, $aberturas);
            }
            $folgam = array_fill(0, 7, 0);
            $trabalham = array_fill(0, 7, 0);
            $setores = [];
            foreach ($colsU as $c) {
                if (!isset($setores[$c->codsetor])) {
                    $setores[$c->codsetor] = [
                        'codsetor' => $c->codsetor,
                        'setor' => $c->setor,
                        'cor' => E::CORES_TIPO_SETOR[$c->codtiposetor] ?? 'grey-6',
                        'colaboradores' => [],
                    ];
                }
                $af = $afast[$c->codcolaborador] ?? [];
                $celulas = [];
                $minutos = 0;
                $ontem = $dias[$c->codcolaborador][$ini->copy()->subDay()->toDateString()] ?? null;
                $horarioOntem = ($ontem && $ontem->tipo === 'T') ? $ontem->horario : null;
                foreach ($datas as $i => $data) {
                    $mot = E::afastamentoNoDia($af, $data);
                    $dia = $dias[$c->codcolaborador][$data] ?? null;
                    $cel = [
                        'data' => $data,
                        'codpontodia' => $dia ? $dia->codpontodia : null,
                        'tipo' => $dia->tipo ?? null,
                        'horario' => $dia->horario ?? null,
                        'afastamento' => $mot,
                        'passou' => $data < $hoje,
                        'onde' => null,
                        'alterado' => $dia && $dia->alterada,
                        'antecedencia' => $dia && $dia->antecedencia !== null && $dia->antecedencia < E::DIAS_ANTECEDENCIA
                            ? (int) $dia->antecedencia : null,
                        'avisos' => [],
                        'feriado' => isset($feriados[$data]),
                        // o horário padrão do dia da semana: o "Marcar folgas" volta o dia para
                        // Trabalha com ele (TASK-366); domingo não tem
                        'padrao' => $c->horario[$i + 1] ?? [],
                    ];
                    if ($mot) {
                        $horarioOntem = null;
                        $celulas[] = $cel;
                        continue;
                    }
                    if ($dia && $dia->tipo === 'T') {
                        $minutos += E::minutos($dia->horario);
                        // em outra unidade: conta no Trabalham de lá; com turno nas duas, nas duas
                        $turnosFora = array_filter($dia->turnos, fn($t) => $t['codunidadenegocio'] != $c->codunidadenegocio);
                        $outroSetor = array_filter($dia->turnos, fn($t) => $t['codsetor'] != $c->codsetor);
                        $fora = $dia->turnos && count($turnosFora) === count($dia->turnos);
                        if ($turnosFora) {
                            $cel['onde'] = 'no ' . implode(' e ', array_unique(array_map(fn($t) => $t['unidade'], $turnosFora)));
                        } elseif ($outroSetor) {
                            $cel['onde'] = implode(' e ', array_unique(array_map(fn($t) => $t['setor'], $outroSetor)));
                        }
                        $cel['avisos'] = E::avisosDia($dia->horario);
                        if ($a = E::avisoInterjornada($horarioOntem, $dia->horario)) {
                            $cel['avisos'][] = $a;
                        }
                        $horarioOntem = $dia->horario;
                        if (!$fora) {
                            $trabalham[$i]++;
                        }
                    } else {
                        $horarioOntem = null;
                        if ($dia) {
                            $folgam[$i]++;
                            if ($dia->tipo === 'F' && $cel['feriado'] && $i < 6
                                && ($rodizio[$c->codcolaborador] ?? null) !== $data) {
                                $cel['avisos'][] = 'Folga movida para o feriado';
                            }
                            $b = $batidas[$c->codpessoa][$data] ?? null;
                            if ($dia->tipo === 'F' && $b) {
                                $cel['avisos'][] = 'Bateu ponto na folga: ' . implode(' · ', $b['horas']);
                            }
                        }
                    }
                    $celulas[] = $cel;
                }
                $carga = (int) round($c->cargasemanal * 60);
                $montada = count(array_filter($celulas, fn($x) => $x['codpontodia'])) > 0;
                $integral = E::folgasDevidas($c, $af, $ini) === 2;
                $abaixo = $montada && $integral && $minutos < $carga;
                if ($abaixo) {
                    $resumo['abaixocarga'][] = explode(' ', $c->pessoa)[0] . ', ' . E::formataMinutos($minutos)
                        . ' de ' . E::formataMinutos($carga);
                }
                $ciente = $cientes[$c->codcolaborador][$ini->toDateString()] ?? null;
                if ($ciente === 'pendente') {
                    $resumo['cientependente'][] = explode(' ', $c->pessoa)[0];
                }
                $setores[$c->codsetor]['colaboradores'][] = [
                    'codcolaborador' => $c->codcolaborador,
                    'codpessoa' => (int) $c->codpessoa,
                    'nome' => $c->pessoa,
                    'cargo' => $c->cargo,
                    'codescalagrupo' => $c->codescalagrupo,
                    'grupo' => $c->grupo,
                    'dias' => $celulas,
                    'horas' => $montada ? E::formataMinutos($minutos) : null,
                    'abaixocarga' => $abaixo,
                    'ciente' => $ciente,
                ];
            }
            foreach ($diariasU as $d) {
                $i = array_search($d->data, $datas);
                if ($i !== false) {
                    $trabalham[$i]++;
                }
                $resumo['diarias']++;
                $resumo['diariasvalor'] += $d->valorpagar;
            }
            $visitantes = [];
            foreach ($visitasU as $v) {
                foreach ($v['dias'] as $i => $cel) {
                    if ($cel) {
                        $trabalham[$i]++;
                    }
                }
                $v['horas'] = E::formataMinutos($v['minutos']);
                unset($v['minutos']);
                $visitantes[] = $v;
            }
            $g = $semanasGravadas[$u->codunidadenegocio][$ini->toDateString()] ?? null;
            $unidades[] = [
                'codunidadenegocio' => (int) $u->codunidadenegocio,
                'descricao' => $u->descricao,
                'abresabado' => (bool) $u->abresabado,
                'abre' => $abre,
                'aberturas' => array_keys($aberturas[$u->codunidadenegocio] ?? []),
                // o horário da loja nas datas que têm horário próprio; nas outras, null
                'horarioloja' => array_map(
                    fn($data) => $horariosData[$u->codunidadenegocio][$data] ?? null,
                    $datas
                ),
                'podeeditar' => E::podeEditar((int) $u->codunidadenegocio),
                'semana' => $g,
                'setores' => array_values($setores),
                'visitantes' => $visitantes,
                'diarias' => array_map(fn($d) => static::diariaJson($d), $diariasU),
                'folgam' => $folgam,
                'trabalham' => $trabalham,
                'resumo' => $resumo,
            ];
        }

        $fer = [];
        foreach ($feriados as $data => $nome) {
            $fer[$data] = $nome;
        }

        return [
            'inicio' => $ini->toDateString(),
            'fim' => $fim->toDateString(),
            'mes' => E::mesDaSemana($ini),
            // o mês da escala é o período do RH (TASK-316): o do sábado da semana
            'codperiodo' => \Mg\Ponto\PontoService::periodoDaData($ini->copy()->addDays(5)->toDateString())->codperiodo ?? null,
            'datas' => $datas,
            'feriados' => $fer,
            'unidades' => $unidades,
        ];
    }

    public static function diariaJson(object $d): array
    {
        return [
            'coddiaria' => (int) $d->coddiaria,
            'codpessoa' => (int) $d->codpessoa,
            'codcolaborador' => $d->codcolaborador ? (int) $d->codcolaborador : null,
            'nome' => $d->pessoa,
            'data' => $d->data,
            'codunidadenegocio' => (int) $d->codunidadenegocio,
            'unidade' => $d->unidade,
            'codsetor' => $d->codsetor ? (int) $d->codsetor : null,
            'setor' => $d->setor,
            'horario' => $d->horario,
            'valor' => $d->valor,
            'percentual' => $d->percentual,
            'valorpagar' => $d->valorpagar,
            'codtitulo' => $d->codtitulo ? (int) $d->codtitulo : null,
            'titulosaldo' => $d->titulosaldo !== null ? (float) $d->titulosaldo : null,
            'observacao' => $d->observacao,
            'avisos' => ($d->diariasmes ?? 0) > DiariaService::LIMITE_DIARIAS_MES
                ? ["{$d->diariasmes} diárias no mês, acima do limite de " . DiariaService::LIMITE_DIARIAS_MES]
                : [],
        ];
    }

    // ------------------------------------------------------------------
    // Dia
    // ------------------------------------------------------------------

    /** O período do RH que tem a data (null = nenhum). */
    private static function codperiodo(string $data): ?int
    {
        $p = \Mg\Ponto\PontoService::periodoDaData($data);
        return $p ? (int) $p->codperiodo : null;
    }

    public static function dia(string $data): array
    {
        $c0 = Carbon::parse($data)->startOfDay();
        $data = $c0->toDateString();
        $ini = E::segunda($data);

        $cols = E::colaboradores($c0, $c0);
        $cods = array_map(fn($c) => $c->codcolaborador, $cols);
        $dias = E::diasGravados($cods, $c0, $c0);
        $afast = E::afastamentos($cods, $c0, $c0);
        $feriados = E::feriados($c0, $c0);
        $aberturas = E::aberturas($c0, $c0);
        $horariosData = EscalaLojaService::horariosData($c0, $c0);
        $padroes = EscalaLojaService::padroes();
        $diarias = E::diarias($c0, $c0);
        $semanasGravadas = E::semanasGravadas($ini, $ini);
        $batidas = E::batidas(
            array_merge(array_map(fn($c) => $c->codpessoa, $cols), array_map(fn($d) => $d->codpessoa, $diarias)),
            $c0,
            $c0
        );
        $passou = $data < Carbon::today()->toDateString();
        // o ponto do dia de cada um (TASK-316): a tela do dia é uma só para escala e ponto
        $ponto = \Mg\Ponto\PontoVisaoService::diaTodos($cols, $data);
        // as unidades que o RH já conferiu no dia (TASK-379)
        $conferidas = \Mg\Ponto\PontoConferenciaService::doDia($data);
        $comRelogio = array_flip(DB::table('tblrelogioponto')->whereNull('inativo')->pluck('codunidadenegocio')->all());
        $unidadesTodas = E::unidades();
        $nomeUnidade = [];
        foreach ($unidadesTodas as $u) {
            $nomeUnidade[$u->codunidadenegocio] = $u->descricao;
        }

        // quem está em cada unidade no dia (inclusive realocados); quem folga, está afastado
        // ou ainda não tem o dia na escala fica na linha do próprio setor, sem horário, com o
        // motivo no lugar das horas: a régua mostra todos os colaboradores do setor no dia
        $porUnidade = [];
        $fora = [];
        $contagem = [];
        foreach ($cols as $c) {
            $mot = E::afastamentoNoDia($afast[$c->codcolaborador] ?? [], $data);
            $dia = $dias[$c->codcolaborador][$data] ?? null;
            $b = $batidas[$c->codpessoa][$data] ?? null;
            if ($mot || !$dia || $dia->tipo !== 'T') {
                $cu = $c->codunidadenegocio;
                $conta = $mot ? 'afastados' : ($dia ? 'folgam' : 'semescala');
                $contagem[$cu][$conta] = ($contagem[$cu][$conta] ?? 0) + 1;
                $porUnidade[$cu][$c->codsetor]['setor'] = $porUnidade[$cu][$c->codsetor]['setor'] ?? $c->setor;
                $porUnidade[$cu][$c->codsetor]['cor'] = $porUnidade[$cu][$c->codsetor]['cor']
                    ?? (E::CORES_TIPO_SETOR[$c->codtiposetor] ?? 'grey-6');
                $porUnidade[$cu][$c->codsetor]['pessoas'][] = [
                    'codcolaborador' => $c->codcolaborador,
                    'codpessoa' => (int) $c->codpessoa,
                    'nome' => $c->pessoa,
                    'cargo' => $c->cargo,
                    'trechos' => [],
                    'total' => null,
                    'ausencia' => $mot ? null : (!$dia ? 'Sem escala' : ($dia->tipo === 'H' ? 'Feriado' : 'Folga')),
                    'afastamento' => $mot,
                    'diaria' => false,
                    'origem' => null,
                    'batidas' => $b['horas'] ?? [],
                    'batidaimpar' => false,
                    'batidafolga' => !$mot && $dia && $dia->tipo === 'F' && !empty($b['horas']),
                    'ponto' => $ponto[$c->codcolaborador] ?? null,
                ];
                continue;
            }
            // cada turno na régua do seu setor (TASK-339); sem turno, no setor do cadastro
            $grupos = [];
            foreach ($dia->turnos ?: [null] as $t) {
                $u = $t['codunidadenegocio'] ?? $c->codunidadenegocio;
                $st = $t['codsetor'] ?? $c->codsetor;
                $grupos["{$u}|{$st}"] ??= [
                    'u' => $u,
                    's' => $st,
                    'setor' => $st == $c->codsetor ? $c->setor : ($t['setor'] ?? $c->setor),
                    'trechos' => [],
                ];
                if ($t) {
                    $grupos["{$u}|{$st}"]['trechos'][] = [$t['entrada'], $t['saida']];
                }
            }
            $unidadesDoDia = array_values(array_unique(array_map(fn($g) => $g['u'], $grupos)));
            if (!in_array($c->codunidadenegocio, $unidadesDoDia)) {
                $fora[$c->codunidadenegocio][] = [
                    'nome' => $c->pessoa,
                    'unidade' => implode(' e ', array_map(fn($u) => $nomeUnidade[$u] ?? '', $unidadesDoDia)),
                ];
            }
            foreach ($grupos as $g) {
                $porUnidade[$g['u']][$g['s']]['setor'] = $g['setor'];
                $porUnidade[$g['u']][$g['s']]['cor'] = E::CORES_TIPO_SETOR[$c->codtiposetor] ?? 'grey-6';
                $porUnidade[$g['u']][$g['s']]['pessoas'][] = [
                    'codcolaborador' => $c->codcolaborador,
                    'codpessoa' => (int) $c->codpessoa,
                    'codpontodia' => $dia->codpontodia,
                    'nome' => $c->pessoa,
                    'cargo' => $c->cargo,
                    'trechos' => $g['trechos'],
                    'total' => E::formataMinutos(E::minutos($g['trechos'])),
                    'ausencia' => null,
                    'afastamento' => null,
                    'diaria' => false,
                    'origem' => $g['u'] != $c->codunidadenegocio ? ($nomeUnidade[$c->codunidadenegocio] ?? null) : null,
                    'alterada' => $dia->alterada,
                    'batidas' => $b['horas'] ?? [],
                    'batidaimpar' => $passou && count($b['horas'] ?? []) % 2 === 1,
                    'batidafolga' => false,
                    'ponto' => $ponto[$c->codcolaborador] ?? null,
                ];
            }
            foreach ($unidadesDoDia as $u) {
                $contagem[$u]['trabalham'] = ($contagem[$u]['trabalham'] ?? 0) + 1;
            }
        }
        foreach ($diarias as $d) {
            $s = $d->codsetor ?: 0;
            $porUnidade[$d->codunidadenegocio][$s]['setor'] = $porUnidade[$d->codunidadenegocio][$s]['setor'] ?? ($d->setor ?? 'Diárias');
            $porUnidade[$d->codunidadenegocio][$s]['cor'] = $porUnidade[$d->codunidadenegocio][$s]['cor'] ?? 'grey-6';
            $porUnidade[$d->codunidadenegocio][$s]['pessoas'][] = [
                'coddiaria' => (int) $d->coddiaria,
                'codpessoa' => (int) $d->codpessoa,
                'nome' => $d->pessoa,
                'cargo' => 'Diária · R$ ' . number_format($d->valor, 2, ',', '.'),
                'trechos' => $d->horario ?? [],
                'total' => E::formataMinutos(E::minutos($d->horario)),
                'ausencia' => null,
                'afastamento' => null,
                'diaria' => true,
                'origem' => null,
                'registro' => static::diariaJson($d),
                'batidas' => $batidas[$d->codpessoa][$data]['horas'] ?? [],
                'batidaimpar' => $passou && count($batidas[$d->codpessoa][$data]['horas'] ?? []) % 2 === 1,
                'batidafolga' => false,
            ];
            $contagem[$d->codunidadenegocio]['trabalham'] = ($contagem[$d->codunidadenegocio]['trabalham'] ?? 0) + 1;
            $contagem[$d->codunidadenegocio]['diarias'] = ($contagem[$d->codunidadenegocio]['diarias'] ?? 0) + 1;
        }

        // cada unidade é uma aba da tela, com as contagens dela
        $unidades = [];
        foreach ($unidadesTodas as $u) {
            $cod = (int) $u->codunidadenegocio;
            if (empty($porUnidade[$cod])) {
                continue;
            }
            $setores = [];
            foreach ($porUnidade[$cod] as $codsetor => $s) {
                $setores[] = ['codsetor' => $codsetor] + $s;
            }
            $n = ($contagem[$cod] ?? []) + ['trabalham' => 0, 'folgam' => 0, 'afastados' => 0, 'semescala' => 0, 'diarias' => 0];
            $g = $semanasGravadas[$cod][$ini->toDateString()] ?? null;
            $unidades[] = [
                'codunidadenegocio' => $cod,
                'descricao' => $u->descricao,
                'abre' => E::abre($u, $data, $aberturas),
                'loja' => EscalaLojaService::naData($u, $data, $aberturas, $horariosData, $padroes),
                'podeeditar' => E::podeEditar($cod),
                'temrelogio' => isset($comRelogio[$cod]),
                'conferencia' => $conferidas[$cod] ?? null,
                'semana' => $g,
                'setores' => $setores,
                'trabalham' => $n['trabalham'],
                'folgam' => $n['folgam'],
                'afastados' => $n['afastados'],
                'semescala' => $n['semescala'],
                'diarias' => $n['diarias'],
                'fora' => $fora[$cod] ?? [],
            ];
        }

        return [
            'data' => $data,
            'inicio' => $ini->toDateString(),
            // o mês da escala é o período do RH (TASK-316)
            'codperiodo' => static::codperiodo($data),
            'feriado' => $feriados[$data] ?? null,
            'unidades' => $unidades,
        ];
    }
}
