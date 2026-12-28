<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Documento\DocumentoIntegracaoService;
use Mg\Documento\DocumentoService;
use Mg\Escala\EscalaService as E;

/**
 * O que as telas de escala e ponto mostram do ponto (TASK-312, TASK-316): o ponto
 * do colaborador no período do RH e o do período de todos. Com o ponto aberto, a
 * apuração é feita na hora; fechado (o período ou o do colaborador), vale o gravado.
 */
class PontoVisaoService
{
    /** O período, com o anterior e o seguinte, para a navegação da tela. */
    public static function periodo(object $p): array
    {
        $ant = PontoService::anterior($p);
        $seg = PontoService::seguinte($p);
        return PontoService::periodoJson($p) + [
            'anterior' => $ant ? (int) $ant->codperiodo : null,
            'seguinte' => $seg ? (int) $seg->codperiodo : null,
            'anteriorfechado' => !$ant || $ant->fim < PontoService::inicio() || (bool) $ant->pontofechado,
            'seguintefechado' => $seg ? (bool) $seg->pontofechado : false,
        ];
    }

    /**
     * O ponto do colaborador no período. $ajusta = quem olha é o gerente ou o RH
     * (vê as decisões); o colaborador vê o mesmo sem os botões. Os dias vão do
     * período inteiro: antes do início do ponto vêm só a escala e as batidas, sem
     * apuração (a tela é uma só para escala e ponto).
     */
    public static function colaborador(int $codperiodo, int $codcolaborador, bool $ajusta): array
    {
        $p = PontoService::periodo($codperiodo);
        $ini = Carbon::parse($p->inicio)->startOfDay();
        $fim = Carbon::parse($p->fim)->startOfDay();
        $ponto = $p->fim >= PontoService::inicio();
        $iniPonto = $ponto ? PontoService::limites($p)[0] : null;
        $ap = PontoService::apuracoes([$codcolaborador], $ini, $fim)[$codcolaborador] ?? null;
        abort_unless($ap, 404, 'Colaborador não encontrado.');
        $ctx = $ap['ctx'];
        $apuracao = $ap['apuracao'];
        $col = $ctx['colaborador'];
        $fechamento = PontoService::fechamentoDoColaborador($p, $codcolaborador);

        $hoje = Carbon::today()->toDateString();
        $ant = PontoService::anterior($p);
        $ate = min($fim->toDateString(), $hoje);
        $banco = $ponto && $col->bancohoras && $ate >= $iniPonto->toDateString()
            ? PontoBancoService::bancos([$codcolaborador], $ate, $iniPonto->toDateString(),
                $ant && $ant->fim >= PontoService::inicio() ? max($ant->inicio, PontoService::inicio()) : null)[$codcolaborador] ?? null
            : null;
        $cargo = PontoApuracaoService::cargaNoDia($ctx['cargos'], min($fim->toDateString(), $hoje));
        $lotacao = collect(E::colaboradores($ini, $fim))->firstWhere('codcolaborador', $codcolaborador);

        // a escala do período: a próxima folga e as folgas
        $proxima = DB::selectOne("
            SELECT d.data FROM tblpontodia d
            LEFT JOIN tblescalasemana s ON s.codescalasemana = d.codescalasemana
            WHERE d.codcolaborador = :col AND d.tipo = 'F' AND d.data >= :hoje
              AND (d.codescalasemana IS NULL OR s.status = 'P')
            ORDER BY d.data LIMIT 1
        ", ['col' => $codcolaborador, 'hoje' => $hoje]);
        // a semana publicada que mudou depois: a data da última alteração, pela segunda
        $mudou = [];
        foreach (DB::select("
            SELECT d.data, d.alteracao AS ultima
            FROM tblpontodia d
            JOIN tblescalasemana s ON s.codescalasemana = d.codescalasemana
            WHERE d.codcolaborador = :col AND d.data BETWEEN :ini AND :fim AND s.status = 'P'
              AND s.publicacao IS NOT NULL AND d.alteracao > s.publicacao
        ", ['col' => $codcolaborador, 'ini' => $ini->toDateString(), 'fim' => $fim->toDateString()]) as $m) {
            $seg = E::segunda($m->data)->toDateString();
            $dia = substr($m->ultima, 0, 10);
            if (!isset($mudou[$seg]) || $dia > $mudou[$seg]) {
                $mudou[$seg] = $dia;
            }
        }
        $folgas = count(array_filter($apuracao['dias'], fn($d) => ($d['escala']['tipo'] ?? null) === 'F'));
        $folgasTiradas = count(array_filter($apuracao['dias'],
            fn($d) => ($d['escala']['tipo'] ?? null) === 'F' && $d['data'] < $hoje));

        return [
            'periodo' => static::periodo($p),
            'colaborador' => [
                'codcolaborador' => (int) $col->codcolaborador,
                'codpessoa' => (int) $col->codpessoa,
                'pessoa' => $col->pessoa,
                'fantasia' => $col->fantasia,
                'filial' => $col->filial,
                'unidade' => $lotacao ? DB::table('tblunidadenegocio')
                    ->where('codunidadenegocio', $lotacao->codunidadenegocio)->value('descricao') : null,
                'setor' => $lotacao->setor ?? null,
                'cargo' => $cargo['cargo'],
                'carga' => (int) $cargo['carga'],
                'pis' => (bool) $col->pispasep,
                'bateponto' => (bool) $col->bateponto,
                'bancohoras' => (bool) $col->bancohoras,
                'contratacao' => $col->contratacao,
                'rescisao' => $col->rescisao,
            ],
            'dias' => $apuracao['dias'],
            'semanas' => $apuracao['semanas'],
            'totais' => $apuracao['totais'],
            'pendencias' => $ajusta ? $apuracao['pendencias'] : [],
            'banco' => $banco,
            'escala' => [
                'proximafolga' => $proxima->data ?? null,
                'folgas' => $folgas,
                'folgastiradas' => $folgasTiradas,
                'mudou' => (object) $mudou,
            ],
            // o ponto dele fechado: por ele ou com o período (TASK-379)
            'fechamento' => $fechamento ? ['fechado' => $fechamento->fechado, 'usuario' => $fechamento->usuario] : null,
            'ciente' => static::ciente($p, $codcolaborador, $fechamento),
            'cientes' => static::cientes($codcolaborador),
            'convencao' => static::convencao($fim->toDateString()),
            'ajusta' => $ajusta && !$fechamento,
            'rh' => $ajusta && PontoService::ehRh(),
        ];
    }

    /**
     * O ponto de um dia, para a janela do dia da escala (TASK-316): as contas, as
     * batidas com a origem, as pendências e o DSR da semana. Null antes do início
     * do ponto. $ajusta = gerente ou RH olhando (o colaborador vê sem as decisões).
     */
    public static function dia(int $codcolaborador, string $data, bool $ajusta): ?array
    {
        $p = PontoService::periodoDaData($data);
        if ($data < PontoService::inicio() || !$p) {
            return null;
        }
        $domingo = E::segunda($data)->addDays(6);
        $ap = PontoService::apuracoes([$codcolaborador], Carbon::parse($data), $domingo)[$codcolaborador] ?? null;
        if (!$ap) {
            return null;
        }
        $dia = $ap['apuracao']['dias'][0] ?? null;
        $semana = collect($ap['apuracao']['semanas'])->firstWhere('fim', $domingo->toDateString());
        $pDomingo = PontoService::periodoDaData($domingo->toDateString());
        $fechado = (bool) PontoService::fechamentoDoColaborador($p, $codcolaborador);
        $dsrfechado = $pDomingo && PontoService::fechamentoDoColaborador($pDomingo, $codcolaborador);
        return [
            'dia' => $dia,
            'semana' => $semana,
            'pendencias' => $ajusta ? array_map(fn($t) => [
                'tipo' => $t,
                'texto' => PontoApuracaoService::textoPendencia($t),
            ], $dia['pendencias'] ?? []) : [],
            'fechado' => $fechado,
            // a marca do DSR no dia muda com o dia e o domingo abertos (TASK-381), pelo gerente
            // no dia com falta, pelo RH em qualquer dia (TASK-375)
            'dsrfechado' => $dsrfechado,
            'podedsr' => $ajusta && $dia && !$fechado && !$dsrfechado && $dia['codpontodia']
                && $dia['situacao'] !== 'fora' && !$dia['futuro'] && ($dia['dsrsugerido'] || PontoService::ehRh()),
            'ajusta' => $ajusta && !$fechado,
            'rh' => $ajusta && PontoService::ehRh() && !$fechado,
            'pis' => (bool) $ap['ctx']['colaborador']->pispasep,
        ];
    }

    /**
     * O ponto de um dia de todos, para a tela do dia da escala (TASK-316): o dia
     * apurado de cada colaborador das unidades que quem olha pode ver. Vazio antes
     * do início do ponto, no futuro e sem período.
     */
    public static function diaTodos(array $colaboradores, string $data): array
    {
        if ($data < PontoService::inicio() || $data > Carbon::today()->toDateString() || !PontoService::periodoDaData($data)) {
            return [];
        }
        $cods = array_map(fn($c) => (int) $c->codcolaborador, PontoService::filtraGerente($colaboradores));
        if (!$cods) {
            return [];
        }
        $c0 = Carbon::parse($data)->startOfDay();
        $ret = [];
        foreach (PontoService::apuracoes($cods, $c0, $c0) as $cod => $ap) {
            $dia = $ap['apuracao']['dias'][0] ?? null;
            if ($dia) {
                $dia['pis'] = (bool) $ap['ctx']['colaborador']->pispasep;
                // o cadeado ao lado do nome: o ponto dele fechado no dia (TASK-381)
                $dia['fechado'] = $ap['ctx']['fechadoate'] && $data <= $ap['ctx']['fechadoate'];
                $ret[$cod] = $dia;
            }
        }
        return $ret;
    }

    /** O ciente do espelho do período, se o ponto dele fechou e o RH enviou: assinado ou não. */
    private static function ciente(object $p, int $codcolaborador, ?object $fechamento): ?array
    {
        if (!$fechamento) {
            return null;
        }
        $c = PontoCienteService::doPeriodo((int) $p->codperiodo, $codcolaborador, $fechamento->fechado);
        return $c ? ['coddocumento' => (int) $c->coddocumento, 'assinado' => $c->assinado] : null;
    }

    /**
     * Os cientes do colaborador, os da escala (semana) e os do ponto (o documento do
     * espelho do período), os pendentes primeiro: o card Meus cientes da tela do colaborador.
     */
    private static function cientes(int $codcolaborador): array
    {
        $linhas = DB::select("
            SELECT * FROM (
                (SELECT 'E' AS tipo, c.codescalaciente AS cod, c.descricao, c.assinado, c.criacao, s.inicio AS data, NULL::bigint AS codperiodo, NULL::uuid AS token
                FROM tblescalaciente c
                JOIN tblescalasemana s ON s.codescalasemana = c.codescalasemana
                WHERE c.codcolaborador = :c1
                ORDER BY c.assinado IS NULL DESC, c.criacao DESC
                LIMIT 12)
                UNION ALL
                (SELECT 'P', d.coddocumento, d.titulo, a.assinado, d.criacao, p.periodoinicial::date, d.codperiodo, a.token
                FROM tbldocumento d
                JOIN tbldocumentoassinatura a ON a.coddocumento = d.coddocumento AND a.codpessoa IS NOT NULL
                JOIN tblperiodo p ON p.codperiodo = d.codperiodo
                WHERE d.codcolaborador = :c2 AND d.integracao = :integracao AND d.cancelado IS NULL
                ORDER BY a.assinado IS NULL DESC, d.criacao DESC
                LIMIT 6)
            ) x
            ORDER BY assinado IS NULL DESC, criacao DESC
            LIMIT 12
        ", ['c1' => $codcolaborador, 'c2' => $codcolaborador,
            'integracao' => DocumentoIntegracaoService::ESPELHO_PONTO]);
        return array_map(fn($l) => [
            'tipo' => $l->tipo,
            'cod' => (int) $l->cod,
            'descricao' => $l->descricao,
            'assinado' => $l->assinado,
            'criacao' => $l->criacao,
            'data' => $l->data,
            'codperiodo' => $l->codperiodo ? (int) $l->codperiodo : null,
            // o espelho se assina pelo link do documento (TASK-341)
            'link' => $l->token && !$l->assinado ? DocumentoService::linkDoToken($l->token) : null,
        ], $linhas);
    }

    private static function convencao(string $data): array
    {
        $c = PontoService::convencaoNoDia(PontoService::convencoes(), $data);
        return [
            'convencao' => $c->convencao,
            'percentualextra' => (float) $c->percentualextra,
            'percentualdomingo' => (float) $c->percentualdomingo,
            'percentualferiado' => (float) $c->percentualferiado,
            'mesesbanco' => (int) $c->mesesbanco,
        ];
    }

    /**
     * O ponto do período de todos, para juntar à escala do mês: os totais de cada
     * um e o que o ponto achou em cada semana. No período fechado, a lista e a
     * lotação vêm do gravado (TASK-316). O gerente só vê os da filial dele.
     */
    public static function periodoTodos(int $codperiodo): array
    {
        $p = PontoService::periodoDoPonto($codperiodo);
        [$ini, $fim] = PontoService::limites($p);

        if ($p->pontofechado) {
            $gravados = PontoFechamentoService::colaboradoresGravados($codperiodo);
            $lista = [];
            foreach ($gravados as $cod => $lot) {
                $lista[] = (object) [
                    'codcolaborador' => $cod,
                    'codunidadenegocio' => (int) ($lot['codunidadenegocio'] ?? 0),
                    'setor' => $lot['setor'] ?? null,
                    'cargo' => $lot['cargo'] ?? null,
                ];
            }
            $lista = PontoService::filtraGerente($lista);
        } else {
            $lista = PontoService::colaboradores($ini, $fim);
        }
        $cods = array_map(fn($c) => (int) $c->codcolaborador, $lista);
        $ap = PontoService::apuracoes($cods, $ini, $fim);

        $hoje = Carbon::today()->toDateString();
        $ate = min($fim->toDateString(), $hoje);
        $comBanco = array_keys(array_filter($ap, fn($a) => $a['ctx']['colaborador']->bancohoras));
        $ant = PontoService::anterior($p);
        $bancos = $comBanco && $ate >= $ini->toDateString()
            ? PontoBancoService::bancos($comBanco, $ate, $ini->toDateString(),
                $ant && $ant->fim >= PontoService::inicio() ? max($ant->inicio, PontoService::inicio()) : null)
            : [];

        $colaboradores = [];
        foreach ($lista as $c) {
            $cod = (int) $c->codcolaborador;
            $a = $ap[$cod] ?? null;
            if (!$a) {
                continue;
            }
            $col = $a['ctx']['colaborador'];
            $apu = $a['apuracao'];
            $b = $bancos[$cod] ?? null;
            $colaboradores[] = [
                'codcolaborador' => $cod,
                'codpessoa' => (int) $col->codpessoa,
                'pessoa' => $col->pessoa,
                'fantasia' => $col->fantasia,
                'codunidadenegocio' => (int) $c->codunidadenegocio,
                'setor' => $c->setor ?? null,
                'bateponto' => (bool) $col->bateponto,
                'sempis' => (bool) $col->bateponto && !$col->pispasep,
                'bancohoras' => (bool) $col->bancohoras,
                'rescisao' => $col->rescisao,
                'totais' => $apu['totais'],
                'pendencias' => count($apu['pendencias']),
                'fechado' => (string) $a['ctx']['fechadoate'] >= $p->fim,
                'banco' => $b ? ['saldo' => $b['saldo'], 'estemes' => $b['estemes'],
                    'mespassado' => $b['mespassado'] ?? null, 'aviso' => $b['aviso']] : null,
                'semanas' => static::resumoSemanas($apu, $ini, $fim),
            ];
        }

        return [
            'periodo' => static::periodo($p),
            'colaboradores' => $colaboradores,
            'rh' => PontoService::ehRh(),
        ];
    }

    /**
     * O que o ponto achou em cada semana da escala (segunda => resumo), para a
     * célula da semana no mês: faltas, turnos faltados, batida ímpar, extra, banco, o DSR
     * e os avisos da lei que pesam (7º dia seguido, domingo sem folga e mais de 2 h
     * extras), sem os que o RH ignorou (TASK-375).
     */
    private static function resumoSemanas(array $apu, Carbon $ini, Carbon $fim): array
    {
        $ret = [];
        foreach ($apu['dias'] as $d) {
            $seg = E::segunda($d['data'])->toDateString();
            $r = $ret[$seg] ?? static::semanaVazia();
            // as datas de cada achado, para a célula dizer o dia ("falta sáb 05")
            if ($d['falta']) {
                $r['faltas'][] = $d['data'];
            }
            if (in_array('impar', $d['pendencias'], true)) {
                $r['impares'][] = $d['data'];
            }
            if ($d['turnofaltado']) {
                $r['turnos'][] = $d['data'];
            }
            foreach ($d['ocorrencias'] as $o) {
                if (!$o['ignorada'] && in_array($o['ocorrencia'], ['seguido', 'domingo', 'jornada'], true)) {
                    $r['avisos'][] = ['data' => $d['data'], 'ocorrencia' => $o['ocorrencia'], 'nome' => $o['nome']];
                }
            }
            if (!empty($d['atestados']) || !empty($d['abonodia'])) {
                $r['atestados'][] = $d['data'];
            }
            foreach ($d['pendencias'] as $tipo) {
                if ($tipo !== 'impar') {
                    $r['decidir'][] = ['data' => $d['data'], 'tipo' => $tipo];
                }
            }
            $r['extra'] += (int) $d['extra'];
            $r['banco'] += (int) $d['banco'];
            $ret[$seg] = $r;
        }
        foreach ($apu['semanas'] as $s) {
            $r = $ret[$s['inicio']] ?? static::semanaVazia();
            $r['dsr'] = $s['dsr'];
            $ret[$s['inicio']] = $r;
        }
        return $ret;
    }

    private static function semanaVazia(): array
    {
        return ['faltas' => [], 'turnos' => [], 'impares' => [], 'atestados' => [], 'decidir' => [],
            'avisos' => [], 'extra' => 0, 'banco' => 0, 'dsr' => null];
    }
}
