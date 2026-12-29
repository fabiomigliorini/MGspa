<?php

namespace Mg\Pix;

/**
 * BR Code do QR PIX avulso (estatico), gerado aqui mesmo, sem chamar o banco
 * (TASK-389). Formato do Manual de Padroes para Iniciacao do Pix do Banco
 * Central, secao 2.6: EMV com a chave, o valor (opcional), um texto que o
 * pagador le no app (infoAdicional) e o identificador da transacao (txid,
 * campo 62-05), que o banco do pagador repassa intacto ao recebedor e volta
 * no tblpix.txid.
 */
class PixBrCodeService
{
    // o template 26 (GUI + chave + infoAdicional) cabe em 99 caracteres
    const TAMANHO_CONTA = 99;
    const GUI = 'br.gov.bcb.pix';

    // $valor null: o app do pagador pede para ele digitar
    public static function estatico(
        string $chave,
        string $txid,
        ?float $valor,
        string $nome,
        string $cidade,
        ?string $descricao = null
    ): string {
        if (!preg_match('/^[A-Za-z0-9]{1,25}$/', $txid)) {
            throw new \InvalidArgumentException("Identificador do PIX inválido: {$txid}");
        }
        $conta = static::campo('00', static::GUI) . static::campo('01', $chave);
        $descricao = static::texto($descricao ?? '', static::TAMANHO_CONTA - strlen($conta) - 4);
        if ($descricao !== '') {
            $conta .= static::campo('02', $descricao);
        }

        // nome e cidade do recebedor sao obrigatorios: sem eles o app recusa o QR
        $nome = static::texto($nome, 25);
        $cidade = static::texto($cidade, 15);
        if ($nome === '' || $cidade === '') {
            throw new \InvalidArgumentException('Nome e cidade do recebedor do PIX são obrigatórios.');
        }

        $payload = static::campo('00', '01')
            . static::campo('01', '11')
            . static::campo('26', $conta)
            . static::campo('52', '0000')
            . static::campo('53', '986');
        if ($valor !== null && $valor > 0) {
            $payload .= static::campo('54', number_format($valor, 2, '.', ''));
        }
        $payload .= static::campo('58', 'BR')
            . static::campo('59', $nome)
            . static::campo('60', $cidade)
            . static::campo('62', static::campo('05', $txid))
            . '6304';
        return $payload . static::crc16($payload);
    }

    private static function campo(string $id, string $valor): string
    {
        return $id . str_pad((string) strlen($valor), 2, '0', STR_PAD_LEFT) . $valor;
    }

    // sem acento e sem caracter fora do ASCII, cortado no tamanho
    private static function texto(string $texto, int $tamanho): string
    {
        $texto = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
        $texto = preg_replace('/[^A-Za-z0-9 .,\/\-$]/', '', (string) $texto);
        $texto = trim(preg_replace('/\s+/', ' ', $texto));
        return trim(substr($texto, 0, max(0, $tamanho)));
    }

    // CRC16-CCITT (polinomio 0x1021, inicio 0xFFFF), em 4 digitos hexa
    private static function crc16(string $payload): string
    {
        $crc = 0xFFFF;
        $tamanho = strlen($payload);
        for ($i = 0; $i < $tamanho; $i++) {
            $crc ^= ord($payload[$i]) << 8;
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
