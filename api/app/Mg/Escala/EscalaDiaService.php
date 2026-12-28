<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Ponto\PontoDia;
use Mg\Ponto\PontoDiaService;

/**
 * O dia de um colaborador na escala (doc-10): alterar e trocar a folga com um
 * colega. O dia é o dia do ponto (tblpontodia, TASK-339): o RH e o gerente mudam
 * à vontade, sem histórico, e o colaborador vê na hora. Cada turno fica no seu
 * setor; o dia sem turno fica no setor do cadastro.
 */
class EscalaDiaService
{
    /** Tudo que a janela do dia mostra. */
    public static function detalhe(int $codcolaborador, string $data): array
    {
        // o colaborador abre o próprio dia, só para ver (TASK-316)
        $meu = \Mg\Rh\MeuPainelService::resolverColaborador();
        $proprio = $meu && (int) $meu->codcolaborador === $codcolaborador && !E::ehRh();
        if (!$proprio) {
            E::autorizaVer();
        }
        $c0 = Carbon::parse($data)->startOfDay();
        $data = $c0->toDateString();
        $col = static::colaborador($codcolaborador, $data);
        $podeEditar = !$proprio && E::podeEditar($col->codunidadenegocio);
        $dia = E::diasGravados([$codcolaborador], $c0, $c0)[$codcolaborador][$data] ?? null;
        $afast = E::afastamentos([$codcolaborador], $c0, $c0);
        $dow = $c0->dayOfWeekIso;
        $padrao = $col->horario[$dow] ?? [];

        $ciente = null;
        $semana = null;
        if ($dia && $dia->codescalasemana) {
            $semana = EscalaSemana::find($dia->codescalasemana);
            $ci = EscalaCiente::where('codescalasemana', $dia->codescalasemana)
                ->where('codcolaborador', $codcolaborador)
                ->orderByRaw('assinado IS NULL DESC')
                ->orderByDesc('codescalaciente')
                ->first();
            if ($ci) {
                $ciente = [
                    'codescalaciente' => (int) $ci->codescalaciente,
                    'assinado' => $ci->assinado ? $ci->assinado->format('Y-m-d H:i:s') : null,
                    'descricao' => $ci->descricao,
                ];
            }
        }

        // onde: o setor de cada turno; sem turno, o do cadastro
        $lugares = [];
        foreach (($dia->turnos ?? null) ?: [null] as $t) {
            $l = DB::selectOne('
                SELECT u.descricao AS unidade, s.setor
                FROM tblsetor s JOIN tblunidadenegocio u ON u.codunidadenegocio = s.codunidadenegocio
                WHERE s.codsetor = :s
            ', ['s' => $t['codsetor'] ?? $col->codsetor]);
            if ($l) {
                $lugares[$l->setor . '|' . $l->unidade] = ['unidade' => $l->unidade, 'setor' => $l->setor];
            }
        }
        $lugares = array_values($lugares);

        return [
            'codcolaborador' => $codcolaborador,
            'nome' => $col->pessoa,
            'lugar' => $lugares[0] ?? null,
            'lugares' => $lugares,
            'cargo' => $col->cargo,
            'codsetor' => $col->codsetor,
            'setor' => $col->setor,
            'codunidadenegocio' => $col->codunidadenegocio,
            'data' => $data,
            'passou' => $data < Carbon::today()->toDateString(),
            // com o ponto do dia fechado a janela só mostra (TASK-379)
            'podeeditar' => $podeEditar && !\Mg\Ponto\PontoService::diaFechado($codcolaborador, $data),
            'proprio' => $proprio,
            'afastamento' => E::afastamentoNoDia($afast[$codcolaborador] ?? [], $data),
            'padrao' => $padrao,
            'dia' => $dia ? [
                'codpontodia' => $dia->codpontodia,
                'tipo' => $dia->tipo,
                'horario' => $dia->horario,
                'turnos' => $dia->turnos,
                'motivo' => $dia->motivo,
                'alteracao' => $dia->alteracao,
                'usuarioalteracao' => $dia->usuarioalteracao,
                'alterada' => $dia->alterada,
                'antecedencia' => $dia->antecedencia,
            ] : null,
            'batidas' => E::batidas([$col->codpessoa], $c0, $c0)[$col->codpessoa][$data] ?? null,
            'semana' => $semana ? [
                'codescalasemana' => (int) $semana->codescalasemana,
                'status' => $semana->status,
            ] : null,
            'ciente' => $ciente,
            'colegas' => $podeEditar ? static::colegasParaTroca($col, $c0) : [],
            // Paga ou Folga no domingo e no feriado, e a folga a mais que compensa (TASK-312)
            'compensacao' => \Mg\Ponto\PontoDecisaoService::noDetalheDaEscala($codcolaborador, $data, $dia),
            // o ponto do dia em cima da janela (TASK-316)
            'ponto' => \Mg\Ponto\PontoVisaoService::dia($codcolaborador, $data, $podeEditar),
        ];
    }

    /** Colegas do mesmo grupo (ou setor do cadastro) com folga de dia útil na semana. */
    public static function colegasParaTroca(object $col, Carbon $data): array
    {
        $ini = E::segunda($data);
        $sab = $ini->copy()->addDays(5);
        if ($col->codescalagrupo) {
            $cods = DB::table('tblescalagrupocolaborador')->where('codescalagrupo', $col->codescalagrupo)
                ->pluck('codcolaborador')->all();
        } else {
            $cods = array_map(fn($c) => $c->codcolaborador, array_filter(
                E::colaboradores($ini, $sab),
                fn($c) => $c->codsetor === $col->codsetor
            ));
        }
        $cods = array_values(array_diff(array_map('intval', $cods), [$col->codcolaborador]));
        if (!$cods) {
            return [];
        }
        $linhas = DB::select("
            SELECT d.codcolaborador, p.pessoa, min(d.data) AS folga
            FROM tblpontodia d
            JOIN tblcolaborador c ON c.codcolaborador = d.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE d.codcolaborador IN (" . implode(',', $cods) . ")
              AND d.tipo = 'F' AND d.data BETWEEN :ini AND :sab
            GROUP BY d.codcolaborador, p.pessoa
            ORDER BY p.pessoa
        ", ['ini' => $ini->toDateString(), 'sab' => $sab->toDateString()]);
        return array_map(fn($l) => [
            'codcolaborador' => (int) $l->codcolaborador,
            'nome' => $l->pessoa,
            'folga' => $l->folga,
            'texto' => E::textoDia($l->folga),
        ], $linhas);
    }

    public static function colaborador(int $codcolaborador, string $data): object
    {
        $c = Carbon::parse($data);
        $col = collect(E::colaboradores($c, $c))->firstWhere('codcolaborador', $codcolaborador);
        // recusa com o aviso (422), também na leitura do dia, que não passa pela transação
        abort_unless($col, 422, 'Colaborador sem contrato ativo ou sem setor no período do RH nesta data.');
        return $col;
    }

    /**
     * Grava o dia (cria se ainda não existe). Sem histórico nem ciente (TASK-339):
     * o colaborador vê na hora. O motivo é opcional.
     *
     * $dados: codcolaborador, data, tipo (T/F/H), horario ([[entrada, saida, codsetor]]),
     * codsetor (o do turno que vem sem setor; sem ele, o do cadastro), motivo
     */
    public static function salvar(array $dados): PontoDia
    {
        $data = Carbon::parse($dados['data'])->toDateString();
        $col = static::colaborador((int) $dados['codcolaborador'], $data);
        E::autorizaEditar($col->codunidadenegocio);
        // o dia do ponto é o dia da escala: fechado, não se altera (TASK-316)
        \Mg\Ponto\PontoService::recusaEscalaFechada((int) $col->codcolaborador, $data);

        $dia = PontoDia::where('codcolaborador', $col->codcolaborador)->where('data', $data)->first();
        if (!$dia) {
            $semana = EscalaSemana::firstOrCreate(
                ['codunidadenegocio' => $col->codunidadenegocio, 'inicio' => E::segunda($data)->toDateString()],
                ['status' => 'R']
            );
            $dia = new PontoDia([
                'codescalasemana' => $semana->codescalasemana,
                'codcolaborador' => $col->codcolaborador,
                'data' => $data,
            ]);
        }
        $tipo = $dados['tipo'];
        $trechos = $tipo === 'T' ? static::normalizaTurnos($dados['horario'] ?? []) : [];
        $codsetor = (int) (($dados['codsetor'] ?? null) ?: $col->codsetor);
        foreach ($trechos as $t) {
            E::autorizaEditar((int) DB::table('tblsetor')->where('codsetor', $t[2] ?: $codsetor)->value('codunidadenegocio'));
        }
        $motivo = trim((string) ($dados['motivo'] ?? ''));
        $dia->tipo = $tipo;
        if (!$dia->exists) {
            // a carga do dia de trabalho, pelo cargo; o ponto acerta a sugestão na conta
            $dia->carga = $tipo === 'T' ? PontoDiaService::cargaDoCargo($col->codcolaborador, $data) : 0;
        }
        if ($motivo !== '') {
            $dia->motivo = $motivo;
        } elseif ($dia->motivo === PontoDiaService::MOTIVO_BATIDA) {
            // o RH deu a escala do dia que nasceu da batida: não sai mais com ela
            $dia->motivo = null;
        }
        $dia->alteracao = Carbon::now();
        $dia->save();
        PontoDiaService::soltarFolgaAMais($dia->codpontodia);
        PontoDiaService::salvarTurnos($dia->codpontodia, $data, $trechos, $codsetor);
        PontoDiaService::ligarBatidas($data, $data, [$col->codcolaborador]);
        PontoDiaService::recalcular([[(int) $col->codcolaborador, $data]]);
        return $dia->fresh();
    }

    /**
     * Troca a folga de dois colaboradores na semana: cada um passa a folgar no
     * dia do outro e trabalha, no horário padrão, no dia em que folgava. O motivo
     * fica nos quatro dias.
     */
    public static function trocar(int $codcolaborador, string $data, int $codcolaboradortroca, string $motivo): PontoDia
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \Exception('Informe o motivo da troca.');
        }
        $data = Carbon::parse($data)->toDateString();
        $ini = E::segunda($data);
        $sab = $ini->copy()->addDays(5)->toDateString();
        if (Carbon::parse($data)->dayOfWeekIso === 7) {
            throw new \Exception('O domingo é folga fixa: troque a folga de um dia de segunda a sábado.');
        }

        $colA = static::colaborador($codcolaborador, $data);
        $colB = static::colaborador($codcolaboradortroca, $data);
        E::autorizaEditar($colA->codunidadenegocio);
        E::autorizaEditar($colB->codunidadenegocio);

        $folgaA = PontoDia::where('codcolaborador', $codcolaborador)->where('data', $data)->first();
        if (!$folgaA || $folgaA->tipo !== 'F') {
            throw new \Exception("{$colA->pessoa} não folga neste dia.");
        }
        $folgaB = PontoDia::where('codcolaborador', $codcolaboradortroca)
            ->whereBetween('data', [$ini->toDateString(), $sab])
            ->where('tipo', 'F')
            ->orderBy('data')
            ->first();
        if (!$folgaB) {
            throw new \Exception("{$colB->pessoa} não tem folga de segunda a sábado nesta semana.");
        }
        $dataB = $folgaB->data->toDateString();
        if ($dataB === $data) {
            throw new \Exception('Os dois já folgam no mesmo dia.');
        }
        $trabA = PontoDia::where('codcolaborador', $codcolaborador)->where('data', $dataB)->first();
        $trabB = PontoDia::where('codcolaborador', $codcolaboradortroca)->where('data', $data)->first();
        if (!$trabA || !$trabB) {
            throw new \Exception('Um dos dois não está na escala no dia da troca (afastado ou fora do contrato).');
        }

        $nomeA = $colA->fantasia ?: $colA->pessoa;
        $nomeB = $colB->fantasia ?: $colB->pessoa;
        // A: folgava em $data, passa a folgar em $dataB
        static::virar($folgaA, $colA, 'T', "Troca com {$nomeB}: {$motivo}");
        static::virar($trabA, $colA, 'F', "Troca com {$nomeB}: {$motivo}");
        // B: folgava em $dataB, passa a folgar em $data
        static::virar($folgaB, $colB, 'T', "Troca com {$nomeA}: {$motivo}");
        static::virar($trabB, $colB, 'F', "Troca com {$nomeA}: {$motivo}");
        $de = min($data, $dataB);
        $ate = Carbon::parse(max($data, $dataB))->addDay()->toDateString();
        PontoDiaService::regravar([$codcolaborador, $codcolaboradortroca], $de, $ate);

        return $folgaA->fresh();
    }

    private static function virar(PontoDia $dia, object $col, string $tipo, string $motivo): void
    {
        $data = $dia->data->toDateString();
        \Mg\Ponto\PontoService::recusaEscalaFechada((int) $col->codcolaborador, $data);
        $dow = Carbon::parse($data)->dayOfWeekIso;
        $dia->tipo = $tipo;
        $dia->motivo = $motivo;
        $dia->alteracao = Carbon::now();
        $dia->save();
        PontoDiaService::soltarFolgaAMais($dia->codpontodia);
        PontoDiaService::salvarTurnos($dia->codpontodia, $data, $tipo === 'T' ? ($col->horario[$dow] ?? []) : [], $col->codsetor);
    }

    /** Ordena os trechos, confere o formato e recusa trecho sobreposto: [[entrada, saida]]. */
    public static function normalizaHorario(array $horario): array
    {
        return array_map(fn($t) => [$t[0], $t[1]], static::normalizaTurnos($horario));
    }

    /**
     * Os turnos do dia como normalizaHorario, cada um com o setor (TASK-339):
     * [entrada, saida] ou [entrada, saida, codsetor] viram [entrada, saida, codsetor|null].
     */
    public static function normalizaTurnos(array $horario): array
    {
        $trechos = [];
        foreach ($horario as $t) {
            $ini = substr(trim((string) ($t[0] ?? '')), 0, 5);
            $fim = substr(trim((string) ($t[1] ?? '')), 0, 5);
            if ($ini === '' && $fim === '') {
                continue;
            }
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $ini) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $fim)) {
                throw new \Exception("Horário inválido: {$ini}–{$fim}. Use HH:MM.");
            }
            if ($fim <= $ini) {
                throw new \Exception("O trecho {$ini}–{$fim} termina antes de começar.");
            }
            $trechos[] = [$ini, $fim, isset($t[2]) && $t[2] ? (int) $t[2] : null];
        }
        usort($trechos, fn($a, $b) => strcmp($a[0], $b[0]));
        for ($i = 1; $i < count($trechos); $i++) {
            if ($trechos[$i][0] < $trechos[$i - 1][1]) {
                throw new \Exception("Os trechos {$trechos[$i - 1][0]}–{$trechos[$i - 1][1]} e {$trechos[$i][0]}–{$trechos[$i][1]} se sobrepõem.");
            }
        }
        return $trechos;
    }
}
