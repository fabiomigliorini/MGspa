<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Escala\EscalaService as E;
use Mpdf\Mpdf;

/**
 * Comprovante de Registro de Ponto do Trabalhador da batida do aparelho (TASK-313,
 * Portaria 671 arts. 79 e 80): um PDF por batida, assinado em PAdES com o A1 da FDF.
 * Fica no Meu Painel do colaborador (as dos últimos dias, sem pedir a ninguém) e vai
 * por e-mail na hora da batida.
 */
class PontoComprovanteService
{
    /** Quantos dias o Meu Painel lista (a portaria pede no mínimo as últimas 48 horas). */
    const DIAS_MEU_PAINEL = 40;

    /** Os dados do comprovante, do ARP (NSR, CPF e hash como foram gravados). */
    public static function dados(int $codbatida): object
    {
        $b = DB::selectOne("
            SELECT b.codbatida, b.batida, b.nsr, b.codfilial, d.codcolaborador, b.semelhanca,
                c.codpessoa, p.pessoa, " . DispositivoPerfil::SQL_NOME . " AS aparelho,
                substr(r.linha, 35, 12) AS cpf, substr(r.linha, 74, 64) AS hash
            FROM tblbatida b
            JOIN tblpontodia d ON d.codpontodia = b.codpontodia
            JOIN tblcolaborador c ON c.codcolaborador = d.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            JOIN tblpontoregistro r ON r.codfilial = b.codfilial AND r.nsr = b.nsr AND r.tipo = 7
            " . DispositivoPerfil::sqlJoin('b.coddispositivoperfil') . "
            WHERE b.codbatida = :cod AND b.origem = 'P'
        ", ['cod' => $codbatida]);
        abort_unless($b, 404, 'Comprovante não encontrado.');
        return $b;
    }

    /** O dono da batida (pelo Meu Painel) ou o RH. */
    public static function autoriza(object $b): void
    {
        $codpessoa = Auth::user()->codpessoa ?? null;
        abort_unless(($codpessoa && (int) $codpessoa === (int) $b->codpessoa) || E::ehRh(), 403,
            'Só o colaborador da batida ou o RH veem o comprovante.');
    }

    /** O PDF assinado. */
    public static function pdf(int $codbatida): string
    {
        $b = static::dados($codbatida);
        $emp = PontoRepService::empregador((int) $b->codfilial);
        $cpf = substr($b->cpf, -11);

        $tempDir = storage_path('app/mpdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A5',
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'default_font' => 'dejavusanscondensed',
            'tempDir' => $tempDir,
        ]);
        $mpdf->SetTitle('Comprovante de Registro de Ponto do Trabalhador');
        $mpdf->WriteHTML(view('ponto.comprovante', [
            'b' => $b,
            'emp' => $emp,
            'cpf' => $cpf,
            'batida' => Carbon::parse($b->batida),
            'inpi' => PontoRepService::inpi(),
        ])->render());
        return PontoAssinaturaService::pades($mpdf->Output('', 'S'), 'Comprovante de Registro de Ponto do Trabalhador');
    }

    /** As batidas do aparelho do próprio colaborador nos últimos dias, a mais nova primeiro. */
    public static function meus(): array
    {
        $codpessoa = Auth::user()->codpessoa ?? null;
        abort_unless($codpessoa, 404, 'Seu usuário não está ligado a uma pessoa.');
        $regs = DB::select('
            SELECT b.codbatida, b.batida, b.nsr, ' . DispositivoPerfil::SQL_NOME . ' AS aparelho, b.semelhanca
            FROM tblbatida b
            JOIN tblpontodia d ON d.codpontodia = b.codpontodia
            JOIN tblcolaborador c ON c.codcolaborador = d.codcolaborador
            ' . DispositivoPerfil::sqlJoin('b.coddispositivoperfil') . '
            WHERE b.origem = \'P\' AND c.codpessoa = :p AND b.batida >= :desde
            ORDER BY b.batida DESC, b.codbatida DESC
        ', ['p' => $codpessoa, 'desde' => Carbon::today()->subDays(static::DIAS_MEU_PAINEL)]);
        return array_map(fn($r) => [
            'codbatida' => (int) $r->codbatida,
            'batida' => $r->batida,
            'nsr' => (int) $r->nsr,
            'aparelho' => $r->aparelho,
            'comsenha' => $r->semelhanca === null,
        ], $regs);
    }
}
