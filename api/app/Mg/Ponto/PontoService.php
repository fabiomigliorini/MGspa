<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Escala\EscalaService as E;
use Mg\Ocorrencia\OcorrenciaService;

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
     * O ponto conta a partir do PONTO_INICIO do .env (16/12/2026, decidido em 22/12).
     * Antes disso tudo fica de fora.
     */
    public static function inicio(): string
    {
        return Carbon::parse(config('mg.ponto_inicio'))->toDateString();
    }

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
        abort_if($p->fim < static::inicio(), 422, static::textoInicio());
        return $p;
    }

    /** [inicio, fim] do ponto no período, nunca antes do início do ponto. */
    public static function limites(object $p): array
    {
        return [Carbon::parse(max($p->inicio, static::inicio()))->startOfDay(), Carbon::parse($p->fim)->startOfDay()];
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

    /**
     * O fechamento do ponto do colaborador no período (TASK-379): o dele ou, sem ele, o do
     * período. Null = aberto.
     */
    public static function fechamentoDoColaborador(object $p, int $codcolaborador): ?object
    {
        $f = DB::selectOne('
            SELECT f.criacao AS fechado, u.usuario
            FROM tblpontofechamento f
            LEFT JOIN tblusuario u ON u.codusuario = f.codusuariocriacao
            WHERE f.codperiodo = :per AND f.codcolaborador = :col
        ', ['per' => $p->codperiodo, 'col' => $codcolaborador]);
        if ($f) {
            return $f;
        }
        return $p->pontofechado
            ? (object) ['fechado' => $p->pontofechado, 'usuario' => $p->usuariopontofechamento ?? null]
            : null;
    }

    public static function periodoJson(object $p): array
    {
        return [
            'codperiodo' => (int) $p->codperiodo,
            'inicio' => $p->inicio,
            'fim' => $p->fim,
            'inicioponto' => max($p->inicio, static::inicio()),
            'ponto' => $p->fim >= static::inicio(),
            'fechado' => $p->pontofechado,
            'usuariofechamento' => $p->usuariopontofechamento ?? null,
        ];
    }

    public static function textoInicio(): string
    {
        return 'O ponto conta a partir de ' . Carbon::parse(static::inicio())->format('d/m/Y')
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

    /**
     * Por que o ponto do colaborador não muda em [ini, fim]: o período fechado, ou o
     * ponto dele fechado no período (TASK-379). Null = aberto.
     */
    private static function motivoFechado(int $codcolaborador, string $ini, string $fim): ?string
    {
        $p = DB::selectOne('
            SELECT p.pontofechado
            FROM tblperiodo p
            WHERE p.periodoinicial <= :fim AND p.periodofinal >= :ini
              AND (p.pontofechado IS NOT NULL OR EXISTS (
                  SELECT 1 FROM tblpontofechamento f
                  WHERE f.codperiodo = p.codperiodo AND f.codcolaborador = :col))
            ORDER BY p.pontofechado IS NULL
            LIMIT 1
        ', ['ini' => $ini . ' 00:00:00', 'fim' => $fim . ' 23:59:59', 'col' => $codcolaborador]);
        if (!$p) {
            return null;
        }
        return $p->pontofechado
            ? 'O período do ponto está fechado. O RH reabre para corrigir.'
            : 'O ponto do colaborador está fechado neste período. O RH reabre para corrigir.';
    }

    /** Recusa se algum dia de [ini, fim] está fechado para o colaborador, ou se tudo é antes do início. */
    public static function recusaPeriodoFechado(int $codcolaborador, string $ini, string $fim): void
    {
        abort_if($fim < static::inicio(), 422, static::textoInicio());
        $motivo = static::motivoFechado($codcolaborador, $ini, $fim);
        abort_if($motivo !== null, 422, (string) $motivo);
    }

    /** O dia fechado não muda: recusa, e recusa antes do início do ponto. */
    public static function recusaDiaFechado(int $codcolaborador, string $data): void
    {
        static::recusaPeriodoFechado($codcolaborador, $data, $data);
    }

    /**
     * Para a escala: o dia com o ponto fechado não se altera (TASK-316).
     * Antes do início do ponto, a escala segue livre.
     */
    public static function recusaEscalaFechada(int $codcolaborador, string $data): void
    {
        if ($data < static::inicio()) {
            return;
        }
        if ($motivo = static::motivoFechado($codcolaborador, $data, $data)) {
            throw new \Exception($motivo);
        }
    }

    /** O dia está com o ponto fechado para o colaborador? Antes do início do ponto, nunca. */
    public static function diaFechado(int $codcolaborador, string $data): bool
    {
        return $data >= static::inicio() && static::motivoFechado($codcolaborador, $data, $data) !== null;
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
     * (interjornada), e as batidas até as 5h do dia seguinte ao fim. Os dias e as
     * batidas vêm de 2 semanas antes, para o 7º dia seguido e o domingo (TASK-375).
     */
    public static function contexto(array $codcolaboradores, Carbon $ini, Carbon $fim): array
    {
        $codcolaboradores = array_values(array_unique(array_map('intval', $codcolaboradores)));
        if (empty($codcolaboradores)) {
            return [];
        }
        $in = implode(',', $codcolaboradores);
        $antes = E::segunda($ini)->subDay();
        $historico = $antes->copy()->subDays(14);

        $cols = DB::select("
            SELECT c.codcolaborador, c.codpessoa, c.codfilial, c.contratacao, c.rescisao,
                c.bateponto, c.bancohoras, c.numerocontabilidade,
                p.pessoa, p.fantasia, p.pispasep, p.nascimento, p.cnpj AS cpf, p.codsexo,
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

        $dias = E::diasGravados($codcolaboradores, $historico, $fim);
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
            SELECT d.coddiaria, d.codcolaborador, d.data, d.execucao, u.descricao AS unidade
            FROM tbldiaria d
            JOIN tblunidadenegocio u ON u.codunidadenegocio = d.codunidadenegocio
            WHERE d.codcolaborador IN ({$in}) AND d.data BETWEEN :ini AND :fim
              AND d.execucao IS NOT NULL
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $diarias[(int) $l->codcolaborador][$l->data] = $l;
        }

        // as contas gravadas do dia: a correção do RH e o fechamento (TASK-339)
        $totalizadores = [];
        foreach (DB::select("
            SELECT d.codcolaborador, d.data, t.totalizador, t.percentual, t.minutos
            FROM tblpontodiatotalizador t
            JOIN tblpontodia d ON d.codpontodia = t.codpontodia
            WHERE d.codcolaborador IN ({$in}) AND d.data BETWEEN :ini AND :fim
            ORDER BY t.codpontodiatotalizador
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $totalizadores[(int) $l->codcolaborador][$l->data][] = $l;
        }

        // as ocorrências gravadas do dia, com a decisão do RH (TASK-375)
        $ocorrencias = [];
        foreach (DB::select("
            SELECT d.codcolaborador, d.data, o.ocorrencia, o.minutos, o.ignorada, o.minutosignorada,
                u.usuario AS usuarioignorada
            FROM tblpontodiaocorrencia o
            JOIN tblpontodia d ON d.codpontodia = o.codpontodia
            LEFT JOIN tblusuario u ON u.codusuario = o.codusuarioignorada
            WHERE d.codcolaborador IN ({$in}) AND d.data BETWEEN :ini AND :fim
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $ocorrencias[(int) $l->codcolaborador][$l->data][$l->ocorrencia] = $l;
        }

        // o desconto do DSR marcado no dia pelo gerente ou pelo RH (TASK-375)
        $dsr = [];
        foreach (DB::select("
            SELECT d.codcolaborador, d.data, d.descontadsr, d.decisaodsr, u.usuario AS usuariodecisaodsr
            FROM tblpontodia d
            LEFT JOIN tblusuario u ON u.codusuario = d.codusuariodecisaodsr
            WHERE d.codcolaborador IN ({$in}) AND d.data BETWEEN :ini AND :fim AND d.descontadsr IS NOT NULL
        ", ['ini' => $antes->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $dsr[(int) $l->codcolaborador][$l->data] = $l;
        }

        // o domingo ou feriado trabalhado: a data da folga a mais que o compensa
        $compensadas = [];
        foreach (DB::select("
            SELECT codpontodiacompensada, min(data) AS folga
            FROM tblpontodia
            WHERE codcolaborador IN ({$in}) AND codpontodiacompensada IS NOT NULL
            GROUP BY codpontodiacompensada
        ") as $l) {
            $compensadas[(int) $l->codpontodiacompensada] = $l->folga;
        }

        // as batidas: as ligadas ao dia do ponto (TASK-339) e as sem dia, pelo
        // colaborador quando a batida tem (incluída, TASK-316) ou pelo PIS
        $porPis = [];
        $porCol = [];
        $donoDoDia = [];
        foreach ($dias as $cod => $porData) {
            foreach ($porData as $d) {
                $donoDoDia[(int) $d->codpontodia] = (int) $cod;
            }
        }
        $inDias = $donoDoDia ? implode(',', array_keys($donoDoDia)) : '0';
        $pises = array_filter(array_map(fn($c) => $c->pispasep, $cols));
        $inPis = $pises ? implode(',', array_map(fn($p) => (string) (int) $p, $pises)) : '0';
        $tiposOcorrencia = implode(',', OcorrenciaService::TIPOS_PONTO);
        foreach (DB::select("
            SELECT b.codbatida, b.batida, b.pis, d.codcolaborador, b.codpontodia, b.origem, b.motivo,
                b.desconsiderada, b.nsr, b.codrelogioponto,
                -- a do dispositivo (REP-P, TASK-313) leva o nome dele, como Dispositivo Dev Fabio
                COALESCE(r.relogioponto, CASE WHEN b.origem = 'P' THEN
                    'Dispositivo ' || " . DispositivoPerfil::SQL_NOME . " END)
                    AS relogioponto,
                b.tratamento, ut.usuario AS usuariotratamento,
                b.criacao, uc.usuario AS usuariocriacao,
                -- a batida com usuário e senha que o RH ainda não conferiu (TASK-313); fora
                -- da conta, a ocorrência está rejeitada
                (b.desconsiderada IS NOT TRUE AND EXISTS (SELECT 1 FROM tblocorrencia o
                    WHERE o.tipo IN ({$tiposOcorrencia}) AND o.tabela = 'tblbatida'
                      AND o.codigo = b.codbatida AND o.conferencia IS NULL)) AS aconferir
            FROM tblbatida b
            LEFT JOIN tblpontodia d ON d.codpontodia = b.codpontodia
            LEFT JOIN tblrelogioponto r ON r.codrelogioponto = b.codrelogioponto
            " . DispositivoPerfil::sqlJoin('b.coddispositivoperfil') . "
            LEFT JOIN tblusuario ut ON ut.codusuario = b.codusuariotratamento
            LEFT JOIN tblusuario uc ON uc.codusuario = b.codusuariocriacao
            WHERE b.codpontodia IN ({$inDias})
               -- sem dia só fica a do relógio, de quem tem o PIS (TASK-342)
               OR (b.codpontodia IS NULL AND b.batida >= :ini AND b.batida < :fim AND b.pis IN ({$inPis}))
            ORDER BY b.batida, b.codbatida
        ", [
            'ini' => $historico->toDateString() . ' 05:00:00',
            'fim' => $fim->copy()->addDay()->toDateString() . ' 05:00:00',
        ]) as $b) {
            if ($b->codpontodia && isset($donoDoDia[(int) $b->codpontodia])) {
                $porCol[$donoDoDia[(int) $b->codpontodia]][] = $b;
            } else {
                $porPis[(string) (int) $b->pis][] = $b;
            }
        }

        $convencoes = static::convencoes();

        // até quando o ponto de cada um está fechado: o período ou o dele (TASK-379)
        $fechadoate = static::ultimoDiaFechado();
        $fechadoCol = [];
        foreach (DB::select("
            SELECT f.codcolaborador, max(p.periodofinal)::date AS fim
            FROM tblpontofechamento f
            JOIN tblperiodo p ON p.codperiodo = f.codperiodo
            WHERE f.codcolaborador IN ({$in})
            GROUP BY f.codcolaborador
        ") as $l) {
            $fechadoCol[(int) $l->codcolaborador] = $l->fim;
        }
        $ret = [];
        foreach ($cols as $c) {
            $cod = (int) $c->codcolaborador;
            $batidas = array_merge(
                $c->pispasep ? ($porPis[(string) (int) $c->pispasep] ?? []) : [],
                $porCol[$cod] ?? []
            );
            usort($batidas, fn($x, $y) => [$x->batida, $x->codbatida] <=> [$y->batida, $y->codbatida]);
            $ret[$cod] = [
                'colaborador' => $c,
                'cargos' => $cargos[$cod] ?? [],
                'dias' => $dias[$cod] ?? [],
                'afastamentos' => $afast[$cod] ?? [],
                'feriados' => $feriados,
                'atestados' => $atestados[$cod] ?? [],
                'gestacoes' => $gestacoes[$cod] ?? [],
                'diarias' => $diarias[$cod] ?? [],
                'totalizadores' => $totalizadores[$cod] ?? [],
                'ocorrencias' => $ocorrencias[$cod] ?? [],
                'dsr' => $dsr[$cod] ?? [],
                'compensadas' => $compensadas,
                'convencoes' => $convencoes,
                'batidas' => $batidas,
                'fechadoate' => max($fechadoate, $fechadoCol[$cod] ?? null),
            ];
        }
        return $ret;
    }

    /**
     * A apuração de [ini, fim] de cada colaborador: [codcolaborador => ['ctx' =>
     * contexto, 'apuracao' => apuração]]. $opcoes = [codcolaborador => [data =>
     * opções]]: a conta pedida para um dia (PontoApuracaoService::apurar).
     */
    public static function apuracoes(array $codcolaboradores, Carbon $ini, Carbon $fim, array $opcoes = []): array
    {
        $ctxs = static::contexto($codcolaboradores, $ini, $fim);
        $ret = [];
        foreach ($ctxs as $cod => $ctx) {
            $ret[$cod] = [
                'ctx' => $ctx,
                'apuracao' => PontoApuracaoService::apurar($ctx, $ini, $fim, null, $opcoes[$cod] ?? []),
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
    // O dia do ponto é o dia da escala (TASK-316, TASK-339)
    // ------------------------------------------------------------------

    /**
     * A batida nova liga no dia do ponto e a conta do dia é regravada. O dia sem
     * escala nasce com o horário padrão (o horário fica num lugar só), para quem
     * bate ponto, no contrato, a partir do início do ponto. $pares =
     * [[codcolaborador, data], ...]. Devolve quantos dias nasceram.
     */
    public static function garantirDiasDaEscala(array $pares): int
    {
        $criados = 0;
        $vistos = [];
        foreach ($pares as [$cod, $data]) {
            $cod = (int) $cod;
            if (isset($vistos["{$cod}|{$data}"])) {
                continue;
            }
            $vistos["{$cod}|{$data}"] = true;
            if ($data >= static::inicio() && !PontoDiaService::codpontodia($cod, $data)) {
                $bate = DB::selectOne('SELECT bateponto FROM tblcolaborador WHERE codcolaborador = :cod', ['cod' => $cod]);
                if ($bate && $bate->bateponto && PontoDiaService::criar($cod, $data, 'T', PontoDiaService::MOTIVO_BATIDA)) {
                    $criados++;
                }
            }
            PontoDiaService::ligarBatidas($data, $data, [$cod]);
        }
        PontoDiaService::recalcular($pares);
        return $criados;
    }
}
