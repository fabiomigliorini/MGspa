<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Escala\EscalaPublicacaoService as Pub;

/**
 * O dia de um colaborador na escala (doc-10): alterar, trocar a folga com um
 * colega e confirmar se a folga foi tirada.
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
        $dia = EscalaDia::where('codcolaborador', $codcolaborador)->where('data', $data)->first();
        $afast = E::afastamentos([$codcolaborador], $c0, $c0);
        $dow = $c0->dayOfWeekIso;
        $padrao = $col->horario[$dow] ?? [];

        $alteracoes = [];
        $ciente = null;
        $semana = null;
        if ($dia) {
            $semana = $dia->EscalaSemana;
            $alteracoes = DB::select("
                SELECT a.codescalaalteracao, a.criacao, a.motivo, a.antes, a.depois,
                    u.usuario, pt.pessoa AS troca
                FROM tblescalaalteracao a
                LEFT JOIN tblusuario u ON u.codusuario = a.codusuariocriacao
                LEFT JOIN tblcolaborador ct ON ct.codcolaborador = a.codcolaboradortroca
                LEFT JOIN tblpessoa pt ON pt.codpessoa = ct.codpessoa
                WHERE a.codescaladia = :cod
                ORDER BY a.criacao DESC, a.codescalaalteracao DESC
            ", ['cod' => $dia->codescaladia]);
            foreach ($alteracoes as $a) {
                $a->antes = $a->antes ? json_decode($a->antes, true) : null;
                $a->depois = $a->depois ? json_decode($a->depois, true) : null;
                $a->antecedencia = Carbon::parse($a->criacao)->startOfDay()->diffInDays($c0, false);
            }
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

        // a unidade e o setor do dia: os do dia da escala, ou os do cadastro (TASK-336)
        $lugar = DB::selectOne('
            SELECT u.descricao AS unidade, s.setor
            FROM tblunidadenegocio u, tblsetor s
            WHERE u.codunidadenegocio = :u AND s.codsetor = :s
        ', [
            'u' => $dia->codunidadenegocio ?? $col->codunidadenegocio,
            's' => $dia->codsetor ?? $col->codsetor,
        ]);

        return [
            'codcolaborador' => $codcolaborador,
            'nome' => $col->pessoa,
            'lugar' => $lugar ? ['unidade' => $lugar->unidade, 'setor' => $lugar->setor] : null,
            'cargo' => $col->cargo,
            'codsetor' => $col->codsetor,
            'setor' => $col->setor,
            'codunidadenegocio' => $col->codunidadenegocio,
            'data' => $data,
            'passou' => $data < Carbon::today()->toDateString(),
            'podeeditar' => $podeEditar,
            'proprio' => $proprio,
            'afastamento' => E::afastamentoNoDia($afast[$codcolaborador] ?? [], $data),
            'padrao' => $padrao,
            'dia' => $dia ? [
                'codescaladia' => (int) $dia->codescaladia,
                'tipo' => $dia->tipo,
                'horario' => $dia->horario,
                'codunidadenegocio' => $dia->codunidadenegocio,
                'codsetor' => $dia->codsetor,
                'motivo' => $dia->motivo,
                'confirmada' => $dia->confirmada,
                'confirmacao' => $dia->confirmacao ? $dia->confirmacao->format('Y-m-d H:i:s') : null,
                'confirmadapelorelogio' => $dia->confirmacao !== null && $dia->codusuarioconfirmacao === null,
            ] : null,
            'batidas' => E::batidas([$col->codpessoa], $c0, $c0)[$col->codpessoa][$data] ?? null,
            'semana' => $semana ? [
                'codescalasemana' => (int) $semana->codescalasemana,
                'status' => $semana->status,
            ] : null,
            'alteracoes' => $alteracoes,
            'ciente' => $ciente,
            'colegas' => $podeEditar ? static::colegasParaTroca($col, $c0) : [],
            // Paga ou Folga no domingo e no feriado, e a folga a mais que compensa (TASK-312)
            'compensacao' => \Mg\Ponto\PontoDecisaoService::noDetalheDaEscala($codcolaborador, $data, $dia),
            // o ponto do dia em cima da janela (TASK-316)
            'ponto' => \Mg\Ponto\PontoVisaoService::dia($codcolaborador, $data, $podeEditar),
        ];
    }

    /** Colegas do mesmo grupo (ou setor) com folga de dia útil na semana. */
    public static function colegasParaTroca(object $col, Carbon $data): array
    {
        $ini = E::segunda($data);
        $sab = $ini->copy()->addDays(5);
        $campo = $col->codescalagrupo ? 'gc.codescalagrupo = :ref' : 'd.codsetor = :ref';
        $ref = $col->codescalagrupo ?: $col->codsetor;
        $join = $col->codescalagrupo
            ? 'JOIN tblescalagrupocolaborador gc ON gc.codcolaborador = d.codcolaborador'
            : '';
        $linhas = DB::select("
            SELECT d.codcolaborador, p.pessoa, min(d.data) AS folga
            FROM tblescaladia d
            {$join}
            JOIN tblcolaborador c ON c.codcolaborador = d.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE {$campo} AND d.tipo = 'F' AND d.data BETWEEN :ini AND :sab
              AND d.codcolaborador <> :cod
            GROUP BY d.codcolaborador, p.pessoa
            ORDER BY p.pessoa
        ", ['ref' => $ref, 'ini' => $ini->toDateString(), 'sab' => $sab->toDateString(), 'cod' => $col->codcolaborador]);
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
     * Grava o dia (cria se ainda não existe). Na semana publicada a mudança pede
     * o ciente do colaborador; o motivo é opcional.
     *
     * $dados: codcolaborador, data, tipo (T/F/H), horario, codunidadenegocio, codsetor, motivo
     */
    public static function salvar(array $dados): EscalaDia
    {
        $data = Carbon::parse($dados['data'])->toDateString();
        $col = static::colaborador((int) $dados['codcolaborador'], $data);
        E::autorizaEditar($col->codunidadenegocio);
        // o dia do ponto é o dia da escala: fechado, não se altera (TASK-316)
        \Mg\Ponto\PontoService::recusaEscalaFechada($data);

        $dia = EscalaDia::where('codcolaborador', $col->codcolaborador)->where('data', $data)->first();
        if (!$dia) {
            $semana = EscalaSemana::firstOrCreate(
                ['codunidadenegocio' => $col->codunidadenegocio, 'inicio' => E::segunda($data)->toDateString()],
                ['status' => 'R']
            );
            $dia = new EscalaDia([
                'codescalasemana' => $semana->codescalasemana,
                'codcolaborador' => $col->codcolaborador,
                'data' => $data,
            ]);
        }
        $publicada = $dia->exists
            ? $dia->EscalaSemana->status === 'P'
            : EscalaSemana::find($dia->codescalasemana)->status === 'P';
        // o motivo é opcional; a publicação da escala e o ciente ainda vão ser revistos (TASK-336)
        $motivo = trim((string) ($dados['motivo'] ?? ''));

        $antes = $dia->exists ? static::retrato($dia, $col) : null;
        $tipo = $dados['tipo'];
        $dia->tipo = $tipo;
        $dia->horario = $tipo === 'T' ? static::normalizaHorario($dados['horario'] ?? []) : null;
        $dia->codunidadenegocio = $dados['codunidadenegocio'] ?? $col->codunidadenegocio;
        $dia->codsetor = $dados['codsetor'] ?? $col->codsetor;
        if ($tipo !== 'F') {
            $dia->confirmada = null;
            $dia->confirmacao = null;
            $dia->codusuarioconfirmacao = null;
        }
        if ($motivo !== '') {
            $dia->motivo = $motivo;
        }
        $dia->save();

        if ($publicada) {
            $depois = static::retrato($dia, $col);
            if ($antes != $depois) {
                Pub::registrarAlteracao($dia, $antes, $depois, $motivo);
            }
        }
        return $dia->fresh();
    }

    /**
     * Troca a folga de dois colaboradores na semana: cada um passa a folgar no
     * dia do outro e trabalha, no horário padrão, no dia em que folgava.
     */
    public static function trocar(int $codcolaborador, string $data, int $codcolaboradortroca, string $motivo): EscalaDia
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

        $folgaA = EscalaDia::where('codcolaborador', $codcolaborador)->where('data', $data)->first();
        if (!$folgaA || $folgaA->tipo !== 'F') {
            throw new \Exception("{$colA->pessoa} não folga neste dia.");
        }
        $folgaB = EscalaDia::where('codcolaborador', $codcolaboradortroca)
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
        $trabA = EscalaDia::where('codcolaborador', $codcolaborador)->where('data', $dataB)->first();
        $trabB = EscalaDia::where('codcolaborador', $codcolaboradortroca)->where('data', $data)->first();
        if (!$trabA || !$trabB) {
            throw new \Exception('Um dos dois não está na escala no dia da troca (afastado ou fora do contrato).');
        }

        // A: folgava em $data, passa a folgar em $dataB
        static::virar($folgaA, $colA, 'T', $motivo, $codcolaboradortroca);
        static::virar($trabA, $colA, 'F', $motivo, $codcolaboradortroca);
        // B: folgava em $dataB, passa a folgar em $data
        static::virar($folgaB, $colB, 'T', $motivo, $codcolaborador);
        static::virar($trabB, $colB, 'F', $motivo, $codcolaborador);

        return $folgaA->fresh();
    }

    private static function virar(EscalaDia $dia, object $col, string $tipo, string $motivo, int $codtroca): void
    {
        \Mg\Ponto\PontoService::recusaEscalaFechada($dia->data->toDateString());
        $antes = static::retrato($dia, $col);
        $dow = Carbon::parse($dia->data)->dayOfWeekIso;
        $dia->tipo = $tipo;
        $dia->horario = $tipo === 'T'
            ? ($col->horario[$dow] ?? [])
            : null;
        $dia->codunidadenegocio = $col->codunidadenegocio;
        $dia->codsetor = $col->codsetor;
        $dia->confirmada = null;
        $dia->confirmacao = null;
        $dia->codusuarioconfirmacao = null;
        $dia->motivo = $motivo;
        $dia->save();
        Pub::registrarAlteracao($dia, $antes, static::retrato($dia, $col), $motivo, $codtroca);
    }

    /** Depois que o dia passa: tirou (true), não tirou (false) ou desfaz (null). */
    public static function confirmar(EscalaDia $dia, ?bool $confirmada): EscalaDia
    {
        E::autorizaEditar((int) $dia->EscalaSemana->codunidadenegocio);
        if ($dia->tipo !== 'F') {
            throw new \Exception('Só a folga se confirma.');
        }
        if ($dia->data->toDateString() >= Carbon::today()->toDateString()) {
            throw new \Exception('A folga só se confirma depois que o dia passa.');
        }
        \Mg\Ponto\PontoService::recusaEscalaFechada($dia->data->toDateString());
        $dia->confirmada = $confirmada;
        $dia->confirmacao = $confirmada === null ? null : Carbon::now();
        $dia->codusuarioconfirmacao = $confirmada === null ? null : (Auth::user()->codusuario ?? null);
        $dia->save();
        return $dia->fresh();
    }

    /**
     * Folga que passou sem nenhuma batida da pessoa vira tirada (TASK-309), com o
     * relógio no lugar do usuário (codusuarioconfirmacao nulo). Só os dias que
     * todos os relógios ativos já cobrem: lidos depois do fim do dia e com batida
     * importada desde antes dele. O relógio serve qualquer colaborador de qualquer
     * unidade (decidido em 11/12/2026): fica de fora só quem não bate ponto e quem
     * não tem PIS. A folga com batida fica para o gerente.
     */
    public static function confirmarPeloRelogio(): int
    {
        $cobertura = DB::selectOne("
            SELECT count(*) AS relogios,
                bool_and(r.ultimaleitura IS NOT NULL AND pb.primeira IS NOT NULL) AS lidos,
                min(r.ultimaleitura)::date AS ate,
                max(pb.primeira) AS desde
            FROM tblrelogioponto r
            LEFT JOIN LATERAL (
                SELECT min(b.batida)::date AS primeira
                FROM tblbatida b
                WHERE b.codrelogioponto = r.codrelogioponto
            ) pb ON true
            WHERE r.inativo IS NULL
        ");
        if (!$cobertura->relogios || !$cobertura->lidos) {
            return 0;
        }
        return DB::affectingStatement("
            UPDATE tblescaladia d
            SET confirmada = true, confirmacao = now(), codusuarioconfirmacao = NULL
            FROM tblcolaborador c, tblpessoa p
            WHERE c.codcolaborador = d.codcolaborador
              AND p.codpessoa = c.codpessoa
              AND d.tipo = 'F'
              AND d.confirmada IS NULL
              AND d.data >= :desde
              AND d.data < :ate
              AND d.data < :hoje
              AND c.bateponto
              AND p.pispasep IS NOT NULL
              AND NOT EXISTS (
                  SELECT 1 FROM tblbatida b
                  -- a do Secullum vem ligada ao colaborador, pelo número do ponto (TASK-86)
                  WHERE (b.pis = p.pispasep OR b.codcolaborador = c.codcolaborador)
                    AND b.batida >= d.data
                    AND b.batida < d.data + 1
                    AND b.desconsiderada IS NOT TRUE
              )
        ", [
            'desde' => $cobertura->desde,
            'ate' => $cobertura->ate,
            'hoje' => Carbon::today()->toDateString(),
        ]);
    }

    /** O que importa para o colaborador: tipo, horário e onde. */
    public static function retrato(EscalaDia $dia, object $col): array
    {
        $onde = null;
        if ($dia->tipo === 'T' && $dia->codunidadenegocio && $dia->codunidadenegocio != $col->codunidadenegocio) {
            $onde = 'no ' . DB::table('tblunidadenegocio')->where('codunidadenegocio', $dia->codunidadenegocio)->value('descricao');
        } elseif ($dia->tipo === 'T' && $dia->codsetor && $dia->codsetor != $col->codsetor) {
            $onde = 'em ' . DB::table('tblsetor')->where('codsetor', $dia->codsetor)->value('setor');
        }
        return ['tipo' => $dia->tipo, 'horario' => $dia->horario, 'onde' => $onde];
    }

    /** Ordena os trechos, confere o formato e recusa trecho sobreposto. */
    public static function normalizaHorario(array $horario): array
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
            $trechos[] = [$ini, $fim];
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
