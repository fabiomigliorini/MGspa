<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Rh\MeuPainelService;
use Mg\Rosto\RostoConfirmacaoService;

/**
 * Ciente do espelho do ponto (TASK-312, TASK-316, doc-10). Quando o ponto do período
 * fecha, cada um que bate ponto e não saiu antes recebe o pedido; se o período
 * reabre, o pedido que ninguém assinou cai, e o próximo fechamento pede outro.
 * Assina só o próprio colaborador, no login dele (Minha escala), com a selfie quando
 * tem rosto marcado, como o ciente da escala (TASK-320).
 */
class PontoCienteService
{
    /** No fechamento do período: um pedido para cada colaborador. */
    public static function pedir(object $p, array $codcolaboradores): void
    {
        [$ini, $fim] = PontoService::limites($p);
        $descricao = 'Espelho do ponto de ' . $ini->format('d/m/Y') . ' a ' . $fim->format('d/m/Y');
        $linhas = array_map(fn($cod) => [
            'codperiodo' => $p->codperiodo,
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
    public static function descartarPendentes(int $codperiodo): void
    {
        DB::delete('DELETE FROM tblpontociente WHERE codperiodo = :cod AND assinado IS NULL', [
            'cod' => $codperiodo,
        ]);
    }

    /** O último pedido do período para o colaborador, assinado ou não. */
    public static function doPeriodo(int $codperiodo, int $codcolaborador): ?object
    {
        $c = DB::selectOne('
            SELECT c.codpontociente, c.assinado, c.assinatura, c.semrosto, r.confirmado AS rostoconfirmado
            FROM tblpontociente c
            LEFT JOIN tblrostoconfirmacao r ON r.codrostoconfirmacao = c.codrostoconfirmacao
            WHERE c.codperiodo = :per AND c.codcolaborador = :col
            ORDER BY c.codpontociente DESC
            LIMIT 1
        ', ['per' => $codperiodo, 'col' => $codcolaborador]);
        if ($c) {
            // "Confirmado pelo rosto em ..." ou "Sem selfie: sem rosto marcado" (TASK-320)
            $c->rosto = RostoConfirmacaoService::textoCiente($c->rostoconfirmado, (bool) $c->semrosto);
        }
        return $c;
    }

    /** Os cientes que o colaborador ainda não assinou, dos períodos fechados. */
    public static function pendentes(int $codcolaborador): array
    {
        $linhas = DB::select('
            SELECT c.codpontociente, c.descricao, c.criacao, c.codperiodo
            FROM tblpontociente c
            JOIN tblperiodo p ON p.codperiodo = c.codperiodo
            WHERE c.codcolaborador = :col AND c.assinado IS NULL AND p.pontofechado IS NOT NULL
            ORDER BY p.periodoinicial
        ', ['col' => $codcolaborador]);
        return array_map(fn($l) => [
            'codpontociente' => (int) $l->codpontociente,
            'descricao' => $l->descricao,
            'criacao' => $l->criacao,
            'codperiodo' => (int) $l->codperiodo,
        ], $linhas);
    }

    /** O ciente para a janela de assinatura. */
    public static function detalhe(PontoCiente $ciente): array
    {
        static::autorizaAcesso($ciente);
        $col = $ciente->Colaborador()->with('Pessoa:codpessoa,pessoa')->first();
        return [
            'codpontociente' => (int) $ciente->codpontociente,
            'codcolaborador' => (int) $ciente->codcolaborador,
            'nome' => $col->Pessoa->pessoa ?? null,
            'descricao' => $ciente->descricao,
            'codperiodo' => (int) $ciente->codperiodo,
            'assinado' => $ciente->assinado ? $ciente->assinado->format('Y-m-d H:i:s') : null,
            'assinatura' => $ciente->assinatura,
            'rosto' => RostoConfirmacaoService::textoCiente(
                $ciente->RostoConfirmacao?->confirmado?->format('Y-m-d H:i:s'),
                (bool) $ciente->semrosto
            ),
            // só o próprio colaborador assina, no login dele
            'podeassinar' => !$ciente->assinado && static::proprio($ciente),
        ];
    }

    public static function assinar(PontoCiente $ciente, string $assinatura, ?string $aparelho, ?string $ip): PontoCiente
    {
        abort_unless(static::proprio($ciente), 403, 'Só o próprio colaborador assina o ciente, entrando com o usuário dele.');
        if ($ciente->assinado) {
            throw new \Exception('Este ciente já foi assinado.');
        }
        $p = PontoService::periodo((int) $ciente->codperiodo);
        if (!$p->pontofechado) {
            throw new \Exception('O ponto do período foi reaberto. O ciente sai de novo quando o RH fechar.');
        }
        if (!str_starts_with(trim($assinatura), '<svg') || strlen($assinatura) < 80) {
            throw new \Exception('Assine no quadro antes de confirmar.');
        }
        // quem tem rosto marcado não assina sem a selfie (TASK-320)
        $rosto = RostoConfirmacaoService::exigir();
        $ciente->assinatura = $assinatura;
        $ciente->assinado = Carbon::now();
        $ciente->aparelho = $aparelho ? mb_substr($aparelho, 0, 500) : null;
        $ciente->ip = $ip;
        $ciente->codusuarioassinatura = Auth::user()->codusuario ?? null;
        $ciente->codrostoconfirmacao = $rosto['codrostoconfirmacao'];
        $ciente->semrosto = $rosto['semrosto'];
        $ciente->save();
        return $ciente->fresh();
    }

    /** O usuário logado é o colaborador do ciente (a mesma pessoa). */
    private static function proprio(PontoCiente $ciente): bool
    {
        $codpessoa = Auth::user()->codpessoa ?? null;
        return $codpessoa && (int) $ciente->Colaborador?->codpessoa === (int) $codpessoa;
    }

    /** Ver: o próprio colaborador, ou o gerente e o RH de quem ele é. */
    public static function autorizaAcesso(PontoCiente $ciente): void
    {
        $meu = MeuPainelService::resolverColaborador();
        if ($meu && (int) $meu->codcolaborador === (int) $ciente->codcolaborador) {
            return;
        }
        PontoService::autorizaAjustar((int) $ciente->codcolaborador);
    }
}
