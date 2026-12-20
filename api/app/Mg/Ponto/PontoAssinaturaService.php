<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Mg\Filial\CertificadoService;
use Mg\Filial\Filial;
use Symfony\Component\Process\Process;

/**
 * Assinaturas do REP-P (TASK-313, Portaria 671 arts. 86 e 88): o AFD num .p7s
 * destacado (CAdES) e o comprovante da batida num PDF assinado (PAdES), as duas com
 * o A1 da desenvolvedora, a FDF, mesmo sendo ela também usuária do programa (FAQ do
 * MTE, pergunta 44).
 *
 * O CMS sai do `openssl cms -sign -cades`, que põe o signingCertificateV2 (CAdES-BES).
 *
 * Os documentos (TASK-337) assinam com o A1 da filial do documento: quem chama passa a
 * filial; sem ela, é a FDF, como no ponto.
 */
class PontoAssinaturaService
{
    /** Espaço reservado no PDF para o CMS, em caracteres hexadecimais. */
    const ESPACO_ASSINATURA = 32768;

    /** O .p7s destacado (DER) do conteúdo. */
    public static function cades(string $conteudo, ?Filial $filial = null): string
    {
        $filial ??= static::filial();
        $dir = static::pastaTemporaria();
        try {
            static::certificado($dir, $filial);
            file_put_contents("{$dir}/entrada", $conteudo);
            $cmd = [
                'openssl', 'cms', '-sign', '-binary', '-cades', '-nosmimecap', '-md', 'sha256',
                '-outform', 'DER', '-signer', "{$dir}/cert.pem", '-inkey', "{$dir}/chave.pem",
                '-in', "{$dir}/entrada", '-out', "{$dir}/saida",
            ];
            if (file_exists("{$dir}/cadeia.pem")) {
                array_push($cmd, '-certfile', "{$dir}/cadeia.pem");
            }
            $proc = new Process($cmd);
            $proc->run();
            abort_unless($proc->isSuccessful() && filesize("{$dir}/saida") > 0, 422,
                "Não foi possível assinar com o certificado da {$filial->filial}: " . trim($proc->getErrorOutput()));
            return file_get_contents("{$dir}/saida");
        } finally {
            static::apagar($dir);
        }
    }

    /**
     * Assina o PDF (PAdES, ETSI.CAdES.detached) numa atualização incremental: um campo
     * de assinatura invisível na primeira página, o dicionário /Sig com o ByteRange e
     * o CMS do que fica fora do /Contents. O PDF vem do mPDF (xref em tabela, sem
     * object stream).
     */
    public static function pades(string $pdf, string $motivo, ?Filial $filial = null): string
    {
        $filial ??= static::filial();
        abort_unless(preg_match_all('/startxref\s+(\d+)\s+%%EOF/', $pdf, $m), 422, 'PDF sem startxref.');
        $xrefAnterior = (int) end($m[1]);
        $trailer = substr($pdf, strrpos($pdf, 'trailer'));
        abort_unless(preg_match('/\/Size\s+(\d+)/', $trailer, $size), 422, 'PDF sem /Size.');
        abort_unless(preg_match('/\/Root\s+(\d+)\s+0\s+R/', $trailer, $root), 422, 'PDF sem /Root.');
        preg_match('/\/Info\s+(\d+)\s+0\s+R/', $trailer, $info);
        preg_match('/\/ID\s*\[\s*<([0-9a-fA-F]+)>/', $trailer, $id);

        $codRoot = (int) $root[1];
        $catalogo = static::objeto($pdf, $codRoot);
        abort_if(str_contains($catalogo, '/AcroForm'), 422, 'O PDF já tem formulário.');
        abort_unless(preg_match('/\/Pages\s+(\d+)\s+0\s+R/', $catalogo, $pages), 422, 'PDF sem /Pages.');
        abort_unless(preg_match('/\/Kids\s*\[\s*(\d+)\s+0\s+R/', static::objeto($pdf, (int) $pages[1]), $kid), 422,
            'PDF sem página.');
        $codPagina = (int) $kid[1];
        $pagina = static::objeto($pdf, $codPagina);

        $codSig = (int) $size[1];
        $codCampo = $codSig + 1;

        $catalogo = static::acrescentar($catalogo, "/AcroForm << /Fields [{$codCampo} 0 R] /SigFlags 3 >>");
        if (preg_match('/\/Annots\s*\[([^\]]*)\]/', $pagina)) {
            $pagina = preg_replace('/\/Annots\s*\[([^\]]*)\]/', "/Annots [\$1 {$codCampo} 0 R]", $pagina, 1);
        } else {
            abort_if(str_contains($pagina, '/Annots'), 422, 'PDF com /Annots indireto.');
            $pagina = static::acrescentar($pagina, "/Annots [{$codCampo} 0 R]");
        }

        $agora = Carbon::now();
        $m = 'D:' . $agora->format('YmdHis') . str_replace(':', "'", $agora->format('P')) . "'";
        $placeholderByteRange = '/ByteRange [0 0000000000 0000000000 0000000000]';
        $sig = '<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached '
            . $placeholderByteRange
            . ' /Contents <' . str_repeat('0', static::ESPACO_ASSINATURA) . '>'
            . ' /M (' . $m . ')'
            . ' /Name (' . static::textoPdf(static::nomeCertificado($filial)) . ')'
            . ' /Reason (' . static::textoPdf($motivo) . ') >>';
        $campo = "<< /Type /Annot /Subtype /Widget /FT /Sig /Rect [0 0 0 0] /F 132 /T (Assinatura) "
            . "/V {$codSig} 0 R /P {$codPagina} 0 R >>";

        $objetos = [$codRoot => $catalogo, $codPagina => $pagina, $codSig => $sig, $codCampo => $campo];
        ksort($objetos);
        $saida = $pdf;
        if (!str_ends_with($saida, "\n")) {
            $saida .= "\n";
        }
        $offsets = [];
        foreach ($objetos as $num => $conteudo) {
            $offsets[$num] = strlen($saida);
            $saida .= "{$num} 0 obj\n{$conteudo}\nendobj\n";
        }
        $xref = strlen($saida);
        $saida .= "xref\n";
        foreach ($offsets as $num => $offset) {
            $saida .= "{$num} 1\n" . sprintf('%010d 00000 n ', $offset) . "\n";
        }
        $saida .= "trailer\n<<\n/Size " . ($codCampo + 1) . "\n/Root {$codRoot} 0 R\n"
            . (!empty($info) ? "/Info {$info[1]} 0 R\n" : '')
            . (!empty($id) ? "/ID [<{$id[1]}> <{$id[1]}>]\n" : '')
            . "/Prev {$xrefAnterior}\n>>\nstartxref\n{$xref}\n%%EOF\n";

        // o ByteRange: tudo, menos o <...> do /Contents
        $ini = strpos($saida, '/Contents <', $offsets[$codSig]) + strlen('/Contents ');
        $fim = $ini + static::ESPACO_ASSINATURA + 2;
        $byteRange = sprintf('/ByteRange [0 %010d %010d %010d]', $ini, $fim, strlen($saida) - $fim);
        $posByteRange = strpos($saida, $placeholderByteRange, $offsets[$codSig]);
        $saida = substr_replace($saida, $byteRange, $posByteRange, strlen($placeholderByteRange));

        $cms = strtoupper(bin2hex(static::cades(substr($saida, 0, $ini) . substr($saida, $fim), $filial)));
        abort_if(strlen($cms) > static::ESPACO_ASSINATURA, 422, 'A assinatura não coube no PDF.');
        return substr_replace($saida, str_pad($cms, static::ESPACO_ASSINATURA, '0'), $ini + 1, static::ESPACO_ASSINATURA);
    }

    /** O dicionário do objeto (a última versão dele no arquivo). */
    private static function objeto(string $pdf, int $num): string
    {
        abort_unless(preg_match_all('/(?:^|\s)' . $num . '\s+0\s+obj\s*(.*?)\s*endobj/s', $pdf, $m), 422,
            "PDF sem o objeto {$num}.");
        return end($m[1]);
    }

    /** Põe a chave antes do >> que fecha o dicionário. */
    private static function acrescentar(string $dicionario, string $chave): string
    {
        $pos = strrpos($dicionario, '>>');
        return substr($dicionario, 0, $pos) . "\n{$chave}\n" . substr($dicionario, $pos);
    }

    private static function textoPdf(string $texto): string
    {
        $texto = iconv('UTF-8', 'ASCII//TRANSLIT', $texto) ?: '';
        return strtr($texto, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    private static function filial(): Filial
    {
        return Filial::findOrFail(PontoAejService::FILIAL_DESENVOLVEDORA);
    }

    private static function nomeCertificado(Filial $filial): string
    {
        $certs = static::lerPfx($filial);
        $dados = openssl_x509_parse($certs['cert']);
        return $dados['subject']['CN'] ?? 'FDF';
    }

    private static function lerPfx(Filial $filial): array
    {
        $certs = [];
        try {
            CertificadoService::validarValidade($filial);
            $lido = openssl_pkcs12_read(CertificadoService::pfxConteudo($filial), $certs,
                CertificadoService::pfxSenha($filial));
        } catch (\Exception $e) {
            abort(422, "Certificado da {$filial->filial}: " . $e->getMessage());
        }
        abort_unless($lido, 422, "Não foi possível ler o certificado da {$filial->filial}.");
        return $certs;
    }

    /** cert.pem, chave.pem (só nesta pasta, 0700) e cadeia.pem. */
    private static function certificado(string $dir, Filial $filial): void
    {
        $certs = static::lerPfx($filial);
        file_put_contents("{$dir}/cert.pem", $certs['cert']);
        openssl_pkey_export($certs['pkey'], $chave);
        file_put_contents("{$dir}/chave.pem", $chave);
        if (!empty($certs['extracerts'])) {
            file_put_contents("{$dir}/cadeia.pem", implode("\n", $certs['extracerts']));
        }
    }

    private static function pastaTemporaria(): string
    {
        $dir = sys_get_temp_dir() . '/ponto-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        return $dir;
    }

    private static function apagar(string $dir): void
    {
        foreach (glob("{$dir}/*") ?: [] as $arquivo) {
            @unlink($arquivo);
        }
        @rmdir($dir);
    }
}
