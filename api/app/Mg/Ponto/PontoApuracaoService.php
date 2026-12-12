<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Mg\Escala\EscalaService as E;

/**
 * A conta do ponto (TASK-312, doc-10 seção Ponto). Recebe o contexto lido pelo
 * PontoService::contexto e devolve cada dia apurado, as semanas (DSR), os totais
 * do período e as pendências. Não lê nem grava nada.
 *
 * Minutos contados a partir da meia-noite do dia. A batida até as 5h é do dia
 * anterior (saída depois da meia-noite).
 *
 * Regras (decididas na TASK-311):
 * - Carga do dia = carga semanal do cargo ÷ 5, em dia de trabalho da escala e em
 *   dia trabalhado sem escala. Saldo do dia = trabalhado − carga.
 * - Tolerância (art. 58): só com escala; cada batida a até 5 min do escalado e a
 *   soma até 10 min, o trabalhado é o escalado.
 * - Batida repetida (menos de 5 min da anterior): na entrada vale a primeira, na
 *   saída a segunda. O gerente ou o RH troca (desconsiderada true/false).
 * - Almoço curto (art. 71, §4): indenização com 50% do que faltou; não vira saldo
 *   positivo. Menos de 11 h entre jornadas: hora extra 60% do que faltou; também
 *   não vira saldo positivo.
 * - Hora noturna (22h às 5h) reduzida: 52min30s valem 1 h.
 * - Falta (dia de trabalho sem batida, sem abono): vai à folha; o banco não muda.
 * - Domingo e feriado trabalhados: Paga = tudo a 110% (domingo) ou em dobro
 *   (feriado); Folga = dia normal, e o que passar da carga é pago (banco proibido).
 * - Saldo vai ao banco para quem tem acordo e não está impedido (menor de 18,
 *   gestante até 5 meses depois do parto); sem banco, positivo = extra 60% e
 *   negativo = atraso a descontar.
 */
class PontoApuracaoService
{
    const TOLERANCIA_BATIDA = 5;
    const TOLERANCIA_DIA = 10;
    const REPETIDA = 5;
    const VIRADA = 300;       // 5h: a batida antes disso é do dia anterior
    const INTERJORNADA = 660; // 11 h
    const AMAMENTACAO = 60;   // 2 × 30 min

    const TIPOS_ATESTADO = [
        'atestado' => 'Atestado médico',
        'amamentacao' => 'Amamentação',
        'filho' => 'Consulta de filho',
        'vestibular' => 'Vestibular',
        'abono' => 'Abono',
    ];

    public static function apurar(array $ctx, Carbon $ini, Carbon $fim, ?string $hoje = null): array
    {
        $hoje = $hoje ?? date('Y-m-d');
        $col = $ctx['colaborador'];
        $porDia = static::batidasPorDia($ctx['batidas']);

        $dias = [];
        $anterior = null;
        $d = $ini->copy()->subDay();
        while ($d->lte($fim)) {
            $data = $d->toDateString();
            $dia = static::apurarDia($ctx, $data, $porDia[$data] ?? [], $anterior, $hoje);
            if ($d->gte($ini)) {
                $dias[] = $dia;
            }
            $anterior = $dia;
            $d->addDay();
        }

        return static::resumir($ctx, $dias, $hoje);
    }

    /** Semanas (DSR), totais e pendências a partir dos dias apurados (na hora ou gravados). */
    public static function resumir(array $ctx, array $dias, ?string $hoje = null): array
    {
        $hoje = $hoje ?? date('Y-m-d');
        $semanas = static::semanas($ctx, $dias, $hoje);
        $totais = static::totais($dias, $semanas);

        $pendencias = [];
        foreach ($dias as $dia) {
            foreach ($dia['pendencias'] as $p) {
                $pendencias[] = ['data' => $dia['data'], 'tipo' => $p, 'texto' => static::textoPendencia($p)];
            }
        }
        foreach ($semanas as $s) {
            if ($s['dsr'] === 'pendente') {
                $pendencias[] = ['data' => $s['inicio'], 'tipo' => 'dsr', 'texto' => static::textoPendencia('dsr')];
            }
        }

        return [
            'dias' => $dias,
            'semanas' => $semanas,
            'totais' => $totais,
            'pendencias' => $pendencias,
        ];
    }

    // ------------------------------------------------------------------
    // Batidas
    // ------------------------------------------------------------------

    /** [data => [batidas]] com a batida até as 5h no dia anterior. */
    public static function batidasPorDia(array $batidas): array
    {
        $ret = [];
        foreach ($batidas as $b) {
            $t = Carbon::parse($b->batida);
            $min = $t->hour * 60 + $t->minute;
            $data = $t->toDateString();
            if ($min < static::VIRADA) {
                $data = $t->copy()->subDay()->toDateString();
                $min += 1440;
            }
            $ret[$data][] = [
                'codbatida' => (int) $b->codbatida,
                'batida' => $b->batida,
                'hora' => $t->format('H:i'),
                'min' => $min,
                'origem' => $b->origem,
                'codrelogioponto' => $b->codrelogioponto !== null ? (int) $b->codrelogioponto : null,
                'relogio' => $b->relogioponto,
                'nsr' => $b->nsr !== null ? (int) $b->nsr : null,
                'motivo' => $b->motivo,
                'forcada' => $b->desconsiderada === null ? null : (bool) $b->desconsiderada,
                'usuariotratamento' => $b->usuariotratamento ?? null,
                'tratamento' => $b->tratamento ?? null,
                'usuariocriacao' => $b->usuariocriacao ?? null,
                'criacao' => $b->criacao ?? null,
            ];
        }
        foreach ($ret as &$lista) {
            usort($lista, fn($a, $b) => [$a['min'], $a['codbatida']] <=> [$b['min'], $b['codbatida']]);
        }
        return $ret;
    }

    /**
     * Marca cada batida: valida (E ou S, com o número do par) ou desconsiderada
     * (pelo gerente ou o RH, ou sozinha por ser repetida). Devolve [batidas, validas].
     */
    public static function tratarBatidas(array $lista): array
    {
        $validas = [];
        foreach ($lista as $i => &$b) {
            $b['desconsiderada'] = false;
            $b['repetida'] = false;
            if ($b['forcada'] === true) {
                $b['desconsiderada'] = true;
                continue;
            }
            if ($b['forcada'] === false && $validas) {
                // vale esta: a repetida de antes, se era automática, sai
                $ult = $validas[count($validas) - 1];
                if ($b['min'] - $lista[$ult]['min'] < static::REPETIDA && $lista[$ult]['forcada'] === null) {
                    $lista[$ult]['desconsiderada'] = true;
                    $lista[$ult]['repetida'] = true;
                    array_pop($validas);
                }
            } elseif ($b['forcada'] === null && $validas) {
                $ult = $validas[count($validas) - 1];
                if ($b['min'] - $lista[$ult]['min'] < static::REPETIDA) {
                    $ultEntrada = (count($validas) - 1) % 2 === 0;
                    if ($ultEntrada || $lista[$ult]['forcada'] === false) {
                        // entrada: vale a primeira
                        $b['desconsiderada'] = true;
                        $b['repetida'] = true;
                        continue;
                    }
                    // saída: vale a segunda
                    $lista[$ult]['desconsiderada'] = true;
                    $lista[$ult]['repetida'] = true;
                    array_pop($validas);
                }
            }
            $validas[] = $i;
        }
        unset($b);
        foreach ($validas as $n => $i) {
            $lista[$i]['tipo'] = $n % 2 === 0 ? 'E' : 'S';
            $lista[$i]['par'] = intdiv($n, 2) + 1;
        }
        foreach ($lista as &$b) {
            if ($b['desconsiderada']) {
                $b['tipo'] = 'D';
                $b['par'] = null;
            }
        }
        unset($b);
        return [$lista, array_map(fn($i) => $lista[$i]['min'], $validas)];
    }

    // ------------------------------------------------------------------
    // O dia
    // ------------------------------------------------------------------

    public static function cargaNoDia(array $cargos, string $data): array
    {
        $atual = ['carga' => 504, 'cargo' => null];
        foreach ($cargos as $c) {
            if ($c['inicio'] <= $data) {
                $atual = $c;
            }
        }
        return $atual;
    }

    public static function apurarDia(array $ctx, string $data, array $batidas, ?array $anterior, string $hoje): array
    {
        $col = $ctx['colaborador'];
        $dt = Carbon::parse($data);
        $dow = $dt->dayOfWeekIso;
        $escala = $ctx['dias'][$data] ?? null;
        $feriado = $ctx['feriados'][$data] ?? null;
        $cargo = static::cargaNoDia($ctx['cargos'], $data);
        $cargaDiaria = (int) $cargo['carga'];

        [$batidas, $validas] = static::tratarBatidas($batidas);
        $pares = [];
        for ($i = 0; $i + 1 < count($validas); $i += 2) {
            $pares[] = [$validas[$i], $validas[$i + 1]];
        }
        $impar = count($validas) % 2 === 1;

        $dia = [
            'data' => $data,
            'diasemana' => $dow,
            'situacao' => null,        // trabalho, folga, feriado, domingo, afastado, semescala, diaria, fora
            'descricao' => null,
            'escala' => $escala ? [
                'codescaladia' => (int) $escala->codescaladia,
                'tipo' => $escala->tipo,
                'horario' => $escala->horario,
                'unidade' => $escala->unidade,
                'compensacao' => $escala->compensacao ?? null,
                'status' => $escala->status,
            ] : null,
            'feriado' => $feriado,
            'batidas' => $batidas,
            'impar' => $impar,
            'carga' => 0,
            'trabalhado' => 0,
            'saldo' => 0,
            'atraso' => 0,
            'tolerancia' => false,
            'abonado' => 0,
            'amamentacao' => 0,
            'intervalo' => null,
            'indenizacao' => 0,
            'interjornada' => 0,
            'noturno' => 0,
            'falta' => false,
            'extra60' => 0,
            'extra110' => 0,
            'dobro' => 0,
            'atrasofolha' => 0,
            'banco' => 0,
            'temBanco' => false,
            'atestados' => [],
            'diaria' => null,
            'pendencias' => [],
            'avisos' => [],
            'futuro' => $data > $hoje,
            'hoje' => $data === $hoje,
            'ultimasaida' => null,
        ];

        // antes do início do ponto tudo fica de fora
        if ($data < PontoService::INICIO) {
            $dia['situacao'] = 'fora';
            $dia['descricao'] = 'Antes do início do ponto';
            return $dia;
        }

        // fora do contrato
        if ($data < $col->contratacao || ($col->rescisao && $data > $col->rescisao)) {
            $dia['situacao'] = 'fora';
            $dia['descricao'] = $data < $col->contratacao ? 'Antes da admissão' : 'Depois da rescisão';
            return $dia;
        }

        // quem não bate ponto (art. 62) fica fora da apuração
        if (!$col->bateponto) {
            $dia['situacao'] = 'fora';
            $dia['descricao'] = 'Não bate ponto';
            return $dia;
        }

        // atestados e abonos do dia
        $abonoDia = null;
        $abonosHora = [];
        $amamenta = false;
        foreach ($ctx['atestados'] as $a) {
            if ($data < $a->inicio || $data > $a->fim) {
                continue;
            }
            $dia['atestados'][] = [
                'codatestado' => (int) $a->codatestado,
                'tipo' => $a->tipo,
                'nome' => static::TIPOS_ATESTADO[$a->tipo] ?? $a->tipo,
                'horainicio' => $a->horainicio ? substr($a->horainicio, 0, 5) : null,
                'horafim' => $a->horafim ? substr($a->horafim, 0, 5) : null,
            ];
            if ($a->tipo === 'amamentacao') {
                $amamenta = true;
            } elseif ($a->horainicio) {
                $abonosHora[] = E::hm($a->horafim) - E::hm($a->horainicio);
            } else {
                $abonoDia = static::TIPOS_ATESTADO[$a->tipo] ?? $a->tipo;
            }
        }

        $afastamento = E::afastamentoNoDia($ctx['afastamentos'], $data);
        $domingo = $dow === 7;
        $descanso = $domingo || $feriado; // banco proibido (cl. 24 H)

        // situação e carga
        if ($afastamento || $abonoDia) {
            $dia['situacao'] = 'afastado';
            $dia['descricao'] = $afastamento ?: $abonoDia;
        } elseif ($escala && $escala->tipo === 'T') {
            $dia['situacao'] = 'trabalho';
            $dia['carga'] = $cargaDiaria;
        } elseif ($escala && $escala->tipo === 'F') {
            $dia['situacao'] = 'folga';
            $dia['descricao'] = 'Folga';
        } elseif ($escala && $escala->tipo === 'H') {
            $dia['situacao'] = 'feriado';
            $dia['descricao'] = $feriado ?: 'Feriado';
        } elseif ($feriado) {
            $dia['situacao'] = 'feriado';
            $dia['descricao'] = $feriado;
        } elseif ($domingo) {
            $dia['situacao'] = 'domingo';
            $dia['descricao'] = 'Domingo';
        } else {
            // sem escala: só conta a carga se trabalhou (decidido em 11/12)
            $dia['situacao'] = 'semescala';
            $dia['descricao'] = 'Sem escala';
            if ($validas) {
                $dia['carga'] = $cargaDiaria;
            }
        }

        // diária avulsa de CLT no dia
        $diaria = $ctx['diarias'][$data] ?? null;
        if ($diaria) {
            $dia['diaria'] = [
                'coddiaria' => (int) $diaria->coddiaria,
                'unidade' => $diaria->unidade,
                'ponto' => $diaria->ponto,
            ];
            if ($diaria->ponto === 'D') {
                $dia['situacao'] = 'diaria';
                $dia['descricao'] = "Diária no {$diaria->unidade}";
                $dia['carga'] = 0;
                return $dia;
            }
            if ($diaria->ponto === null && $validas) {
                $dia['pendencias'][] = 'diaria';
            }
        }

        if ($dia['futuro']) {
            return $dia;
        }

        // trabalhado: os pares, com a hora noturna reduzida
        $real = 0;
        $noturnoReal = 0;
        foreach ($pares as [$e, $s]) {
            $real += $s - $e;
            $noturnoReal += static::sobreposicao($e, $s, 22 * 60, 29 * 60);
        }
        $noturno = $noturnoReal ? (int) round($noturnoReal * 60 / 52.5) : 0;
        $trabalhado = $real + ($noturno - $noturnoReal);
        $dia['noturno'] = $noturno;

        if ($validas) {
            $dia['ultimasaida'] = $impar ? null : $validas[count($validas) - 1];
        }

        if ($impar) {
            $dia['trabalhado'] = $trabalhado;
            $dia['saldo'] = null;
            if (!$dia['hoje']) {
                $dia['pendencias'][] = 'impar';
            }
            return $dia;
        }

        // tolerância e atraso: só com o horário escalado e o mesmo número de trechos
        $escalado = ($dia['situacao'] === 'trabalho' && !empty($escala->horario)) ? $escala->horario : null;
        if ($escalado && count($pares) === count($escalado)) {
            $soma = 0;
            $dentro = true;
            $atraso = 0;
            foreach ($pares as $i => [$e, $s]) {
                $ee = E::hm($escalado[$i][0]);
                $es = E::hm($escalado[$i][1]);
                $soma += abs($e - $ee) + abs($s - $es);
                if (abs($e - $ee) > static::TOLERANCIA_BATIDA || abs($s - $es) > static::TOLERANCIA_BATIDA) {
                    $dentro = false;
                }
                $atraso += max(0, $e - $ee) + max(0, $es - $s);
            }
            if ($dentro && $soma <= static::TOLERANCIA_DIA) {
                $dia['tolerancia'] = true;
                $trabalhado = E::minutos($escalado) + ($noturno - $noturnoReal);
            } else {
                $dia['atraso'] = $atraso;
            }
        } elseif ($escalado && $validas) {
            $dia['atraso'] = max(0, $validas[0] - E::hm($escalado[0][0]));
        }

        // falta: dia de trabalho sem nenhuma batida e sem abono
        if ($dia['carga'] > 0 && !$validas && !$dia['hoje']) {
            $abono = array_sum($abonosHora);
            if ($abono >= $dia['carga']) {
                $dia['abonado'] = $dia['carga'];
            } else {
                $dia['falta'] = true;
                return $dia;
            }
        }

        // abono de horas e amamentação contam como trabalhado, até a carga
        if ($abonosHora && $dia['carga'] > 0) {
            $dia['abonado'] = min(array_sum($abonosHora), max(0, $dia['carga'] - $trabalhado));
            $trabalhado += $dia['abonado'];
        }
        if ($amamenta && $dia['carga'] > 0) {
            $dia['amamentacao'] = min(static::AMAMENTACAO, max(0, $dia['carga'] - $trabalhado));
            $trabalhado += $dia['amamentacao'];
        }

        $dia['trabalhado'] = $trabalhado;

        if ($dia['hoje']) {
            $dia['saldo'] = null;
            return $dia;
        }

        // domingo e feriado trabalhados: Paga (tudo pago) ou Folga (dia normal)
        if ($descanso && $validas) {
            $comp = $escala->compensacao ?? null;
            if ($comp === null) {
                $dia['pendencias'][] = 'compensacao';
            }
            if ($comp === 'F') {
                // a folga a mais vem em até 15 dias (cl. 32); se não veio, destaca
                $folga = $ctx['compensadas'][(int) $escala->codescaladia] ?? null;
                $prazo = $dt->copy()->addDays(PontoDecisaoService::PRAZO_FOLGA);
                if ($folga) {
                    $dia['avisos'][] = ['texto' => 'Folga a mais em ' . Carbon::parse($folga)->format('d/m'), 'alerta' => false];
                } elseif ($prazo->toDateString() < $hoje) {
                    $dia['avisos'][] = ['texto' => 'A folga a mais não veio até ' . $prazo->format('d/m'), 'alerta' => true];
                } else {
                    $dia['avisos'][] = ['texto' => 'Espera a folga a mais até ' . $prazo->format('d/m'), 'alerta' => false];
                }
            }
            if ($comp === 'F') {
                $dia['carga'] = $cargaDiaria;
            } else {
                $dia['carga'] = 0;
            }
        }

        $saldo = $trabalhado - $dia['carga'];

        // almoço curto (art. 71, §4): indenização; não vira saldo positivo
        if ($real > 240) {
            $intervalo = 0;
            for ($i = 1; $i < count($pares); $i++) {
                $intervalo += $pares[$i][0] - $pares[$i - 1][1];
            }
            $minimo = $real > 360 ? 60 : 15;
            $dia['intervalo'] = $intervalo;
            if ($intervalo < $minimo) {
                $dia['indenizacao'] = $minimo - $intervalo;
                if ($saldo > 0) {
                    $saldo -= min($saldo, $dia['indenizacao']);
                }
            }
        }

        // menos de 11 h entre jornadas: hora extra 60%; não vira saldo positivo
        if ($validas && $anterior && $anterior['ultimasaida'] !== null) {
            $descansou = $validas[0] + 1440 - $anterior['ultimasaida'];
            if ($descansou < static::INTERJORNADA) {
                $dia['interjornada'] = static::INTERJORNADA - $descansou;
                $dia['extra60'] += $dia['interjornada'];
                if ($saldo > 0) {
                    $saldo -= min($saldo, $dia['interjornada']);
                }
            }
        }

        $dia['saldo'] = $saldo;

        // para onde vai o saldo
        if ($descanso && $validas) {
            $pago = max(0, $saldo);
            if ($feriado) {
                $dia['dobro'] += $pago;
            } else {
                $dia['extra110'] += $pago;
            }
            $restante = ($escala->compensacao ?? null) === 'F' ? min(0, $saldo) : 0;
            $dia['temBanco'] = static::temBanco($ctx, $data);
            if ($restante < 0) {
                if ($dia['temBanco']) {
                    $dia['banco'] = $restante;
                } else {
                    $dia['atrasofolha'] = -$restante;
                }
            }
            return $dia;
        }

        $dia['temBanco'] = static::temBanco($ctx, $data);
        if ($dia['temBanco']) {
            $dia['banco'] = $saldo;
        } elseif ($saldo > 0) {
            $dia['extra60'] += $saldo;
        } else {
            $dia['atrasofolha'] = -$saldo;
        }

        return $dia;
    }

    // ------------------------------------------------------------------
    // Banco de horas: quem pode
    // ------------------------------------------------------------------

    /** Tem acordo, é maior de 18 e não está gestante (nem a menos de 5 meses do parto). */
    public static function temBanco(array $ctx, string $data): bool
    {
        $col = $ctx['colaborador'];
        if (!$col->bancohoras) {
            return false;
        }
        if ($col->nascimento && Carbon::parse($col->nascimento)->addYears(18)->toDateString() > $data) {
            return false;
        }
        foreach ($ctx['gestacoes'] as $g) {
            if ($g->inicio > $data) {
                continue;
            }
            $fimImpedimento = static::fimImpedimentoGestacao($g);
            if ($fimImpedimento === null || $data <= $fimImpedimento) {
                return false;
            }
        }
        return true;
    }

    /**
     * Até quando a gestação tira do banco: 5 meses depois do parto; na perda até a
     * 23ª semana (aborto), 2 semanas depois; da 23ª em diante conta como parto.
     * Null = ainda gestante.
     */
    public static function fimImpedimentoGestacao(object $g): ?string
    {
        if ($g->parto) {
            return Carbon::parse($g->parto)->addMonthsNoOverflow(5)->toDateString();
        }
        if ($g->perda) {
            return (int) $g->semanasperda < 23
                ? Carbon::parse($g->perda)->addWeeks(2)->toDateString()
                : Carbon::parse($g->perda)->addMonthsNoOverflow(5)->toDateString();
        }
        return null;
    }

    // ------------------------------------------------------------------
    // Semanas (DSR) e totais
    // ------------------------------------------------------------------

    /** Semana com falta ou atraso sem justificativa: o gerente ou o RH decide o DSR. */
    public static function semanas(array $ctx, array $dias, string $hoje): array
    {
        $porSemana = [];
        foreach ($dias as $d) {
            $seg = E::segunda($d['data'])->toDateString();
            $porSemana[$seg][] = $d;
        }
        $ret = [];
        foreach ($porSemana as $seg => $lista) {
            $faltas = count(array_filter($lista, fn($d) => $d['falta']));
            $atrasos = count(array_filter($lista, fn($d) => $d['atraso'] > 0 && !$d['tolerancia']));
            $domingo = Carbon::parse($seg)->addDays(6)->toDateString();
            $decisao = $ctx['dsr'][$seg] ?? null;
            $dsr = null;
            if ($faltas || $atrasos) {
                if ($decisao) {
                    $dsr = $decisao->desconta ? 'desconta' : 'mantem';
                } elseif ($domingo < $hoje) {
                    $dsr = 'pendente';
                } else {
                    $dsr = 'aberta';
                }
            }
            $ret[] = [
                'inicio' => $seg,
                'fim' => $domingo,
                'faltas' => $faltas,
                'atrasos' => $atrasos,
                'dsr' => $dsr,
                'motivo' => $decisao->motivo ?? null,
            ];
        }
        return $ret;
    }

    public static function totais(array $dias, array $semanas): array
    {
        $t = [
            'carga' => 0, 'trabalhado' => 0,
            'extra60' => 0, 'extra110' => 0, 'dobro' => 0,
            'indenizacao' => 0, 'interjornada' => 0, 'noturno' => 0,
            'faltas' => 0, 'atrasofolha' => 0, 'banco' => 0,
            'abonado' => 0, 'dsr' => 0, 'impares' => 0,
        ];
        foreach ($dias as $d) {
            foreach (['carga', 'trabalhado', 'extra60', 'extra110', 'dobro', 'indenizacao',
                'interjornada', 'noturno', 'atrasofolha', 'banco', 'abonado'] as $k) {
                $t[$k] += (int) $d[$k];
            }
            $t['faltas'] += $d['falta'] ? 1 : 0;
            $t['impares'] += in_array('impar', $d['pendencias'], true) ? 1 : 0;
        }
        foreach ($semanas as $s) {
            $t['dsr'] += $s['dsr'] === 'desconta' ? 1 : 0;
        }
        return $t;
    }

    public static function textoPendencia(string $tipo): string
    {
        return [
            'impar' => 'Batida ímpar: falta uma entrada ou uma saída',
            'compensacao' => 'Domingo ou feriado trabalhado sem Paga ou Folga',
            'diaria' => 'Diária com batida: as horas ficam com a diária ou com o ponto?',
            'dsr' => 'Semana com falta ou atraso: desconta o DSR?',
            'banco' => 'Saldo negativo no fim do semestre: desconta na folha ou passa para o seguinte?',
        ][$tipo] ?? $tipo;
    }

    /** Minutos de [a, b] dentro de [x, y]. */
    public static function sobreposicao(int $a, int $b, int $x, int $y): int
    {
        return max(0, min($b, $y) - max($a, $x));
    }
}
