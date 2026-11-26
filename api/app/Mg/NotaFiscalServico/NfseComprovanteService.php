<?php

namespace Mg\NotaFiscalServico;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\URL;
use Mg\Impressora\ImpressoraService;

/**
 * Comprovante reduzido da nota de servico para a impressora termica (TASK-292).
 *
 * Nao e' o DANFSe: a NT SE/CGNFS-e 008/2026 (item 2.2.1) so' admite o DANFSe em A4. E' um
 * documento nosso, com o numero, a chave e o QR Code da consulta publica no portal nacional,
 * para o cliente do balcao que nao vai levar uma folha A4.
 */
class NfseComprovanteService
{
    const URL_CONSULTA = 'https://www.nfse.gov.br/ConsultaPublica/?tpc=1&chave=';

    public static function verificar(NotaFiscalServico $nfs): void
    {
        if (!in_array($nfs->status, [NotaFiscalServico::STATUS_AUTORIZADA, NotaFiscalServico::STATUS_CANCELADA])) {
            abort(422, 'Só nota de serviço autorizada tem comprovante.');
        }
    }

    public static function pdf(NotaFiscalServico $nfs): string
    {
        static::verificar($nfs);
        $qrcode = (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'eccLevel' => EccLevel::M,
            'scale' => 4,
            'outputBase64' => true,
        ])))->render(static::URL_CONSULTA . $nfs->nfsechave);

        $dompdf = new Dompdf();
        $dompdf->loadHtml(view('nfse.comprovante', [
            'nfs' => $nfs,
            'qrcode' => $qrcode,
            'chave' => trim(chunk_split((string) $nfs->nfsechave, 4, ' ')),
        ])->render(), 'UTF-8');
        // bobina 80 mm x 297 (altura A4), igual ao romaneio e a requisicao
        $dompdf->setPaper([0.0, 0.0, 226.77, 841.89], 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }

    public static function imprimir(NotaFiscalServico $nfs, $impressora): string
    {
        static::verificar($nfs);
        if (empty($impressora)) {
            abort(422, 'Nenhuma impressora térmica selecionada!');
        }
        $impressora = ImpressoraService::resolver($impressora);
        $url = URL::temporarySignedRoute('nota-servico.comprovante', now()->addMinutes(10), [
            'codnotafiscalservico' => $nfs->codnotafiscalservico,
        ]);
        ImpressoraService::publicar($impressora, $url);
        return "Comprovante enviado para '{$impressora->descricao}'!";
    }
}
