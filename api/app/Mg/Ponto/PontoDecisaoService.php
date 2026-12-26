<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * As decisões do gerente ou do RH que o ponto pede (TASK-312), cada uma gravando
 * uma coisa só no dia do ponto (TASK-339, doc-12):
 *
 * - Paga ou Folga no domingo e no feriado trabalhados: a conta do dia com a carga
 *   zero (pago) ou a carga do cargo (folga a mais), como correção.
 * - A folga a mais que compensa: tblpontodia.codpontodiacompensada.
 * - A diária de CLT com batida: as horas com a diária (desconsiderado) ou no ponto.
 * - O DSR da semana: o totalizador dsr no domingo.
 * - A correção das contas do dia pelo RH (TASK-336): carga e totalizadores.
 *
 * A decisão vira a correção do dia: a conta do ponto não a sobrescreve; desfazer
 * volta à sugestão.
 */
class PontoDecisaoService
{
    /** A folga a mais vem no prazo da convenção, em dias do domingo ou feriado (cl. 32). */
    public static function prazoFolga(?array $convencoes, string $data): int
    {
        return (int) PontoService::convencaoNoDia($convencoes ?? PontoService::convencoes(), $data)->prazofolga;
    }

    private static function pontoDia(int $codpontodia): object
    {
        $d = DB::selectOne('SELECT * FROM tblpontodia WHERE codpontodia = :cod', ['cod' => $codpontodia]);
        abort_unless($d, 404, 'Dia do ponto não encontrado.');
        return $d;
    }

    private static function descanso(string $data): ?string
    {
        $feriado = E::feriados(Carbon::parse($data), Carbon::parse($data))[$data] ?? null;
        if ($feriado) {
            return 'o feriado';
        }
        return Carbon::parse($data)->dayOfWeekIso === 7 ? 'o domingo' : null;
    }

    /** O dia apurado, com a conta pedida ($opcoes, ver PontoApuracaoService::apurar). */
    private static function apurado(int $codcolaborador, string $data, array $opcoes = []): array
    {
        $c = Carbon::parse($data);
        $ap = PontoService::apuracoes([$codcolaborador], $c, $c, [$codcolaborador => [$data => $opcoes]]);
        $dia = $ap[$codcolaborador]['apuracao']['dias'][0] ?? null;
        abort_unless($dia, 404, 'Colaborador não encontrado.');
        return $dia;
    }

    /**
     * Grava como correção a conta do ponto pedida pelas $opcoes. O DSR do domingo
     * fica como estava. Sem autorização: quem chama autoriza.
     */
    public static function corrigirComOpcoes(object $pd, array $opcoes): void
    {
        $dia = static::apurado((int) $pd->codcolaborador, $pd->data, $opcoes);
        abort_if($dia['impar'], 422, 'O dia tem batida ímpar: acerte as batidas antes.');
        abort_unless($dia['correcao'], 422, 'Este dia não tem conta para decidir.');
        $lista = array_values(array_filter($dia['sugestao'], fn($t) => $t['totalizador'] !== 'dsr'));
        $dsr = array_filter($dia['gravado'] ? $dia['totalizadores'] : $dia['sugestao'], fn($t) => $t['totalizador'] === 'dsr');
        PontoDiaService::gravarCorrecao((int) $pd->codpontodia, (int) $dia['cargasugerida'], array_merge($lista, array_values($dsr)));
    }

    /** Desfaz a decisão: o dia volta à conta do ponto. */
    private static function voltarSugestao(object $pd): void
    {
        PontoDiaService::desfazerCorrecao((int) $pd->codpontodia);
        PontoDiaService::regravar([(int) $pd->codcolaborador], $pd->data, $pd->data);
    }

    // ------------------------------------------------------------------
    // Domingo e feriado trabalhados
    // ------------------------------------------------------------------

    /**
     * P paga (carga zero: tudo hora extra no percentual do domingo ou do feriado),
     * F folga a mais (a carga do cargo, compensada por uma folga no prazo da
     * convenção), null volta à conta do ponto.
     */
    public static function compensacao(int $codpontodia, ?string $compensacao): object
    {
        $d = static::pontoDia($codpontodia);
        PontoService::autorizaAjustar((int) $d->codcolaborador, $d->data);
        PontoService::recusaDiaFechado($d->data);
        abort_unless(static::descanso($d->data), 422, 'Paga ou Folga é só no domingo e no feriado.');
        if ($compensacao !== 'F') {
            $folga = DB::selectOne('
                SELECT data FROM tblpontodia WHERE codpontodiacompensada = :cod LIMIT 1
            ', ['cod' => $codpontodia]);
            if ($folga) {
                abort(422, 'A folga de ' . Carbon::parse($folga->data)->format('d/m')
                    . ' compensa este dia: desfaça lá primeiro.');
            }
        }
        if ($compensacao === null) {
            static::voltarSugestao($d);
        } else {
            $carga = $compensacao === 'P' ? 0 : PontoDiaService::cargaDoCargo((int) $d->codcolaborador, $d->data);
            static::corrigirComOpcoes($d, ['carga' => $carga]);
        }
        return static::pontoDia($codpontodia);
    }

    /** Na folga a mais, o domingo ou feriado trabalhado que ela compensa. */
    public static function compensada(int $codpontodia, ?int $codcompensada): object
    {
        $d = static::pontoDia($codpontodia);
        PontoService::autorizaAjustar((int) $d->codcolaborador, $d->data);
        PontoService::recusaDiaFechado($d->data);
        abort_unless($d->tipo === 'F', 422, 'Só a folga compensa o domingo ou o feriado.');
        if ($codcompensada) {
            $ok = collect(static::compensaveis((int) $d->codcolaborador, $d->data, $codpontodia))
                ->contains(fn($c) => $c['codpontodia'] === $codcompensada);
            abort_unless($ok, 422, 'Esta folga não compensa esse dia: tem que ser um domingo ou feriado '
                . 'trabalhado, no prazo da convenção, que nenhuma outra folga compensa e que não foi pago.');
        }
        DB::update('UPDATE tblpontodia SET codpontodiacompensada = :c, alteracao = now(), codusuarioalteracao = :u
            WHERE codpontodia = :cod', ['c' => $codcompensada, 'u' => Auth::id(), 'cod' => $codpontodia]);

        // a carga do domingo ou do feriado muda com a folga que o compensa
        foreach (array_unique(array_filter([$d->codpontodiacompensada, $codcompensada])) as $cod) {
            $c = static::pontoDia((int) $cod);
            PontoDiaService::regravar([(int) $c->codcolaborador], $c->data, $c->data);
        }
        return static::pontoDia($codpontodia);
    }

    /**
     * Os domingos e feriados trabalhados no prazo da convenção antes da folga, que
     * nenhuma outra folga compensa e que não foram pagos (corrigidos com carga zero).
     */
    public static function compensaveis(int $codcolaborador, string $data, ?int $codpontodia): array
    {
        $linhas = DB::select('
            SELECT d.codpontodia, d.data
            FROM tblpontodia d
            WHERE d.codcolaborador = :col
              AND d.data < :data AND d.data >= :desde
              AND (
                  (d.correcao IS NOT NULL AND d.carga > 0)
                  OR (d.correcao IS NULL AND EXISTS (
                      SELECT 1 FROM tblbatida b WHERE b.codpontodia = d.codpontodia AND b.desconsiderada IS NOT TRUE
                  ))
              )
              AND NOT EXISTS (
                  SELECT 1 FROM tblpontodia o
                  WHERE o.codpontodiacompensada = d.codpontodia
                    AND o.codpontodia <> :cod
              )
            ORDER BY d.data
        ', [
            'col' => $codcolaborador,
            'data' => $data,
            'desde' => Carbon::parse($data)->subDays(static::prazoFolga(null, $data))->toDateString(),
            'cod' => $codpontodia ?? 0,
        ]);
        $ret = [];
        foreach ($linhas as $l) {
            if ($descanso = static::descanso($l->data)) {
                $ret[] = ['codpontodia' => (int) $l->codpontodia, 'data' => $l->data, 'descanso' => $descanso];
            }
        }
        return $ret;
    }

    /**
     * O que a janela do dia da escala mostra de Paga ou Folga. compensacao: F com a
     * folga que compensa ou corrigido com carga; P corrigido com carga zero.
     */
    public static function noDetalheDaEscala(int $codcolaborador, string $data, ?object $dia): array
    {
        $ret = [
            'descanso' => static::descanso($data),
            'compensacao' => null,
            'compensadapor' => null,
            'compensa' => null,
            'opcoes' => [],
            'prazo' => Carbon::parse($data)->addDays(static::prazoFolga(null, $data))->toDateString(),
        ];
        if (!$dia || empty($dia->codpontodia)) {
            return $ret;
        }
        $ret['compensadapor'] = DB::selectOne('
            SELECT data FROM tblpontodia WHERE codpontodiacompensada = :cod ORDER BY data LIMIT 1
        ', ['cod' => $dia->codpontodia])->data ?? null;
        if ($ret['compensadapor']) {
            $ret['compensacao'] = 'F';
        } elseif (!empty($dia->correcao) && $ret['descanso']) {
            $ret['compensacao'] = (int) $dia->carga > 0 ? 'F' : 'P';
        }
        if ($dia->tipo === 'F') {
            if ($dia->codpontodiacompensada) {
                $c = DB::selectOne('SELECT codpontodia, data FROM tblpontodia WHERE codpontodia = :cod',
                    ['cod' => $dia->codpontodiacompensada]);
                $ret['compensa'] = $c ? [
                    'codpontodia' => (int) $c->codpontodia,
                    'data' => $c->data,
                    'descanso' => static::descanso($c->data),
                ] : null;
            }
            $ret['opcoes'] = static::compensaveis($codcolaborador, $data, (int) $dia->codpontodia);
        }
        return $ret;
    }

    // ------------------------------------------------------------------
    // Diária de CLT com batida
    // ------------------------------------------------------------------

    /**
     * D: as horas ficam com a diária (carga zero, tudo desconsiderado); P: entram no
     * ponto (a conta do ponto, assumida); null volta à conta do ponto.
     */
    public static function diaria(int $coddiaria, ?string $ponto): object
    {
        $d = DB::selectOne('SELECT * FROM tbldiaria WHERE coddiaria = :cod', ['cod' => $coddiaria]);
        abort_unless($d, 404, 'Diária não encontrada.');
        abort_unless($d->codcolaborador, 422, 'A diária não é de colaborador: não entra no ponto.');
        // a conta só lê a diária executada: decidir antes travaria o dia na conta sem ela
        abort_unless($ponto === null || $d->execucao, 422, 'A diária não está executada: não entra no ponto.');
        PontoService::autorizaAjustar((int) $d->codcolaborador, $d->data);
        PontoService::recusaDiaFechado($d->data);
        $codpontodia = PontoDiaService::codpontodia((int) $d->codcolaborador, $d->data);
        abort_unless($codpontodia, 422, 'O dia da diária não está na escala.');
        $pd = static::pontoDia($codpontodia);
        if ($ponto === null) {
            static::voltarSugestao($pd);
        } else {
            static::corrigirComOpcoes($pd, $ponto === 'D' ? ['diaria' => true] : []);
        }
        return $d;
    }

    /**
     * A execução da diária desfeita leva junto a decisão dela no dia (a correção do RH):
     * o dia volta à conta do ponto. No período fechado, recusa.
     */
    public static function desfazerDiaria(int $codcolaborador, string $data): void
    {
        $codpontodia = PontoDiaService::codpontodia($codcolaborador, $data);
        if (!$codpontodia) {
            return;
        }
        $pd = static::pontoDia($codpontodia);
        if (!$pd->correcao) {
            return;
        }
        PontoService::recusaDiaFechado($data);
        static::voltarSugestao($pd);
    }

    // ------------------------------------------------------------------
    // DSR
    // ------------------------------------------------------------------

    /**
     * Desconta ou não desconta o DSR da semana (segunda a domingo): o totalizador
     * dsr no domingo, que vira correção (o resto da conta do domingo fica como está).
     * O domingo sem dia ganha o dia (folga). Com falta do dia ou de um turno, o
     * gerente ou o RH; sem falta, só o RH (TASK-374).
     */
    public static function dsr(int $codcolaborador, string $semana, bool $desconta): object
    {
        $seg = E::segunda($semana)->toDateString();
        $dom = Carbon::parse($seg)->addDays(6)->toDateString();
        PontoService::autorizaAjustar($codcolaborador, $dom);
        PontoService::recusaDiaFechado($dom);
        $ap = PontoService::apuracoes([$codcolaborador], Carbon::parse($seg), Carbon::parse($dom))[$codcolaborador] ?? null;
        $s = $ap['apuracao']['semanas'][0] ?? null;
        // na semana sem falta, só o RH desconta (corrige o que o ponto não achou)
        abort_unless($s && ($s['faltas'] || $s['turnos'] || PontoService::ehRh()), 422,
            'A semana não tem falta do dia nem de um turno: só o RH decide o DSR.');
        return static::gravarDsr($codcolaborador, $dom, $desconta, (int) $s['carga']);
    }

    /**
     * Liga ou desliga o totalizador dsr no domingo, como correção (o resto da conta
     * do domingo fica como está). Sem autorização: quem chama autoriza.
     */
    public static function gravarDsr(int $codcolaborador, string $dom, bool $desconta, int $carga): object
    {
        $codpontodia = PontoDiaService::criar($codcolaborador, $dom, 'F', 'DSR');
        abort_unless($codpontodia, 422, 'O domingo está fora do contrato ou sem setor no período do RH.');
        $dia = static::apurado($codcolaborador, $dom);
        $base = $dia['gravado'] ? $dia['totalizadores'] : $dia['sugestao'];
        $lista = array_values(array_filter($base, fn($t) => $t['totalizador'] !== 'dsr'));
        if ($desconta) {
            $lista[] = PontoApuracaoService::totalizador('dsr', null, $carga);
        }
        PontoDiaService::gravarCorrecao($codpontodia, $dia['gravado'] ? (int) $dia['carga'] : (int) $dia['cargasugerida'], $lista);
        return static::pontoDia($codpontodia);
    }

    /** Volta à conta do ponto no domingo da semana. */
    public static function desfazerDsr(int $codcolaborador, string $semana): void
    {
        $dom = E::segunda($semana)->addDays(6)->toDateString();
        PontoService::autorizaAjustar($codcolaborador, $dom);
        PontoService::recusaDiaFechado($dom);
        if ($codpontodia = PontoDiaService::codpontodia($codcolaborador, $dom)) {
            static::voltarSugestao(static::pontoDia($codpontodia));
        }
    }

    // ------------------------------------------------------------------
    // Correção das contas do dia pelo RH (TASK-336, TASK-339)
    // ------------------------------------------------------------------

    /**
     * A carga e os totalizadores do dia pelo RH, no lugar dos do ponto. A conta do
     * ponto é só a sugestão; a única trava é a soma dos do saldo (banco + extra +
     * desconsiderado - falta - atraso - abono) bater com o trabalhado menos a carga.
     * Noturno, intervalo, interjornada e DSR ficam à parte.
     * $totalizadores: [[totalizador, percentual, minutos], ...]
     */
    public static function correcao(int $codcolaborador, string $data, ?int $carga, array $totalizadores): void
    {
        PontoService::autorizaRh();
        $data = Carbon::parse($data)->toDateString();
        PontoService::recusaDiaFechado($data);
        $dia = static::apurado($codcolaborador, $data);
        abort_if($dia['impar'] && !$dia['hoje'], 422, 'O dia tem batida ímpar: acerte as batidas antes de corrigir as contas.');
        $corr = $dia['correcao'] ?? null;
        abort_unless($corr, 422, 'Este dia não tem conta para corrigir.');
        $codpontodia = PontoDiaService::codpontodia($codcolaborador, $data);
        abort_unless($codpontodia, 422, 'O dia não está na escala.');
        $carga = $carga ?? (int) $corr['carga'];
        abort_if($carga < 0, 422, 'A carga não pode ser negativa.');

        // uma linha por totalizador e percentual
        $lista = [];
        foreach ($totalizadores as $t) {
            $tipo = (string) ($t['totalizador'] ?? '');
            abort_unless(in_array($tipo, PontoApuracaoService::TOTALIZADORES, true), 422, "Totalizador {$tipo} não existe.");
            $pct = null;
            if ($tipo === 'extra') {
                $pct = PontoApuracaoService::chavePercentual((float) ($t['percentual'] ?? 0));
                abort_unless(in_array($pct, $corr['percentuais'], true), 422, "Hora extra de {$pct}% não é da convenção do dia.");
            }
            $min = (int) ($t['minutos'] ?? 0);
            abort_if(!in_array($tipo, PontoApuracaoService::TOTALIZADORES_SINAL, true) && $min < 0, 422,
                'Só o banco de horas e o desconsiderado levam sinal.');
            $k = "{$tipo}|{$pct}";
            $lista[$k] = PontoApuracaoService::totalizador($tipo, $pct, ($lista[$k]['minutos'] ?? 0) + $min);
        }
        $lista = array_values(array_filter($lista, fn($t) => $t['minutos'] !== 0));
        $soma = PontoApuracaoService::somaSaldo($lista);
        $alvo = (int) $corr['trabalhado'] - $carga;
        abort_unless($soma === $alvo, 422, sprintf(
            'A correção soma %s, e o trabalhado menos a carga é %s.',
            static::textoMinutos($soma),
            static::textoMinutos($alvo)
        ));
        PontoDiaService::gravarCorrecao($codpontodia, $carga, $lista);
    }

    /** Volta à sugestão do ponto no dia. */
    public static function desfazerCorrecao(int $codcolaborador, string $data): void
    {
        PontoService::autorizaRh();
        $data = Carbon::parse($data)->toDateString();
        PontoService::recusaDiaFechado($data);
        if ($codpontodia = PontoDiaService::codpontodia($codcolaborador, $data)) {
            static::voltarSugestao(static::pontoDia($codpontodia));
        }
    }

    /** 144 → +2:24; -504 → -8:24 */
    private static function textoMinutos(int $m): string
    {
        $a = abs($m);
        return ($m > 0 ? '+' : ($m < 0 ? '-' : '')) . intdiv($a, 60) . ':' . str_pad((string) ($a % 60), 2, '0', STR_PAD_LEFT);
    }
}
