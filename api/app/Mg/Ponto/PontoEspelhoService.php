<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mpdf\Mpdf;

/**
 * Espelho do ponto do período (TASK-312, TASK-316, Portaria 671, art. 84): o
 * empregador com nome e CNPJ (ou CPF, se for pessoa física); o colaborador com nome, CPF, admissão e cargo; o período e o horário
 * contratual (o escalado do dia; sem escala, o horário padrão, só no documento);
 * as marcações do relógio e as tratadas, com o motivo; a duração das jornadas com a
 * hora noturna reduzida; os totais e o saldo do banco; e o ciente, se já assinou.
 */
class PontoEspelhoService
{
    const SEMANA = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];

    /**
     * Um PDF com o espelho de cada um: $pontos são o que o PontoVisaoService::colaborador
     * devolve; a autorização fica com quem chama.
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
            'margin_bottom' => 12,
            'default_font' => 'dejavusanscondensed',
            'tempDir' => $tempDir,
        ]);
        $mpdf->SetTitle(count($pontos) === 1 ? 'Espelho de ponto · ' . $pontos[0]['colaborador']['pessoa'] : 'Espelhos de ponto');
        $mpdf->SetHTMLFooter('<div style="font-size:7pt;color:#888;text-align:right">'
            . 'MGspa · página {PAGENO} de {nbpg}</div>');
        foreach (array_values($pontos) as $i => $ponto) {
            if ($i > 0) {
                $mpdf->AddPage();
            }
            $mpdf->WriteHTML(static::html($ponto));
        }
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    private static function html(array $ponto): string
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

        $fechado = (bool) $ponto['periodo']['fechado'];
        $ciente = $fechado
            ? PontoCienteService::doPeriodo((int) $ponto['periodo']['codperiodo'], (int) $col['codcolaborador'])
            : null;

        $dias = [];
        $tratadas = [];
        foreach ($ponto['dias'] as $d) {
            // o espelho começa no início do ponto; antes dele a tela mostra só a escala
            if ($d['data'] < $ponto['periodo']['inicioponto']) {
                continue;
            }
            $dias[] = [
                'dia' => Carbon::parse($d['data'])->format('d/m') . ' ' . static::SEMANA[$d['diasemana']],
                'contratual' => static::contratual($d, $padrao),
                'marcacoes' => static::marcacoes($d['batidas']),
                'trabalhado' => $d['trabalhado'],
                'saldo' => $d['saldo'],
                'ocorrencia' => static::ocorrencia($d),
                'fora' => $d['situacao'] === 'fora',
            ];
            foreach ($d['batidas'] as $b) {
                if ($t = static::tratamento($b)) {
                    $tratadas[] = ['data' => Carbon::parse($d['data'])->format('d/m')] + $t;
                }
            }
        }

        return view('ponto.espelho', [
            'ponto' => $ponto,
            'col' => $col,
            'cpf' => $cad->cpf,
            'filial' => $filial,
            'ini' => Carbon::parse($ponto['periodo']['inicioponto']),
            'fim' => Carbon::parse($ponto['periodo']['fim']),
            'fechado' => $fechado,
            'dias' => $dias,
            'tratadas' => $tratadas,
            'ciente' => $ciente,
            'emissao' => Carbon::now(),
            'hm' => fn(?int $m, bool $sinal = false) => $m
                ? sprintf('%s%d:%02d', $m < 0 ? '-' : ($sinal ? '+' : ''), intdiv(abs($m), 60), abs($m) % 60)
                : '',
        ])->render();
    }

    /**
     * O horário do dia: o escalado; sem escala (ou na escala sem horário), o padrão do dia
     * da semana; sem nenhum dos dois, a carga do dia.
     */
    private static function contratual(array $d, array $padrao): string
    {
        $trechos = fn($h) => implode('  ', array_map(fn($t) => "{$t[0]}–{$t[1]}", $h ?: []));
        $doPadrao = $trechos($padrao[$d['diasemana']] ?? []);
        switch ($d['situacao']) {
            case 'trabalho':
                $h = $d['escala']['horario'] ?? null;
                return $trechos(is_string($h) ? json_decode($h, true) : $h) ?: $doPadrao
                    ?: sprintf('Trabalho, carga de %d:%02d', intdiv($d['carga'], 60), $d['carga'] % 60);
            case 'semescala':
                return $doPadrao ?: 'Sem escala';
            case 'fora':
                return '';
            default:
                return (string) $d['descricao'];
        }
    }

    /** "07:58 12:01 13:00(I) 12:03(D)", com * na batida da madrugada seguinte. */
    private static function marcacoes(array $batidas): string
    {
        return implode('  ', array_map(function ($b) {
            $h = e($b['hora']) . ($b['min'] >= 1440 ? '*' : '');
            if ($b['tipo'] === 'D') {
                return "<s>{$h}</s>(D)";
            }
            return $b['origem'] === 'I' ? "{$h}(I)" : $h;
        }, $batidas));
    }

    /** Falta, atraso, atestado, feriado, Paga ou Folga, diária. */
    private static function ocorrencia(array $d): string
    {
        $partes = [];
        if ($d['situacao'] === 'fora') {
            $partes[] = $d['descricao'];
        }
        if (!empty($d['feriado']) && $d['situacao'] !== 'feriado') {
            $partes[] = $d['feriado'];
        }
        $comp = $d['escala']['compensacao'] ?? null;
        if ($comp) {
            $partes[] = $comp === 'P' ? 'Paga' : 'Folga';
        }
        foreach ($d['atestados'] as $a) {
            if ($a['horainicio']) {
                $partes[] = "{$a['nome']} {$a['horainicio']}–{$a['horafim']}";
            } elseif ($d['situacao'] !== 'afastado') {
                $partes[] = $a['nome'];
            }
        }
        if (!empty($d['diaria']) && $d['situacao'] !== 'diaria') {
            $partes[] = 'Diária';
        }
        if ($d['impar']) {
            $partes[] = 'Batida ímpar';
        }
        if ($d['falta']) {
            $partes[] = 'Falta';
        } elseif ($d['atraso'] > 0) {
            $partes[] = sprintf('Atraso %d:%02d', intdiv($d['atraso'], 60), $d['atraso'] % 60);
        }
        return implode(' · ', array_filter($partes));
    }

    /** A batida tratada: incluída, desconsiderada ou feita valer, com o motivo e quem. */
    private static function tratamento(array $b): ?array
    {
        $hora = $b['hora'] . ($b['min'] >= 1440 ? '*' : '');
        $quando = fn($t) => $t ? Carbon::parse($t)->format('d/m/Y H:i') : '';
        if ($b['origem'] === 'I') {
            return [
                'hora' => $hora,
                'tratamento' => $b['tipo'] === 'D' ? 'Incluída e desconsiderada' : 'Incluída',
                'motivo' => $b['motivo'],
                'quem' => $b['usuariocriacao'],
                'quando' => $quando($b['criacao']),
            ];
        }
        if ($b['repetida'] ?? false) {
            return [
                'hora' => $hora,
                'tratamento' => 'Desconsiderada',
                'motivo' => 'Batida repetida em menos de ' . PontoApuracaoService::REPETIDA . ' minutos',
                'quem' => 'o programa',
                'quando' => '',
            ];
        }
        if ($b['forcada'] === true) {
            return [
                'hora' => $hora,
                'tratamento' => 'Desconsiderada',
                'motivo' => $b['motivo'],
                'quem' => $b['usuariotratamento'],
                'quando' => $quando($b['tratamento']),
            ];
        }
        if ($b['forcada'] === false) {
            return [
                'hora' => $hora,
                'tratamento' => 'Vale esta, no lugar da repetida',
                'motivo' => '',
                'quem' => $b['usuariotratamento'],
                'quando' => $quando($b['tratamento']),
            ];
        }
        return null;
    }
}
