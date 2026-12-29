<?php

namespace Mg\NFePHP;

use Com\Tecnick\Barcode\Barcode;
use NFePHP\DA\NFe\Danfe;

/**
 * DANFE da NF-e com o QR PIX da nota a prazo (TASK-389).
 *
 * O QR entra no quadro Dados Adicionais, no canto direito das Informacoes
 * Complementares: o texto delas fica mais estreito e o quadro ganha a altura
 * do QR. O Reservado ao Fisco nao muda. Pela SEFAZ o DANFE pode ter outros
 * elementos graficos, desde que nao atrapalhem a leitura (Portaria CAT
 * 162/2008, art. 14, IV; RC 26799/2022). Sem QR (nota a vista, sem conta
 * marcada), e' o DANFE da sped-da, sem diferenca.
 */
class DanfeMg extends Danfe
{
    // largura reservada ao QR, o QR e a legenda embaixo dele (mm)
    const LARGURA_PIX = 30;
    const TAMANHO_QR = 24;
    const ALTURA_PIX = 35;

    /** @var array|null payload e valor (PixNotaService::qrNfe) */
    protected $pix = null;

    public function setPix(?array $pix): void
    {
        $this->pix = $pix;
    }

    // o texto das informacoes complementares mede na largura que sobra ao
    // lado do QR, e o quadro tem no minimo a altura dele
    protected function calculoEspacoVericalDadosAdicionais()
    {
        if (empty($this->pix)) {
            return parent::calculoEspacoVericalDadosAdicionais();
        }
        $wAdic = $this->wAdic;
        $this->wAdic = $wAdic - static::LARGURA_PIX;
        $h = parent::calculoEspacoVericalDadosAdicionais();
        $this->wAdic = $wAdic;
        return max($h, static::ALTURA_PIX);
    }

    // a sped-da desenha os quadros sem o texto; o texto volta mais estreito
    // e o QR vai no canto direito das informacoes complementares
    protected function dadosAdicionais($x, $y, $h)
    {
        if (empty($this->pix)) {
            return parent::dadosAdicionais($x, $y, $h);
        }
        $texto = $this->textoAdic;
        $this->textoAdic = '';
        $ret = parent::dadosAdicionais($x, $y, $h);
        $this->textoAdic = $texto;

        // as mesmas posicoes da sped-da: quadro a 3mm do titulo, texto 3mm abaixo
        $yQuadro = $this->maxH - (7 + $h) + 3;
        $aFont = ['font' => $this->fontePadrao, 'size' => $this->textadicfontsize * $this->pdf->k, 'style' => ''];
        $this->pdf->textBox(
            $x,
            $yQuadro + 3,
            $this->wAdic - 2 - static::LARGURA_PIX,
            $h,
            $this->textoAdic,
            $aFont,
            'T',
            'L',
            0,
            '',
            false
        );
        $this->desenharPix($x + $this->wAdic - static::LARGURA_PIX, $yQuadro);
        return $ret;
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
        $legenda = 'PAGUE COM PIX';
        $aFont = ['font' => $this->fontePadrao, 'size' => 7, 'style' => 'B'];
        $this->pdf->textBox($x, $y + 2 + static::TAMANHO_QR + 0.5, static::LARGURA_PIX, 3, $legenda, $aFont, 'T', 'C', 0, '');
        $valor = !empty($this->pix['valor'])
            ? 'Parcela R$ ' . number_format($this->pix['valor'], 2, ',', '.')
            : 'Digite o valor da parcela';
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $this->pdf->textBox($x, $y + 2 + static::TAMANHO_QR + 3.5, static::LARGURA_PIX, 3, $valor, $aFont, 'T', 'C', 0, '');
    }
}
