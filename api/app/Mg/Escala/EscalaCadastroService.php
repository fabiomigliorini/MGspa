<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Afastamento;
use Mg\Colaborador\Colaborador;
use Mg\Colaborador\ColaboradorHorario;
use Mg\Escala\EscalaService as E;

/**
 * Cadastros que a escala usa (doc-10): horário padrão do colaborador,
 * afastamentos e abertura especial da unidade.
 *
 * Horário padrão e afastamento são do colaborador: o RH altera de qualquer
 * unidade, o gerente das unidades da filial dele.
 */
class EscalaCadastroService
{
    // ------------------------------------------------------------------
    // Horário padrão
    // ------------------------------------------------------------------

    public static function horario(int $codcolaborador): array
    {
        E::autorizaVer();
        return [
            'codcolaborador' => $codcolaborador,
            // {"1": [[ini, fim]], ..., "6": [...]}: de segunda (1) a sábado (6)
            'dias' => E::horariosPadrao([$codcolaborador])[$codcolaborador] ?? E::horarioVazio(),
            'podeeditar' => static::podeEditarColaborador($codcolaborador),
        ];
    }

    /** Troca todos os trechos do padrão pelos informados: $dias = [diasemana => [[ini, fim]]]. */
    public static function salvarHorario(int $codcolaborador, array $dias): array
    {
        static::autorizaColaborador($codcolaborador);
        static::gravarHorario($codcolaborador, $dias);
        return static::horario($codcolaborador);
    }

    private static function gravarHorario(int $codcolaborador, array $dias): void
    {
        ColaboradorHorario::where('codcolaborador', $codcolaborador)->delete();
        foreach (range(1, 6) as $diasemana) {
            foreach (EscalaDiaService::normalizaHorario($dias[$diasemana] ?? []) as $t) {
                (new ColaboradorHorario([
                    'codcolaborador' => $codcolaborador,
                    'diasemana' => $diasemana,
                    'inicio' => $t[0],
                    'fim' => $t[1],
                ]))->save();
            }
        }
    }

    /**
     * A tela dos horários padrão: cada unidade (uma aba) com os setores e os colaboradores de hoje,
     * cada um com o horário padrão dos seis dias; a tela escolhe o dia da semana.
     */
    public static function horarios(): array
    {
        E::autorizaVer();
        $hoje = Carbon::today();
        $porUnidade = [];
        foreach (E::colaboradores($hoje, $hoje) as $c) {
            $s = &$porUnidade[$c->codunidadenegocio][$c->codsetor];
            $s['setor'] = $s['setor'] ?? $c->setor;
            $s['cor'] = $s['cor'] ?? (E::CORES_TIPO_SETOR[$c->codtiposetor] ?? 'grey-6');
            $s['pessoas'][] = [
                'codcolaborador' => $c->codcolaborador,
                'codpessoa' => (int) $c->codpessoa,
                'nome' => $c->pessoa,
                'cargo' => $c->cargo,
                'grupo' => $c->grupo,
                'grupodias' => array_values(array_map('intval', $c->grupodias)),
                'dias' => $c->horario,
            ];
            unset($s);
        }
        $padroes = EscalaLojaService::padroes();
        $unidades = [];
        foreach (E::unidades() as $u) {
            $cod = (int) $u->codunidadenegocio;
            if (empty($porUnidade[$cod])) {
                continue;
            }
            $setores = [];
            foreach ($porUnidade[$cod] as $codsetor => $s) {
                $setores[] = ['codsetor' => $codsetor] + $s;
            }
            $unidades[] = [
                'codunidadenegocio' => $cod,
                'descricao' => $u->descricao,
                'abresabado' => (bool) $u->abresabado,
                // o horário padrão da loja: {1: [...], ..., 6: [...]}
                'loja' => $padroes[$cod] ?? E::horarioVazio(),
                'podeeditar' => E::podeEditar($cod),
                'setores' => $setores,
            ];
        }
        return ['unidades' => $unidades];
    }

    /**
     * Os colegas da unidade do colaborador (a do setor de hoje), com o horário padrão de cada um:
     * para quem copiar o horário dele.
     */
    public static function colegasHorario(int $codcolaborador): array
    {
        static::autorizaColaborador($codcolaborador);
        $hoje = Carbon::today();
        $col = collect(E::colaboradores($hoje, $hoje))->firstWhere('codcolaborador', $codcolaborador);
        if (!$col) {
            return ['nome' => null, 'colegas' => []];
        }
        $colegas = [];
        foreach (E::colaboradores($hoje, $hoje, $col->codunidadenegocio) as $c) {
            if ($c->codcolaborador === $codcolaborador) {
                continue;
            }
            $colegas[] = [
                'codcolaborador' => $c->codcolaborador,
                'nome' => $c->pessoa,
                'cargo' => $c->cargo,
                'codsetor' => $c->codsetor,
                'setor' => $c->setor,
                'dias' => $c->horario,
            ];
        }
        return ['nome' => $col->pessoa, 'colegas' => $colegas];
    }

    /** Troca o horário padrão de cada um de $codcolaboradores pelo do colaborador. */
    public static function copiarHorario(int $codcolaborador, array $codcolaboradores): int
    {
        static::autorizaColaborador($codcolaborador);
        $dias = E::horariosPadrao([$codcolaborador])[$codcolaborador] ?? E::horarioVazio();
        $para = array_values(array_diff(array_unique(array_map('intval', $codcolaboradores)), [$codcolaborador]));
        foreach ($para as $cod) {
            static::autorizaColaborador($cod);
            static::gravarHorario($cod, $dias);
        }
        return count($para);
    }

    // ------------------------------------------------------------------
    // Afastamentos
    // ------------------------------------------------------------------

    public static function afastamentos(int $codcolaborador): array
    {
        E::autorizaVer();
        return Afastamento::where('codcolaborador', $codcolaborador)->orderByDesc('inicio')->get()->all();
    }

    public static function salvarAfastamento(?Afastamento $afastamento, array $dados): Afastamento
    {
        $cod = (int) ($dados['codcolaborador'] ?? $afastamento->codcolaborador);
        static::autorizaColaborador($cod);
        if ($dados['fim'] < $dados['inicio']) {
            throw new \Exception('O fim do afastamento vem antes do início.');
        }
        $afastamento = $afastamento ?: new Afastamento(['codcolaborador' => $cod]);
        $afastamento->fill([
            'inicio' => $dados['inicio'],
            'fim' => $dados['fim'],
            'motivo' => trim($dados['motivo']),
            'observacoes' => $dados['observacoes'] ?? null,
        ]);
        $afastamento->save();
        return $afastamento->fresh();
    }

    public static function excluirAfastamento(Afastamento $afastamento): void
    {
        static::autorizaColaborador((int) $afastamento->codcolaborador);
        $afastamento->delete();
    }

    // ------------------------------------------------------------------
    // Abertura especial
    // ------------------------------------------------------------------

    /**
     * Grava o horário da loja na data, no lugar do padrão (volta às aulas, Natal até mais tarde); no
     * sábado de quem não abre todo sábado e no domingo, isso abre a loja.
     */
    public static function abrir(int $codunidadenegocio, string $data, array $horario, ?string $observacao): EscalaAbertura
    {
        E::autorizaEditar($codunidadenegocio);
        $trechos = EscalaDiaService::normalizaHorario($horario);
        if (empty($trechos)) {
            throw new \Exception('Informe o horário da unidade neste dia.');
        }
        $abertura = EscalaAbertura::firstOrNew([
            'codunidadenegocio' => $codunidadenegocio,
            'data' => Carbon::parse($data)->toDateString(),
        ]);
        $abertura->horario = $trechos;
        $abertura->observacao = $observacao;
        $abertura->save();
        return $abertura->fresh();
    }

    /** Tira o horário da data: volta o padrão; no sábado fechado e no domingo, a loja fecha. */
    public static function fechar(EscalaAbertura $abertura): void
    {
        E::autorizaEditar((int) $abertura->codunidadenegocio);
        $abertura->delete();
    }

    // ------------------------------------------------------------------
    // Permissão no colaborador
    // ------------------------------------------------------------------

    public static function podeEditarColaborador(int $codcolaborador): bool
    {
        if (E::ehRh()) {
            return true;
        }
        $hoje = Carbon::today();
        $col = collect(E::colaboradores($hoje, $hoje))->firstWhere('codcolaborador', $codcolaborador);
        return $col ? E::podeEditar($col->codunidadenegocio) : false;
    }

    public static function autorizaColaborador(int $codcolaborador): void
    {
        if (!Colaborador::find($codcolaborador)) {
            abort(404, 'Colaborador não encontrado.');
        }
        if (!static::podeEditarColaborador($codcolaborador)) {
            abort(403, 'Você só altera colaboradores das unidades da sua filial.');
        }
    }
}
