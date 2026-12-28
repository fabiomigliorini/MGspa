<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Colaborador;
use Mg\Documento\Documento;
use Mg\Documento\DocumentoIntegracaoService;
use Mg\Documento\DocumentoService;
use Mg\Rosto\RostoConfirmacaoService;

/**
 * O colaborador assina o espelho do ponto (TASK-312, TASK-379, TASK-341). Com o ponto dele
 * fechado, o RH envia: o PDF do espelho vira um documento do módulo Documentos (integracao
 * espelho-ponto, com o codperiodo e o codcolaborador), que ele assina no celular pelo link ou
 * pelo QR code, sem login, ou por "Meus documentos". Se o ponto reabre, o documento sem
 * assinatura é cancelado, e depois de fechar de novo o RH envia outro.
 */
class PontoCienteService
{
    /** O RH envia o espelho para o colaborador assinar, com o ponto dele fechado. */
    public static function enviar(int $codperiodo, int $codcolaborador): Documento
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        $f = PontoService::fechamentoDoColaborador($p, $codcolaborador);
        abort_unless($f, 422, 'Feche antes o ponto do colaborador.');
        $c = Colaborador::findOrFail($codcolaborador);
        abort_unless($c->bateponto, 422, 'O colaborador não bate ponto.');
        abort_if($c->rescisao && Carbon::parse($c->rescisao)->lt(Carbon::today()), 422,
            'O colaborador já saiu: não tem como assinar pelo sistema.');
        abort_if((bool) static::doPeriodo($codperiodo, $codcolaborador, $f->fechado), 422,
            'O espelho já foi enviado para o colaborador.');
        [$ini, $fim] = PontoService::limites($p);
        return DocumentoService::emitirPdf([
            'codfilial' => (int) $c->codfilial,
            'titulo' => 'Espelho do ponto de ' . $ini->format('d/m/Y') . ' a ' . $fim->format('d/m/Y'),
            'integracao' => DocumentoIntegracaoService::ESPELHO_PONTO,
            'codcolaborador' => $codcolaborador,
            'codperiodo' => $codperiodo,
        ], (int) $c->codpessoa, PontoEspelhoService::pdf([
            PontoVisaoService::colaborador($codperiodo, $codcolaborador, false),
        ]));
    }

    /** Na reabertura: cancela o documento sem assinatura; o assinado fica na história. */
    public static function descartarPendentes(int $codperiodo, int $codcolaborador): void
    {
        $documentos = Documento::where('codperiodo', $codperiodo)
            ->where('codcolaborador', $codcolaborador)
            ->where('integracao', DocumentoIntegracaoService::ESPELHO_PONTO)
            ->whereNull('cancelado')
            ->whereDoesntHave('DocumentoAssinaturaS', fn($q) => $q->whereNotNull('codpessoa')->whereNotNull('assinado'))
            ->lockForUpdate()
            ->get();
        foreach ($documentos as $d) {
            DocumentoService::cancelar($d, 'O ponto foi reaberto para corrigir. O RH envia outro espelho.');
        }
    }

    /**
     * O documento do espelho do colaborador no período, assinado ou não, enviado depois do
     * fechamento que vale ($fechado): o assinado antes de reabrir é de outro espelho.
     */
    public static function doPeriodo(int $codperiodo, int $codcolaborador, string $fechado): ?object
    {
        $c = DB::selectOne('
            SELECT d.coddocumento, a.assinado, a.assinatura, r.confirmado, r.semelhanca
            FROM tbldocumento d
            JOIN tbldocumentoassinatura a ON a.coddocumento = d.coddocumento AND a.codpessoa IS NOT NULL
            LEFT JOIN tblrostoconfirmacao r ON r.codrostoconfirmacao = a.codrostoconfirmacao
            WHERE d.integracao = :integracao AND d.codperiodo = :per AND d.codcolaborador = :col
              AND d.cancelado IS NULL AND d.criacao >= :fechado
            ORDER BY d.coddocumento DESC
            LIMIT 1
        ', ['integracao' => DocumentoIntegracaoService::ESPELHO_PONTO, 'per' => $codperiodo, 'col' => $codcolaborador,
            'fechado' => $fechado]);
        if ($c) {
            // sem rosto no cadastro, a selfie fica guardada mas não tem com o que comparar
            $c->rosto = $c->confirmado && $c->semelhanca === null
                ? 'Selfie em ' . Carbon::parse($c->confirmado)->format('d/m/Y H:i')
                : RostoConfirmacaoService::textoCiente($c->confirmado, false);
        }
        return $c;
    }
}
