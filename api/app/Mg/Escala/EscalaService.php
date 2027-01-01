<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Ponto\PontoDiaService;
use Mg\Usuario\Autorizador;

/**
 * Escala de folgas 5x2 (doc-10): leitura e regras comuns.
 *
 * A semana vai de segunda a domingo e conta no mês do SÁBADO. Domingo é folga
 * fixa. O colaborador pertence à unidade do setor do último período do RH
 * (tblperiodocolaborador.codsetor) que começou até o fim da semana.
 */
class EscalaService
{
    const GRUPOS_EDITAM = ['Recursos Humanos', 'Gerente'];
    const DIAS_ANTECEDENCIA = 10;

    // Cor do ponto do setor, pelo tipo de setor (legenda do mapa).
    const CORES_TIPO_SETOR = [
        1 => 'blue-7',        // Vendas
        2 => 'orange-8',      // Xerox
        3 => 'green-7',       // Caixa
        4 => 'teal-7',        // Venda Remota
        5 => 'blue-grey-6',   // Administrativo
        6 => 'brown-6',       // Depósito
        7 => 'light-green-8', // Agro
        8 => 'deep-purple-5', // Repositor
    ];

    const SIGLA_DIA = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];

    // ------------------------------------------------------------------
    // Datas
    // ------------------------------------------------------------------

    public static function segunda($data): Carbon
    {
        return Carbon::parse($data)->startOfDay()->startOfWeek(Carbon::MONDAY);
    }

    /** Segundas das semanas cujo sábado cai no mês. */
    public static function semanasDoMes(int $ano, int $mes): array
    {
        $primeiro = Carbon::create($ano, $mes, 1)->startOfDay();
        // primeiro sábado do mês
        $sabado = $primeiro->copy();
        while ($sabado->dayOfWeekIso !== 6) {
            $sabado->addDay();
        }
        $semanas = [];
        while ($sabado->month === $mes) {
            $semanas[] = $sabado->copy()->subDays(5);
            $sabado->addWeek();
        }
        return $semanas;
    }

    /**
     * Segundas das semanas que encostam no período do RH (TASK-316: o mês da
     * escala é o período do RH). A primeira e a última podem ter dias de fora.
     */
    public static function semanasDoPeriodo(string $inicio, string $fim): array
    {
        $semanas = [];
        $s = static::segunda($inicio);
        while ($s->toDateString() <= $fim) {
            $semanas[] = $s->copy();
            $s->addWeek();
        }
        return $semanas;
    }

    /** O período do RH: [codperiodo, inicio, fim]. */
    public static function periodo(int $codperiodo): object
    {
        $p = DB::selectOne('
            SELECT codperiodo, periodoinicial::date AS inicio, periodofinal::date AS fim
            FROM tblperiodo WHERE codperiodo = :cod
        ', ['cod' => $codperiodo]);
        abort_unless($p, 404, 'Período não encontrado.');
        return $p;
    }

    /** Data que veio no endereço (YYYY-MM-DD): tem que existir no calendário. */
    public static function dataDoEndereco(string $data): string
    {
        $d = \DateTime::createFromFormat('!Y-m-d', $data);
        abort_unless($d && $d->format('Y-m-d') === $data, 422, 'Data inválida.');
        return $data;
    }

    /** Ano e mês a que a semana pertence (o do sábado). */
    public static function mesDaSemana(Carbon $segunda): string
    {
        return $segunda->copy()->addDays(5)->format('Y-m');
    }

    public static function minutos(?array $horario): int
    {
        $total = 0;
        foreach ($horario ?? [] as $t) {
            $total += static::hm($t[1]) - static::hm($t[0]);
        }
        return $total;
    }

    public static function hm(string $hora): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hora, 0, 5)));
        return $h * 60 + $m;
    }

    public static function formataMinutos(int $min): string
    {
        $h = intdiv($min, 60);
        $m = $min % 60;
        return $m ? sprintf('%dh%02d', $h, $m) : "{$h}h";
    }

    // ------------------------------------------------------------------
    // Permissão
    // ------------------------------------------------------------------

    public static function autorizaVer(): void
    {
        Autorizador::autoriza(static::GRUPOS_EDITAM);
    }

    public static function ehRh(): bool
    {
        return Autorizador::pode(['Recursos Humanos']);
    }

    /** RH altera todas; o gerente, as unidades da filial dele. */
    public static function podeEditar(int $codunidadenegocio): bool
    {
        if (static::ehRh()) {
            return true;
        }
        $codfilial = DB::table('tblunidadenegocio')
            ->where('codunidadenegocio', $codunidadenegocio)
            ->value('codfilial');
        return $codfilial ? Autorizador::pode(['Gerente'], (int) $codfilial) : false;
    }

    public static function autorizaEditar(int $codunidadenegocio): void
    {
        if (!static::podeEditar($codunidadenegocio)) {
            abort(403, 'Você só altera a escala das unidades da sua filial.');
        }
    }

    // ------------------------------------------------------------------
    // Dados de apoio
    // ------------------------------------------------------------------

    public static function unidades(): array
    {
        return DB::select("
            SELECT codunidadenegocio, descricao, codfilial, abresabado
            FROM tblunidadenegocio
            WHERE inativo IS NULL
            ORDER BY codunidadenegocio
        ");
    }

    /**
     * Colaboradores ativos em algum dia do intervalo, com o setor do último
     * período, o cargo, a carga, o grupo de rodízio e o horário padrão.
     */
    public static function colaboradores(Carbon $ini, Carbon $fim, ?int $codunidadenegocio = null): array
    {
        $filtro = $codunidadenegocio ? 'AND s.codunidadenegocio = :codunidadenegocio' : '';
        $params = ['ini' => $ini->toDateString(), 'fim' => $fim->toDateString()];
        if ($codunidadenegocio) {
            $params['codunidadenegocio'] = $codunidadenegocio;
        }
        $linhas = DB::select("
            WITH pc AS (
                SELECT DISTINCT ON (pc.codcolaborador) pc.codcolaborador, pc.codsetor
                FROM tblperiodocolaborador pc
                JOIN tblperiodo per ON per.codperiodo = pc.codperiodo
                WHERE per.periodoinicial <= :fim AND pc.codsetor IS NOT NULL
                ORDER BY pc.codcolaborador, per.periodoinicial DESC, per.codperiodo DESC
            )
            SELECT c.codcolaborador, c.codpessoa, c.codfilial, c.contratacao, c.rescisao,
                c.valordiaria, p.pessoa, p.fantasia,
                s.codsetor, s.setor, s.codtiposetor, s.codunidadenegocio,
                cc.cargasemanal, cg.cargo,
                g.codescalagrupo, g.grupo, g.dias AS grupodias,
                g.vem AS grupovem, gc.ordem AS grupoordem, gc.criacao::date AS grupoentrada
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            JOIN pc ON pc.codcolaborador = c.codcolaborador
            JOIN tblsetor s ON s.codsetor = pc.codsetor
            LEFT JOIN LATERAL (
                SELECT cc.cargasemanal, cc.codcargo
                FROM tblcolaboradorcargo cc
                WHERE cc.codcolaborador = c.codcolaborador AND cc.inicio <= :fim
                ORDER BY cc.inicio DESC
                LIMIT 1
            ) cc ON true
            LEFT JOIN tblcargo cg ON cg.codcargo = cc.codcargo
            LEFT JOIN tblescalagrupocolaborador gc ON gc.codcolaborador = c.codcolaborador
            LEFT JOIN tblescalagrupo g ON g.codescalagrupo = gc.codescalagrupo AND g.inativo IS NULL
            WHERE c.contratacao <= :fim
              AND (c.rescisao IS NULL OR c.rescisao >= :ini)
              {$filtro}
            ORDER BY s.codunidadenegocio, s.codtiposetor, s.setor, g.grupo NULLS LAST, p.pessoa
        ", $params);

        $horarios = static::horariosPadrao(array_map(fn($l) => $l->codcolaborador, $linhas));
        foreach ($linhas as $l) {
            $l->codcolaborador = (int) $l->codcolaborador;
            $l->codsetor = (int) $l->codsetor;
            $l->codunidadenegocio = (int) $l->codunidadenegocio;
            $l->codescalagrupo = $l->codescalagrupo ? (int) $l->codescalagrupo : null;
            $l->grupodias = $l->grupodias ? json_decode($l->grupodias, true) : [];
            // {dia: quantos vêm}: as chaves viram inteiro (1 segunda ... 6 sábado)
            $l->grupovem = $l->codescalagrupo && $l->grupovem ? array_map('intval', json_decode($l->grupovem, true)) : [];
            $l->grupoordem = $l->grupoordem !== null ? (int) $l->grupoordem : null;
            $l->cargasemanal = $l->cargasemanal !== null ? (float) $l->cargasemanal : 42.0;
            $l->valordiaria = $l->valordiaria !== null ? (float) $l->valordiaria : null;
            $l->horario = $horarios[$l->codcolaborador] ?? static::horarioVazio();
        }
        return $linhas;
    }

    /** Horário padrão sem trecho: [diasemana => []], de 1 (segunda) a 6 (sábado). */
    public static function horarioVazio(): array
    {
        return array_fill_keys(range(1, 6), []);
    }

    /**
     * [codcolaborador => [diasemana => [[ini, fim]]]], diasemana de 1 (segunda) a 6 (sábado), como o
     * dayOfWeekIso; o domingo é folga fixa e não tem horário.
     */
    public static function horariosPadrao(array $codcolaboradores): array
    {
        if (empty($codcolaboradores)) {
            return [];
        }
        $ret = [];
        $linhas = DB::table('tblcolaboradorhorario')
            ->whereIn('codcolaborador', $codcolaboradores)
            ->orderBy('inicio')
            ->get();
        foreach ($linhas as $l) {
            $ret[$l->codcolaborador][(int) $l->diasemana][] =
                [substr($l->inicio, 0, 5), substr($l->fim, 0, 5)];
        }
        foreach ($ret as &$r) {
            $r += static::horarioVazio();
            ksort($r);
        }
        return $ret;
    }

    /** Férias e afastamentos: [codcolaborador => [[inicio, fim, motivo]]] */
    public static function afastamentos(array $codcolaboradores, Carbon $ini, Carbon $fim, bool $atestados = true): array
    {
        if (empty($codcolaboradores)) {
            return [];
        }
        $in = implode(',', array_map('intval', $codcolaboradores));
        $params = [
            'ini1' => $ini->toDateString(), 'fim1' => $fim->toDateString(),
            'ini2' => $ini->toDateString(), 'fim2' => $fim->toDateString(),
        ];
        // atestado e abono de dia inteiro (TASK-312); o de horas e a amamentação só o ponto lê.
        // O ponto lê o atestado direto (abono até a carga, TASK-316) e pede sem ele.
        $sqlAtestado = '';
        if ($atestados) {
            $sqlAtestado = "
            UNION ALL
            SELECT codcolaborador, inicio, fim,
                CASE tipo WHEN 'atestado' THEN 'Atestado médico' WHEN 'filho' THEN 'Consulta de filho'
                    WHEN 'vestibular' THEN 'Vestibular' ELSE 'Abono' END
            FROM tblatestado
            WHERE codcolaborador IN ({$in}) AND inicio <= :fim3 AND fim >= :ini3
              AND horainicio IS NULL AND tipo <> 'amamentacao'";
            $params['ini3'] = $ini->toDateString();
            $params['fim3'] = $fim->toDateString();
        }
        $linhas = DB::select("
            SELECT codcolaborador, gozoinicio AS inicio, gozofim AS fim, 'Férias' AS motivo
            FROM tblferias
            WHERE codcolaborador IN ({$in}) AND gozoinicio <= :fim1 AND gozofim >= :ini1
            UNION ALL
            SELECT codcolaborador, inicio, fim, motivo
            FROM tblafastamento
            WHERE codcolaborador IN ({$in}) AND inicio <= :fim2 AND fim >= :ini2
            {$sqlAtestado}
        ", $params);
        $ret = [];
        foreach ($linhas as $l) {
            $ret[(int) $l->codcolaborador][] = [$l->inicio, $l->fim, $l->motivo];
        }
        return $ret;
    }

    public static function afastamentoNoDia(array $lista, string $data): ?string
    {
        foreach ($lista as [$ini, $fim, $motivo]) {
            if ($data >= $ini && $data <= $fim) {
                return $motivo;
            }
        }
        return null;
    }

    /** [data => feriado] */
    public static function feriados(Carbon $ini, Carbon $fim): array
    {
        return DB::table('tblferiado')
            ->whereNull('inativo')
            ->whereBetween('data', [$ini->toDateString(), $fim->toDateString()])
            ->pluck('feriado', 'data')
            ->toArray();
    }

    /** [codunidadenegocio => [data => observacao]] */
    public static function aberturas(Carbon $ini, Carbon $fim): array
    {
        $ret = [];
        $linhas = DB::table('tblescalaabertura')
            ->whereBetween('data', [$ini->toDateString(), $fim->toDateString()])
            ->get();
        foreach ($linhas as $l) {
            $ret[(int) $l->codunidadenegocio][$l->data] = $l->observacao ?? '';
        }
        return $ret;
    }

    /** A unidade abre na data? (sábado: abresabado ou abertura; domingo: só abertura) */
    public static function abre(object $unidade, string $data, array $aberturas): bool
    {
        $dow = Carbon::parse($data)->dayOfWeekIso;
        if (isset($aberturas[$unidade->codunidadenegocio][$data])) {
            return true;
        }
        if ($dow === 7) {
            return false;
        }
        if ($dow === 6) {
            return (bool) $unidade->abresabado;
        }
        return true;
    }

    /**
     * Os dias do ponto (tblpontodia, TASK-339): [codcolaborador => [data => linha]].
     * A linha traz os turnos (cada um no seu setor), o horario ([[entrada, saida]])
     * e o lugar do dia: o do primeiro turno, ou nenhum (o dia sem turno fica no
     * setor do cadastro). O dia sem semana nasceu da batida ou da conta: vale como
     * publicado. Alterado = mudou depois de a semana ser publicada; o dia que a
     * batida criou num dia sem escala não é alteração, até alguém mexer nele.
     */
    public static function diasGravados(array $codcolaboradores, Carbon $ini, Carbon $fim): array
    {
        if (empty($codcolaboradores)) {
            return [];
        }
        $in = implode(',', array_map('intval', $codcolaboradores));
        $linhas = DB::select("
            SELECT d.codpontodia, d.codcolaborador, d.data, d.tipo, d.carga, d.motivo,
                d.codpontodiacompensada, d.correcao, d.codusuariocorrecao, uc.usuario AS usuariocorrecao,
                d.codescalasemana, d.criacao, d.codusuariocriacao, d.alteracao, d.codusuarioalteracao,
                ua.usuario AS usuarioalteracao,
                s.status, s.publicacao,
                cad.codsetor AS codsetorcadastro, cad.setor AS setorcadastro,
                cad.codunidadenegocio AS codunidadecadastro, cad.unidade AS unidadecadastro
            FROM tblpontodia d
            LEFT JOIN tblescalasemana s ON s.codescalasemana = d.codescalasemana
            LEFT JOIN tblusuario uc ON uc.codusuario = d.codusuariocorrecao
            LEFT JOIN tblusuario ua ON ua.codusuario = d.codusuarioalteracao
            -- o dia sem turno fica no setor do colaborador no período do RH (doc-12)
            LEFT JOIN LATERAL (
                SELECT st.codsetor, st.setor, st.codunidadenegocio, u.descricao AS unidade
                FROM tblperiodocolaborador pc
                JOIN tblperiodo per ON per.codperiodo = pc.codperiodo
                JOIN tblsetor st ON st.codsetor = pc.codsetor
                JOIN tblunidadenegocio u ON u.codunidadenegocio = st.codunidadenegocio
                WHERE pc.codcolaborador = d.codcolaborador AND per.periodoinicial < d.data + 1
                ORDER BY per.periodoinicial DESC, per.codperiodo DESC
                LIMIT 1
            ) cad ON NOT EXISTS (SELECT 1 FROM tblpontodiahorario h WHERE h.codpontodia = d.codpontodia)
            WHERE d.codcolaborador IN ({$in}) AND d.data BETWEEN :ini AND :fim
        ", ['ini' => $ini->toDateString(), 'fim' => $fim->toDateString()]);
        $turnos = \Mg\Ponto\PontoDiaService::turnos(array_map(fn($l) => $l->codpontodia, $linhas));
        $ret = [];
        foreach ($linhas as $l) {
            $l->codpontodia = (int) $l->codpontodia;
            $l->codcolaborador = (int) $l->codcolaborador;
            $l->carga = (int) $l->carga;
            $l->codpontodiacompensada = $l->codpontodiacompensada ? (int) $l->codpontodiacompensada : null;
            $l->codescalasemana = $l->codescalasemana ? (int) $l->codescalasemana : null;
            $l->status = $l->status ?? 'P';
            $l->turnos = $turnos[$l->codpontodia] ?? [];
            $l->horario = $l->turnos ? array_map(fn($t) => [$t['entrada'], $t['saida']], $l->turnos) : null;
            // o setor do dia: o do primeiro turno; sem turno, o do cadastro
            $primeiro = $l->turnos[0] ?? null;
            $l->codsetor = $primeiro['codsetor'] ?? ($l->codsetorcadastro ? (int) $l->codsetorcadastro : null);
            $l->setor = $primeiro['setor'] ?? $l->setorcadastro;
            $l->codunidadenegocio = $primeiro['codunidadenegocio']
                ?? ($l->codunidadecadastro ? (int) $l->codunidadecadastro : null);
            $l->unidade = $primeiro['unidade'] ?? $l->unidadecadastro;
            unset($l->codsetorcadastro, $l->setorcadastro, $l->codunidadecadastro, $l->unidadecadastro);
            $daBatida = $l->motivo === PontoDiaService::MOTIVO_BATIDA && $l->alteracao === $l->criacao;
            $l->alterada = $l->publicacao && $l->alteracao && $l->alteracao > $l->publicacao && !$daBatida;
            $l->antecedencia = $l->alterada
                ? (int) Carbon::parse($l->alteracao)->startOfDay()->diffInDays(Carbon::parse($l->data), false)
                : null;
            $ret[$l->codcolaborador][$l->data] = $l;
        }
        return $ret;
    }

    /** Semanas gravadas: [codunidadenegocio => [inicio => linha]] */
    public static function semanasGravadas(Carbon $ini, Carbon $fim): array
    {
        $ret = [];
        $linhas = DB::table('tblescalasemana')
            ->whereBetween('inicio', [$ini->toDateString(), $fim->toDateString()])
            ->get();
        foreach ($linhas as $l) {
            $ret[(int) $l->codunidadenegocio][$l->inicio] = [
                'codescalasemana' => (int) $l->codescalasemana,
                'status' => $l->status,
                'publicacao' => $l->publicacao,
            ];
        }
        return $ret;
    }

    /** Situação do ciente: [codcolaborador => [inicio => 'pendente'|'ok']] */
    public static function cientes(array $codcolaboradores, Carbon $ini, Carbon $fim): array
    {
        if (empty($codcolaboradores)) {
            return [];
        }
        $in = implode(',', array_map('intval', $codcolaboradores));
        $linhas = DB::select("
            SELECT c.codcolaborador, s.inicio, bool_or(c.assinado IS NULL) AS pendente
            FROM tblescalaciente c
            JOIN tblescalasemana s ON s.codescalasemana = c.codescalasemana
            WHERE c.codcolaborador IN ({$in}) AND s.inicio BETWEEN :ini AND :fim
            GROUP BY c.codcolaborador, s.inicio
        ", ['ini' => $ini->toDateString(), 'fim' => $fim->toDateString()]);
        $ret = [];
        foreach ($linhas as $l) {
            $ret[(int) $l->codcolaborador][$l->inicio] = $l->pendente ? 'pendente' : 'ok';
        }
        return $ret;
    }

    /**
     * Batidas dos relógios no intervalo, pelo PIS da pessoa (TASK-309):
     * [codpessoa => [data => ['horas' => ['07:56', ...], 'relogios' => ['Depósito'], 'dispositivos' => ['Dev Fabio']]]]
     */
    public static function batidas(array $codpessoas, Carbon $ini, Carbon $fim): array
    {
        if (empty($codpessoas)) {
            return [];
        }
        $in = implode(',', array_map('intval', array_unique($codpessoas)));
        $linhas = DB::select("
            SELECT p.codpessoa, b.batida::date AS data,
                -- bateu duas vezes no mesmo minuto, por garantia: conta uma (senão vira ímpar)
                json_agg(DISTINCT to_char(b.batida, 'HH24:MI') ORDER BY to_char(b.batida, 'HH24:MI')) AS horas,
                -- a incluída pelo gerente ou o RH não tem relógio; a desconsiderada não conta (TASK-312)
                COALESCE(json_agg(DISTINCT r.relogioponto) FILTER (WHERE r.relogioponto IS NOT NULL), '[]') AS relogios,
                -- a batida no dispositivo da loja (REP-P, TASK-313)
                COALESCE(json_agg(DISTINCT " . DispositivoPerfil::SQL_NOME . ")
                    FILTER (WHERE b.coddispositivoperfil IS NOT NULL), '[]') AS dispositivos
            FROM tblbatida b
            -- pelo dia quando a batida tem (TASK-342); senão pelo PIS
            LEFT JOIN tblpontodia d ON d.codpontodia = b.codpontodia
            LEFT JOIN tblcolaborador c ON c.codcolaborador = d.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa OR (d.codpontodia IS NULL AND p.pispasep = b.pis)
            LEFT JOIN tblrelogioponto r ON r.codrelogioponto = b.codrelogioponto
            " . DispositivoPerfil::sqlJoin('b.coddispositivoperfil') . "
            WHERE p.codpessoa IN ({$in})
              AND b.batida >= :ini AND b.batida < :fim
              AND b.desconsiderada IS NOT TRUE
            GROUP BY p.codpessoa, b.batida::date
        ", ['ini' => $ini->toDateString(), 'fim' => $fim->copy()->addDay()->toDateString()]);
        $ret = [];
        foreach ($linhas as $l) {
            $ret[(int) $l->codpessoa][$l->data] = [
                'horas' => json_decode($l->horas, true),
                'relogios' => json_decode($l->relogios, true),
                'dispositivos' => json_decode($l->dispositivos, true),
            ];
        }
        return $ret;
    }

    /** Diárias do intervalo, com o nome de quem fez. */
    public static function diarias(Carbon $ini, Carbon $fim, ?int $codunidadenegocio = null): array
    {
        $filtro = $codunidadenegocio ? 'AND d.codunidadenegocio = ' . (int) $codunidadenegocio : '';
        $linhas = DB::select("
            SELECT d.*, p.pessoa, p.fantasia, s.setor, u.descricao AS unidade,
                t.saldo AS titulosaldo,
                CASE WHEN d.codcolaborador IS NULL THEN (
                    SELECT count(*) FROM tbldiaria m
                    WHERE m.codpessoa = d.codpessoa
                      AND m.codcolaborador IS NULL
                      AND m.data >= date_trunc('month', d.data)::date
                      AND m.data < (date_trunc('month', d.data) + interval '1 month')::date
                ) END AS diariasmes
            FROM tbldiaria d
            JOIN tblpessoa p ON p.codpessoa = d.codpessoa
            JOIN tblunidadenegocio u ON u.codunidadenegocio = d.codunidadenegocio
            LEFT JOIN tblsetor s ON s.codsetor = d.codsetor
            LEFT JOIN tbltitulo t ON t.codtitulo = d.codtitulo
            WHERE d.data BETWEEN :ini AND :fim {$filtro}
            ORDER BY d.data, p.pessoa
        ", ['ini' => $ini->toDateString(), 'fim' => $fim->toDateString()]);
        foreach ($linhas as $l) {
            $l->horario = $l->horario ? json_decode($l->horario, true) : null;
            $l->valor = (float) $l->valor;
            $l->percentual = $l->percentual !== null ? (float) $l->percentual : null;
            $l->valorpagar = round($l->valor * ($l->percentual ?? 100) / 100, 2);
            $l->diariasmes = $l->diariasmes !== null ? (int) $l->diariasmes : null;
        }
        return $linhas;
    }

    // ------------------------------------------------------------------
    // Regras do dia
    // ------------------------------------------------------------------

    /**
     * Avisos da CLT no horário do dia (não bloqueiam). O pessoas repete a regra no avisosHorario
     * de src/utils/escala.js, para avisar enquanto se digita: mudou aqui, muda lá.
     */
    public static function avisosDia(?array $horario): array
    {
        $avisos = [];
        if (empty($horario)) {
            return $avisos;
        }
        $total = static::minutos($horario);
        if ($total > 600) {
            $avisos[] = 'Mais de 10 h no dia';
        }
        foreach ($horario as $t) {
            if (static::minutos([$t]) > 330) {
                $avisos[] = 'Mais de 5h30 sem intervalo';
                break;
            }
        }
        if ($total > 360) {
            $maiorIntervalo = 0;
            for ($i = 1; $i < count($horario); $i++) {
                $maiorIntervalo = max($maiorIntervalo, static::hm($horario[$i][0]) - static::hm($horario[$i - 1][1]));
            }
            if ($maiorIntervalo < 60) {
                $avisos[] = 'Almoço menor que 1 h';
            } elseif ($maiorIntervalo > 120) {
                $avisos[] = 'Almoço maior que 2 h';
            }
        }
        return $avisos;
    }

    /** Menos de 11 h entre o fim de um dia e o começo do seguinte. */
    public static function avisoInterjornada(?array $ontem, ?array $hoje): ?string
    {
        if (empty($ontem) || empty($hoje)) {
            return null;
        }
        $fimOntem = static::hm(end($ontem)[1]);
        $iniHoje = static::hm($hoje[0][0]);
        $descanso = (24 * 60 - $fimOntem) + $iniHoje;
        return $descanso < 11 * 60 ? 'Menos de 11 h desde o dia anterior' : null;
    }

    /** Texto curto de um dia: "ter 15" */
    public static function textoDia(string $data): string
    {
        $c = Carbon::parse($data);
        return static::SIGLA_DIA[$c->dayOfWeekIso] . ' ' . $c->format('d');
    }

    /** Ativo (contratado, não demitido, não afastado) na data. */
    public static function ativo(object $col, array $afast, string $data): bool
    {
        if ($col->contratacao > $data) {
            return false;
        }
        if ($col->rescisao && $col->rescisao < $data) {
            return false;
        }
        return static::afastamentoNoDia($afast, $data) === null;
    }

    /**
     * Folgas devidas na semana: o domingo, se ativo nele, e a de dia útil, se
     * ativo de segunda a sábado.
     */
    public static function folgasDevidas(object $col, array $afast, Carbon $segunda): int
    {
        $devidas = static::ativo($col, $afast, $segunda->copy()->addDays(6)->toDateString()) ? 1 : 0;
        for ($i = 0; $i < 6; $i++) {
            if (!static::ativo($col, $afast, $segunda->copy()->addDays($i)->toDateString())) {
                return $devidas;
            }
        }
        return $devidas + 1;
    }
}
