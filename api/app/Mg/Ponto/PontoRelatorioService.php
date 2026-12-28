<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;

/**
 * Relatórios do ponto para o contador (TASK-312, TASK-316): os totais do período
 * por pessoa, um PDF por filial (o empregador), do gravado com o ponto do período
 * fechado e, aberto, dos de agora, com quem ainda não fechou marcado (TASK-380); e o
 * da rescisão, só do colaborador, do início do período até a rescisão, com a sobra
 * do banco a pagar (cl. 24 G) e sem descontar o saldo negativo (cl. 24 I). O período
 * não repete quem saiu. Os percentuais da hora extra são os da convenção
 * (tblconvencao), uma coluna por percentual que teve hora.
 */
class PontoRelatorioService
{
    /** As filiais com colaborador no ponto do período, para escolher o relatório. */
    public static function filiais(int $codperiodo): array
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        $porFilial = [];
        foreach (static::filialDeCada($p) as $codfilial) {
            if ($codfilial) {
                $porFilial[$codfilial] = ($porFilial[$codfilial] ?? 0) + 1;
            }
        }
        if (!$porFilial) {
            return [];
        }
        $nomes = DB::table('tblfilial')->whereIn('codfilial', array_keys($porFilial))->pluck('filial', 'codfilial')->all();
        ksort($porFilial);
        $ret = [];
        foreach ($porFilial as $cod => $n) {
            $ret[] = ['codfilial' => $cod, 'filial' => $nomes[$cod] ?? null, 'colaboradores' => $n];
        }
        return $ret;
    }

    public static function contador(int $codperiodo, int $codfilial): string
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        [$ini, $fim] = PontoService::limites($p);

        $cods = array_keys(array_filter(static::filialDeCada($p), fn($f) => $f === $codfilial));
        $ap = PontoService::apuracoes($cods, $ini, $fim);
        $fechamentos = static::fechamentosDoBanco($cods, $ini->toDateString(), $fim->toDateString());

        $linhas = [];
        foreach ($ap as $cod => $a) {
            $col = $a['ctx']['colaborador'];
            // quem saiu no período já foi no relatório da rescisão
            if (!$col->bateponto || ($col->rescisao && $col->rescisao <= $fim->toDateString())) {
                continue;
            }
            $f = $fechamentos[$cod] ?? ['P' => 0, 'D' => 0];
            $linhas[] = static::linha($col, $a['apuracao']['totais'], $f['P'], $f['D'])
                // o ponto do colaborador ainda não fechado, como na tela do mês
                + ['aberto' => (string) $a['ctx']['fechadoate'] < $p->fim];
        }
        usort($linhas, fn($a, $b) => strcmp($a['nome'], $b['nome']));

        return static::pdf('Ponto para o contador', static::filial($codfilial), $ini, $fim, $linhas, null);
    }

    /**
     * A filial (o empregador) de cada um no ponto do período: [codcolaborador =>
     * codfilial]. Fechado, o gravado: quem estava no fechamento, na filial de quando
     * fechou. Aberto, os de agora, os mesmos da tela do mês (TASK-380).
     */
    private static function filialDeCada(object $p): array
    {
        if ($p->pontofechado) {
            return array_map(fn($lot) => (int) ($lot['codfilial'] ?? 0),
                PontoFechamentoService::colaboradoresGravados((int) $p->codperiodo));
        }
        [$ini, $fim] = PontoService::limites($p);
        $ret = [];
        foreach (PontoService::colaboradores($ini, $fim) as $c) {
            $ret[(int) $c->codcolaborador] = (int) $c->codfilial;
        }
        return $ret;
    }

    /** O banco pago (P) e o descontado (D) nos fechamentos do banco dentro do período. */
    private static function fechamentosDoBanco(array $cods, string $ini, string $fim): array
    {
        if (!$cods) {
            return [];
        }
        $in = implode(',', array_map('intval', $cods));
        $ret = [];
        foreach (DB::select("
            SELECT codcolaborador, tipo, sum(minutos) AS minutos FROM tblbancohoras
            WHERE codcolaborador IN ({$in}) AND tipo IN ('P', 'D') AND data BETWEEN :ini AND :fim
            GROUP BY codcolaborador, tipo
        ", ['ini' => $ini, 'fim' => $fim]) as $l) {
            $ret[(int) $l->codcolaborador] ??= ['P' => 0, 'D' => 0];
            $ret[(int) $l->codcolaborador][$l->tipo] = abs((int) $l->minutos);
        }
        return $ret;
    }

    /**
     * Recusa enquanto houver batida ímpar ou decisão pendente até a data, nos
     * períodos abertos (TASK-316: a rescisão não sai com pendência).
     */
    public static function recusaPendenciasAte(int $codcolaborador, string $data): void
    {
        $fechado = PontoService::ultimoDiaFechado();
        $ini = max(PontoService::inicio(), $fechado ? Carbon::parse($fechado)->addDay()->toDateString() : '');
        if ($ini > $data) {
            return;
        }
        $a = PontoService::apuracoes([$codcolaborador], Carbon::parse($ini), Carbon::parse($data))[$codcolaborador] ?? null;
        $pend = array_filter($a['apuracao']['pendencias'] ?? [], fn($x) => $x['data'] <= $data);
        if ($pend) {
            $datas = array_unique(array_map(fn($x) => Carbon::parse($x['data'])->format('d/m'), $pend));
            abort(422, 'Resolva antes as pendências do ponto até a saída: ' . implode(', ', $datas) . '.');
        }
    }

    public static function rescisao(int $codcolaborador): string
    {
        PontoService::autorizaRh();
        $col = DB::selectOne('SELECT rescisao FROM tblcolaborador WHERE codcolaborador = :cod', ['cod' => $codcolaborador]);
        abort_unless($col, 404, 'Colaborador não encontrado.');
        abort_unless($col->rescisao, 422, 'O colaborador não tem rescisão.');
        abort_if($col->rescisao < PontoService::inicio(), 422, PontoService::textoInicio());
        $p = PontoService::periodoDaData($col->rescisao);
        abort_unless($p, 422, 'Não há período do RH no dia da rescisão.');
        static::recusaPendenciasAte($codcolaborador, $col->rescisao);

        [$ini] = PontoService::limites($p);
        $fim = Carbon::parse($col->rescisao);
        $a = PontoService::apuracoes([$codcolaborador], $ini, $fim)[$codcolaborador];
        $ctx = $a['ctx'];

        // o banco na rescisão: o R já lançado, ou o saldo de agora
        $f = PontoBancoService::ultimoFechamento($codcolaborador, $col->rescisao);
        $saldo = ($f && $f->tipo === 'R' && $f->data === $col->rescisao)
            ? -(int) $f->minutos
            : ($ctx['colaborador']->bancohoras ? PontoBancoService::bancos([$codcolaborador], $col->rescisao)[$codcolaborador]['saldo'] : 0);
        $linha = static::linha($ctx['colaborador'], $a['apuracao']['totais'], max(0, $saldo), 0);

        return static::pdf('Ponto da rescisão', static::filial((int) $ctx['colaborador']->codfilial), $ini, $fim, [$linha], $saldo);
    }

    private static function linha(object $col, array $t, int $bancoPago, int $bancoDescontado): array
    {
        return [
            'codigo' => $col->numerocontabilidade,
            'nome' => $col->pessoa,
            'extras' => $t['extras'],
            'indenizacao' => $t['indenizacao'],
            // o dia faltado e a conta atraso numa coluna só, como no espelho (TASK-375)
            'atrasos' => $t['faltashoras'] + $t['atrasofolha'],
            // em horas, como no espelho: um dia de carga por semana descontada
            'dsr' => $t['dsrhoras'],
            'noturno' => $t['noturno'],
            'bancopago' => $bancoPago,
            'bancodescontado' => $bancoDescontado,
        ];
    }

    public static function filial(int $codfilial): object
    {
        $f = DB::selectOne('
            SELECT f.filial, p.pessoa AS razao, p.cnpj, p.fisica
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
            'format' => 'A4',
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
        $percentuais = [];
        foreach ($linhas as $l) {
            foreach (array_keys($l['extras']) as $pct) {
                $percentuais[(string) $pct] = true;
            }
        }
        $percentuais = array_keys($percentuais);
        sort($percentuais, SORT_NUMERIC);
        $mpdf->WriteHTML(view('ponto.relatorio-contador', [
            'titulo' => $titulo,
            'filial' => $filial,
            'ini' => $ini,
            'fim' => $fim,
            'linhas' => $linhas,
            'percentuais' => $percentuais,
            'convencao' => PontoService::convencaoNoDia(PontoService::convencoes(), $fim->toDateString()),
            'saldoRescisao' => $saldoRescisao,
            'hm' => fn(int $m) => $m ? sprintf('%s%d:%02d', $m < 0 ? '-' : '', intdiv(abs($m), 60), abs($m) % 60) : '',
        ])->render());
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }
}
