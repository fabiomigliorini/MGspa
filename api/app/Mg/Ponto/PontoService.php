<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * Ponto (TASK-312, doc-10 seção Ponto): o mês do ponto, quem vê e quem ajusta, e
 * a leitura de tudo o que a apuração usa. A conta fica no PontoApuracaoService.
 *
 * O mês do ponto vai do dia 26 ao dia 25 (o corte do período do RH); o mês de
 * dezembro de 2026 é de 26/11 a 25/12. O semestre do banco vai de 26/12 a 25/06
 * e de 26/06 a 25/12.
 */
class PontoService
{
    /**
     * O ponto conta a partir de 14/12/2026, quando a escala começou (decidido em
     * 12/12). Antes disso tudo fica de fora: dezembro de 2026 vai de 14/12 a 25/12,
     * o primeiro semestre do banco também começa em 14/12 e os meses anteriores
     * não existem para o ponto.
     */
    const INICIO = '2026-12-14';

    // ------------------------------------------------------------------
    // Mês e semestre
    // ------------------------------------------------------------------

    /** [inicio, fim] do mês do ponto (o mês do dia 25), nunca antes do início do ponto. */
    public static function periodo(int $ano, int $mes): array
    {
        abort_unless($mes >= 1 && $mes <= 12, 422, 'Mês inválido.');
        $fim = Carbon::create($ano, $mes, 25)->startOfDay();
        abort_if($fim->toDateString() < static::INICIO, 422, static::textoInicio());
        $ini = $fim->copy()->subMonthNoOverflow()->addDay();
        return [static::depoisDoInicio($ini), $fim];
    }

    public static function textoInicio(): string
    {
        return 'O ponto conta a partir de ' . Carbon::parse(static::INICIO)->format('d/m/Y')
            . ': antes disso fica de fora.';
    }

    private static function depoisDoInicio(Carbon $data): Carbon
    {
        $inicio = Carbon::parse(static::INICIO)->startOfDay();
        return $data->lt($inicio) ? $inicio : $data;
    }

    /** Ano e mês do ponto a que a data pertence: depois do dia 25 é o mês seguinte. */
    public static function mesDaData(string $data): array
    {
        $d = Carbon::parse($data);
        if ($d->day > 25) {
            $d->addMonthNoOverflow();
        }
        return [$d->year, $d->month];
    }

    /** [inicio, fim] do semestre do banco que contém a data. */
    public static function semestre(string $data): array
    {
        [$ano, $mes] = static::mesDaData($data);
        $mesFim = $mes <= 6 ? 6 : 12;
        $fim = Carbon::create($ano, $mesFim, 25)->startOfDay();
        $ini = $fim->copy()->subMonthsNoOverflow(6)->addDay();
        if ($fim->toDateString() >= static::INICIO) {
            $ini = static::depoisDoInicio($ini);
        }
        return [$ini, $fim];
    }

    /** Linha do tblpontomes do período, ou null se nunca foi fechado. */
    public static function pontoMes(Carbon $ini): ?object
    {
        return DB::table('tblpontomes')->where('inicio', $ini->toDateString())->first();
    }

    // ------------------------------------------------------------------
    // Permissão: RH em tudo, gerente nas unidades da filial dele, o
    // colaborador só vê o dele.
    // ------------------------------------------------------------------

    public static function autorizaVer(): void
    {
        E::autorizaVer();
    }

    public static function ehRh(): bool
    {
        return E::ehRh();
    }

    public static function autorizaRh(): void
    {
        abort_unless(static::ehRh(), 403, 'Só o RH faz isso.');
    }

    /** O gerente ou o RH ajusta o ponto deste colaborador? */
    public static function podeAjustar(int $codcolaborador, ?string $data = null): bool
    {
        if (static::ehRh()) {
            return true;
        }
        $codunidade = static::unidadeDoColaborador($codcolaborador, $data ?? date('Y-m-d'));
        return $codunidade ? E::podeEditar($codunidade) : false;
    }

    public static function autorizaAjustar(int $codcolaborador, ?string $data = null): void
    {
        abort_unless(
            static::podeAjustar($codcolaborador, $data),
            403,
            'Você só ajusta o ponto de quem é das unidades da sua filial.'
        );
    }

    /** Unidade do colaborador pelo setor do último período do RH até a data. */
    public static function unidadeDoColaborador(int $codcolaborador, string $data): ?int
    {
        $cod = DB::selectOne("
            SELECT s.codunidadenegocio
            FROM tblperiodocolaborador pc
            JOIN tblperiodo per ON per.codperiodo = pc.codperiodo
            JOIN tblsetor s ON s.codsetor = pc.codsetor
            WHERE pc.codcolaborador = :cod AND per.periodoinicial <= :data
            ORDER BY per.periodoinicial DESC, per.codperiodo DESC
            LIMIT 1
        ", ['cod' => $codcolaborador, 'data' => $data . ' 23:59:59']);
        return $cod ? (int) $cod->codunidadenegocio : null;
    }

    /** Recusa se algum dia de [ini, fim] cai num mês do ponto fechado, ou se tudo é antes do início do ponto. */
    public static function recusaPeriodoFechado(string $ini, string $fim): void
    {
        abort_if($fim < static::INICIO, 422, static::textoInicio());
        $fechado = DB::selectOne('
            SELECT inicio FROM tblpontomes
            WHERE fechado IS NOT NULL AND inicio <= :fim AND fim >= :ini
            LIMIT 1
        ', ['ini' => $ini, 'fim' => $fim]);
        abort_if((bool) $fechado, 422, 'O período pega um mês do ponto fechado. O RH reabre para corrigir.');
    }

    /** O mês fechado não muda: recusa ajuste em dia de mês fechado ou de antes do início do ponto. */
    public static function recusaMesFechado(string $data): void
    {
        abort_if($data < static::INICIO, 422, static::textoInicio());
        [$ano, $mes] = static::mesDaData($data);
        [$ini] = static::periodo($ano, $mes);
        $pm = static::pontoMes($ini);
        abort_if($pm && $pm->fechado, 422, 'O mês do ponto está fechado. O RH reabre para corrigir.');
    }

    // ------------------------------------------------------------------
    // Leitura do que a apuração usa
    // ------------------------------------------------------------------

    /**
     * Tudo o que a apuração de [ini, fim] precisa, por colaborador. Lê um dia antes
     * do início (interjornada) e as batidas até as 5h do dia seguinte ao fim.
     */
    public static function contexto(array $codcolaboradores, Carbon $ini, Carbon $fim): array
    {
        $codcolaboradores = array_values(array_unique(array_map('intval', $codcolaboradores)));
        if (empty($codcolaboradores)) {
            return [];
        }
        $in = implode(',', $codcolaboradores);
        $antes = $ini->copy()->subDay();

        $cols = DB::select("
            SELECT c.codcolaborador, c.codpessoa, c.codfilial, c.contratacao, c.rescisao,
                c.bateponto, c.bancohoras, c.numerocontabilidade,
                p.pessoa, p.fantasia, p.pispasep, p.nascimento, p.cnpj AS cpf,
                f.filial
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            LEFT JOIN tblfilial f ON f.codfilial = c.codfilial
            WHERE c.codcolaborador IN ({$in})
        ");

        $cargos = [];
        foreach (DB::select("
            SELECT cc.codcolaborador, cc.inicio, cc.cargasemanal, cg.cargo
            FROM tblcolaboradorcargo cc
            LEFT JOIN tblcargo cg ON cg.codcargo = cc.codcargo
            WHERE cc.codcolaborador IN ({$in})
            ORDER BY cc.inicio
        ") as $l) {
            $cargos[(int) $l->codcolaborador][] = [
                'inicio' => $l->inicio,
                'carga' => (int) round((float) ($l->cargasemanal ?? 42) * 60 / 5),
                'cargo' => $l->cargo,
            ];
        }

        $dias = E::diasGravados($codcolaboradores, $antes, $fim);
        $afast = E::afastamentos($codcolaboradores, $antes, $fim);
        $feriados = E::feriados($antes, $fim);

        $atestados = [];
        foreach (DB::select("
            SELECT * FROM tblatestado
            WHERE codcolaborador IN ({$in}) AND inicio <= :fim AND fim >= :ini
            ORDER BY inicio
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $atestados[(int) $l->codcolaborador][] = $l;
        }

        $gestacoes = [];
        foreach (DB::select("
            SELECT * FROM tblgestacao WHERE codcolaborador IN ({$in}) ORDER BY inicio
        ") as $l) {
            $gestacoes[(int) $l->codcolaborador][] = $l;
        }

        $diarias = [];
        foreach (DB::select("
            SELECT d.coddiaria, d.codcolaborador, d.data, d.ponto, d.execucao, u.descricao AS unidade
            FROM tbldiaria d
            JOIN tblunidadenegocio u ON u.codunidadenegocio = d.codunidadenegocio
            WHERE d.codcolaborador IN ({$in}) AND d.data BETWEEN :ini AND :fim
              AND d.execucao IS NOT NULL
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $diarias[(int) $l->codcolaborador][$l->data] = $l;
        }

        $dsr = [];
        foreach (DB::select("
            SELECT * FROM tblpontodsr
            WHERE codcolaborador IN ({$in}) AND semana BETWEEN :ini AND :fim
        ", ['ini' => E::segunda($antes)->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $dsr[(int) $l->codcolaborador][$l->semana] = $l;
        }

        // domingo e feriado marcados como Folga: a data da folga a mais que compensa, se já tem
        $compensadas = [];
        foreach (DB::select("
            SELECT o.codescaladiacompensada, min(o.data) AS folga
            FROM tblescaladia d
            JOIN tblescaladia o ON o.codescaladiacompensada = d.codescaladia
            WHERE d.codcolaborador IN ({$in}) AND d.data BETWEEN :ini AND :fim AND d.compensacao = 'F'
            GROUP BY o.codescaladiacompensada
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $compensadas[(int) $l->codescaladiacompensada] = $l->folga;
        }

        // batidas pelo PIS, de um dia antes do início até as 5h do dia seguinte ao fim
        $porPis = [];
        $pises = array_filter(array_map(fn($c) => $c->pispasep, $cols));
        if ($pises) {
            $inPis = implode(',', array_map(fn($p) => (string) (int) $p, $pises));
            foreach (DB::select("
                SELECT b.codbatida, b.batida, b.pis, b.origem, b.motivo, b.desconsiderada,
                    b.nsr, b.codrelogioponto, r.relogioponto,
                    b.tratamento, ut.usuario AS usuariotratamento,
                    b.criacao, uc.usuario AS usuariocriacao
                FROM tblbatida b
                LEFT JOIN tblrelogioponto r ON r.codrelogioponto = b.codrelogioponto
                LEFT JOIN tblusuario ut ON ut.codusuario = b.codusuariotratamento
                LEFT JOIN tblusuario uc ON uc.codusuario = b.codusuariocriacao
                WHERE b.pis IN ({$inPis})
                  AND b.batida >= :ini AND b.batida < :fim
                ORDER BY b.batida, b.codbatida
            ", [
                'ini' => $antes->toDateString() . ' 05:00:00',
                'fim' => $fim->copy()->addDay()->toDateString() . ' 05:00:00',
            ]) as $b) {
                $porPis[(string) (int) $b->pis][] = $b;
            }
        }

        $ret = [];
        foreach ($cols as $c) {
            $cod = (int) $c->codcolaborador;
            $ret[$cod] = [
                'colaborador' => $c,
                'cargos' => $cargos[$cod] ?? [],
                'dias' => $dias[$cod] ?? [],
                'afastamentos' => $afast[$cod] ?? [],
                'feriados' => $feriados,
                'atestados' => $atestados[$cod] ?? [],
                'gestacoes' => $gestacoes[$cod] ?? [],
                'diarias' => $diarias[$cod] ?? [],
                'dsr' => $dsr[$cod] ?? [],
                'compensadas' => $compensadas,
                'batidas' => $c->pispasep ? ($porPis[(string) (int) $c->pispasep] ?? []) : [],
            ];
        }
        return $ret;
    }

    /**
     * Colaboradores do ponto no período: os ativos em algum dia, com a unidade do
     * setor do último período. O gerente só recebe os das unidades da filial dele.
     */
    public static function colaboradores(Carbon $ini, Carbon $fim): array
    {
        $lista = E::colaboradores($ini, $fim);
        if (static::ehRh()) {
            return $lista;
        }
        $pode = [];
        return array_values(array_filter($lista, function ($c) use (&$pode) {
            return $pode[$c->codunidadenegocio] ??= E::podeEditar($c->codunidadenegocio);
        }));
    }
}
