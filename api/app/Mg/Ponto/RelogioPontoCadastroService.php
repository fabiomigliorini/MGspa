<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mg\Colaborador\Colaborador;
use Mg\Pessoa\PessoaService;

/**
 * O cadastro dos colaboradores nos relógios da rede (TASK-358), no lugar do Secullum:
 * a janela Sincronizar da tela Relógios de Ponto. Lê a lista de um relógio e a compara
 * com quem bate nele (TASK-359): uma linha por pessoa ou ficha, e nela cada problema,
 * que o RH resolve um a um, cada um com o seu botão:
 * - amarrado que não está no relógio: cadastrar no relógio, ou tirar a amarração;
 * - sem Número Ponto: gravar o padrão;
 * - PIS ou Número Ponto diferente: trazer do relógio, ou atualizar o relógio;
 * - nome diferente: atualizar o relógio;
 * - ativo no relógio sem amarração: amarrar, ou excluir do relógio;
 * - ficha que sobrou (de desligado, de ninguém no sistema, ou outra ficha de um ativo):
 *   excluir do relógio.
 * Quem bate ponto e não está amarrado a relógio nenhum não aparece. O relógio não
 * edita uma ficha: atualizar é excluir e cadastrar de novo, e a digital vai junto. A
 * ficha que bateu no relógio nos últimos 30 dias não se exclui.
 */
class RelogioPontoCadastroService
{
    /** O Número Ponto padrão é o código do colaborador com este tanto de dígitos. */
    const DIGITOS_PADRAO = 8;

    /** A ficha que bateu no relógio há menos dias que isto não se exclui. */
    const DIAS_BATIDA_RECENTE = 30;

    public static function numeroPadrao(int $codcolaborador): string
    {
        return str_pad((string) $codcolaborador, static::DIGITOS_PADRAO, '0', STR_PAD_LEFT);
    }

    /** Só os dígitos, sem os zeros da frente; null se não sobrou nada. */
    private static function numero($valor): ?string
    {
        $n = ltrim(preg_replace('/\D/', '', (string) $valor), '0');
        return $n === '' ? null : $n;
    }

    /**
     * Os colaboradores ativos hoje (sem rescisão, ou com rescisão de hoje em diante),
     * um por pessoa (o contrato mais novo), com o setor do período de hoje.
     */
    private static function ativos(): array
    {
        return DB::select('
            SELECT DISTINCT ON (c.codpessoa)
                c.codcolaborador, c.codpessoa, c.numeroponto, p.pessoa, p.pispasep, s.setor
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            LEFT JOIN LATERAL (
                SELECT pc.codsetor
                FROM tblperiodocolaborador pc
                JOIN tblperiodo pe ON pe.codperiodo = pc.codperiodo
                WHERE pc.codcolaborador = c.codcolaborador
                  AND current_date BETWEEN pe.periodoinicial::date AND pe.periodofinal::date
                ORDER BY pe.periodoinicial DESC
                LIMIT 1
            ) atual ON true
            LEFT JOIN tblsetor s ON s.codsetor = atual.codsetor
            WHERE c.rescisao IS NULL OR c.rescisao >= current_date
            ORDER BY c.codpessoa, c.contratacao DESC, c.codcolaborador DESC
        ');
    }

    /**
     * O nome como o relógio guarda, para comparar: até 52 letras, sem acento, sem
     * diferença de maiúscula e de espaço.
     */
    private static function nomeComparavel(string $nome): string
    {
        return Str::upper(Str::ascii(mb_substr(trim(preg_replace('/\s+/', ' ', $nome)), 0, 52)));
    }

    /**
     * A divergência entre um relógio e quem bate nele. Lê a lista do relógio (lança a
     * exceção se ele não responde) e devolve os números do cabeçalho e as linhas, em
     * ordem alfabética. Cada linha é uma pessoa ou uma ficha, com os problemas:
     * - fora: amarrado e fora do relógio (referenciade: de quem é a Referência dele);
     * - sem_numero: amarrado, fora do relógio e sem Número Ponto (padrao);
     * - sem_amarracao: ativo, no relógio e sem amarração;
     * - pis, numero: diferente no sistema e no relógio (sistema, relogio);
     * - nome: diferente no relógio (relogio);
     * - avulsa: ficha que não é de colaborador ativo nem amarrado; de quem é no sistema,
     *   pelo PIS ou pelo Número Ponto (pessoa, colaborador, ativo, saiu), ou ninguém.
     * A ficha de um colaborador se acha pelo PIS e, sem ele, pela Referência.
     */
    public static function divergencia(RelogioPonto $relogio): array
    {
        $lista = RelogioPontoService::driver($relogio)->colaboradores();
        $porReferencia = [];
        foreach ($lista as $pis => $f) {
            $porReferencia[(string) $f['referencia']] = (string) $pis;
        }

        $amarrados = array_flip(array_map('intval', array_column(DB::select('
            SELECT codcolaborador FROM tblcolaboradorrelogioponto WHERE codrelogioponto = :codrelogioponto
        ', ['codrelogioponto' => $relogio->codrelogioponto]), 'codcolaborador')));

        // a última batida de cada PIS neste relógio
        $ultimas = [];
        $desde = null;
        foreach (DB::select('
            SELECT pis, max(batida) AS ultima, min(batida) AS primeira
            FROM tblbatida WHERE codrelogioponto = :codrelogioponto
            GROUP BY pis
        ', ['codrelogioponto' => $relogio->codrelogioponto]) as $b) {
            $ultimas[(string) static::numero($b->pis)] = $b->ultima;
            $desde = $desde === null || $b->primeira < $desde ? $b->primeira : $desde;
        }
        $recente = Carbon::now()->subDays(static::DIAS_BATIDA_RECENTE);

        // a ficha de cada um: primeiro pelo PIS; quem não achou, pela Referência
        $ativos = static::ativos();
        $fichaDe = [];
        $usadas = [];
        foreach ($ativos as $c) {
            $pis = static::numero($c->pispasep);
            if ($pis !== null && isset($lista[$pis]) && !isset($usadas[$pis])) {
                $fichaDe[$c->codcolaborador] = $pis;
                $usadas[$pis] = true;
            }
        }
        foreach ($ativos as $c) {
            $numero = static::numero($c->numeroponto);
            if (isset($fichaDe[$c->codcolaborador]) || $numero === null || !isset($porReferencia[$numero])) {
                continue;
            }
            $pis = $porReferencia[$numero];
            if (!isset($usadas[$pis])) {
                $fichaDe[$c->codcolaborador] = $pis;
                $usadas[$pis] = true;
            }
        }

        $linhas = [];
        $emDia = 0;
        $quantosAmarrados = 0;
        foreach ($ativos as $c) {
            $amarrado = isset($amarrados[$c->codcolaborador]);
            $quantosAmarrados += $amarrado ? 1 : 0;
            $pisFicha = $fichaDe[$c->codcolaborador] ?? null;
            // quem não bate neste relógio e não está nele não é assunto deste relógio
            if (!$amarrado && $pisFicha === null) {
                continue;
            }
            $pis = static::numero($c->pispasep);
            $numero = static::numero($c->numeroponto);
            $problemas = [];
            if ($pisFicha === null) {
                if ($pis !== null && $numero === null) {
                    $problemas[] = ['tipo' => 'sem_numero', 'padrao' => static::numeroPadrao($c->codcolaborador)];
                }
                $problemas[] = [
                    'tipo' => 'fora',
                    'referenciade' => $numero !== null && isset($porReferencia[$numero])
                        ? $lista[$porReferencia[$numero]]['nome']
                        : null,
                ];
            } else {
                $ficha = $lista[$pisFicha];
                if (!$amarrado) {
                    $problemas[] = ['tipo' => 'sem_amarracao'];
                }
                if ($pis !== $pisFicha) {
                    $problemas[] = [
                        'tipo' => 'pis',
                        'sistema' => $pis,
                        'relogio' => $pisFicha,
                        'valido' => pisValido(str_pad($pisFicha, 11, '0', STR_PAD_LEFT)),
                    ];
                }
                if ($numero !== (string) $ficha['referencia']) {
                    $dono = $numero !== null ? ($porReferencia[$numero] ?? null) : null;
                    $problemas[] = [
                        'tipo' => 'numero',
                        'sistema' => $c->numeroponto,
                        'relogio' => (string) $ficha['referencia'],
                        'referenciade' => $dono !== null && $dono !== $pisFicha ? $lista[$dono]['nome'] : null,
                    ];
                }
                if (static::nomeComparavel($c->pessoa) !== static::nomeComparavel($ficha['nome'])) {
                    $problemas[] = ['tipo' => 'nome', 'relogio' => $ficha['nome']];
                }
            }
            if (!$problemas) {
                $emDia++;
                continue;
            }
            $ultima = $pisFicha !== null ? ($ultimas[$pisFicha] ?? null) : null;
            $linhas[] = [
                'chave' => "c{$c->codcolaborador}",
                'nome' => $c->pessoa,
                'setor' => $c->setor,
                'codcolaborador' => (int) $c->codcolaborador,
                'codpessoa' => (int) $c->codpessoa,
                'pispasep' => $pis,
                // o PIS do sistema que não passa no dígito não vai ao relógio pela atualização
                'pisvalido' => $pis !== null && pisValido(str_pad($pis, 11, '0', STR_PAD_LEFT)),
                'numeroponto' => $c->numeroponto,
                'pisficha' => $pisFicha,
                'ultimabatida' => $ultima,
                'recente' => $ultima !== null && Carbon::parse($ultima)->gt($recente),
                'problemas' => $problemas,
            ];
        }

        // as fichas que sobraram: de quem são no sistema, pelo PIS e, sem ele, pelo Número Ponto
        $sobras = array_values(array_diff(array_map('strval', array_keys($lista)), array_keys($usadas)));
        $donos = [];
        if ($sobras) {
            foreach (DB::select('
                SELECT DISTINCT ON (p.pispasep) p.pispasep, p.pessoa, c.codcolaborador, c.rescisao
                FROM tblpessoa p
                LEFT JOIN tblcolaborador c ON c.codpessoa = p.codpessoa
                WHERE p.pispasep = ANY (CAST(:lista AS numeric[]))
                ORDER BY p.pispasep, c.contratacao DESC NULLS LAST
            ', ['lista' => '{' . implode(',', $sobras) . '}']) as $d) {
                $donos[(string) static::numero($d->pispasep)] = $d;
            }
            $referencias = [];
            foreach ($sobras as $pisFicha) {
                if (!isset($donos[$pisFicha])) {
                    $referencias[] = (string) $lista[$pisFicha]['referencia'];
                }
            }
            $porNumero = [];
            if ($referencias) {
                foreach (DB::select("
                    SELECT DISTINCT ON (ref) ref, pessoa, codcolaborador, rescisao
                    FROM (
                        SELECT ltrim(regexp_replace(c.numeroponto, '\\D', '', 'g'), '0') AS ref,
                            p.pessoa, c.codcolaborador, c.rescisao, c.contratacao
                        FROM tblcolaborador c
                        JOIN tblpessoa p ON p.codpessoa = c.codpessoa
                        WHERE c.numeroponto IS NOT NULL
                    ) x
                    WHERE ref = ANY (CAST(:lista AS text[]))
                    ORDER BY ref, contratacao DESC
                ", ['lista' => '{' . implode(',', $referencias) . '}']) as $d) {
                    $porNumero[$d->ref] = $d;
                }
            }
            foreach ($sobras as $pisFicha) {
                $donos[$pisFicha] ??= $porNumero[(string) $lista[$pisFicha]['referencia']] ?? null;
            }
        }
        foreach ($sobras as $pisFicha) {
            $ficha = $lista[$pisFicha];
            $dono = $donos[$pisFicha] ?? null;
            $ultima = $ultimas[$pisFicha] ?? null;
            $linhas[] = [
                'chave' => "f{$pisFicha}",
                'nome' => $ficha['nome'],
                'setor' => null,
                'codcolaborador' => null,
                'codpessoa' => null,
                'pispasep' => null,
                'pisvalido' => false,
                'numeroponto' => null,
                'pisficha' => $pisFicha,
                'ultimabatida' => $ultima,
                'recente' => $ultima !== null && Carbon::parse($ultima)->gt($recente),
                'problemas' => [[
                    'tipo' => 'avulsa',
                    'pessoa' => $dono?->pessoa,
                    'colaborador' => (bool) $dono?->codcolaborador,
                    'ativo' => $dono?->codcolaborador && (!$dono->rescisao || Carbon::parse($dono->rescisao)->gte(Carbon::today())),
                    'saiu' => $dono?->rescisao ? substr($dono->rescisao, 0, 10) : null,
                ]],
            ];
        }

        usort($linhas, fn($a, $b) => strcmp(Str::lower(Str::ascii($a['nome'])), Str::lower(Str::ascii($b['nome']))));

        return [
            'codrelogioponto' => $relogio->codrelogioponto,
            'relogioponto' => $relogio->relogioponto,
            'fichas' => count($lista),
            'amarrados' => $quantosAmarrados,
            'emdia' => $emDia,
            'batidasdesde' => $desde ? substr($desde, 0, 10) : null,
            'linhas' => $linhas,
        ];
    }

    /**
     * Manda um colaborador para o relógio: nome, PIS e o Número Ponto como Referência,
     * com a digital habilitada, como o Secullum fazia. A digital se cadastra no relógio.
     * Só vai a quem está amarrado ao relógio (TASK-359).
     */
    public static function incluir(RelogioPonto $relogio, Colaborador $colaborador): array
    {
        [$pessoa, $pis, $referencia] = static::paraRelogio($colaborador);
        $amarrado = ColaboradorRelogioPonto::where('codrelogioponto', $relogio->codrelogioponto)
            ->where('codcolaborador', $colaborador->codcolaborador)
            ->exists();
        if (!$amarrado) {
            abort(422, "{$pessoa->pessoa} não está amarrado ao {$relogio->relogioponto}: amarre antes de cadastrar.");
        }
        try {
            return RelogioPontoService::driver($relogio)->incluirColaborador($pessoa->pessoa, $pis, $referencia);
        } catch (\Exception $e) {
            abort(422, "{$pessoa->pessoa} no {$relogio->relogioponto}: {$e->getMessage()}");
        }
    }

    /**
     * Atualiza no relógio a ficha com o PIS $pisFicha (o que a sincronização mostrou)
     * com o nome, o PIS e o Número Ponto do cadastro. O relógio exclui a ficha e cadastra
     * de novo; a digital se cadastra de novo.
     */
    public static function atualizar(RelogioPonto $relogio, Colaborador $colaborador, string $pisFicha): array
    {
        [$pessoa, $pis, $referencia] = static::paraRelogio($colaborador);
        if (!pisValido(str_pad($pis, 11, '0', STR_PAD_LEFT))) {
            abort(422, "{$pessoa->pessoa}: o PIS do cadastro é inválido.");
        }
        $pisFicha = static::numero($pisFicha);
        if ($pisFicha === null) {
            abort(422, "{$pessoa->pessoa}: falta o PIS da ficha a atualizar no relógio.");
        }
        try {
            return RelogioPontoService::driver($relogio)
                ->atualizarColaborador($pisFicha, $pessoa->pessoa, $pis, $referencia);
        } catch (\Exception $e) {
            abort(422, "{$pessoa->pessoa} no {$relogio->relogioponto}: {$e->getMessage()}");
        }
    }

    /**
     * Exclui do relógio a ficha com o PIS $pis. Recusa a de quem está amarrado ao relógio
     * e a que bateu nele nos últimos 30 dias: quem bate ali não sai sem o RH ver.
     */
    public static function excluir(RelogioPonto $relogio, string $pis): array
    {
        $pis = static::numero($pis);
        if ($pis === null) {
            abort(422, 'Falta o PIS da ficha a excluir do relógio.');
        }
        $amarrado = DB::selectOne('
            SELECT p.pessoa
            FROM tblcolaboradorrelogioponto cr
            JOIN tblcolaborador c ON c.codcolaborador = cr.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE cr.codrelogioponto = :codrelogioponto
              AND p.pispasep = CAST(:pis AS numeric)
              AND (c.rescisao IS NULL OR c.rescisao >= current_date)
            LIMIT 1
        ', ['codrelogioponto' => $relogio->codrelogioponto, 'pis' => $pis]);
        if ($amarrado) {
            abort(422, "{$amarrado->pessoa} está amarrado ao {$relogio->relogioponto}: tire a amarração antes de excluir do relógio.");
        }
        $ultima = DB::selectOne('
            SELECT max(batida) AS ultima FROM tblbatida
            WHERE codrelogioponto = :codrelogioponto AND pis = CAST(:pis AS numeric)
        ', ['codrelogioponto' => $relogio->codrelogioponto, 'pis' => $pis])->ultima;
        if ($ultima && Carbon::parse($ultima)->gt(Carbon::now()->subDays(static::DIAS_BATIDA_RECENTE))) {
            $quando = Carbon::parse($ultima)->format('d/m/Y \à\s H:i');
            abort(422, "Esta ficha bateu no {$relogio->relogioponto} em {$quando}: não sai do relógio.");
        }
        try {
            return RelogioPontoService::driver($relogio)->excluirColaborador($pis);
        } catch (\Exception $e) {
            abort(422, "{$relogio->relogioponto}: {$e->getMessage()}");
        }
    }

    /** A pessoa, o PIS e a Referência de quem vai ao relógio; recusa o que falta. */
    private static function paraRelogio(Colaborador $colaborador): array
    {
        $pessoa = $colaborador->Pessoa;
        if ($colaborador->rescisao && Carbon::parse($colaborador->rescisao)->lt(Carbon::today())) {
            abort(422, "{$pessoa->pessoa}: colaborador com rescisão não vai para o relógio.");
        }
        $pis = static::numero($pessoa->pispasep);
        if ($pis === null) {
            abort(422, "{$pessoa->pessoa}: sem PIS no cadastro.");
        }
        $referencia = static::numero($colaborador->numeroponto);
        if ($referencia === null) {
            abort(422, "{$pessoa->pessoa}: sem Número Ponto.");
        }
        return [$pessoa, $pis, $referencia];
    }

    /**
     * Grava no cadastro o PIS e o Número Ponto de um colaborador (a parte da linha que
     * vem do relógio, ou o número padrão). O PIS passa pela mesma conferência do
     * cadastro da pessoa (dígito e repetido). Sem o save() do model: salvar o
     * colaborador sincroniza a agenda do Google, que nada tem com isto.
     */
    public static function gravarCadastro(Colaborador $colaborador, ?string $pis, ?string $numero): void
    {
        $pessoa = $colaborador->Pessoa;
        if ($pis !== null) {
            $pis = preg_replace('/\D/', '', $pis);
            try {
                PessoaService::conferePis($pessoa, $pis);
            } catch (ValidationException $e) {
                abort(422, "{$pessoa->pessoa}: " . collect($e->errors())->flatten()->first());
            }
            DB::update('
                UPDATE tblpessoa
                SET pispasep = :valor, alteracao = now(), codusuarioalteracao = :usuario
                WHERE codpessoa = :codpessoa
            ', ['valor' => $pis, 'usuario' => Auth::id(), 'codpessoa' => $pessoa->codpessoa]);
        }
        if ($numero !== null) {
            $numero = preg_replace('/\D/', '', $numero);
            if ($numero === '' || strlen($numero) > 20) {
                abort(422, "{$pessoa->pessoa}: o Número Ponto tem que ter de 1 a 20 números.");
            }
            DB::update('
                UPDATE tblcolaborador
                SET numeroponto = :valor, alteracao = now(), codusuarioalteracao = :usuario
                WHERE codcolaborador = :codcolaborador
            ', ['valor' => $numero, 'usuario' => Auth::id(), 'codcolaborador' => $colaborador->codcolaborador]);
        }
    }
}
