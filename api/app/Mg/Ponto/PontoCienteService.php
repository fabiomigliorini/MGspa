<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Rh\MeuPainelService;

/**
 * Ciente do espelho do ponto (TASK-312, doc-10). Quando o mês fecha, cada um que bate
 * ponto recebe o pedido; se o mês reabre, o pedido que ninguém assinou cai, e o
 * próximo fechamento pede outro. Assina o próprio colaborador (Minha escala) ou ele
 * no celular do gerente, como o ciente da escala.
 */
class PontoCienteService
{
    /** No fechamento do mês: um pedido para cada colaborador. */
    public static function pedir(object $pm, array $codcolaboradores): void
    {
        $descricao = 'Espelho do ponto de ' . Carbon::parse($pm->inicio)->format('d/m/Y')
            . ' a ' . Carbon::parse($pm->fim)->format('d/m/Y');
        $linhas = array_map(fn($cod) => [
            'codpontomes' => $pm->codpontomes,
            'codcolaborador' => (int) $cod,
            'descricao' => $descricao,
            'codusuariocriacao' => Auth::id(),
            'codusuarioalteracao' => Auth::id(),
        ], $codcolaboradores);
        foreach (array_chunk($linhas, 500) as $lote) {
            DB::table('tblpontociente')->insert($lote);
        }
    }

    /** Na reabertura: cai o pedido sem assinatura; o assinado fica na história. */
    public static function descartarPendentes(int $codpontomes): void
    {
        DB::delete('DELETE FROM tblpontociente WHERE codpontomes = :cod AND assinado IS NULL', [
            'cod' => $codpontomes,
        ]);
    }

    /** O último pedido do mês para o colaborador, assinado ou não. */
    public static function doMes(int $codpontomes, int $codcolaborador): ?object
    {
        return DB::selectOne('
            SELECT codpontociente, assinado, assinatura
            FROM tblpontociente
            WHERE codpontomes = :mes AND codcolaborador = :col
            ORDER BY codpontociente DESC
            LIMIT 1
        ', ['mes' => $codpontomes, 'col' => $codcolaborador]);
    }

    /** Os cientes que o colaborador ainda não assinou, dos meses fechados. */
    public static function pendentes(int $codcolaborador): array
    {
        $linhas = DB::select('
            SELECT c.codpontociente, c.descricao, c.criacao, m.inicio, m.fim
            FROM tblpontociente c
            JOIN tblpontomes m ON m.codpontomes = c.codpontomes
            WHERE c.codcolaborador = :col AND c.assinado IS NULL AND m.fechado IS NOT NULL
            ORDER BY m.inicio
        ', ['col' => $codcolaborador]);
        return array_map(fn($l) => [
            'codpontociente' => (int) $l->codpontociente,
            'descricao' => $l->descricao,
            'criacao' => $l->criacao,
            'ano' => substr($l->fim, 0, 4),
            'mes' => substr($l->fim, 5, 2),
        ], $linhas);
    }

    /** O ciente para a janela de assinatura. */
    public static function detalhe(PontoCiente $ciente): array
    {
        static::autorizaAcesso($ciente);
        $pm = DB::selectOne('SELECT inicio, fim FROM tblpontomes WHERE codpontomes = :cod', [
            'cod' => $ciente->codpontomes,
        ]);
        $col = $ciente->Colaborador()->with('Pessoa:codpessoa,pessoa')->first();
        return [
            'codpontociente' => (int) $ciente->codpontociente,
            'codcolaborador' => (int) $ciente->codcolaborador,
            'nome' => $col->Pessoa->pessoa ?? null,
            'descricao' => $ciente->descricao,
            'ano' => substr($pm->fim, 0, 4),
            'mes' => substr($pm->fim, 5, 2),
            'assinado' => $ciente->assinado ? $ciente->assinado->format('Y-m-d H:i:s') : null,
            'assinatura' => $ciente->assinatura,
        ];
    }

    public static function assinar(PontoCiente $ciente, string $assinatura, ?string $aparelho, ?string $ip): PontoCiente
    {
        static::autorizaAcesso($ciente);
        if ($ciente->assinado) {
            throw new \Exception('Este ciente já foi assinado.');
        }
        $fechado = DB::selectOne('SELECT fechado FROM tblpontomes WHERE codpontomes = :cod', [
            'cod' => $ciente->codpontomes,
        ]);
        if (!$fechado || !$fechado->fechado) {
            throw new \Exception('O mês foi reaberto. O ciente sai de novo quando o RH fechar.');
        }
        if (!str_starts_with(trim($assinatura), '<svg') || strlen($assinatura) < 80) {
            throw new \Exception('Assine no quadro antes de confirmar.');
        }
        $ciente->assinatura = $assinatura;
        $ciente->assinado = Carbon::now();
        $ciente->aparelho = $aparelho ? mb_substr($aparelho, 0, 500) : null;
        $ciente->ip = $ip;
        $ciente->codusuarioassinatura = Auth::user()->codusuario ?? null;
        $ciente->save();
        return $ciente->fresh();
    }

    /** O próprio colaborador, ou o gerente e o RH de quem ele é. */
    public static function autorizaAcesso(PontoCiente $ciente): void
    {
        $meu = MeuPainelService::resolverColaborador();
        if ($meu && (int) $meu->codcolaborador === (int) $ciente->codcolaborador) {
            return;
        }
        PontoService::autorizaAjustar((int) $ciente->codcolaborador);
    }
}
