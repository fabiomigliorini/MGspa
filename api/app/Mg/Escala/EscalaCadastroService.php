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
        return static::horario($codcolaborador);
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

    public static function abrir(int $codunidadenegocio, string $data, ?string $observacao): EscalaAbertura
    {
        E::autorizaEditar($codunidadenegocio);
        $dow = Carbon::parse($data)->dayOfWeekIso;
        if ($dow < 6) {
            throw new \Exception('Abertura especial é de sábado ou domingo.');
        }
        $abertura = EscalaAbertura::firstOrNew([
            'codunidadenegocio' => $codunidadenegocio,
            'data' => Carbon::parse($data)->toDateString(),
        ]);
        $abertura->observacao = $observacao;
        $abertura->save();
        return $abertura->fresh();
    }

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
