<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * Ponto (TASK-312, acertado na TASK-316; doc-10 seção Ponto): o período do ponto,
 * quem vê e quem ajusta, e a leitura de tudo o que a apuração usa. A conta fica no
 * PontoApuracaoService.
 *
 * O ponto segue o período do RH (tblperiodo), o mesmo da meta. O fechamento do
 * ponto fica no próprio período (pontofechado), separado do status A/F da meta.
 * A semana do DSR é do período do domingo.
 */
class PontoService
{
    /**
     * O ponto conta a partir de 14/12/2026, quando a escala começou (decidido em
     * 12/12). Antes disso tudo fica de fora.
     */
    const INICIO = '2026-12-14';

    // ------------------------------------------------------------------
    // Período do RH
    // ------------------------------------------------------------------

    private static function selectPeriodo(): string
    {
        return '
            SELECT p.codperiodo, p.periodoinicial::date AS inicio, p.periodofinal::date AS fim,
                p.pontofechado, p.codusuariopontofechamento, u.usuario AS usuariopontofechamento
            FROM tblperiodo p
            LEFT JOIN tblusuario u ON u.codusuario = p.codusuariopontofechamento
        ';
    }

    /** O período do RH, com o fechamento do ponto. */
    public static function periodo(int $codperiodo): object
    {
        $p = DB::selectOne(static::selectPeriodo() . ' WHERE p.codperiodo = :cod', ['cod' => $codperiodo]);
        abort_unless($p, 404, 'Período não encontrado.');
        return $p;
    }

    /** O período do ponto: recusa o que acaba antes do início do ponto. */
    public static function periodoDoPonto(int $codperiodo): object
    {
        $p = static::periodo($codperiodo);
        abort_if($p->fim < static::INICIO, 422, static::textoInicio());
        return $p;
    }

    /** [inicio, fim] do ponto no período, nunca antes do início do ponto. */
    public static function limites(object $p): array
    {
        return [Carbon::parse(max($p->inicio, static::INICIO))->startOfDay(), Carbon::parse($p->fim)->startOfDay()];
    }

    public static function periodoDaData(string $data): ?object
    {
        return DB::selectOne(static::selectPeriodo() . '
            WHERE p.periodoinicial <= :fim AND p.periodofinal >= :ini
            ORDER BY p.periodoinicial LIMIT 1
        ', ['ini' => $data . ' 00:00:00', 'fim' => $data . ' 23:59:59']);
    }

    /** O período de antes. */
    public static function anterior(object $p): ?object
    {
        return DB::selectOne(static::selectPeriodo() . '
            WHERE p.periodofinal < :ini
            ORDER BY p.periodofinal DESC LIMIT 1
        ', ['ini' => $p->inicio . ' 00:00:00']);
    }

    public static function seguinte(object $p): ?object
    {
        return DB::selectOne(static::selectPeriodo() . '
            WHERE p.periodoinicial > :fim
            ORDER BY p.periodoinicial LIMIT 1
        ', ['fim' => $p->fim . ' 23:59:59']);
    }

    /** Os períodos, do mais novo ao mais velho, para a escolha na tela. */
    public static function periodos(): array
    {
        return array_map(fn($p) => static::periodoJson($p), DB::select(static::selectPeriodo() . '
            ORDER BY p.periodoinicial DESC
        '));
    }

    /** O último dia de um período com o ponto fechado (null = nenhum). */
    public static function ultimoDiaFechado(): ?string
    {
        return DB::selectOne('
            SELECT max(periodofinal)::date AS fim FROM tblperiodo WHERE pontofechado IS NOT NULL
        ')->fim ?? null;
    }

    public static function periodoJson(object $p): array
    {
        return [
            'codperiodo' => (int) $p->codperiodo,
            'inicio' => $p->inicio,
            'fim' => $p->fim,
            'inicioponto' => max($p->inicio, static::INICIO),
            'ponto' => $p->fim >= static::INICIO,
            'fechado' => $p->pontofechado,
            'usuariofechamento' => $p->usuariopontofechamento ?? null,
        ];
    }

    public static function textoInicio(): string
    {
        return 'O ponto conta a partir de ' . Carbon::parse(static::INICIO)->format('d/m/Y')
            . ': antes disso fica de fora.';
    }

    /**
     * As semanas do DSR do período: as que têm o domingo nele (TASK-316). A
     * primeira pode começar no período de antes.
     */
    public static function domingos(Carbon $ini, Carbon $fim): array
    {
        $ret = [];
        $dom = E::segunda($ini)->addDays(6);
        while ($dom->lte($fim)) {
            $ret[] = $dom->toDateString();
            $dom->addWeek();
        }
        return $ret;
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
        $codunidade = static::unidadeDoColaborador($codcolaborador, $data ?? Carbon::today()->toDateString());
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

    /** Recusa se algum dia de [ini, fim] cai num período com o ponto fechado, ou se tudo é antes do início. */
    public static function recusaPeriodoFechado(string $ini, string $fim): void
    {
        abort_if($fim < static::INICIO, 422, static::textoInicio());
        $fechado = DB::selectOne('
            SELECT codperiodo FROM tblperiodo
            WHERE pontofechado IS NOT NULL AND periodoinicial <= :fim AND periodofinal >= :ini
            LIMIT 1
        ', ['ini' => $ini . ' 00:00:00', 'fim' => $fim . ' 23:59:59']);
        abort_if((bool) $fechado, 422, 'O período do ponto está fechado. O RH reabre para corrigir.');
    }

    /** O dia de período fechado não muda: recusa, e recusa antes do início do ponto. */
    public static function recusaDiaFechado(string $data): void
    {
        static::recusaPeriodoFechado($data, $data);
    }

    /**
     * Para a escala: o dia de período com o ponto fechado não se altera (TASK-316).
     * Antes do início do ponto, a escala segue livre.
     */
    public static function recusaEscalaFechada(string $data): void
    {
        if ($data < static::INICIO) {
            return;
        }
        $fechado = DB::selectOne('
            SELECT 1 FROM tblperiodo
            WHERE pontofechado IS NOT NULL AND periodoinicial <= :fim AND periodofinal >= :ini
        ', ['ini' => $data . ' 00:00:00', 'fim' => $data . ' 23:59:59']);
        if ($fechado) {
            throw new \Exception('O ponto do período deste dia está fechado: o dia não se altera. O RH reabre para corrigir.');
        }
    }

    // ------------------------------------------------------------------
    // Convenção coletiva: vale a de início mais recente até o dia
    // ------------------------------------------------------------------

    public static function convencoes(): array
    {
        return DB::select('SELECT * FROM tblconvencao ORDER BY inicio');
    }

    public static function convencaoNoDia(array $convencoes, string $data): object
    {
        $atual = null;
        foreach ($convencoes as $c) {
            if ($c->inicio <= $data) {
                $atual = $c;
            }
        }
        // antes da primeira cadastrada vale a primeira
        $atual ??= $convencoes[0] ?? null;
        abort_unless($atual, 422, 'Cadastre a convenção coletiva antes de apurar o ponto.');
        return $atual;
    }

    // ------------------------------------------------------------------
    // Leitura do que a apuração usa
    // ------------------------------------------------------------------

    /**
     * Tudo o que a apuração de [ini, fim] precisa, por colaborador. Lê desde a
     * segunda da semana do início (a semana do DSR tem os 7 dias), um dia antes
     * (interjornada), e as batidas até as 5h do dia seguinte ao fim.
     */
    public static function contexto(array $codcolaboradores, Carbon $ini, Carbon $fim): array
    {
        $codcolaboradores = array_values(array_unique(array_map('intval', $codcolaboradores)));
        if (empty($codcolaboradores)) {
            return [];
        }
        $in = implode(',', $codcolaboradores);
        $antes = E::segunda($ini)->subDay();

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
        // o atestado de dia inteiro o ponto lê do tblatestado (abono até a carga)
        $afast = E::afastamentos($codcolaboradores, $antes, $fim, false);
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
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $dsr[(int) $l->codcolaborador][$l->semana] = $l;
        }

        // os totalizadores do dia corrigidos pelo RH, filhos do dia da escala (TASK-336)
        $totalizadores = [];
        foreach (DB::select("
            SELECT d.codcolaborador, d.data, t.totalizador, t.percentual, t.minutos, t.alteracao,
                COALESCE(ua.usuario, uc.usuario) AS usuario
            FROM tblescaladiatotalizador t
            JOIN tblescaladia d ON d.codescaladia = t.codescaladia
            LEFT JOIN tblusuario uc ON uc.codusuario = t.codusuariocriacao
            LEFT JOIN tblusuario ua ON ua.codusuario = t.codusuarioalteracao
            WHERE d.codcolaborador IN ({$in}) AND d.data BETWEEN :ini AND :fim
            ORDER BY t.codescaladiatotalizador
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $totalizadores[(int) $l->codcolaborador][$l->data][] = $l;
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

        // batidas: pelo colaborador quando a batida tem (incluída, TASK-316); senão pelo PIS
        $porPis = [];
        $porCol = [];
        $pises = array_filter(array_map(fn($c) => $c->pispasep, $cols));
        $inPis = $pises ? implode(',', array_map(fn($p) => (string) (int) $p, $pises)) : '0';
        foreach (DB::select("
            SELECT b.codbatida, b.batida, b.pis, b.codcolaborador, b.origem, b.motivo, b.desconsiderada,
                b.nsr, b.codrelogioponto,
                -- a do dispositivo (REP-P, TASK-313) leva o nome dele, como Dispositivo Dev Fabio
                COALESCE(r.relogioponto, CASE WHEN b.origem = 'P' THEN
                    'Dispositivo ' || COALESCE(pdv.apelido, '#' || lpad(b.codpdv::text, 8, '0')) END)
                    AS relogioponto,
                b.tratamento, ut.usuario AS usuariotratamento,
                b.criacao, uc.usuario AS usuariocriacao
            FROM tblbatida b
            LEFT JOIN tblrelogioponto r ON r.codrelogioponto = b.codrelogioponto
            LEFT JOIN tblpdv pdv ON pdv.codpdv = b.codpdv
            LEFT JOIN tblusuario ut ON ut.codusuario = b.codusuariotratamento
            LEFT JOIN tblusuario uc ON uc.codusuario = b.codusuariocriacao
            WHERE b.batida >= :ini AND b.batida < :fim
              AND (b.codcolaborador IN ({$in}) OR (b.codcolaborador IS NULL AND b.pis IN ({$inPis})))
            ORDER BY b.batida, b.codbatida
        ", [
            'ini' => $antes->toDateString() . ' 05:00:00',
            'fim' => $fim->copy()->addDay()->toDateString() . ' 05:00:00',
        ]) as $b) {
            if ($b->codcolaborador) {
                $porCol[(int) $b->codcolaborador][] = $b;
            } else {
                $porPis[(string) (int) $b->pis][] = $b;
            }
        }

        $convencoes = static::convencoes();

        $ret = [];
        foreach ($cols as $c) {
            $cod = (int) $c->codcolaborador;
            $batidas = array_merge(
                $c->pispasep ? ($porPis[(string) (int) $c->pispasep] ?? []) : [],
                $porCol[$cod] ?? []
            );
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
                'totalizadores' => $totalizadores[$cod] ?? [],
                'compensadas' => $compensadas,
                'convencoes' => $convencoes,
                'batidas' => $batidas,
            ];
        }
        return $ret;
    }

    /**
     * Os dias gravados no fechamento, por data (o período fechado não recalcula):
     * [codcolaborador => [data => dia]].
     */
    public static function diasGravados(array $codcolaboradores, string $de, string $ate): array
    {
        if (!$codcolaboradores) {
            return [];
        }
        $in = implode(',', array_map('intval', $codcolaboradores));
        $ret = [];
        foreach (DB::select("
            SELECT codcolaborador, data, dados FROM tblpontodia
            WHERE codcolaborador IN ({$in}) AND data BETWEEN :de AND :ate
            ORDER BY codcolaborador, data
        ", ['de' => $de, 'ate' => $ate]) as $l) {
            $ret[(int) $l->codcolaborador][$l->data] = json_decode($l->dados, true);
        }
        return $ret;
    }

    /**
     * A apuração de [ini, fim] de cada colaborador, com o gravado no lugar do
     * calculado: [codcolaborador => ['ctx' => contexto, 'apuracao' => apuração]].
     */
    public static function apuracoes(array $codcolaboradores, Carbon $ini, Carbon $fim): array
    {
        $ctxs = static::contexto($codcolaboradores, $ini, $fim);
        $gravados = static::diasGravados(array_keys($ctxs), E::segunda($ini)->subDay()->toDateString(), $fim->toDateString());
        $ret = [];
        foreach ($ctxs as $cod => $ctx) {
            $ret[$cod] = [
                'ctx' => $ctx,
                'apuracao' => PontoApuracaoService::apurar($ctx, $ini, $fim, $gravados[$cod] ?? []),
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
        return static::filtraGerente(E::colaboradores($ini, $fim));
    }

    public static function filtraGerente(array $lista): array
    {
        if (static::ehRh()) {
            return $lista;
        }
        $pode = [];
        return array_values(array_filter($lista, function ($c) use (&$pode) {
            return $pode[$c->codunidadenegocio] ??= E::podeEditar($c->codunidadenegocio);
        }));
    }

    // ------------------------------------------------------------------
    // O dia do ponto é o dia da escala (TASK-316)
    // ------------------------------------------------------------------

    /**
     * Dia sem escala ganha o dia da escala, com o horário padrão, quando chega a
     * primeira batida: o horário fica num lugar só (tblescaladia). $pares =
     * [[codcolaborador, data], ...]. Só para quem bate ponto, no contrato, a
     * partir do início do ponto. A semana que não existe nasce publicada: o dia
     * já aconteceu.
     */
    public static function garantirDiasDaEscala(array $pares): int
    {
        $criados = 0;
        $vistos = [];
        foreach ($pares as [$cod, $data]) {
            $cod = (int) $cod;
            if ($data < static::INICIO || isset($vistos["{$cod}|{$data}"])) {
                continue;
            }
            $vistos["{$cod}|{$data}"] = true;
            $col = DB::selectOne('
                SELECT c.codcolaborador, c.bateponto, c.contratacao, c.rescisao,
                    EXISTS (SELECT 1 FROM tblescaladia d WHERE d.codcolaborador = c.codcolaborador AND d.data = :data1) AS temdia
                FROM tblcolaborador c WHERE c.codcolaborador = :cod
            ', ['cod' => $cod, 'data1' => $data]);
            if (!$col || $col->temdia || !$col->bateponto || $data < $col->contratacao
                || ($col->rescisao && $data > $col->rescisao)) {
                continue;
            }
            $setor = DB::selectOne("
                SELECT s.codsetor, s.codunidadenegocio
                FROM tblperiodocolaborador pc
                JOIN tblperiodo per ON per.codperiodo = pc.codperiodo
                JOIN tblsetor s ON s.codsetor = pc.codsetor
                WHERE pc.codcolaborador = :cod AND per.periodoinicial <= :data
                ORDER BY per.periodoinicial DESC, per.codperiodo DESC
                LIMIT 1
            ", ['cod' => $cod, 'data' => $data . ' 23:59:59']);
            if (!$setor) {
                continue;
            }
            $segunda = E::segunda($data)->toDateString();
            DB::insert("
                INSERT INTO tblescalasemana (codunidadenegocio, inicio, status, publicacao, codusuariopublicacao,
                    codusuariocriacao, codusuarioalteracao)
                VALUES (:uni, :ini, 'P', now(), :u1, :u2, :u3)
                ON CONFLICT (codunidadenegocio, inicio) DO NOTHING
            ", ['uni' => $setor->codunidadenegocio, 'ini' => $segunda,
                'u1' => Auth::id(), 'u2' => Auth::id(), 'u3' => Auth::id()]);
            $codsemana = DB::selectOne('
                SELECT codescalasemana FROM tblescalasemana WHERE codunidadenegocio = :uni AND inicio = :ini
            ', ['uni' => $setor->codunidadenegocio, 'ini' => $segunda])->codescalasemana;
            $dow = Carbon::parse($data)->dayOfWeekIso;
            $horario = E::horariosPadrao([$cod])[$cod][$dow] ?? [];
            $n = DB::insert("
                INSERT INTO tblescaladia (codescalasemana, codcolaborador, data, tipo, codunidadenegocio, codsetor,
                    horario, motivo, codusuariocriacao, codusuarioalteracao)
                VALUES (:sem, :cod, :data, 'T', :uni, :setor, :horario, :motivo, :u1, :u2)
                ON CONFLICT (codcolaborador, data) DO NOTHING
            ", [
                'sem' => $codsemana, 'cod' => $cod, 'data' => $data, 'uni' => $setor->codunidadenegocio,
                'setor' => $setor->codsetor, 'horario' => $horario ? json_encode($horario) : null,
                'motivo' => 'Batida em dia sem escala', 'u1' => Auth::id(), 'u2' => Auth::id(),
            ]);
            $criados += $n ? 1 : 0;
        }
        return $criados;
    }
}
