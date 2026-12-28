<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Mg\Escala\EscalaService as E;

/**
 * A conta do ponto (TASK-312, acertada nas TASK-316, TASK-336 e TASK-339; doc-12).
 * Recebe o contexto lido pelo PontoService::contexto e devolve cada dia apurado, as
 * semanas (DSR), os totais do período e as pendências. Não lê nem grava nada.
 *
 * Minutos contados a partir da meia-noite do dia. A batida é do dia do ponto dela
 * (tblbatida.codpontodia); sem dia, a de até as 5h é do dia anterior.
 *
 * A conta do ponto é a SUGESTÃO, e o RH decide no dia (é soberano): a carga e os
 * totalizadores do dia corrigido (correcao) valem no lugar dela, e no período
 * fechado vale o gravado. A única trava é fechar com as batidas:
 *   banco + extra - falta - atraso - abono + desconsiderado = trabalhado - carga
 * Adicional noturno, intervalo, interjornada e DSR ficam à parte. Lei e convenção
 * viram aviso, nunca trava.
 *
 * A sugestão (decidida nas TASK-311 e TASK-316):
 * - Carga do dia = carga semanal do cargo ÷ 5, em dia de trabalho da escala e em
 *   dia trabalhado sem escala. Trabalhado = o que as batidas dão, com a hora
 *   noturna (22h às 5h) reduzida: 52min30s valem 1 h.
 * - Tolerância (art. 58): só com escala; cada batida a até 5 min do escalado e a
 *   soma até 10 min: a diferença para o escalado é desconsiderada. Quem tem banco
 *   leva a diferença para lá, a mais e a menos (TASK-379).
 * - Batida repetida (menos de 5 min da anterior): na entrada vale a primeira, na
 *   saída a segunda. O gerente ou o RH troca (desconsiderada true/false).
 * - Almoço curto (art. 71, §4): intervalo, a indenizar; o que ele deu a mais
 *   no saldo é desconsiderado. Menos de 11 h entre jornadas: interjornada, a
 *   pagar como extra; o que deu a mais no saldo também é desconsiderado. Quem faltou
 *   um dos turnos da escala não leva o intervalo de 15 min (TASK-379).
 * - Falta (dia de trabalho sem batida): falta, ou abono até as horas do atestado.
 *   Atestado de dia inteiro com batida, abono de horas e amamentação: abono até a
 *   carga; o que passar da carga no atestado de dia inteiro é desconsiderado.
 * - Domingo e feriado trabalhados: com a folga a mais marcada (codpontodiacompensada)
 *   a carga é a do dia e o que passar dela é extra com o percentual do domingo ou do
 *   feriado; sem ela, carga zero e tudo extra (paga), com a pendência até o RH decidir.
 * - Saldo vai ao banco para quem tem acordo, até 2 h por dia; o que passar é hora
 *   extra (TASK-379). Sem banco, positivo = hora extra e negativo = atraso. Menor de
 *   18, gestante (até 5 meses depois do parto) e banco no domingo ou feriado: só aviso
 *   (TASK-336).
 * - Diária de CLT com batida: a conta normal, com a pendência até o RH decidir se as
 *   horas ficam com a diária (desconsiderado) ou no ponto.
 * - Os percentuais vêm da convenção vigente no dia (tblconvencao).
 * - Faltou um turno da escala (TASK-374, TASK-375): veio menos vezes do que os
 *   turnos do dia (o atestado ou abono de horas cobre um), e faltam os de menos da
 *   metade de presença; quem trabalhou direto pelos dois turnos não faltou. As
 *   horas vão para horas falta (o totalizador atraso), também de quem tem banco.
 * - As ocorrências do dia (TASK-375) ficam à parte das contas: faltou o turno,
 *   chegou atrasado (só a primeira entrada) e saiu antes (só a última saída), fora
 *   da tolerância; intervalo maior que 2 h, mais de 2 h extras, mais de 6 h direto,
 *   7º dia seguido sem folga e domingo sem folga são aviso. O RH ignora a ocorrência;
 *   ignorar a falta de turno manda as horas para o banco e tira o DSR.
 * - A semana do DSR é do período do domingo, com os 7 dias. O desconto é marcado no
 *   dia (Lei 605/49, art. 6º): o ponto marca a falta do dia e a de um turno; o
 *   gerente ou o RH marca e desmarca (o RH em qualquer dia), enquanto o período do
 *   domingo estiver aberto. A semana desconta se algum dia estiver marcado, e vale
 *   um dia de trabalho, a carga semanal ÷ 6 (Portaria MTE 2.041/2026). Atraso não
 *   desconta, nem o almoço fora da escala. O dsr gravado num domingo antes da
 *   TASK-375 continua valendo.
 */
class PontoApuracaoService
{
    const TOLERANCIA_BATIDA = 5;
    const TOLERANCIA_DIA = 10;
    const REPETIDA = 5;
    const VIRADA = 300;       // 5h: a batida antes disso é do dia anterior
    const INTERJORNADA = 660; // 11 h
    const AMAMENTACAO = 60;   // 2 × 30 min

    // As ocorrências do dia (TASK-375): os fatos das batidas contra a escala e a lei,
    // fora das contas. Valem sozinhas; o RH ignora (tblpontodiaocorrencia).
    const OCORRENCIAS = [
        'turno' => 'Falta de turno',
        'entrada' => 'Chegou atrasado',
        'saida' => 'Saiu antes',
        'intervalolongo' => 'Intervalo maior que 2 h',
        'jornada' => 'Mais de 2 h extras no dia',
        'continuo' => 'Mais de 6 h direto',
        'seguido' => '7º dia seguido sem folga',
        'domingo' => 'Domingo sem folga',
    ];
    const INTERVALO_MAXIMO = 120; // art. 71: o intervalo de mais de 2 h pede acordo
    const FOLGA_AVISO = 10; // intervalo e 6 h direto só avisam quando passam 10 min do limite
    const EXTRA_MAXIMA = 120;     // art. 59: até 2 h extras no dia
    const CONTINUO_MAXIMO = 360;  // art. 71: mais de 6 h pede intervalo
    const DIAS_SEGUIDOS = 7;      // OJ 410 do TST: a folga depois do 7º dia
    const DOMINGOS = 3;           // Lei 10.101/2000, art. 6º; a mulher, 2 (art. 386)

    // Os totalizadores do dia (TASK-336, TASK-339). Os do saldo fecham com as batidas;
    // os outros ficam à parte.
    const TOTALIZADORES_SALDO = ['banco', 'extra', 'falta', 'atraso', 'abono', 'desconsiderado'];
    const TOTALIZADORES = ['banco', 'extra', 'falta', 'atraso', 'abono', 'desconsiderado',
        'noturno', 'intervalo', 'interjornada', 'dsr'];
    // os que levam sinal; os outros são minutos positivos
    const TOTALIZADORES_SINAL = ['banco', 'desconsiderado'];

    const TIPOS_ATESTADO = [
        'atestado' => 'Atestado médico',
        'amamentacao' => 'Amamentação',
        'filho' => 'Consulta de filho',
        'vestibular' => 'Vestibular',
        'abono' => 'Abono',
    ];

    /**
     * Apura [ini, fim]. Calcula desde a segunda da semana do início (a semana do
     * DSR do primeiro domingo tem os 7 dias) e o dia de antes (interjornada).
     * $opcoes [data => [...]]: a conta pedida para um dia (PontoDecisaoService):
     * carga e diaria (true = as horas ficam com a diária).
     */
    public static function apurar(array $ctx, Carbon $ini, Carbon $fim, ?string $hoje = null, array $opcoes = []): array
    {
        $hoje = $hoje ?? Carbon::today()->toDateString();
        $porDia = static::batidasPorDia($ctx['batidas'], $ctx['dias']);
        $ctx['presenca'] = static::presenca($porDia);

        $todos = [];
        $anterior = null;
        $d = E::segunda($ini)->subDay();
        while ($d->lte($fim)) {
            $data = $d->toDateString();
            $dia = static::apurarDia($ctx, $data, $porDia[$data] ?? [], $anterior, $hoje, $opcoes[$data] ?? []);
            $todos[$data] = $dia;
            $anterior = $dia;
            $d->addDay();
        }

        // o DSR da semana, pelos dias marcados, depois de a semana estar apurada
        $semanas = static::semanas($ctx, $todos, PontoService::domingos($ini, $fim));

        $dias = [];
        foreach ($todos as $data => $dia) {
            if ($data < $ini->toDateString()) {
                continue;
            }
            $dia['avisos'] = array_merge($dia['avisos'], static::avisosConta($ctx, $dia), static::avisosFolga($ctx, $dia, $hoje));
            $dias[] = $dia;
        }

        $totais = static::totais($dias, $semanas);

        $pendencias = [];
        foreach ($dias as $dia) {
            foreach ($dia['pendencias'] as $p) {
                $pendencias[] = ['data' => $dia['data'], 'tipo' => $p, 'texto' => static::textoPendencia($p)];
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

    /**
     * [data => [batidas]]: a batida com o dia do ponto vai nele; a sem dia, a de até
     * as 5h vai no dia anterior. min = minutos desde a meia-noite do dia.
     */
    public static function batidasPorDia(array $batidas, array $dias = []): array
    {
        $dataDoDia = [];
        foreach ($dias as $data => $d) {
            $dataDoDia[(int) $d->codpontodia] = $data;
        }
        $ret = [];
        foreach ($batidas as $b) {
            $t = Carbon::parse($b->batida);
            $data = isset($b->codpontodia) && isset($dataDoDia[(int) $b->codpontodia])
                ? $dataDoDia[(int) $b->codpontodia]
                : ($t->hour * 60 + $t->minute < static::VIRADA ? $t->copy()->subDay()->toDateString() : $t->toDateString());
            $min = (int) Carbon::parse($data)->startOfDay()->diffInMinutes($t->copy()->second(0), false);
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
                // bateu com usuário e senha e o RH ainda não conferiu nas ocorrências
                'aconferir' => (bool) ($b->aconferir ?? false),
                // o RH pôs a batida em outro dia (TASK-339)
                'outrodia' => $data !== ($t->hour * 60 + $t->minute < static::VIRADA
                    ? $t->copy()->subDay()->toDateString() : $t->toDateString()),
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

    /**
     * O dia: a situação, as batidas, a sugestão do ponto e a conta que vale (a do
     * RH ou a gravada no fechamento, quando houver). $opcoes: ver apurar().
     */
    public static function apurarDia(array $ctx, string $data, array $batidas, ?array $anterior, string $hoje, array $opcoes = []): array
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
            'situacao' => null,        // trabalho, folga, feriado, domingo, afastado, semescala, fora
            'descricao' => null,
            'codpontodia' => $escala->codpontodia ?? null,
            'escala' => $escala ? [
                'codpontodia' => $escala->codpontodia,
                'tipo' => $escala->tipo,
                'horario' => $escala->horario,
                'turnos' => $escala->turnos,
                'unidade' => $escala->unidade,
                'compensacao' => null,
                'status' => $escala->status,
            ] : null,
            'feriado' => $feriado,
            'batidas' => $batidas,
            'impar' => $impar,
            'carga' => 0,
            'cargasugerida' => 0,
            'trabalhado' => 0,
            'saldo' => 0,
            'atraso' => 0,             // o atraso contra a escala (oferece o abono), não o totalizador
            'tolerancia' => false,
            'turnofaltado' => false,   // faltou um turno da escala e o RH não ignorou
            'ocorrencias' => [],       // as do dia (TASK-375), com as ignoradas
            'dsrsugerido' => false,    // o ponto desconta o DSR por este dia (falta do dia ou de turno)
            'dsrdecisao' => null,      // o gerente ou o RH marcou (true) ou desmarcou (false)
            'dsrusuario' => null,
            'dsralteracao' => null,
            'descontadsr' => false,    // o que vale: a decisão, senão a sugestão
            'abonodia' => null,
            'intervalo' => null,
            // a conta que vale (derivados), de totalizadores
            'banco' => 0,
            'extras' => [],            // [percentual => minutos]
            'extra' => 0,
            'falta' => false,
            'faltahoras' => 0,
            'atrasofolha' => 0,
            'abonado' => 0,
            'desconsiderado' => 0,
            'noturno' => 0,
            'indenizacao' => 0,
            'interjornada' => 0,
            'dsr' => 0,
            'temBanco' => (bool) $col->bancohoras,
            'totalizadores' => [],     // a conta que vale
            'sugestao' => [],          // a do ponto
            'gravado' => false,        // vale a do RH (corrigido) ou a do fechamento
            'corrigido' => false,
            'correcao' => null,
            'convencao' => null,
            'atestados' => [],
            'diaria' => null,
            'pendencias' => [],
            'avisos' => [],
            'futuro' => $data > $hoje,
            'hoje' => $data === $hoje,
            'ultimasaida' => null,
        ];

        // antes do início do ponto tudo fica de fora
        if ($data < PontoService::inicio()) {
            return static::fora($dia, 'Antes do início do ponto');
        }
        // fora do contrato
        if ($data < $col->contratacao || ($col->rescisao && $data > $col->rescisao)) {
            $dia = static::fora($dia, $data < $col->contratacao ? 'Antes da admissão' : 'Depois da rescisão');
            if ($validas) {
                $dia['avisos'][] = ['texto' => 'Batida fora do contrato', 'alerta' => true];
            }
            return $dia;
        }
        // quem não bate ponto (art. 62) tem escala e não tem conta
        if (!$col->bateponto) {
            return static::fora($dia, 'Não bate ponto');
        }

        $conv = PontoService::convencaoNoDia($ctx['convencoes'], $data);
        $dia['convencao'] = (int) $conv->codconvencao;

        // atestados e abonos do dia
        $abonoDia = null;
        $abonosHora = [];
        $faixasAbono = [];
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
                $faixasAbono[] = [E::hm($a->horainicio), E::hm($a->horafim)];
            } else {
                $abonoDia = static::TIPOS_ATESTADO[$a->tipo] ?? $a->tipo;
            }
        }

        $afastamento = E::afastamentoNoDia($ctx['afastamentos'], $data);
        $domingo = $dow === 7;
        $descanso = $domingo || $feriado;

        // o dia que só existe pela batida, com todas desconsideradas, é dia sem escala
        $soDaBatida = $escala && $escala->motivo === PontoDiaService::MOTIVO_BATIDA && !$validas;

        // situação e carga sugerida
        $carga = 0;
        if ($afastamento || ($abonoDia && !$validas)) {
            $dia['situacao'] = 'afastado';
            $dia['descricao'] = $afastamento ?: $abonoDia;
        } elseif ($escala && $escala->tipo === 'T' && !$soDaBatida) {
            $dia['situacao'] = 'trabalho';
            $carga = $cargaDiaria;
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
                $carga = $cargaDiaria;
            }
        }

        // domingo e feriado trabalhados: com a folga a mais marcada, a carga do dia;
        // sem ela, tudo pago (carga zero) e a pendência até o RH decidir
        $compensada = $escala ? ($ctx['compensadas'][(int) $escala->codpontodia] ?? null) : null;
        if ($descanso && $validas) {
            $carga = $compensada ? $cargaDiaria : 0;
        }

        // diária avulsa de CLT no dia: as horas ficam com a diária ou entram no ponto
        $diaria = $ctx['diarias'][$data] ?? null;
        $comDiaria = false;
        if ($diaria) {
            $dia['diaria'] = [
                'coddiaria' => (int) $diaria->coddiaria,
                'unidade' => $diaria->unidade,
                'ponto' => null,
            ];
            if (!empty($opcoes['diaria'])) {
                $comDiaria = true;
                $carga = 0;
            }
        }
        if (array_key_exists('carga', $opcoes) && $opcoes['carga'] !== null) {
            $carga = (int) $opcoes['carga'];
        }
        $dia['cargasugerida'] = $carga;

        // trabalhado: os pares, com a hora noturna reduzida
        $real = 0;
        $noturnoReal = 0;
        foreach ($pares as [$e, $s]) {
            $real += $s - $e;
            $noturnoReal += static::sobreposicao($e, $s, 22 * 60, 29 * 60);
        }
        $noturno = $noturnoReal ? (int) round($noturnoReal * 60 / 52.5) : 0;
        $trabalhado = $real + ($noturno - $noturnoReal);
        $dia['trabalhado'] = $dia['futuro'] ? 0 : $trabalhado;
        if ($validas && !$impar) {
            $dia['ultimasaida'] = $validas[count($validas) - 1];
        }

        // a sugestão do ponto
        $t = static::vazio();
        $temConta = !$dia['futuro'] && !$dia['hoje'] && !$impar;
        if ($temConta) {
            $rest = $trabalhado - $carga;

            if ($comDiaria) {
                // as horas ficam com a diária
                $t['desconsiderado'] += $rest;
                $rest = 0;
            } elseif ($carga > 0 && !$validas) {
                // falta: o dia de trabalho sem batida; o abono de horas cobre o que der
                $t['abono'] = min(array_sum($abonosHora), $carga);
                $t['falta'] = $carga - $t['abono'];
                $rest = 0;
            } elseif ($abonoDia) {
                // atestado ou abono de dia inteiro com batida: fica na carga (TASK-316)
                $dia['abonodia'] = $abonoDia;
                $dia['descricao'] = $abonoDia;
                if ($rest < 0) {
                    $t['abono'] = -$rest;
                } else {
                    $t['desconsiderado'] += $rest;
                }
                $rest = 0;
            } else {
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
                        // quem tem banco leva os minutos para lá, a mais e a menos (TASK-379)
                        if (!$dia['temBanco'] || $descanso) {
                            $dif = $real - E::minutos($escalado);
                            $t['desconsiderado'] += $dif;
                            $rest -= $dif;
                        }
                    } else {
                        $dia['atraso'] = $atraso;
                    }
                } elseif ($escalado && $validas) {
                    $dia['atraso'] = max(0, $validas[0] - E::hm($escalado[0][0]));
                }
                // as ocorrências do dia: [ocorrencia => [minutos, detalhe]] (TASK-375)
                $oc = [];
                $faltados = ($escalado && $validas) ? static::turnosFaltados($escalado, $pares, $faixasAbono) : [];
                if ($faltados) {
                    $min = 0;
                    $faixas = [];
                    foreach ($faltados as $i) {
                        $min += (E::hm($escalado[$i][1]) - E::hm($escalado[$i][0]) + 1440) % 1440;
                        $faixas[] = "{$escalado[$i][0]}–{$escalado[$i][1]}";
                    }
                    $oc['turno'] = [$min, implode(' e ', $faixas)];
                    $dia['turnofaltado'] = !static::ignorada($ctx, $data, 'turno', $min);
                }
                // chegou atrasado: só a primeira entrada; saiu antes: só a última saída
                if ($escalado && $validas && !$dia['tolerancia']) {
                    $ultimo = count($escalado) - 1;
                    $atrasou = $validas[0] - E::hm($escalado[0][0]);
                    if (!in_array(0, $faltados, true) && $atrasou > static::TOLERANCIA_BATIDA) {
                        $oc['entrada'] = [$atrasou, null];
                    }
                    $adiantou = E::hm($escalado[$ultimo][1]) - $validas[count($validas) - 1];
                    if (!in_array($ultimo, $faltados, true) && $adiantou > static::TOLERANCIA_BATIDA) {
                        $oc['saida'] = [$adiantou, null];
                    }
                }

                // abono de horas e amamentação, até a carga
                if ($carga > 0 && $rest < 0 && $abonosHora) {
                    $a = min(array_sum($abonosHora), -$rest);
                    $t['abono'] += $a;
                    $rest += $a;
                }
                if ($carga > 0 && $rest < 0 && $amamenta) {
                    $a = min(static::AMAMENTACAO, -$rest);
                    $t['abono'] += $a;
                    $rest += $a;
                }

                // almoço curto (art. 71, §4): indenizado à parte; não vira saldo. Quem faltou
                // um dos turnos da escala, com atestado ou não, não tinha o intervalo de 15 min
                // a fazer (TASK-379); o de mais de 6 h trabalhadas continua devido
                $faltouTurno = $escalado && $validas && static::turnosFaltados($escalado, $pares);
                if ($real > 360 || ($real > 240 && !$faltouTurno)) {
                    $intervalo = 0;
                    for ($i = 1; $i < count($pares); $i++) {
                        $intervalo += $pares[$i][0] - $pares[$i - 1][1];
                    }
                    $minimo = $real > 360 ? 60 : 15;
                    $dia['intervalo'] = $intervalo;
                    if ($intervalo < $minimo) {
                        $t['intervalo'] = $minimo - $intervalo;
                        if ($rest > 0) {
                            $x = min($rest, $t['intervalo']);
                            $t['desconsiderado'] += $x;
                            $rest -= $x;
                        }
                    }
                }

                // menos de 11 h entre jornadas: pago à parte; não vira saldo
                if ($validas && $anterior && ($anterior['ultimasaida'] ?? null) !== null) {
                    $descansou = $validas[0] + 1440 - $anterior['ultimasaida'];
                    if ($descansou < static::INTERJORNADA) {
                        $t['interjornada'] = static::INTERJORNADA - $descansou;
                        if ($rest > 0) {
                            $x = min($rest, $t['interjornada']);
                            $t['desconsiderado'] += $x;
                            $rest -= $x;
                        }
                    }
                }
                $t['noturno'] = $noturno;

                // para onde vai o que sobra
                if ($descanso && $validas) {
                    $pct = $feriado ? (float) $conv->percentualferiado : (float) $conv->percentualdomingo;
                    if ($rest > 0) {
                        $t['extras'][static::chavePercentual($pct)] = $rest;
                    } elseif ($rest < 0 && $dia['temBanco']) {
                        $t['banco'] = $rest;
                    } elseif ($rest < 0) {
                        $t['atraso'] = -$rest;
                    }
                } elseif ($dia['temBanco'] && !($dia['turnofaltado'] && $rest < 0)) {
                    // o turno faltado vai para horas falta, também de quem tem banco; no banco
                    // entram até 2 h por dia, e o que passar é hora extra (TASK-379)
                    $t['banco'] = min($rest, static::EXTRA_MAXIMA);
                    if ($rest > static::EXTRA_MAXIMA) {
                        $t['extras'][static::chavePercentual((float) $conv->percentualextra)] = $rest - static::EXTRA_MAXIMA;
                    }
                } elseif ($rest > 0) {
                    $t['extras'][static::chavePercentual((float) $conv->percentualextra)] = $rest;
                } else {
                    $t['atraso'] = -$rest;
                }

                // os limites da lei: só aviso (TASK-375)
                if ($validas) {
                    $longo = 0;
                    for ($i = 1; $i < count($pares); $i++) {
                        $passou = $pares[$i][0] - $pares[$i - 1][1] - static::INTERVALO_MAXIMO;
                        if ($passou > static::FOLGA_AVISO) {
                            $longo += $passou;
                        }
                    }
                    if ($longo > 0) {
                        $oc['intervalolongo'] = [$longo, null];
                    }
                    $limite = ($carga > 0 ? $carga : 480) + static::EXTRA_MAXIMA;
                    if ($trabalhado > $limite) {
                        $oc['jornada'] = [$trabalhado - $limite, null];
                    }
                    $direto = 0;
                    foreach ($pares as [$e, $s]) {
                        $passou = $s - $e - static::CONTINUO_MAXIMO;
                        if ($passou > static::FOLGA_AVISO) {
                            $direto += $passou;
                        }
                    }
                    if ($direto > 0) {
                        $oc['continuo'] = [$direto, null];
                    }
                    $presenca = $ctx['presenca'] ?? [];
                    if (static::diasSeguidos($presenca, $data) >= static::DIAS_SEGUIDOS) {
                        $oc['seguido'] = [$trabalhado, null];
                    }
                    $limiteDomingos = (int) ($col->codsexo ?? 0) === 2 ? 2 : static::DOMINGOS;
                    if ($domingo && static::domingosSeguidos($presenca, $data) >= $limiteDomingos) {
                        $oc['domingo'] = [$trabalhado, "{$limiteDomingos}ª semana sem domingo de folga"];
                    }
                }
                $dia['ocorrencias'] = static::listaOcorrencias($ctx, $data, $oc);
            }
        }
        $dia['sugestao'] = static::lista($t);

        // a conta que vale: a do RH ou a do fechamento; senão, a sugestão
        $fechado = ($ctx['fechadoate'] ?? null) && $data <= $ctx['fechadoate'];

        // o fechado mostra as ocorrências gravadas, com a decisão do RH
        if ($fechado) {
            $dia['ocorrencias'] = static::ocorrenciasGravadas($ctx, $data, $dia['ocorrencias']);
            $dia['turnofaltado'] = (bool) array_filter($dia['ocorrencias'],
                fn($o) => $o['ocorrencia'] === 'turno' && !$o['ignorada']);
        }

        // pendências: o que o ponto não decide sozinho (o fechado não se decide mais)
        if ($impar && !$dia['hoje'] && !$dia['futuro'] && !$fechado) {
            $dia['pendencias'][] = 'impar';
        }
        if ($escala && ($escala->correcao || $fechado)) {
            $dia['gravado'] = true;
            $dia['corrigido'] = (bool) $escala->correcao;
            $dia['carga'] = (int) $escala->carga;
            foreach ($ctx['totalizadores'][$data] ?? [] as $l) {
                $pct = $l->percentual !== null ? static::chavePercentual((float) $l->percentual) : null;
                $dia['totalizadores'][] = static::totalizador($l->totalizador, $pct, (int) $l->minutos);
            }
        } elseif ($fechado) {
            // dia sem escala no período fechado: sem conta
            $dia['gravado'] = true;
            if ($validas) {
                $dia['avisos'][] = ['texto' => 'Batida depois do fechamento: o dia não tem escala', 'alerta' => true];
            }
        } else {
            $dia['carga'] = $carga;
            $dia['totalizadores'] = $dia['sugestao'];
        }
        // o dia fechado mostra a conta gravada, mesmo que tenha chegado batida depois
        $dia['saldo'] = $temConta || ($fechado && $escala) ? 0 : null;
        $dia = static::derivados($dia);

        // o DSR por este dia: o ponto marca a falta do dia e a de um turno; vale a
        // marca do gerente ou do RH (TASK-375)
        $dia['dsrsugerido'] = ($dia['falta'] || $dia['turnofaltado']) && $dia['situacao'] !== 'fora';
        if ($dec = $ctx['dsr'][$data] ?? null) {
            $dia['dsrdecisao'] = (bool) $dec->descontadsr;
            $dia['dsrusuario'] = $dec->usuariodecisaodsr;
            $dia['dsralteracao'] = $dec->decisaodsr;
        }
        $dia['descontadsr'] = $dia['dsrdecisao'] ?? $dia['dsrsugerido'];

        if ($fechado && $escala && static::somaSaldo($dia['totalizadores']) !== $trabalhado - $dia['carga']) {
            $dia['avisos'][] = ['texto' => 'Batida depois do fechamento: a conta do dia não muda', 'alerta' => true];
        }

        if (!$dia['corrigido'] && !$fechado) {
            if ($descanso && $validas && !$compensada && !$dia['futuro']) {
                $dia['pendencias'][] = 'compensacao';
            }
            if ($diaria && $validas && !$dia['futuro']) {
                $dia['pendencias'][] = 'diaria';
            }
        }
        // Paga ou Folga no domingo e no feriado trabalhados
        if ($descanso && $validas && $dia['escala']) {
            if ($compensada) {
                $dia['escala']['compensacao'] = 'F';
            } elseif ($dia['corrigido']) {
                $dia['escala']['compensacao'] = $dia['carga'] > 0 ? 'F' : 'P';
            }
        }
        // as horas da diária: com a diária (D) ou no ponto (P), pelo que o RH decidiu
        if ($dia['diaria'] && $dia['corrigido']) {
            $dia['diaria']['ponto'] = $dia['carga'] === 0 && $dia['desconsiderado'] === $trabalhado && $trabalhado > 0 ? 'D' : 'P';
        }

        if ($temConta && $dia['situacao'] !== 'fora') {
            $dia['correcao'] = [
                'trabalhado' => $trabalhado,
                'carga' => $dia['carga'],
                'cargasugerida' => $carga,
                'alvo' => $trabalhado - $dia['carga'],
                'percentuais' => array_values(array_unique(array_map(
                    fn($p) => static::chavePercentual((float) $p),
                    [$conv->percentualextra, $conv->percentualdomingo, $conv->percentualferiado]
                ))),
                'sugestao' => $dia['sugestao'],
                'corrigida' => $dia['corrigido'],
                'mudou' => $dia['gravado'] && static::somaSaldo($dia['totalizadores']) !== $trabalhado - $dia['carga'],
                'usuario' => $escala->usuariocorrecao ?? null,
                'alteracao' => $escala->correcao ?? null,
            ];
        }
        return $dia;
    }

    private static function fora(array $dia, string $descricao): array
    {
        $dia['situacao'] = 'fora';
        $dia['descricao'] = $descricao;
        $dia['trabalhado'] = 0;
        $dia['saldo'] = null;
        return $dia;
    }

    /** Os minutos da sugestão, por totalizador, antes de virar a lista. */
    private static function vazio(): array
    {
        return ['banco' => 0, 'extras' => [], 'falta' => 0, 'atraso' => 0, 'abono' => 0, 'desconsiderado' => 0,
            'noturno' => 0, 'intervalo' => 0, 'interjornada' => 0];
    }

    /** A lista de totalizadores, só os que têm valor. */
    private static function lista(array $t): array
    {
        $ret = [];
        if ($t['banco'] !== 0) {
            $ret[] = static::totalizador('banco', null, $t['banco']);
        }
        ksort($t['extras'], SORT_NUMERIC);
        foreach ($t['extras'] as $pct => $min) {
            if ($min > 0) {
                $ret[] = static::totalizador('extra', (string) $pct, $min);
            }
        }
        foreach (['falta', 'atraso', 'abono', 'desconsiderado', 'noturno', 'intervalo', 'interjornada'] as $k) {
            if ($t[$k] !== 0) {
                $ret[] = static::totalizador($k, null, $t[$k]);
            }
        }
        return $ret;
    }

    /** Os campos do dia que as telas, o espelho e o AEJ leem, tirados dos totalizadores. */
    public static function derivados(array $dia): array
    {
        $dia['banco'] = 0;
        $dia['extras'] = [];
        $dia['falta'] = false;
        $dia['faltahoras'] = 0;
        foreach (['atrasofolha', 'abonado', 'desconsiderado', 'noturno', 'indenizacao', 'interjornada', 'dsr'] as $k) {
            $dia[$k] = 0;
        }
        foreach ($dia['totalizadores'] as $t) {
            $m = (int) $t['minutos'];
            match ($t['totalizador']) {
                'banco' => $dia['banco'] += $m,
                'extra' => $dia['extras'][$t['percentual']] = ($dia['extras'][$t['percentual']] ?? 0) + $m,
                'falta' => $dia['faltahoras'] += $m,
                'atraso' => $dia['atrasofolha'] += $m,
                'abono' => $dia['abonado'] += $m,
                'desconsiderado' => $dia['desconsiderado'] += $m,
                'noturno' => $dia['noturno'] += $m,
                'intervalo' => $dia['indenizacao'] += $m,
                'interjornada' => $dia['interjornada'] += $m,
                'dsr' => $dia['dsr'] += $m,
                default => null,
            };
        }
        ksort($dia['extras'], SORT_NUMERIC);
        $dia['extra'] = array_sum($dia['extras']);
        $dia['falta'] = $dia['faltahoras'] > 0;
        // o saldo do dia é o que mexe na folha e no banco: a falta aparece à parte, e o
        // abono e o desconsiderado não mexem
        if ($dia['saldo'] !== null) {
            $dia['saldo'] = $dia['banco'] + $dia['extra'] - $dia['atrasofolha'];
        }
        return $dia;
    }

    // ------------------------------------------------------------------
    // Os totalizadores
    // ------------------------------------------------------------------

    public static function totalizador(string $totalizador, ?string $percentual, int $minutos): array
    {
        return [
            'totalizador' => $totalizador,
            'percentual' => $percentual,
            'minutos' => $minutos,
            'saldo' => in_array($totalizador, static::TOTALIZADORES_SALDO, true),
        ];
    }

    /** O que os do saldo somam: banco + extra - falta - atraso - abono + desconsiderado. */
    public static function somaSaldo(array $lista): int
    {
        $soma = 0;
        foreach ($lista as $t) {
            $soma += match ($t['totalizador']) {
                'banco', 'extra', 'desconsiderado' => (int) $t['minutos'],
                'falta', 'atraso', 'abono' => -(int) $t['minutos'],
                default => 0,
            };
        }
        return $soma;
    }

    /** A chave do percentual: 60, 110, 100, 62.5. */
    public static function chavePercentual(float $pct): string
    {
        return rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');
    }

    /** Os avisos da conta que vale: não fecha com as batidas, e o que a lei não deixa. */
    public static function avisosConta(array $ctx, array $dia): array
    {
        $ret = [];
        $corr = $dia['correcao'] ?? null;
        if ($corr && $corr['mudou']) {
            $ret[] = [
                'texto' => $dia['corrigido']
                    ? 'As batidas mudaram depois da correção do RH: corrija as contas de novo'
                    : 'As batidas mudaram depois do fechamento: as contas não fecham',
                'alerta' => true,
            ];
        }
        if ((int) $dia['banco'] !== 0) {
            if ($motivo = static::impedimentoBanco($ctx, $dia['data'])) {
                $ret[] = ['texto' => "{$motivo}: a lei não permite banco de horas", 'alerta' => true];
            }
            if ($dia['feriado'] || (int) $dia['diasemana'] === 7) {
                $ret[] = ['texto' => 'Banco de horas no ' . ($dia['feriado'] ? 'feriado' : 'domingo')
                    . ': a convenção não permite', 'alerta' => true];
            }
        }
        if ($dia['corrigido'] && $dia['desconsiderado'] > static::TOLERANCIA_DIA
            && !($dia['diaria']['ponto'] ?? null)) {
            $ret[] = ['texto' => 'Horas trabalhadas que não vão ao banco nem à folha: '
                . E::formataMinutos($dia['desconsiderado']), 'alerta' => false];
        }
        return $ret;
    }

    /**
     * Domingo ou feriado trabalhado com Folga: a folga a mais vem no prazo da
     * convenção (TASK-316).
     */
    public static function avisosFolga(array $ctx, array $dia, string $hoje): array
    {
        if (($dia['escala']['compensacao'] ?? null) !== 'F') {
            return [];
        }
        $folga = $ctx['compensadas'][(int) $dia['codpontodia']] ?? null;
        $prazo = Carbon::parse($dia['data'])->addDays(PontoDecisaoService::prazoFolga($ctx['convencoes'], $dia['data']));
        if ($folga) {
            return [['texto' => 'Folga a mais em ' . Carbon::parse($folga)->format('d/m'), 'alerta' => false, 'folga' => true]];
        }
        if ($prazo->toDateString() < $hoje) {
            return [['texto' => 'A folga a mais não veio até ' . $prazo->format('d/m'), 'alerta' => true, 'folga' => true]];
        }
        return [['texto' => 'Espera a folga a mais até ' . $prazo->format('d/m'), 'alerta' => false, 'folga' => true]];
    }

    // ------------------------------------------------------------------
    // Banco de horas: quem pode
    // ------------------------------------------------------------------

    /**
     * Tem acordo de banco de horas. Menor de 18 e gestante não saem do banco
     * sozinhos: o ponto avisa (impedimentoBanco) e o RH decide (TASK-336).
     */
    public static function temBanco(array $ctx, string $data): bool
    {
        return (bool) $ctx['colaborador']->bancohoras;
    }

    /**
     * Por que a lei não deixa hora no banco naquele dia: menor de 18 anos, ou
     * gestante até 5 meses depois do parto (na perda, ver fimImpedimentoGestacao).
     * Null quando não há impedimento.
     */
    public static function impedimentoBanco(array $ctx, string $data): ?string
    {
        $col = $ctx['colaborador'];
        if ($col->nascimento && Carbon::parse($col->nascimento)->addYears(18)->toDateString() > $data) {
            return 'Menor de 18 anos';
        }
        foreach ($ctx['gestacoes'] as $g) {
            if ($g->inicio > $data) {
                continue;
            }
            $fimImpedimento = static::fimImpedimentoGestacao($g);
            if ($fimImpedimento === null) {
                return 'Gestante';
            }
            if ($data <= $fimImpedimento) {
                return ($g->parto ? 'Depois do parto' : 'Depois da perda')
                    . ', até ' . Carbon::parse($fimImpedimento)->format('d/m/Y');
            }
        }
        return null;
    }

    /**
     * Até quando a gestação impede o banco: 5 meses depois do parto; na perda até a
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
    // Ocorrências do dia (TASK-375)
    // ------------------------------------------------------------------

    /** Os dias em que a pessoa trabalhou (alguma batida que vale), desde o início do ponto. */
    public static function presenca(array $porDia): array
    {
        $ret = [];
        $inicio = PontoService::inicio();
        foreach ($porDia as $data => $lista) {
            if ($data >= $inicio && static::tratarBatidas($lista)[1]) {
                $ret[$data] = true;
            }
        }
        return $ret;
    }

    /** Quantos dias seguidos trabalhados até a data, com ela (conta até 7). */
    public static function diasSeguidos(array $presenca, string $data): int
    {
        $n = 0;
        $d = Carbon::parse($data);
        while ($n < static::DIAS_SEGUIDOS && isset($presenca[$d->toDateString()])) {
            $n++;
            $d->subDay();
        }
        return $n;
    }

    /** Quantos domingos seguidos trabalhados até o domingo, com ele (conta até 3). */
    public static function domingosSeguidos(array $presenca, string $domingo): int
    {
        $n = 0;
        $d = Carbon::parse($domingo);
        while ($n < static::DOMINGOS && isset($presenca[$d->toDateString()])) {
            $n++;
            $d->subWeek();
        }
        return $n;
    }

    /**
     * Os turnos da escala que faltaram (os índices): veio menos vezes do que os turnos
     * do dia, contando o atestado ou abono de horas como um (TASK-374), e falta o de
     * menos presença entre os que ficaram com menos da metade. Quem trabalhou direto
     * pelos dois turnos não faltou nenhum.
     */
    public static function turnosFaltados(array $escalado, array $pares, array $faixasAbono = []): array
    {
        $faltam = count($escalado) - count($pares) - count($faixasAbono);
        if ($faltam <= 0) {
            return [];
        }
        $vazios = [];
        foreach ($escalado as $i => $trecho) {
            $ini = E::hm($trecho[0]);
            $fim = E::hm($trecho[1]);
            if ($fim <= $ini) {
                $fim += 1440;
            }
            $dentro = 0;
            foreach (array_merge($pares, $faixasAbono) as [$e, $s]) {
                $dentro += static::sobreposicao($e, $s, $ini, $fim);
            }
            if ($dentro * 2 < $fim - $ini) {
                $vazios[$i] = $dentro;
            }
        }
        asort($vazios);
        $ret = array_slice(array_keys($vazios), 0, $faltam);
        sort($ret);
        return $ret;
    }

    /** O RH ignorou a ocorrência com estes minutos (com outros, ela volta a valer). */
    public static function ignorada(array $ctx, string $data, string $ocorrencia, int $minutos): bool
    {
        $l = $ctx['ocorrencias'][$data][$ocorrencia] ?? null;
        return $l && $l->ignorada && (int) $l->minutosignorada === $minutos;
    }

    /** As ocorrências calculadas ([ocorrencia => [minutos, detalhe]]), com a decisão do RH. */
    private static function listaOcorrencias(array $ctx, string $data, array $oc): array
    {
        $ret = [];
        foreach (static::OCORRENCIAS as $k => $nome) {
            if (!isset($oc[$k])) {
                continue;
            }
            [$minutos, $detalhe] = $oc[$k];
            $ign = static::ignorada($ctx, $data, $k, (int) $minutos);
            $l = $ctx['ocorrencias'][$data][$k] ?? null;
            $ret[] = static::ocorrencia($k, (int) $minutos, $detalhe, $ign, $ign ? $l : null);
        }
        return $ret;
    }

    /** As ocorrências gravadas do dia fechado; o detalhe, das calculadas. */
    private static function ocorrenciasGravadas(array $ctx, string $data, array $calculadas): array
    {
        $detalhes = array_column($calculadas, 'detalhe', 'ocorrencia');
        $ret = [];
        foreach (static::OCORRENCIAS as $k => $nome) {
            $l = $ctx['ocorrencias'][$data][$k] ?? null;
            if ($l) {
                $ret[] = static::ocorrencia($k, (int) $l->minutos, $detalhes[$k] ?? null, (bool) $l->ignorada,
                    $l->ignorada ? $l : null);
            }
        }
        return $ret;
    }

    private static function ocorrencia(string $k, int $minutos, ?string $detalhe, bool $ignorada, ?object $l): array
    {
        return [
            'ocorrencia' => $k,
            'nome' => static::OCORRENCIAS[$k],
            'minutos' => $minutos,
            'detalhe' => $detalhe,
            // faltou o turno, chegou atrasado e saiu antes; o resto é limite da lei (aviso)
            'aviso' => !in_array($k, ['turno', 'entrada', 'saida'], true),
            'ignorada' => $ignorada,
            'usuarioignorada' => $l->usuarioignorada ?? null,
            'ignoradaem' => $l->ignorada ?? null,
        ];
    }

    // ------------------------------------------------------------------
    // Semanas (DSR) e totais
    // ------------------------------------------------------------------

    /**
     * As semanas do DSR do período (as dos domingos dele, com os 7 dias). Com o
     * domingo aberto, a semana desconta o DSR se algum dia estiver marcado
     * (TASK-375): o ponto marca a falta do dia e a de um turno, e vale a marca do
     * gerente ou do RH. Com o domingo fechado, vale o dsr gravado nele no fechamento.
     * $todos = [data => dia], desde a segunda da primeira semana.
     */
    public static function semanas(array $ctx, array $todos, array $domingos): array
    {
        $ret = [];
        foreach ($domingos as $domingo) {
            $seg = Carbon::parse($domingo)->subDays(6)->toDateString();
            $lista = array_filter($todos, fn($d) => $d['data'] >= $seg && $d['data'] <= $domingo);
            $marcados = [];
            $decididos = 0;
            foreach ($lista as $d) {
                $decididos += $d['dsrdecisao'] !== null ? 1 : 0;
                if ($d['descontadsr']) {
                    $motivo = $d['falta'] ? 'falta' : ($d['turnofaltado'] ? 'turno' : null);
                    $marcados[] = ['data' => $d['data'], 'motivo' => $motivo, 'usuario' => $d['dsrusuario']];
                }
            }
            $sugerido = (bool) array_filter($lista, fn($d) => $d['dsrsugerido']);
            $dom = $todos[$domingo] ?? null;
            $fechado = ($ctx['fechadoate'] ?? null) && $domingo <= $ctx['fechadoate'];
            $desconta = $fechado ? ($dom && $dom['dsr'] > 0) : (bool) $marcados;
            $dsr = $desconta ? 'desconta' : (($sugerido || $marcados) ? 'mantem' : null);
            $ret[] = [
                'inicio' => $seg,
                'fim' => $domingo,
                'faltas' => count(array_filter($lista, fn($d) => $d['falta'])),
                'turnos' => count(array_filter($lista, fn($d) => $d['turnofaltado'])),
                'marcados' => $marcados,
                'dsr' => $dsr,
                'sugestao' => $sugerido ? 'desconta' : null,
                // o DSR descontado vale um dia de trabalho, a carga semanal ÷ 6: os dois
                // repousos valem um dia só, e a falta perde esse valor único (Portaria MTE
                // 2.041/2026, arts. 11 e 12). Fechado, o gravado no domingo.
                'carga' => $fechado && $dom
                    ? (int) $dom['dsr']
                    : (int) round(static::cargaNoDia($ctx['cargos'], $domingo)['carga'] * 5 / 6),
                'fechado' => (bool) $fechado,
                'mudou' => false,
                'decidido' => $decididos ? $dsr : null,
            ];
        }
        return $ret;
    }

    public static function totais(array $dias, array $semanas): array
    {
        $t = [
            'carga' => 0, 'trabalhado' => 0, 'extras' => [], 'extra' => 0,
            'indenizacao' => 0, 'interjornada' => 0, 'noturno' => 0,
            'faltas' => 0, 'faltashoras' => 0, 'atrasofolha' => 0, 'banco' => 0,
            'abonado' => 0, 'desconsiderado' => 0, 'dsr' => 0, 'dsrhoras' => 0, 'impares' => 0,
        ];
        foreach ($dias as $d) {
            foreach (['carga', 'trabalhado', 'extra', 'indenizacao', 'interjornada', 'noturno',
                'atrasofolha', 'banco', 'abonado', 'desconsiderado'] as $k) {
                $t[$k] += (int) ($d[$k] ?? 0);
            }
            foreach ($d['extras'] ?? [] as $pct => $min) {
                $t['extras'][$pct] = ($t['extras'][$pct] ?? 0) + (int) $min;
            }
            if ($d['falta']) {
                $t['faltas']++;
                $t['faltashoras'] += (int) $d['faltahoras'];
            }
            $t['impares'] += in_array('impar', $d['pendencias'], true) ? 1 : 0;
        }
        ksort($t['extras'], SORT_NUMERIC);
        foreach ($semanas as $s) {
            if ($s['dsr'] === 'desconta') {
                $t['dsr']++;
                $t['dsrhoras'] += (int) ($s['carga'] ?? 0);
            }
        }
        return $t;
    }

    public static function textoPendencia(string $tipo): string
    {
        return [
            'impar' => 'Batida ímpar: falta uma entrada ou uma saída',
            'compensacao' => 'Domingo ou feriado trabalhado sem Paga ou Folga',
            'diaria' => 'Diária com batida: as horas ficam com a diária ou com o ponto?',
        ][$tipo] ?? $tipo;
    }

    /** Minutos de [a, b] dentro de [x, y]. */
    public static function sobreposicao(int $a, int $b, int $x, int $y): int
    {
        return max(0, min($b, $y) - max($a, $x));
    }
}
