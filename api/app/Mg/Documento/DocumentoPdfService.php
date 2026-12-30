<?php

namespace Mg\Documento;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Rosto\RostoConfirmacaoService;
use Mpdf\Mpdf;

/**
 * O PDF do documento (TASK-337, doc-11): o texto como foi emitido e a página de evidências,
 * com cada assinatura (quem, quando, de onde, o desenho e a selfie) e o hash do texto. O PDF
 * final sai daqui e a filial assina com o certificado (DocumentoService::concluir). À mão,
 * só o texto, para imprimir e a pessoa assinar no papel. O documento que é um PDF pronto (o
 * espelho do ponto) entra como foi emitido, no lugar do texto.
 */
class DocumentoPdfService
{
    /**
     * @param Carbon|null $conclusao a hora em que a filial assina; nulo = prévia, sem ela
     */
    public static function gerar(Documento $documento, ?Carbon $conclusao): string
    {
        $tempDir = storage_path('app/mpdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        // à mão, numa página só, para o RH fotografar o papel assinado com o celular (doc-11)
        $papel = DocumentoService::papel($documento);
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => $papel ? 15 : 20,
            'margin_right' => $papel ? 15 : 20,
            'margin_top' => $papel ? 12 : 20,
            'margin_bottom' => $papel ? 12 : 20,
            'default_font' => 'dejavusans',
            'tempDir' => $tempDir,
            // o texto justificado estica só os espaços entre as palavras, nunca entre as letras
            'jSWord' => 1,
        ]);
        $mpdf->SetTitle($documento->titulo);
        // o documento é um PDF pronto (o espelho do ponto): as páginas dele, como foram emitidas,
        // e depois a de evidências
        if ($documento->original) {
            $paginas = $mpdf->setSourceFile(storage_path("app/{$documento->original}"));
            for ($i = 1; $i <= $paginas; $i++) {
                $mpdf->AddPage();
                $mpdf->useTemplate($mpdf->importPage($i));
            }
        }
        $mpdf->WriteHTML(view('documento.pdf', [
            'documento' => $documento,
            'codigo' => formataCodigo($documento->coddocumento),
            'empresa' => static::empresa($documento->codfilial),
            'assinaturas' => static::assinaturas($documento, $conclusao),
            'conclusao' => $conclusao,
            'cancelado' => (bool) $documento->cancelado,
            'papel' => $papel,
        ])->render());
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    private static function empresa(int $codfilial): object
    {
        return DB::selectOne('
            SELECT p.pessoa, p.cnpj, p.fisica
            FROM tblfilial f JOIN tblpessoa p ON p.codpessoa = f.codpessoa
            WHERE f.codfilial = :codfilial
        ', ['codfilial' => $codfilial]);
    }

    /** Cada assinatura, como a página de evidências mostra. */
    private static function assinaturas(Documento $documento, ?Carbon $conclusao): array
    {
        $ret = [];
        $lista = DocumentoAssinatura::with(['Pessoa', 'RostoConfirmacao'])
            ->where('coddocumento', $documento->coddocumento)
            ->orderBy('ordem')
            ->get();
        foreach ($lista as $a) {
            if ($a->codfilial) {
                $empresa = static::empresa($a->codfilial);
                $assinado = $a->assinado ?? $conclusao;
                $ret[] = (object) [
                    'filial' => true,
                    'nome' => $empresa->pessoa,
                    'documento' => static::documento($empresa->cnpj, $empresa->fisica),
                    'assinado' => $assinado,
                ];
                continue;
            }
            $selfie = $a->RostoConfirmacao;
            $foto = null;
            if ($selfie?->foto && is_file(storage_path("app/{$selfie->foto}"))) {
                $foto = base64_encode(file_get_contents(storage_path("app/{$selfie->foto}")));
            }
            $ret[] = (object) [
                'filial' => false,
                'nome' => $a->Pessoa->pessoa,
                'documento' => static::documento($a->Pessoa->cnpj, $a->Pessoa->fisica),
                'assinado' => $a->assinado,
                'ip' => $a->ip,
                'aparelho' => $a->aparelho,
                'desenho' => $a->assinatura ? base64_encode($a->assinatura) : null,
                'semelhanca' => $selfie?->semelhanca,
                // a nota só se lê junto do modelo que a mediu (TASK-396)
                'modelorosto' => $selfie?->modelorosto,
                'foto' => $foto,
                'selfie' => $selfie?->confirmado,
            ];
        }
        return $ret;
    }

    private static function documento($cnpj, $fisica): ?string
    {
        if (empty($cnpj)) {
            return null;
        }
        $numero = str_pad((string) $cnpj, $fisica ? 11 : 14, '0', STR_PAD_LEFT);
        return ($fisica ? 'CPF ' . formataCpf($numero) : 'CNPJ ' . formataCnpj($numero));
    }
}
