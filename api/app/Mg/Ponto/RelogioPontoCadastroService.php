<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mg\Colaborador\Colaborador;
use Mg\Pessoa\PessoaService;

/**
 * O cadastro dos colaboradores nos relógios da rede (TASK-358), no lugar do Secullum:
 * a janela Sincronizar da tela Relógios de Ponto. Cruza a lista de cada relógio com os
 * colaboradores ativos e diz, numa linha por pessoa, tudo o que falta fazer:
 * - trazer do relógio para o cadastro o PIS (pela Referência) e o Número Ponto (pelo
 *   PIS), que é o número do Secullum;
 * - gravar o Número Ponto padrão de quem não está em relógio nenhum;
 * - mandar ao relógio quem é ativo, bate ponto e não está nele, só aos relógios em que
 *   ele bate (TASK-359); quem bate ponto e não tem relógio aparece com o motivo.
 * Ninguém sai do relógio: o SuperFácil não tem inativar, e o Excluir dele vai pela
 * posição na lista, que muda. Ele também não troca o PIS de uma ficha.
 */
class RelogioPontoCadastroService
{
    /** O Número Ponto padrão é o código do colaborador com este tanto de dígitos. */
    const DIGITOS_PADRAO = 8;

    public static function numeroPadrao(int $codcolaborador): string
    {
        return str_pad((string) $codcolaborador, static::DIGITOS_PADRAO, '0', STR_PAD_LEFT);
    }

    /** Os relógios ativos que conversam pela rede: os que recebem o colaborador. */
    public static function relogios()
    {
        return RelogioPonto::whereNull('inativo')
            ->whereNotIn('modelo', RelogioPontoService::POR_ARQUIVO)
            ->orderBy('relogioponto')
            ->get();
    }

    /** Só os dígitos, sem os zeros da frente; null se não sobrou nada. */
    private static function numero($valor): ?string
    {
        $n = ltrim(preg_replace('/\D/', '', (string) $valor), '0');
        return $n === '' ? null : $n;
    }

    /**
     * Os colaboradores ativos hoje (sem rescisão, ou com rescisão de hoje em diante),
     * um por pessoa: o contrato mais novo.
     */
    private static function ativos(): array
    {
        return DB::select('
            SELECT DISTINCT ON (c.codpessoa)
                c.codcolaborador, c.codpessoa, c.numeroponto, c.bateponto, c.rescisao,
                p.pessoa, p.pispasep, f.filial
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            JOIN tblfilial f ON f.codfilial = c.codfilial
            WHERE c.rescisao IS NULL OR c.rescisao >= current_date
            ORDER BY c.codpessoa, c.contratacao DESC, c.codcolaborador DESC
        ');
    }

    /**
     * O que falta fazer, uma linha por pessoa, e a situação de cada relógio. Cada linha:
     * - pis: trazer o PIS do relógio (valor, nome no relógio, relógios), ou null;
     * - trocar: trocar no relógio o PIS da ficha pelo do cadastro (de, para, se o do
     *   relógio é válido, relógios), ou null; com pis junto, o RH escolhe um dos dois;
     * - numero: o Número Ponto a gravar (valor escolhido, opções e se é o padrão), ou null;
     * - incluir: os relógios para onde ela vai;
     * - avisos: o que impede uma parte (Referência de outra pessoa, PIS diferente);
     * - motivo: por que nada pode ser feito (a tela mostra desabilitada).
     * Relógio que não respondeu fica de fora, e com ele o Número Ponto padrão: a pessoa
     * pode estar nele.
     */
    public static function sincronizacao(): array
    {
        $listas = [];
        $relogios = [];
        foreach (static::relogios() as $relogio) {
            $situacao = ['codrelogioponto' => $relogio->codrelogioponto, 'relogioponto' => $relogio->relogioponto];
            try {
                $lista = RelogioPontoService::driver($relogio)->colaboradores();
            } catch (\Exception $e) {
                $relogios[] = $situacao + ['erro' => $e->getMessage()];
                continue;
            }
            $porReferencia = [];
            foreach ($lista as $pis => $e) {
                $porReferencia[$e['referencia']] = ['pis' => (string) $pis, 'nome' => $e['nome']];
            }
            $listas[$relogio->codrelogioponto] = ['relogio' => $relogio, 'pis' => $lista, 'referencia' => $porReferencia];
            $relogios[] = $situacao + ['cadastrados' => count($lista), 'incluir' => 0, 'trocar' => 0];
        }
        $falhou = count($listas) < count($relogios);

        // os relógios em que cada um bate (TASK-359)
        $meus = [];
        foreach (DB::select('SELECT codcolaborador, codrelogioponto FROM tblcolaboradorrelogioponto') as $cr) {
            $meus[$cr->codcolaborador][] = (int) $cr->codrelogioponto;
        }

        $itens = [];
        foreach (static::ativos() as $c) {
            $item = static::linha($c, $listas, $falhou, $meus[$c->codcolaborador] ?? []);
            if ($item) {
                $itens[] = $item;
            }
        }

        foreach ($relogios as &$r) {
            foreach ($itens as $item) {
                if (in_array($r['codrelogioponto'], array_column($item['incluir'], 'codrelogioponto'))) {
                    $r['incluir']++;
                }
                // PIS diferente: o RH ainda pode escolher o do relógio, mas é pendência dele
                if ($item['trocar'] && in_array($r['codrelogioponto'], array_column($item['trocar']['relogios'], 'codrelogioponto'))) {
                    $r['trocar']++;
                }
            }
        }
        unset($r);

        // primeiro o que se pode fazer, depois o desabilitado; cada grupo pelo nome
        usort($itens, fn($a, $b) => [(bool) $a['motivo'], mb_strtolower($a['pessoa'])]
            <=> [(bool) $b['motivo'], mb_strtolower($b['pessoa'])]);

        return ['relogios' => $relogios, 'itens' => $itens];
    }

    /**
     * A linha de uma pessoa, ou null se não falta nada. O PIS e o Número Ponto se
     * procuram em todos os relógios; trocar o PIS e mandar, só nos relógios dela.
     */
    private static function linha(object $c, array $listas, bool $falhou, array $meus): ?array
    {
        // sem relógio, não há o que fazer nos relógios; quem está saindo nem aparece
        if (!$meus) {
            return $c->bateponto && !$c->rescisao
                ? static::item($c, ['motivo' => 'Sem relógio no cadastro'])
                : null;
        }
        $minhas = array_intersect_key($listas, array_flip($meus));

        $pis = static::numero($c->pispasep);
        $numero = static::numero($c->numeroponto);
        $pisRelogio = null;
        $numeroNovo = null;
        $avisos = [];
        $decidir = false;
        $trocar = null;

        // PIS vazio ou diferente: pela Referência, o PIS que o relógio tem. Se o do
        // cadastro é válido, ele pode trocar o do relógio: o RH escolhe qual está certo.
        if ($numero !== null && ($pis === null || !static::emAlgum($listas, $pis))) {
            $achados = [];
            foreach ($listas as $l) {
                if (isset($l['referencia'][$numero])) {
                    $a = $l['referencia'][$numero];
                    $achados[$a['pis']]['nome'] = $a['nome'];
                    $achados[$a['pis']]['relogios'][] = [
                        'codrelogioponto' => $l['relogio']->codrelogioponto,
                        'relogioponto' => $l['relogio']->relogioponto,
                    ];
                }
            }
            if (count($achados) === 1) {
                $valor = (string) array_key_first($achados);
                $nomes = array_column($achados[$valor]['relogios'], 'relogioponto');
                $valido = pisValido(str_pad($valor, 11, '0', STR_PAD_LEFT));
                $nos = array_values(array_filter(
                    $achados[$valor]['relogios'],
                    fn($r) => in_array($r['codrelogioponto'], $meus)
                ));
                if ($pis !== null && pisValido(str_pad($pis, 11, '0', STR_PAD_LEFT)) && $nos) {
                    $trocar = [
                        'de' => $valor,
                        'para' => $pis,
                        'valido' => $valido,
                        'relogios' => $nos,
                    ];
                    $decidir = true;
                }
                if ($valido) {
                    $pisRelogio = ['valor' => $valor, 'nome' => $achados[$valor]['nome'], 'relogios' => $nomes];
                    if ($pis !== null) {
                        $decidir = true;
                        if (!$trocar) {
                            $avisos[] = 'O PIS do cadastro é outro: confira qual está certo';
                        }
                    }
                } elseif (!$trocar) {
                    $avisos[] = "No relógio com o PIS {$valor}, que é inválido (" . implode(', ', $nomes) . '): corrija no relógio';
                }
            } elseif (count($achados) > 1) {
                $avisos[] = 'A Referência está com PIS diferentes nos relógios: confira no relógio';
            }
        }
        $pisFinal = $pisRelogio['valor'] ?? $pis;

        // Número Ponto: pelo PIS, a Referência do relógio; fora de todos, o padrão
        if ($pisFinal !== null) {
            $referencias = [];
            foreach ($listas as $l) {
                if (isset($l['pis'][$pisFinal])) {
                    $ref = (string) $l['pis'][$pisFinal]['referencia'];
                    $referencias[$ref][] = $l['relogio']->relogioponto;
                }
            }
            if ($referencias && ($numero === null || !isset($referencias[$numero]))) {
                $opcoes = [];
                foreach ($referencias as $ref => $rels) {
                    $opcoes[] = ['valor' => (string) $ref, 'relogios' => $rels];
                }
                $unica = count($opcoes) === 1;
                $numeroNovo = [
                    'valor' => $unica ? $opcoes[0]['valor'] : null,
                    'opcoes' => $opcoes,
                    'padrao' => false,
                ];
                if (!$unica || $numero !== null) {
                    $decidir = true;
                }
            } elseif (!$referencias && $numero === null && !$falhou) {
                $padrao = static::numeroPadrao($c->codcolaborador);
                $numeroNovo = ['valor' => $padrao, 'opcoes' => [['valor' => $padrao, 'relogios' => []]], 'padrao' => true];
            }
        }
        $numeroFinal = static::numero($numeroNovo['valor'] ?? $c->numeroponto);

        // Mandar a quem bate ponto e não está no relógio. PIS diferente fica parado até
        // o RH decidir: com a Referência dele, o relógio recusa. Depois da troca, o
        // relógio que ainda faltar aparece na volta da sincronização.
        $incluir = [];
        if ($c->bateponto && $pisFinal !== null && $numeroFinal !== null && !($pisRelogio && $decidir) && !$trocar) {
            foreach ($minhas as $l) {
                if (isset($l['pis'][$pisFinal])) {
                    continue;
                }
                $nome = $l['relogio']->relogioponto;
                if (isset($l['referencia'][$numeroFinal])) {
                    $avisos[] = "No {$nome}, a Referência {$numeroFinal} já é de {$l['referencia'][$numeroFinal]['nome']}";
                    continue;
                }
                $incluir[] = ['codrelogioponto' => $l['relogio']->codrelogioponto, 'relogioponto' => $nome];
            }
        }

        $motivo = null;
        if (!$pisRelogio && !$numeroNovo && !$incluir && !$trocar) {
            if ($avisos) {
                $motivo = implode('; ', $avisos);
                $avisos = [];
            } elseif ($pis === null && $c->bateponto) {
                $motivo = 'Sem PIS no cadastro';
            } else {
                return null;
            }
        }

        return static::item($c, [
            'pis' => $pisRelogio,
            'trocar' => $trocar,
            'numero' => $numeroNovo,
            'incluir' => $incluir,
            'avisos' => $avisos,
            'motivo' => $motivo,
        ]);
    }

    private static function item(object $c, array $dados): array
    {
        return $dados + [
            'codcolaborador' => $c->codcolaborador,
            'codpessoa' => $c->codpessoa,
            'pessoa' => $c->pessoa,
            'filial' => $c->filial,
            'pispasep' => $c->pispasep,
            'numeroponto' => $c->numeroponto,
            'pis' => null,
            'trocar' => null,
            'numero' => null,
            'incluir' => [],
            'avisos' => [],
            'motivo' => null,
        ];
    }

    private static function emAlgum(array $listas, string $pis): bool
    {
        foreach ($listas as $l) {
            if (isset($l['pis'][$pis])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Manda um colaborador para o relógio: nome, PIS e o Número Ponto como Referência,
     * com a digital habilitada, como o Secullum fazia. A digital se cadastra no relógio.
     */
    public static function incluir(RelogioPonto $relogio, Colaborador $colaborador): array
    {
        [$pessoa, $pis, $referencia] = static::paraRelogio($colaborador);
        try {
            return RelogioPontoService::driver($relogio)->incluirColaborador($pessoa->pessoa, $pis, $referencia);
        } catch (\Exception $e) {
            abort(422, "{$pessoa->pessoa} no {$relogio->relogioponto}: {$e->getMessage()}");
        }
    }

    /**
     * Troca no relógio o PIS da ficha ($pisVelho, o que a sincronização mostrou) pelo
     * PIS do cadastro, com a mesma Referência: o RH corrigiu o PIS no sistema. O
     * relógio exclui a ficha velha e cadastra de novo; a digital se cadastra de novo.
     */
    public static function trocarPis(RelogioPonto $relogio, Colaborador $colaborador, string $pisVelho): array
    {
        [$pessoa, $pis, $referencia] = static::paraRelogio($colaborador);
        if (!pisValido(str_pad($pis, 11, '0', STR_PAD_LEFT))) {
            abort(422, "{$pessoa->pessoa}: o PIS do cadastro é inválido.");
        }
        $pisVelho = static::numero($pisVelho);
        if ($pisVelho === null || $pisVelho === $pis) {
            abort(422, "{$pessoa->pessoa}: o PIS a trocar no relógio tem que ser outro que o do cadastro.");
        }
        try {
            return RelogioPontoService::driver($relogio)->trocarPis($pessoa->pessoa, $pisVelho, $pis, $referencia);
        } catch (\Exception $e) {
            abort(422, "{$pessoa->pessoa} no {$relogio->relogioponto}: {$e->getMessage()}");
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
