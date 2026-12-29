<?php

namespace Mg\NotaFiscalServico;

use Com\Tecnick\Barcode\Barcode;
use Illuminate\Support\Facades\Log;
use NFePHP\DA\NFSe\Danfse;

/**
 * DANFSe com o QR PIX da nota a prazo (TASK-389).
 *
 * O QR entra no canto de baixo, a direita, das Informacoes Complementares: o
 * texto delas comeca no alto da caixa, e a caixa vai ate o canhoto. Sem QR
 * (nota a vista, sem conta marcada), e' o DANFSe da sped-da, sem diferenca.
 */
class DanfseMg extends Danfse
{
    // as medidas da pagina da sped-da (privadas la): margem esquerda e
    // largura da caixa, e onde a caixa termina com e sem o canhoto
    const X = 2.0;
    const LARGURA = 206.0;
    const FIM_COM_CANHOTO = 281.0;
    const FIM_SEM_CANHOTO = 293.0;
    const ALTURA_RODAPE = 5.0;

    // largura reservada ao QR, o QR e a legenda embaixo dele (mm)
    const LARGURA_PIX = 30;
    const TAMANHO_QR = 24;
    const ALTURA_PIX = 33;

    /** @var array|null payload e valor (PixNotaService::qrNfse) */
    protected $pix = null;

    // copias de printCanhoto e printFooter, que sao privados na sped-da
    protected $comCanhoto = true;
    protected $comRodape = false;

    public function setPix(?array $pix): void
    {
        $this->pix = $pix;
    }

    public function setPrintCanhoto($flag = true)
    {
        $this->comCanhoto = (bool) $flag;
        parent::setPrintCanhoto($flag);
    }

    public function creditsIntegratorFooter($message = '', $powered = true)
    {
        $this->comRodape = true;
        parent::creditsIntegratorFooter($message, $powered);
    }

    protected function monta($logo = '')
    {
        parent::monta($logo);
        if (empty($this->pix)) {
            return;
        }
        $fim = $this->comCanhoto ? static::FIM_COM_CANHOTO : static::FIM_SEM_CANHOTO;
        if ($this->comRodape) {
            $fim -= static::ALTURA_RODAPE;
        }
        $x = static::X + static::LARGURA - static::LARGURA_PIX;
        $y = $fim - static::ALTURA_PIX;
        // a sped-da escreve as informacoes na largura toda: se o texto chegou
        // ao canto, a nota sai sem o QR, para nao cobrir o que ela diz
        if ($this->temTextoNaArea($x, $y, static::LARGURA_PIX, static::ALTURA_PIX)) {
            Log::info('DANFSe sem o QR PIX: as informacoes complementares ocupam o canto dele', ['txid' => $this->pix['txid'] ?? null]);
            return;
        }
        $this->desenharPix($x, $y);
    }

    // Algum texto da pagina cai no retangulo (mm)? O FPDF guarda os comandos
    // da pagina: "BT /Fn tam Tf ET" troca a fonte e "BT x y Td (texto) Tj ET"
    // escreve, com x e y em pontos a partir do canto de baixo
    private function temTextoNaArea(float $x, float $y, float $w, float $h): bool
    {
        $pdf = $this->pdf;
        $fontes = [];
        foreach ($pdf->fonts as $f) {
            $fontes[$f['i']] = $f['cw'];
        }
        $cw = null;
        $tamanho = 10.0;
        preg_match_all(
            '/BT \/F(\d+) ([\d.]+) Tf ET|BT ([\d.\-]+) ([\d.\-]+) Td \((.*?)\) Tj ET/s',
            $pdf->pages[$pdf->page] ?? '',
            $comandos,
            PREG_SET_ORDER
        );
        foreach ($comandos as $c) {
            if (($c[1] ?? '') !== '') {
                $cw = $fontes[(int) $c[1]] ?? null;
                $tamanho = (float) $c[2];
                continue;
            }
            $texto = str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $c[5]);
            $largura = 0;
            for ($i = 0, $n = strlen($texto); $i < $n; $i++) {
                $largura += $cw[$texto[$i]] ?? 600;
            }
            $x0 = (float) $c[3] / $pdf->k;
            $x1 = $x0 + $largura * $tamanho / 1000 / $pdf->k;
            $base = $pdf->h - (float) $c[4] / $pdf->k;
            $topo = $base - $tamanho / $pdf->k;
            if ($x0 < $x + $w && $x1 > $x && $base > $y && $topo < $y + $h) {
                return true;
            }
        }
        return false;
    }

    private function desenharPix($x, $y)
    {
        $margem = (static::LARGURA_PIX - static::TAMANHO_QR) / 2;
        $png = (new Barcode())
            ->getBarcodeObj('QRCODE,M', $this->pix['payload'], -4, -4, 'black', [0, 0, 0, 0])
            ->setBackgroundColor('white')
            ->getPngData();
        $this->pdf->image(
            'data://text/plain;base64,' . base64_encode($png),
            $x + $margem,
            $y + 2,
            static::TAMANHO_QR,
            static::TAMANHO_QR,
            'PNG'
        );
        $aFont = ['font' => 'arial', 'size' => 7, 'style' => 'B'];
        $this->pdf->textBox($x, $y + 2 + static::TAMANHO_QR + 0.5, static::LARGURA_PIX, 3, 'PAGUE COM PIX', $aFont, 'T', 'C', 0, '');
        $valor = !empty($this->pix['valor'])
            ? 'Parcela R$ ' . number_format($this->pix['valor'], 2, ',', '.')
            : 'Digite o valor da parcela';
        $aFont = ['font' => 'arial', 'size' => 6, 'style' => ''];
        $this->pdf->textBox($x, $y + 2 + static::TAMANHO_QR + 3.5, static::LARGURA_PIX, 3, $valor, $aFont, 'T', 'C', 0, '');
    }
}
