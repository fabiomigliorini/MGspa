<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Usuario\Autorizador;

/**
 * Relógios de ponto e batidas importadas (TASK-307 e TASK-309, fase 4 do doc-10).
 * Baixa o AFD do relógio, grava as batidas (tipo 3) sem duplicar o NSR e o
 * cadastro de empregados (tipo 5), e mostra o dia cruzado com o colaborador
 * (pelo PIS) e a escala. A importação agendada lê todos os relógios ativos.
 */
class RelogioPontoService
{
    /** modelo => nome. Cada modelo tem o seu driver em driver(). */
    const MODELOS = [
        'henry_superfacil' => 'Henry SuperFácil',
    ];

    /** A leitura agendada volta estes NSR antes do último gravado. */
    const SOBREPOSICAO_NSR = 100;

    public static function autoriza(): void
    {
        Autorizador::autoriza(['Recursos Humanos']);
    }

    public static function driver(RelogioPonto $relogio)
    {
        return match ($relogio->modelo) {
            'henry_superfacil' => new HenrySuperFacil($relogio),
            default => throw new Exception("O modelo {$relogio->modelo} não tem driver."),
        };
    }

    /** O relógio inativo sai da importação e da cobertura da confirmação da folga. */
    public static function inativar(RelogioPonto $relogio): RelogioPonto
    {
        $relogio->inativo = Carbon::now();
        $relogio->save();
        return $relogio->fresh();
    }

    public static function ativar(RelogioPonto $relogio): RelogioPonto
    {
        static::recusaNumeroEmUso($relogio->numerofabricacao, $relogio->codrelogioponto);
        $relogio->inativo = null;
        $relogio->save();
        return $relogio->fresh();
    }

    // ------------------------------------------------------------------
    // Importação
    // ------------------------------------------------------------------

    /**
     * Confere, antes de importar, o número de fabricação lido do relógio (o AEJ leva
     * esse número, TASK-312). O relógio sem número fica com o lido. Número diferente
     * é outro aparelho: o cadastro antigo fica inativo com as batidas dele, e o
     * aparelho novo ganha um relógio novo, com o mesmo nome, unidade, endereço e
     * senha, que a importação lê desde o NSR 1. Devolve o relógio onde importar.
     */
    public static function aparelho(RelogioPonto $relogio, string $numero): RelogioPonto
    {
        if (!preg_match('/^\d{17}$/', $numero)) {
            throw new Exception("Número de fabricação inválido: {$numero}.");
        }
        if ($relogio->numerofabricacao === $numero) {
            return $relogio;
        }
        static::recusaNumeroEmUso($numero, $relogio->codrelogioponto);
        if (empty($relogio->numerofabricacao)) {
            $relogio->numerofabricacao = $numero;
            $relogio->save();
            return $relogio;
        }
        static::inativar($relogio);
        $novo = new RelogioPonto($relogio->only([
            'relogioponto', 'codunidadenegocio', 'modelo', 'endereco', 'usuario', 'senha',
        ]));
        $novo->numerofabricacao = $numero;
        $novo->save();
        return $novo->fresh();
    }

    /** O número de fabricação é de um aparelho só entre os relógios ativos (TASK-316). */
    public static function recusaNumeroEmUso(?string $numero, ?int $codrelogioponto): void
    {
        if (empty($numero)) {
            return;
        }
        $outro = DB::selectOne('
            SELECT relogioponto FROM tblrelogioponto
            WHERE numerofabricacao = :numero AND inativo IS NULL AND codrelogioponto <> :cod
        ', ['numero' => $numero, 'cod' => (int) $codrelogioponto]);
        if ($outro) {
            throw new Exception("O número de fabricação {$numero} já é do relógio {$outro->relogioponto}, que está ativo."
                . ' Inative um dos dois.');
        }
    }

    /**
     * Baixa do relógio o AFD de $desde (00:00) até agora. Fica fora da
     * transação: a conversa com o relógio pode levar minutos.
     *
     * Não deixa buraco: depois da primeira leitura, a próxima começa no dia da
     * última. Um dia sem leitura viraria folga "sem batida" na confirmação.
     */
    public static function baixar(RelogioPonto $relogio, string $desde): array
    {
        if ($relogio->inativo) {
            throw new Exception('Relógio inativo.');
        }
        $ini = Carbon::parse($desde)->startOfDay();
        $agora = Carbon::now();
        if ($ini->gt($agora)) {
            throw new Exception('A data de início está no futuro.');
        }
        if ($relogio->ultimaleitura && $ini->gt($relogio->ultimaleitura->copy()->startOfDay())) {
            throw new Exception('A última leitura foi em ' . $relogio->ultimaleitura->format('d/m/Y')
                . '. Importe a partir desse dia, para não ficar dia sem batida.');
        }
        // a leitura vale até o minuto em que o download começou
        return static::lerAfd(static::driver($relogio)->baixar($ini, $agora))
            + ['ate' => $agora->copy()->startOfMinute()->format('Y-m-d H:i:s')];
    }

    /**
     * Do AFD da Portaria 1510, as marcações de ponto (tipo 3) e o cadastro de
     * empregados (tipo 5). Os outros tipos (cabeçalho, empresa, ajuste do relógio)
     * ficam de fora.
     *   tipo 3: NSR (9), "3", DDMMAAAA, HHMM, PIS (12) = 34 caracteres
     *   tipo 5: NSR (9), "5", DDMMAAAA, HHMM, operação (I, A ou E), PIS (12), nome (52)
     *
     * Arquivo noutro formato (o da Portaria 671, com CPF no lugar do PIS, ou um texto
     * qualquer) recusa a leitura: gravar 0 batidas faria o dia contar como lido (TASK-316).
     */
    public static function lerAfd(string $afd): array
    {
        $batidas = [];
        $empregados = [];
        $nsrs = [];
        $estranhas = [];
        $linhas = 0;
        foreach (preg_split('/\r\n|\n|\r/', $afd) as $linha) {
            $linha = trim($linha);
            if ($linha === '') {
                continue;
            }
            $linhas++;
            if (preg_match('/^\d{9}[35]/', $linha)
                && !preg_match('/^\d{9}3\d{24}$/', $linha)
                && !preg_match('/^\d{9}5\d{12}[IAE]\d{12}/', $linha)) {
                $estranhas[] = $linha;
            }
            if (preg_match('/^(\d{9})[1-9]/', $linha, $m)) {
                $nsrs[(int) $m[1]] = true;
            }
            if (preg_match('/^(\d{9})3(\d{2})(\d{2})(\d{4})(\d{2})(\d{2})(\d{12})$/', $linha, $m)) {
                [, $nsr, $dia, $mes, $ano, $hora, $minuto, $pis] = $m;
                if (!checkdate((int) $mes, (int) $dia, (int) $ano) || $hora > 23 || $minuto > 59) {
                    continue;
                }
                $batidas[] = [
                    'nsr' => (int) $nsr,
                    'batida' => "{$ano}-{$mes}-{$dia} {$hora}:{$minuto}:00",
                    'pis' => $pis,
                ];
                continue;
            }
            if (preg_match('/^(\d{9})5\d{12}[IAE](\d{12})(.+)$/', $linha, $m)) {
                $nome = mb_check_encoding($m[3], 'UTF-8') ? $m[3] : mb_convert_encoding($m[3], 'UTF-8', 'ISO-8859-1');
                $nome = mb_substr(trim(preg_replace('/\s+/', ' ', $nome)), 0, 52);
                if ($nome === '' || (int) $m[2] === 0) {
                    continue;
                }
                // o mesmo PIS pode vir mais de uma vez (inclusão, alteração): fica o último
                $empregados[$m[2]] = ['nsr' => (int) $m[1], 'pis' => $m[2], 'nome' => $nome];
            }
        }
        if ($estranhas || ($linhas > 0 && !$nsrs)) {
            $exemplo = mb_substr($estranhas[0] ?? trim(strtok($afd, "\n")), 0, 60);
            throw new Exception('O arquivo do relógio veio num formato que o sistema não lê'
                . " (por exemplo: \"{$exemplo}\"). Nada foi gravado.");
        }
        // NSR de todos os registros (de qualquer tipo), para conferir a sequência
        $chaves = array_keys($nsrs);
        return [
            'batidas' => $batidas,
            'empregados' => array_values($empregados),
            'nsr' => $chaves
                ? ['min' => min($chaves), 'max' => max($chaves), 'distintos' => count($chaves)]
                : ['min' => null, 'max' => null, 'distintos' => 0],
        ];
    }

    /**
     * Grava as batidas e o cadastro de empregados baixados e marca a leitura (até
     * quando o AFD foi pedido). Importar de novo o mesmo período não duplica: a
     * batida é única pelo conteúdo (NSR, hora e PIS; o relógio repete NSR), e o
     * empregado, um por PIS, fica com o nome do registro mais novo.
     */
    public static function gravar(RelogioPonto $relogio, array $afd): array
    {
        $codusuario = Auth::user()->codusuario ?? null;
        $batidas = $afd['batidas'];
        $novas = 0;
        $pares = [];
        foreach (array_chunk($batidas, 500) as $lote) {
            $valores = [];
            $params = [];
            foreach ($lote as $b) {
                $valores[] = '(?, ?, ?, ?, ?)';
                array_push($params, $relogio->codrelogioponto, $b['nsr'], $b['batida'], $b['pis'], $codusuario);
            }
            $inseridas = DB::select('
                INSERT INTO tblbatida (codrelogioponto, nsr, batida, pis, codusuariocriacao)
                VALUES ' . implode(', ', $valores) . '
                ON CONFLICT (codrelogioponto, nsr, batida, pis) DO NOTHING
                RETURNING pis, batida
            ', $params);
            $novas += count($inseridas);
            foreach ($inseridas as $b) {
                $pares[(string) $b->pis][PontoBatidaService::diaDaBatida($b->batida)] = true;
            }
        }
        $dias = static::diasDasBatidas($pares);

        foreach (array_chunk($afd['empregados'], 500) as $lote) {
            $valores = [];
            $params = [];
            foreach ($lote as $e) {
                $valores[] = '(?, ?, ?, ?)';
                array_push($params, $relogio->codrelogioponto, $e['pis'], $e['nome'], $e['nsr']);
            }
            DB::statement('
                INSERT INTO tblrelogiopontoempregado (codrelogioponto, pis, nome, nsr)
                VALUES ' . implode(', ', $valores) . '
                ON CONFLICT (codrelogioponto, pis) DO UPDATE
                SET nome = EXCLUDED.nome, nsr = EXCLUDED.nsr, alteracao = now()
                WHERE tblrelogiopontoempregado.nsr < EXCLUDED.nsr
            ', $params);
        }

        $relogio->ultimaleitura = isset($afd['ate']) ? Carbon::parse($afd['ate']) : Carbon::now();
        $relogio->save();

        return [
            'lidas' => count($batidas),
            'novas' => $novas,
            'dias' => $dias,
            'empregados' => count($afd['empregados']),
            'ultimaleitura' => $relogio->ultimaleitura->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * A batida nova em dia sem escala cria o dia da escala com o horário padrão
     * (TASK-316). $pares = [pis => [data => true]]; o colaborador sai do PIS, quem
     * estava contratado no dia. Devolve quantos dias nasceram.
     */
    private static function diasDasBatidas(array $pares): int
    {
        $lista = [];
        foreach ($pares as $pis => $datas) {
            foreach (array_keys($datas) as $data) {
                if ($data < PontoService::INICIO) {
                    continue;
                }
                $cod = DB::selectOne('
                    SELECT c.codcolaborador
                    FROM tblcolaborador c
                    JOIN tblpessoa p ON p.codpessoa = c.codpessoa
                    WHERE p.pispasep = :pis AND c.contratacao <= :d1 AND (c.rescisao IS NULL OR c.rescisao >= :d2)
                    ORDER BY c.codcolaborador DESC
                    LIMIT 1
                ', ['pis' => $pis, 'd1' => $data, 'd2' => $data])->codcolaborador ?? null;
                if ($cod) {
                    $lista[] = [(int) $cod, $data];
                }
            }
        }
        return $lista ? PontoService::garantirDiasDaEscala($lista) : 0;
    }

    /**
     * De que NSR a importação agendada (relogio-ponto:importar) lê o relógio: um
     * pouco antes do último gravado (SOBREPOSICAO_NSR), porque o relógio pode
     * perder o último registro e usar o NSR de novo; o que já está gravado não
     * duplica. O relógio que ainda não tem o cadastro de empregados é lido desde o
     * NSR 1, uma vez, porque o nome só vem no registro de inclusão.
     */
    public static function nsrDaLeitura(RelogioPonto $relogio): int
    {
        $ultimo = DB::selectOne('
            SELECT (SELECT max(nsr) FROM tblbatida WHERE codrelogioponto = :r1) AS batida,
                (SELECT max(nsr) FROM tblrelogiopontoempregado WHERE codrelogioponto = :r2) AS empregado
        ', ['r1' => $relogio->codrelogioponto, 'r2' => $relogio->codrelogioponto]);
        if ($ultimo->empregado === null) {
            return 1;
        }
        return max(1, max((int) $ultimo->batida, (int) $ultimo->empregado) - static::SOBREPOSICAO_NSR + 1);
    }

    /**
     * Baixa do relógio o que entrou do NSR $nsr em diante (a leitura agendada).
     * Pelo NSR não fica buraco, e o relógio responde na hora quando não há nada
     * novo (devolve só o último registro). Recusa, sem gravar nada, o arquivo com
     * NSR faltando: o dia contaria como lido e a folga com batida viraria tirada.
     * Se só vier NSR menor que o pedido, a numeração voltou mais do que a
     * sobreposição (troca de relógio ou de memória): o certo é cadastrar um
     * relógio novo.
     */
    public static function baixarNovos(RelogioPonto $relogio, int $nsr): array
    {
        if ($relogio->inativo) {
            throw new Exception('Relógio inativo.');
        }
        $agora = Carbon::now();
        $afd = static::lerAfd(static::driver($relogio)->baixarDesdeNsr($nsr));
        ['min' => $min, 'max' => $max, 'distintos' => $distintos] = $afd['nsr'];
        if ($max === null) {
            throw new Exception('O relógio não devolveu nenhum registro.');
        }
        if ($nsr > 1 && $max < $nsr) {
            throw new Exception("O relógio voltou a numeração: pedido o NSR {$nsr}, o último dele é {$max}."
                . ' Cadastre como relógio novo.');
        }
        if ($distintos !== $max - $min + 1 || ($max >= $nsr && $min > $nsr)) {
            throw new Exception("Faltou registro no arquivo do relógio (pedido do NSR {$nsr}, veio de {$min} a {$max}"
                . " com {$distintos}). A próxima leitura tenta de novo.");
        }
        return $afd + ['ate' => $agora->copy()->startOfMinute()->format('Y-m-d H:i:s')];
    }

    // ------------------------------------------------------------------
    // O dia
    // ------------------------------------------------------------------

    /**
     * As batidas do dia em cada relógio, por pessoa; o inativo vem por último. O
     * colaborador sai do PIS (tblpessoa.pispasep) e a escala do dia vem ao lado,
     * para conferir a folga. Quem não é pessoa do sistema leva o nome do cadastro
     * de empregados do relógio. Depois, as do aparelho da loja (TASK-313), uma lista
     * por aparelho.
     */
    public static function dia(string $data): array
    {
        $c0 = Carbon::parse($data)->startOfDay();
        $data = $c0->toDateString();

        $relogios = RelogioPonto::with('UnidadeNegocio')
            ->get()
            ->sortBy(fn($r) => [$r->inativo ? 1 : 0, $r->UnidadeNegocio->descricao ?? '', $r->relogioponto])
            ->values();

        $linhas = DB::select("
            WITH b AS (
                SELECT b.codrelogioponto, b.pis,
                    json_agg(to_char(b.batida, 'HH24:MI') ORDER BY b.batida) AS horas
                FROM tblbatida b
                WHERE b.batida >= :ini AND b.batida < :fim
                  AND b.codrelogioponto IS NOT NULL
                GROUP BY b.codrelogioponto, b.pis
            )
            SELECT b.codrelogioponto, b.pis, b.horas,
                pe.codpessoa, pe.pessoa, pe.codcolaborador, e.nome AS nomerelogio,
                d.codescaladia, d.tipo, d.confirmada
            FROM b
            LEFT JOIN tblrelogiopontoempregado e ON e.codrelogioponto = b.codrelogioponto AND e.pis = b.pis
            LEFT JOIN LATERAL (
                SELECT p.codpessoa, p.pessoa, c.codcolaborador
                FROM tblpessoa p
                LEFT JOIN tblcolaborador c ON c.codpessoa = p.codpessoa
                    AND c.contratacao <= :data
                    AND (c.rescisao IS NULL OR c.rescisao >= :data)
                WHERE p.pispasep = b.pis
                ORDER BY c.codcolaborador IS NULL, c.contratacao DESC, p.codpessoa
                LIMIT 1
            ) pe ON true
            LEFT JOIN tblescaladia d ON d.codcolaborador = pe.codcolaborador AND d.data = :data
            ORDER BY pe.pessoa NULLS LAST, e.nome NULLS LAST, b.pis
        ", [
            'ini' => $data,
            'fim' => $c0->copy()->addDay()->toDateString(),
            'data' => $data,
        ]);

        $porRelogio = [];
        $resumo = ['pessoas' => 0, 'batidas' => 0, 'semcolaborador' => 0, 'folgacombatida' => 0];
        foreach ($linhas as $l) {
            $horas = json_decode($l->horas, true);
            $folgaComBatida = $l->tipo === 'F';
            $porRelogio[$l->codrelogioponto][] = [
                'pis' => $l->pis,
                'codpessoa' => $l->codpessoa ? (int) $l->codpessoa : null,
                'pessoa' => $l->pessoa,
                'nomerelogio' => $l->nomerelogio,
                'codcolaborador' => $l->codcolaborador ? (int) $l->codcolaborador : null,
                'horas' => $horas,
                'escala' => $l->codescaladia ? [
                    'codescaladia' => (int) $l->codescaladia,
                    'tipo' => $l->tipo,
                    'confirmada' => $l->confirmada,
                ] : null,
                'folgacombatida' => $folgaComBatida,
            ];
            $resumo['pessoas']++;
            $resumo['batidas'] += count($horas);
            $resumo['semcolaborador'] += $l->codcolaborador ? 0 : 1;
            $resumo['folgacombatida'] += $folgaComBatida ? 1 : 0;
        }

        // os aparelhos da loja (REP-P, TASK-313): um por dispositivo que bateu ponto no dia. A
        // batida já sabe quem é (codcolaborador); a filial do aparelho é a do local de estoque.
        $aparelhos = [];
        foreach (DB::select("
            WITH b AS (
                SELECT b.codpdv, b.codcolaborador,
                    json_agg(to_char(b.batida, 'HH24:MI') ORDER BY b.batida) AS horas
                FROM tblbatida b
                WHERE b.batida >= :ini AND b.batida < :fim
                  AND b.origem = 'P'
                GROUP BY b.codpdv, b.codcolaborador
            )
            SELECT b.codpdv, pdv.apelido, f.filial, b.codcolaborador, b.horas,
                p.codpessoa, p.pessoa, d.codescaladia, d.tipo, d.confirmada
            FROM b
            JOIN tblpdv pdv ON pdv.codpdv = b.codpdv
            LEFT JOIN tblestoquelocal el ON el.codestoquelocal = pdv.codestoquelocal
            LEFT JOIN tblfilial f ON f.codfilial = el.codfilial
            JOIN tblcolaborador c ON c.codcolaborador = b.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            LEFT JOIN tblescaladia d ON d.codcolaborador = b.codcolaborador AND d.data = :data
            ORDER BY pdv.apelido NULLS LAST, b.codpdv, p.pessoa
        ", [
            'ini' => $data,
            'fim' => $c0->copy()->addDay()->toDateString(),
            'data' => $data,
        ]) as $l) {
            $cod = (int) $l->codpdv;
            $aparelhos[$cod] ??= [
                'codpdv' => $cod,
                'apelido' => $l->apelido,
                'filial' => $l->filial,
                'pessoas' => [],
            ];
            $horas = json_decode($l->horas, true);
            $folgaComBatida = $l->tipo === 'F';
            $aparelhos[$cod]['pessoas'][] = [
                'pis' => null,
                'codpessoa' => (int) $l->codpessoa,
                'pessoa' => $l->pessoa,
                'nomerelogio' => null,
                'codcolaborador' => (int) $l->codcolaborador,
                'horas' => $horas,
                'escala' => $l->codescaladia ? [
                    'codescaladia' => (int) $l->codescaladia,
                    'tipo' => $l->tipo,
                    'confirmada' => $l->confirmada,
                ] : null,
                'folgacombatida' => $folgaComBatida,
            ];
            $resumo['pessoas']++;
            $resumo['batidas'] += count($horas);
            $resumo['folgacombatida'] += $folgaComBatida ? 1 : 0;
        }

        return [
            'data' => $data,
            'resumo' => $resumo,
            'relogios' => $relogios->map(fn($r) => [
                'relogio' => (new RelogioPontoResource($r))->resolve(),
                'pessoas' => $porRelogio[$r->codrelogioponto] ?? [],
            ])->all(),
            'aparelhos' => array_values($aparelhos),
        ];
    }
}
