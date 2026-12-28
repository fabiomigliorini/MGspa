<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mpdf\Mpdf;

/**
 * Espelho do ponto do período, numa página A4 por colaborador (TASK-312, TASK-316,
 * TASK-373; Portaria 671, art. 84): o empregador com nome e CNPJ (ou CPF, se for
 * pessoa física); o colaborador com nome, CPF, admissão e cargo; o período, a jornada
 * e o horário contratual; cada dia numa régua com o horário da escala no fundo e as
 * marcações por cima, as lançadas à mão com * e as desconsideradas riscadas; a duração
 * das jornadas com a hora noturna reduzida; os totais, o extrato do banco de horas e,
 * no rodapé, as assinaturas (com o ciente eletrônico, se já assinou).
 */
class PontoEspelhoService
{
    const SEMANA = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];

    // a régua vai das 7h às 18h, ou mais, se a escala ou as batidas pedirem
    const REGUA_INI = 7;
    const REGUA_FIM = 18;

    // as larguras, em mm: a régua é o que sobra da grade; sem banco de horas, ganha a coluna dele
    const REGUA = 63;
    const COLUNA_BANCO = 11;
    const OCORRENCIAS = 30;
    const OCORRENCIAS_MAX = 44;

    // o desenho da régua, em décimos de mm
    const ALTURA = 49;
    const BARRA_Y = 8;
    const BARRA_H = 33;
    const PONTA = 20;   // a folga de cada lado, para a hora da ponta caber
    const FONTE = 21;   // 6pt
    const FONTE_MENOR = 18; // 5pt, para o par curto caber escrito

    /**
     * Um PDF com o espelho de cada um, cada um com as páginas contadas à parte: $pontos
     * são o que o PontoVisaoService::colaborador devolve; a autorização fica com quem chama.
     */
    public static function pdf(array $pontos): string
    {
        $tempDir = storage_path('app/mpdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_footer' => 6,
            // o rodapé tem as assinaturas: a margem de baixo cresce até caber
            'setAutoBottomMargin' => 'stretch',
            'autoMarginPadding' => 3,
            'default_font' => 'dejavusanscondensed',
            'tempDir' => $tempDir,
        ]);
        $mpdf->SetTitle(count($pontos) === 1 ? 'Espelho de ponto · ' . $pontos[0]['colaborador']['pessoa'] : 'Espelhos de ponto');
        foreach (array_values($pontos) as $i => $ponto) {
            $dados = static::dados($ponto);
            // a página nova fecha a anterior com o rodapé de quem era; depois vem o rodapé deste
            $mpdf->AddPage('', '', $i > 0 ? 1 : '');
            $mpdf->SetHTMLFooter(view('ponto.espelho-rodape', $dados)->render());
            $mpdf->WriteHTML(view('ponto.espelho', $dados)->render());
        }
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /**
     * O espelho como texto do documento que o colaborador assina (TASK-341): sem a régua, com
     * as marcações escritas, para ler no celular.
     */
    public static function texto(array $ponto): string
    {
        $dados = static::dados($ponto);
        $dias = array_values(array_filter($ponto['dias'], fn($d) => $d['data'] >= $ponto['periodo']['inicioponto']));
        foreach ($dias as $i => $d) {
            $pares = array_map(fn($p) => ($p['E'] ? static::marca($p['E']) : '?') . '–'
                . ($p['S'] ? static::marca($p['S']) : '?'), static::pares($d['batidas']));
            $dados['linhas'][$i]['marcacoes'] = $pares ? implode('  ', $pares) : static::textoDia($d);
            // aqui nenhuma marcação fica escondida, e o texto quebra em qualquer espaço
            $dados['linhas'][$i]['ocorrencias'] = str_replace("\u{00A0}", ' ',
                static::ocorrencias($d, [], $dados['dsr'][$d['data']] ?? null));
        }
        $dados['ajustes'] = $dados['banco']
            ? static::extrato(array_values(array_filter($dados['banco']['extrato'], fn($l) => $l['tipo'] !== 'dia')))
            : [];
        return view('ponto.espelho-documento', $dados)->render();
    }

    private static function dados(array $ponto): array
    {
        $col = $ponto['colaborador'];
        $cad = DB::selectOne('
            SELECT c.codfilial, p.cnpj AS cpf
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE c.codcolaborador = :cod
        ', ['cod' => $col['codcolaborador']]);
        $filial = PontoRelatorioService::filial((int) $cad->codfilial);
        $padrao = E::horariosPadrao([$col['codcolaborador']])[$col['codcolaborador']] ?? [];

        $periodo = $ponto['periodo'];
        // o ponto do colaborador fechado, por ele ou com o período (TASK-379)
        $fechado = (bool) $ponto['fechamento'];
        $ciente = $fechado
            ? PontoCienteService::doPeriodo((int) $periodo['codperiodo'], (int) $col['codcolaborador'],
                $ponto['fechamento']['fechado'])
            : null;
        $banco = $col['bancohoras'] && $ponto['banco'] ? $ponto['banco'] : null;

        // o espelho começa no início do ponto; antes dele a tela mostra só a escala
        $dias = array_values(array_filter($ponto['dias'], fn($d) => $d['data'] >= $periodo['inicioponto']));
        [$ini, $fim] = static::faixa($dias);
        // o domingo com o DSR descontado diz o dia e a ocorrência que descontaram (TASK-375)
        $dsr = [];
        foreach ($ponto['semanas'] ?? [] as $s) {
            if ($s['dsr'] === 'desconta') {
                $dsr[$s['fim']] = static::textoDsr($s);
            }
        }
        // as ocorrências cabem em duas linhas por dia, para o mês caber numa página: se não
        // couberem, a coluna delas cresce e a régua diminui (e desenha de novo); se a régua
        // menor deixar mais horas sem caber escritas nas barras, fica a primeira
        $oc = static::OCORRENCIAS;
        $antes = null;
        for ($vez = 0; $vez < 2; $vez++) {
            $largura = static::REGUA + ($banco ? 0 : static::COLUNA_BANCO) - ($oc - static::OCORRENCIAS);
            $linhas = [];
            $semCaber = 0;
            foreach ($dias as $i => $d) {
                [$regua, $escondidas] = static::regua($d, $ini, $fim, $largura);
                $semCaber += count($escondidas);
                $linhas[] = [
                    'data' => Carbon::parse($d['data'])->format('d/m'),
                    'semana' => static::SEMANA[$d['diasemana']],
                    'regua' => $regua,
                    'trabalhado' => (int) $d['trabalhado'],
                    'banco' => (int) $d['banco'],
                    'ocorrencias' => static::ocorrencias($d, $escondidas, $dsr[$d['data']] ?? null),
                    // a linha mais forte separa as semanas
                    'fimsemana' => (int) $d['diasemana'] === 7 && $i < count($dias) - 1,
                ];
            }
            if ($antes && $semCaber > $antes[3]) {
                [$linhas, $largura, $oc] = $antes;
                break;
            }
            $precisa = static::larguraOcorrencias(array_column($linhas, 'ocorrencias'));
            if ($precisa <= $oc) {
                break;
            }
            $antes = [$linhas, $largura, $oc, $semCaber];
            $oc = $precisa;
        }

        $ate = min($periodo['fim'], Carbon::today()->toDateString());
        return [
            'col' => $col,
            'cpf' => $cad->cpf,
            'filial' => $filial,
            'empregador' => $filial->razao ?: $filial->filial,
            'ini' => Carbon::parse($periodo['inicioponto']),
            'fim' => Carbon::parse($periodo['fim']),
            'fechado' => $fechado,
            'horario' => static::horario($padrao),
            'horas' => static::horas($ini, $fim, $largura),
            'larguraOcorrencias' => $oc,
            'linhas' => $linhas,
            'dsr' => $dsr,
            'totais' => static::totais($ponto['totais']),
            'trabalhado' => array_sum(array_column($linhas, 'trabalhado')),
            'banco' => $banco,
            'bancoPeriodo' => array_sum(array_column($linhas, 'banco')),
            'extrato' => $banco ? static::extrato($banco['extrato']) : [],
            'saldoAntes' => Carbon::parse($periodo['inicioponto'])->subDay(),
            'saldoAte' => Carbon::parse($ate),
            'ciente' => $ciente && $ciente->assinado ? $ciente : null,
            'emissao' => Carbon::now(),
            'hm' => fn(?int $m, bool $sinal = false, bool $zero = false) => static::hm($m, $sinal, $zero),
        ];
    }

    /** "1:05", "+0:16", "−0:42"; zero fica em branco, a não ser que $zero peça "0:00". */
    public static function hm(?int $m, bool $sinal = false, bool $zero = false): string
    {
        if (!$m) {
            return $zero ? '0:00' : '';
        }
        $s = $m < 0 ? '−' : ($sinal ? '+' : '');
        return sprintf('%s%d:%02d', $s, intdiv(abs($m), 60), abs($m) % 60);
    }

    // ------------------------------------------------------------------
    // A régua do dia
    // ------------------------------------------------------------------

    /** As horas da régua: das 7h às 18h, alargada pela escala e pelas batidas do período. */
    private static function faixa(array $dias): array
    {
        $ini = static::REGUA_INI * 60;
        $fim = static::REGUA_FIM * 60;
        foreach ($dias as $d) {
            foreach (static::trechos($d) as [$a, $b]) {
                $ini = min($ini, $a);
                $fim = max($fim, $b);
            }
            foreach ($d['batidas'] as $b) {
                if ($b['tipo'] === 'E' || $b['tipo'] === 'S') {
                    $ini = min($ini, $b['min']);
                    $fim = max($fim, $b['min']);
                }
            }
        }
        return [intdiv($ini, 60), min(24, (int) ceil($fim / 60))];
    }

    /** O horário da escala, em minutos, quando o dia é de trabalho. */
    private static function trechos(array $d): array
    {
        if ($d['situacao'] !== 'trabalho' || ($d['escala']['tipo'] ?? null) !== 'T') {
            return [];
        }
        $h = $d['escala']['horario'] ?? null;
        $h = is_string($h) ? json_decode($h, true) : $h;
        $ret = [];
        foreach ($h ?: [] as [$a, $b]) {
            $ma = E::hm($a);
            $mb = E::hm($b);
            $ret[] = [$ma, $mb <= $ma ? $mb + 1440 : $mb];
        }
        return $ret;
    }

    /** Entrada e saída de cada par, das batidas que valem; a desconsiderada fica de fora. */
    private static function pares(array $batidas): array
    {
        $pares = [];
        foreach ($batidas as $b) {
            if ($b['tipo'] !== 'E' && $b['tipo'] !== 'S') {
                continue;
            }
            $pares[$b['par']] ??= ['E' => null, 'S' => null];
            $pares[$b['par']][$b['tipo']] = $b;
        }
        ksort($pares);
        return array_values($pares);
    }

    /** A hora da marcação: * a lançada à mão, +1 a da madrugada do dia seguinte. */
    private static function marca(array $b): string
    {
        return $b['hora'] . ($b['origem'] === 'I' ? '*' : '') . ($b['min'] >= 1440 ? '+1' : '');
    }

    /** A largura do texto na régua, em décimos de mm. */
    private static function largura(string $texto, int $fonte = self::FONTE): float
    {
        $em = 0;
        foreach (mb_str_split($texto) as $c) {
            $em += match (true) {
                ctype_digit($c) => 0.572,
                $c === ':' => 0.303,
                $c === ' ' => 0.28,
                $c === '+' => 0.75,
                $c === '–', $c === '*' => 0.45,
                default => 0.6,
            };
        }
        return $em * $fonte;
    }

    /**
     * O SVG da régua do dia e as marcações que não couberam escritas nela (vão para as
     * ocorrências): a escala em cinza claro no fundo, as batidas em cinza escuro por
     * cima; o dia sem trabalho nem batida é a barra inteira com o nome dele.
     */
    private static function regua(array $d, int $ini, int $fim, float $mm): array
    {
        $w = $mm * 10;
        $util = $w - 2 * static::PONTA;
        $x = fn(int $min) => round(static::PONTA
            + (max($ini * 60, min($fim * 60, $min)) - $ini * 60) * $util / (($fim - $ini) * 60), 1);
        $y = static::BARRA_Y;
        $h = static::BARRA_H;
        $r = $h / 2;
        // o mPDF mede errado o text-anchor do SVG: o início do texto vai calculado
        $texto = function (float $tx, string $t, string $cor, string $ancora = 'middle', int $fonte = self::FONTE) use ($y, $h) {
            $lt = static::largura($t, $fonte);
            $x0 = match ($ancora) {
                'middle' => $tx - $lt / 2,
                'end' => $tx - $lt,
                default => $tx,
            };
            return sprintf('<text x="%s" y="%s" font-size="%d" fill="%s" font-family="dejavusanscondensed">%s</text>',
                round($x0, 1), round($y + $h / 2 + $fonte * 0.36, 1), $fonte, $cor, e($t));
        };

        $svg = '';
        $escondidas = [];
        $trechos = static::trechos($d);
        $pares = static::pares($d['batidas']);
        if (!$trechos && !$pares) {
            $fora = $d['situacao'] === 'fora';
            $svg .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" rx="%s" fill="none" stroke="%s" stroke-width="2"/>',
                static::PONTA, $y, $util, $h, $r, $fora ? '#cccccc' : '#aaaaaa');
            $svg .= $texto($w / 2, static::textoDia($d), $fora ? '#999999' : '#444444');
        }
        foreach ($trechos as [$a, $b]) {
            $svg .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" rx="%s" fill="#d4d4d4"/>',
                $x($a), $y, max(0, $x($b) - $x($a)), $h, $r);
        }
        foreach ($pares as $p) {
            if ($p['E'] && $p['S']) {
                $xa = $x($p['E']['min']);
                $xb = $x($p['S']['min']);
                $svg .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" rx="%s" fill="#3a3a3a"/>',
                    $xa, $y, max($h, $xb - $xa), $h, $r);
                $cheio = static::marca($p['E']) . '–' . static::marca($p['S']);
                $inicio = static::marca($p['E']);
                if (static::largura($cheio) + 16 <= $xb - $xa) {
                    $svg .= $texto(($xa + $xb) / 2, $cheio, '#ffffff');
                } elseif (static::largura($cheio, static::FONTE_MENOR) + 10 <= $xb - $xa) {
                    $svg .= $texto(($xa + $xb) / 2, $cheio, '#ffffff', 'middle', static::FONTE_MENOR);
                } elseif (static::largura($inicio) + 14 <= $xb - $xa) {
                    $svg .= $texto(($xa + $xb) / 2, $inicio, '#ffffff');
                    $escondidas[] = $cheio;
                } else {
                    $escondidas[] = $cheio;
                }
                continue;
            }
            // a batida sem par: um toco e a hora ao lado
            $b = $p['E'] ?: $p['S'];
            $xb = $x($b['min']);
            // (a entrada tem o toco para a direita, a saída para a esquerda; a hora vai do
            // lado de fora, ou do outro lado, se não couber até a ponta da régua)
            $x0 = $p['E'] ? $xb : $xb - $h;
            $svg .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" rx="%s" fill="#3a3a3a"/>', $x0, $y, $h, $h, $r);
            $lt = static::largura(static::marca($b));
            $direita = $p['E'] ? $x0 + $h + 5 + $lt <= $w : $x0 - 5 - $lt < 0;
            $svg .= $direita
                ? $texto($x0 + $h + 5, static::marca($b), '#222222', 'start')
                : $texto($x0 - 5, static::marca($b), '#222222', 'end');
        }
        $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%smm" height="%smm" viewBox="0 0 %s %s">%s</svg>',
            $mm, static::ALTURA / 10, $w, static::ALTURA, $svg);
        return [$svg, $escondidas];
    }

    /** As horas no alto da régua, na mesma escala dela. */
    private static function horas(int $ini, int $fim, float $mm): string
    {
        $w = $mm * 10;
        $util = $w - 2 * static::PONTA;
        $svg = '';
        // de hora em hora, ou de duas em duas, se a régua for longa e não couber
        $passo = $util / ($fim - $ini) >= static::largura('00h') + 12 ? 1 : 2;
        for ($h = $ini; $h < $fim; $h += $passo) {
            $t = sprintf('%02dh', $h);
            $svg .= sprintf('<text x="%s" y="22" font-size="%d" fill="#555555" font-family="dejavusanscondensed">%s</text>',
                round(static::PONTA + ($h - $ini) * $util / ($fim - $ini) - static::largura($t) / 2, 1), static::FONTE, $t);
        }
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%smm" height="3mm" viewBox="0 0 %s 30">%s</svg>', $mm, $w, $svg);
    }

    /** O nome do dia que não é de trabalho: folga, domingo, feriado, afastamento. */
    private static function textoDia(array $d): string
    {
        if ($d['situacao'] === 'trabalho') {
            return '';
        }
        return (string) ($d['descricao'] ?: ($d['feriado'] ?: ''));
    }

    // ------------------------------------------------------------------
    // As colunas e os cards
    // ------------------------------------------------------------------

    /** "DSR descontado: falta do dia 17/12, falta de turno 22/12" */
    private static function textoDsr(array $s): string
    {
        $causas = [];
        foreach ($s['marcados'] ?? [] as $m) {
            $dia = Carbon::parse($m['data'])->format('d/m');
            $causas[] = match ($m['motivo']) {
                'falta' => "falta do dia {$dia}",
                'turno' => "falta de turno {$dia}",
                default => "marcado em {$dia}",
            };
        }
        return 'DSR descontado' . ($causas ? ': ' . implode(', ', $causas) : '');
    }

    /**
     * O que saiu do padrão no dia, em HTML: o nome do dia de descanso trabalhado, as
     * marcações desconsideradas (riscadas) e as que não couberam na régua, a hora extra,
     * a falta do dia e a de turno que o RH não ignorou, as horas falta (a falta do dia e
     * a conta atraso, TASK-375), o abono e os outros totalizadores, a marca do DSR e, no
     * domingo, o DSR descontado da semana, o atestado de horas, a diária, Paga ou Folga
     * do domingo e do feriado, e a batida ímpar. Chegou atrasado, saiu antes e os limites
     * da lei ficam só nas telas.
     */
    private static function ocorrencias(array $d, array $escondidas, ?string $dsr = null): string
    {
        $partes = [];
        $temBatida = (bool) static::pares($d['batidas']);
        if ($d['situacao'] !== 'trabalho' && $temBatida) {
            $partes[] = e(static::textoDia($d));
        } elseif ($d['situacao'] === 'trabalho' && !empty($d['feriado'])) {
            $partes[] = e($d['feriado']);
        }
        $riscadas = [];
        foreach ($d['batidas'] as $b) {
            if ($b['tipo'] === 'D') {
                $riscadas[] = '<s>' . e(static::marca($b)) . '</s>';
            }
        }
        // as horas, riscadas ou não, podem quebrar entre elas (o \n vira espaço de quebra)
        if ($riscadas) {
            $partes[] = implode("\n", $riscadas);
        }
        if ($escondidas) {
            $partes[] = e(implode("\n", $escondidas));
        }
        foreach ($d['extras'] ?: [] as $pct => $min) {
            $partes[] = e("Extra {$pct}% " . static::hm((int) $min));
        }
        if ($d['falta']) {
            $partes[] = 'Faltou o dia';
        }
        // das ocorrências, só a falta de turno, que pesa no pagamento; as outras ficam nas telas
        foreach ($d['ocorrencias'] ?? [] as $o) {
            if ($o['ocorrencia'] === 'turno' && !$o['ignorada']) {
                $partes[] = e("{$o['nome']} {$o['detalhe']}");
            }
        }
        $itens = [
            'Horas falta' => $d['faltahoras'] + $d['atrasofolha'],
            'Abono' => $d['abonado'],
            'Noturno' => $d['noturno'],
            'Intervalo não feito' => $d['indenizacao'],
            'Interjornada' => $d['interjornada'],
        ];
        foreach ($itens as $nome => $min) {
            if ($min) {
                $partes[] = e("{$nome} " . static::hm((int) $min));
            }
        }
        if ($d['desconsiderado']) {
            $partes[] = e('Desconsiderado ' . static::hm((int) $d['desconsiderado'], true));
        }
        if (!empty($d['descontadsr'])) {
            $partes[] = 'Desconta o DSR';
        }
        if ($dsr) {
            $partes[] = e($dsr);
        }
        foreach ($d['atestados'] as $a) {
            if ($a['horainicio']) {
                $partes[] = e("{$a['nome']} {$a['horainicio']}–{$a['horafim']}");
            } elseif ($d['situacao'] !== 'afastado') {
                $partes[] = e($a['nome']);
            }
        }
        if (!empty($d['diaria'])) {
            $partes[] = 'Diária';
        }
        $comp = $d['escala']['compensacao'] ?? null;
        if ($comp) {
            $partes[] = $comp === 'P' ? 'Paga' : 'Folga';
        }
        if ($d['impar']) {
            $partes[] = 'Batida ímpar';
        }
        // cada ocorrência fica inteira na linha: a quebra é só entre elas (ou entre as horas)
        $partes = array_map(fn($p) => preg_replace('/ (?![^<]*>)/', "\u{00A0}", $p), array_filter($partes));
        return implode("\u{00A0}· ", $partes);
    }

    /**
     * A largura da coluna das ocorrências, em mm, para cada dia caber em duas linhas de
     * 6,3pt (a conta da quebra de linha é a do texto, com a largura de cada letra estimada).
     */
    private static function larguraOcorrencias(array $textos): int
    {
        $em = 6.3 * 0.3528; // mm
        $mede = function (string $palavra) use ($em) {
            $l = 0;
            foreach (mb_str_split($palavra) as $c) {
                $l += match (true) {
                    ctype_digit($c) => 0.572,
                    $c === ':' => 0.303,
                    $c === '·' => 0.32,
                    $c === "\u{00A0}" => 0.28,
                    mb_strtoupper($c) === $c && mb_strtolower($c) !== $c => 0.68,
                    default => 0.53,
                };
            }
            return $l * $em;
        };
        $espaco = 0.28 * $em;
        $cabe = function (string $texto, float $mm) use ($mede, $espaco) {
            $linhas = 1;
            $usado = 0;
            foreach (preg_split('/[ \n]+/', trim($texto, " \n")) as $p) {
                $lp = $mede($p);
                if ($usado > 0 && $usado + $espaco + $lp > $mm) {
                    $linhas++;
                    $usado = $lp;
                } else {
                    $usado += ($usado > 0 ? $espaco : 0) + $lp;
                }
            }
            return $linhas <= 2;
        };
        $textos = array_filter(array_map(fn($t) => html_entity_decode(strip_tags($t)), $textos));
        for ($mm = static::OCORRENCIAS; $mm < static::OCORRENCIAS_MAX; $mm++) {
            if (array_reduce($textos, fn($ok, $t) => $ok && $cabe($t, $mm - 1), true)) {
                return $mm;
            }
        }
        return static::OCORRENCIAS_MAX;
    }

    /** "seg a sex 07:30–10:30 12:30–17:54 · sáb 07:30–12:30 · dom folga", do horário padrão. */
    private static function horario(array $padrao): string
    {
        $grupos = [];
        $algum = false;
        for ($ds = 1; $ds <= 7; $ds++) {
            $txt = implode(' ', array_map(fn($t) => "{$t[0]}–{$t[1]}", $padrao[$ds] ?? []));
            $algum = $algum || $txt !== '';
            $txt = $txt ?: 'folga';
            $g = count($grupos) - 1;
            if ($g >= 0 && $grupos[$g]['txt'] === $txt) {
                $grupos[$g]['fim'] = $ds;
            } else {
                $grupos[] = ['ini' => $ds, 'fim' => $ds, 'txt' => $txt];
            }
        }
        if (!$algum) {
            return '';
        }
        return implode(' · ', array_map(fn($g) => static::SEMANA[$g['ini']]
            . ($g['fim'] > $g['ini'] ? ' a ' . static::SEMANA[$g['fim']] : '') . ' ' . $g['txt'], $grupos));
    }

    /** As linhas do card de totais: o trabalhado e a carga sempre; o resto, só o que não é zero. */
    private static function totais(array $t): array
    {
        $ret = [
            ['Trabalhado', static::hm($t['trabalhado'], false, true)],
            ['Carga do período', static::hm($t['carga'], false, true)],
        ];
        foreach ($t['extras'] ?: [] as $pct => $min) {
            $ret[] = ["Hora extra {$pct}%", static::hm((int) $min)];
        }
        // a falta do dia e a conta atraso, numa linha só, com os dias faltados (TASK-375)
        $ret[] = ['Horas falta' . ($t['faltas'] ? ' (' . $t['faltas'] . ($t['faltas'] === 1 ? ' dia faltado)' : ' dias faltados)') : ''),
            static::hm($t['faltashoras'] + $t['atrasofolha'])];
        $ret[] = ['Abonado', static::hm($t['abonado'])];
        if ($t['dsr']) {
            $ret[] = ['DSR descontado (' . $t['dsr'] . ($t['dsr'] === 1 ? ' semana)' : ' semanas)'),
                static::hm($t['dsrhoras']) ?: (string) $t['dsr']];
        }
        $ret[] = ['Adicional noturno', static::hm($t['noturno'])];
        $ret[] = ['Indenização do intervalo', static::hm($t['indenizacao'])];
        $ret[] = ['Interjornada', static::hm($t['interjornada'])];
        $ret[] = ['Desconsiderado', static::hm($t['desconsiderado'], true)];
        return array_values(array_filter($ret, fn($l) => $l[1] !== ''));
    }

    /** O extrato do banco: um dia por linha; o ajuste e o fechamento, com o motivo. */
    private static function extrato(array $extrato): array
    {
        return array_map(function ($l) {
            $data = Carbon::parse($l['data']);
            if ($l['tipo'] === 'dia') {
                $nome = static::SEMANA[$data->isoWeekday()] . ' ' . $data->format('d/m');
            } else {
                $nome = $data->format('d/m') . ' · ' . ($l['motivo'] ?: $l['nome']);
            }
            return ['nome' => $nome, 'minutos' => (int) $l['minutos']];
        }, $extrato);
    }
}
