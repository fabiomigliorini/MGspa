<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Rh\MeuPainelService;
use Mg\Rosto\RostoConfirmacaoService;

/**
 * Ciente do espelho do ponto (TASK-312, TASK-316, doc-10). Com o ponto do colaborador
 * fechado, o RH envia o espelho para ele assinar (TASK-379); se o ponto dele reabre, o
 * pedido sem assinatura cai, e depois de fechar de novo o RH envia outro.
 * Assina só o próprio colaborador, no login dele (Minha escala), com a selfie quando
 * tem rosto marcado, como o ciente da escala (TASK-320).
 */
class PontoCienteService
{
    /** O RH envia o espelho para o colaborador assinar, com o ponto dele fechado. */
    public static function enviar(int $codperiodo, int $codcolaborador): void
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        $f = PontoService::fechamentoDoColaborador($p, $codcolaborador);
        abort_unless($f, 422, 'Feche antes o ponto do colaborador.');
        $c = DB::selectOne('SELECT bateponto, rescisao FROM tblcolaborador WHERE codcolaborador = :cod',
            ['cod' => $codcolaborador]);
        abort_unless($c && $c->bateponto, 422, 'O colaborador não bate ponto.');
        abort_if($c->rescisao && $c->rescisao < Carbon::today()->toDateString(), 422,
            'O colaborador já saiu: não tem como assinar pelo sistema.');
        abort_if((bool) static::doPeriodo($codperiodo, $codcolaborador, $f->fechado), 422,
            'O espelho já foi enviado para o colaborador.');
        [$ini, $fim] = PontoService::limites($p);
        DB::table('tblpontociente')->insert([
            'codperiodo' => $codperiodo,
            'codcolaborador' => $codcolaborador,
            'descricao' => 'Espelho do ponto de ' . $ini->format('d/m/Y') . ' a ' . $fim->format('d/m/Y'),
            'codusuariocriacao' => Auth::id(),
            'codusuarioalteracao' => Auth::id(),
        ]);
    }

    /** Na reabertura: cai o pedido sem assinatura; o assinado fica na história. */
    public static function descartarPendentes(int $codperiodo, int $codcolaborador): void
    {
        DB::delete('
            DELETE FROM tblpontociente WHERE codperiodo = :per AND codcolaborador = :col AND assinado IS NULL
        ', ['per' => $codperiodo, 'col' => $codcolaborador]);
    }

    /**
     * O pedido do colaborador no período, assinado ou não, enviado depois do fechamento
     * que vale ($fechado): o assinado antes de reabrir é de outro espelho.
     */
    public static function doPeriodo(int $codperiodo, int $codcolaborador, string $fechado): ?object
    {
        $c = DB::selectOne('
            SELECT c.codpontociente, c.assinado, c.assinatura, c.semrosto, r.confirmado AS rostoconfirmado
            FROM tblpontociente c
            LEFT JOIN tblrostoconfirmacao r ON r.codrostoconfirmacao = c.codrostoconfirmacao
            WHERE c.codperiodo = :per AND c.codcolaborador = :col AND c.criacao >= :fechado
            ORDER BY c.codpontociente DESC
            LIMIT 1
        ', ['per' => $codperiodo, 'col' => $codcolaborador, 'fechado' => $fechado]);
        if ($c) {
            // "Confirmado pelo rosto em ..." ou "Sem selfie: sem rosto marcado" (TASK-320)
            $c->rosto = RostoConfirmacaoService::textoCiente($c->rostoconfirmado, (bool) $c->semrosto);
        }
        return $c;
    }

    /** Os cientes que o colaborador ainda não assinou (reabrir o ponto dele os apaga). */
    public static function pendentes(int $codcolaborador): array
    {
        $linhas = DB::select('
            SELECT c.codpontociente, c.descricao, c.criacao, c.codperiodo
            FROM tblpontociente c
            JOIN tblperiodo p ON p.codperiodo = c.codperiodo
            WHERE c.codcolaborador = :col AND c.assinado IS NULL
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
        if (!PontoService::fechamentoDoColaborador($p, (int) $ciente->codcolaborador)) {
            throw new \Exception('O seu ponto foi reaberto. O RH envia o espelho de novo quando fechar.');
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
