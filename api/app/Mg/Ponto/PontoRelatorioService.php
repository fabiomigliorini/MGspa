<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;

/**
 * Relatórios do ponto para o contador (TASK-312): os totais do mês por pessoa,
 * um PDF por filial (o empregador), com o mês fechado; e o da rescisão, só do
 * colaborador, do dia 26 até a rescisão, com a sobra do banco a pagar (cl. 24 G)
 * e sem descontar o saldo negativo (cl. 24 I). O mês não repete quem saiu.
 */
class PontoRelatorioService
{
    /** As filiais com colaborador no mês, para escolher o relatório. */
    public static function filiais(int $ano, int $mes): array
    {
        PontoService::autorizaRh();
        [$ini, $fim] = PontoService::periodo($ano, $mes);
        $cods = array_map(fn($c) => (int) $c->codcolaborador, PontoService::colaboradores($ini, $fim));
        if (!$cods) {
            return [];
        }
        $in = implode(',', $cods);
        return DB::select("
            SELECT f.codfilial, f.filial, count(*) AS colaboradores
            FROM tblcolaborador c
            JOIN tblfilial f ON f.codfilial = c.codfilial
            WHERE c.codcolaborador IN ({$in}) AND c.bateponto
            GROUP BY f.codfilial, f.filial
            ORDER BY f.codfilial
        ");
    }

    public static function contador(int $ano, int $mes, int $codfilial): string
    {
        PontoService::autorizaRh();
        [$ini, $fim] = PontoService::periodo($ano, $mes);
        $pm = PontoService::pontoMes($ini);
        abort_unless($pm && $pm->fechado, 422, 'O relatório do contador sai com o mês fechado. Feche o mês primeiro.');

        $lista = array_filter(PontoService::colaboradores($ini, $fim), fn($c) => (int) $c->codfilial === $codfilial
            // quem saiu no mês já foi no relatório da rescisão
            && !($c->rescisao && $c->rescisao <= $fim->toDateString()));
        $cods = array_values(array_map(fn($c) => (int) $c->codcolaborador, $lista));
        $ctxs = PontoService::contexto($cods, $ini, $fim);
        $gravados = PontoFechamentoService::diasGravados($pm->codpontomes, $cods);
        [, $sFim] = PontoService::semestre($fim->toDateString());
        $bancos = $sFim->equalTo($fim) ? PontoBancoService::semestre($cods, $fim->toDateString()) : [];

        $linhas = [];
        foreach ($cods as $cod) {
            $ctx = $ctxs[$cod] ?? null;
            if (!$ctx || !$ctx['colaborador']->bateponto) {
                continue;
            }
            $ap = isset($gravados[$cod])
                ? PontoApuracaoService::resumir($ctx, $gravados[$cod])
                : PontoApuracaoService::apurar($ctx, $ini, $fim);
            $b = $bancos[$cod] ?? null;
            $linhas[] = static::linha($ctx['colaborador'], $ap['totais'], $b['pagar'] ?? 0,
                ($b['decisao']['tipo'] ?? null) === 'D' ? (int) $b['decisao']['minutos'] : 0);
        }
        usort($linhas, fn($a, $b) => strcmp($a['nome'], $b['nome']));

        return static::pdf('Ponto para o contador', static::filial($codfilial), $ini, $fim, $linhas, null);
    }

    public static function rescisao(int $ano, int $mes, int $codcolaborador): string
    {
        PontoService::autorizaRh();
        [$ini, $fim] = PontoService::periodo($ano, $mes);
        $ctx = PontoService::contexto([$codcolaborador], $ini, $fim)[$codcolaborador] ?? null;
        abort_unless($ctx, 404, 'Colaborador não encontrado.');
        $col = $ctx['colaborador'];
        abort_unless($col->rescisao && $col->rescisao >= $ini->toDateString() && $col->rescisao <= $fim->toDateString(),
            422, 'A rescisão não é neste mês do ponto.');

        // os dias depois da rescisão ficam de fora na apuração
        $ap = PontoApuracaoService::apurar($ctx, $ini, $fim);
        $b = PontoBancoService::semestre([$codcolaborador], $col->rescisao)[$codcolaborador] ?? null;
        $linha = static::linha($col, $ap['totais'], max(0, $b['saldo'] ?? 0), 0);

        return static::pdf('Ponto da rescisão', static::filial((int) $col->codfilial), $ini,
            Carbon::parse($col->rescisao), [$linha], $b['saldo'] ?? 0);
    }

    private static function linha(object $col, array $t, int $bancoPago, int $bancoDescontado): array
    {
        return [
            'codigo' => $col->numerocontabilidade,
            'nome' => $col->pessoa,
            'extra60' => $t['extra60'],
            'extra110' => $t['extra110'],
            'dobro' => $t['dobro'],
            'indenizacao' => $t['indenizacao'],
            'faltas' => $t['faltas'],
            'atrasos' => $t['atrasofolha'],
            'dsr' => $t['dsr'],
            'noturno' => $t['noturno'],
            'bancopago' => $bancoPago,
            'bancodescontado' => $bancoDescontado,
        ];
    }

    public static function filial(int $codfilial): object
    {
        $f = DB::selectOne('
            SELECT f.filial, p.pessoa AS razao, p.cnpj
            FROM tblfilial f
            LEFT JOIN tblpessoa p ON p.codpessoa = f.codpessoa
            WHERE f.codfilial = :cod
        ', ['cod' => $codfilial]);
        abort_unless($f, 404, 'Filial não encontrada.');
        return $f;
    }

    private static function pdf(string $titulo, object $filial, Carbon $ini, Carbon $fim, array $linhas, ?int $saldoRescisao): string
    {
        $tempDir = storage_path('app/mpdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'default_font' => 'dejavusanscondensed',
            'tempDir' => $tempDir,
        ]);
        $mpdf->SetTitle($titulo);
        $mpdf->SetHTMLFooter('<div style="font-size:7pt;color:#888;text-align:right">'
            . 'Gerado em ' . date('d/m/Y H:i') . ' · página {PAGENO} de {nbpg}</div>');
        $mpdf->WriteHTML(view('ponto.relatorio-contador', [
            'titulo' => $titulo,
            'filial' => $filial,
            'ini' => $ini,
            'fim' => $fim,
            'linhas' => $linhas,
            'saldoRescisao' => $saldoRescisao,
            'hm' => fn(int $m) => $m ? sprintf('%s%d:%02d', $m < 0 ? '-' : '', intdiv(abs($m), 60), abs($m) % 60) : '',
        ])->render());
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }
}
