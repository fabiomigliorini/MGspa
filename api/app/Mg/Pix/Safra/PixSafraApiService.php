<?php

namespace Mg\Pix\Safra;

use Mg\Portador\Portador;

// API Pix do Safra: o padrao do Banco Central (cob, pix), com token OAuth2
// client_credentials e certificado do cliente (mTLS) em toda chamada
class PixSafraApiService
{

    private static function opcoesCurlMTls(): array
    {
        $cert = config('services.safra.certificado');
        if (empty($cert) || !file_exists($cert)) {
            throw new \Exception('Certificado do Safra não configurado ou não encontrado!');
        }
        $opt = [
            CURLOPT_SSLCERT => $cert,
            CURLOPT_SSLCERTTYPE => 'PEM',
        ];
        $key = config('services.safra.certificado_key');
        if (!empty($key)) {
            $opt[CURLOPT_SSLKEY] = $key;
            $opt[CURLOPT_SSLKEYTYPE] = 'PEM';
        }
        $senha = config('services.safra.certificado_senha');
        if (!empty($senha)) {
            $opt[CURLOPT_SSLCERTPASSWD] = $senha;
        }
        return $opt;
    }

    private static function requisicao(string $metodo, string $url, array $headers, string $body = null): array
    {
        $curl = curl_init();
        $opt = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => "",
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => 1,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_HTTPHEADER => $headers,
        ] + static::opcoesCurlMTls();
        if ($body !== null) {
            $opt[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($curl, $opt);
        $response = curl_exec($curl);
        if ($response === false) {
            throw new \Exception(curl_error($curl), curl_errno($curl));
        }
        $httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $response = preg_replace('/[\x00-\x1F\x7F]/', '', $response);
        $ret = json_decode($response, true);
        // erro fora do padrao do Banco Central (sem json): devolve o que veio
        if (!is_array($ret)) {
            throw new \Exception("Erro {$httpcode} na API Pix do Safra: {$response}", $httpcode);
        }
        return $ret;
    }

    public static function token(Portador $portador): array
    {
        $authorization = base64_encode("{$portador->bbclientid}:{$portador->bbclientsecret}");
        $ret = static::requisicao(
            'POST',
            config('services.safra.url_oauth'),
            [
                "Authorization: Basic {$authorization}",
                "Content-Type: application/x-www-form-urlencoded"
            ],
            'grant_type=client_credentials&scope=cob.read+cob.write+pix.read+pix.write'
        );
        if (empty($ret['access_token'])) {
            throw new \Exception('Erro ao Autenticar na API Pix do Safra: ' . json_encode($ret));
        }
        return $ret;
    }

    public static function transmitirPixCob(
        string $token,
        string $chave,
        string $txid,
        int $expiracao,
        float $valorOriginal,
        string $solicitacaoPagador = null,
        string $nome = null,
        string $cpf = null,
        string $cnpj = null
    ): array {
        $arr = [
            "calendario" => [
                "expiracao" => $expiracao
            ],
            "valor" => [
                "original" => number_format($valorOriginal, 2, '.', '')
            ],
            "chave" => $chave,
        ];
        if (!empty($solicitacaoPagador)) {
            $arr['solicitacaoPagador'] = $solicitacaoPagador;
        }
        if (!empty($cpf)) {
            $arr['devedor']['nome'] = $nome;
            $arr['devedor']['cpf'] = cpfLimpo($cpf);
        } elseif (!empty($cnpj)) {
            $arr['devedor']['nome'] = $nome;
            $arr['devedor']['cnpj'] = cnpjLimpo($cnpj);
        }
        return static::requisicao(
            'PUT',
            config('services.safra.url_pix') . '/cob/' . $txid,
            [
                "Authorization: Bearer {$token}",
                "Content-Type: application/json"
            ],
            json_encode($arr)
        );
    }

    public static function consultarPixCob(
        string $token,
        string $txid
    ): array {
        return static::requisicao(
            'GET',
            config('services.safra.url_pix') . '/cob/' . $txid,
            [
                "Authorization: Bearer {$token}",
                "Content-Type: application/json"
            ]
        );
    }

    public static function consultarPix(
        string $token,
        string $inicio = null,
        string $fim = null,
        int $paginaAtual = 0
    ): array {
        $data = [];
        if (!empty($inicio)) {
            $data['inicio'] = $inicio;
        }
        if (!empty($fim)) {
            $data['fim'] = $fim;
        }
        if (!empty($paginaAtual)) {
            $data['paginacao.paginaAtual'] = $paginaAtual;
        }
        $url = config('services.safra.url_pix') . '/pix';
        if (!empty($data)) {
            $url .= '?' . http_build_query($data);
        }
        return static::requisicao(
            'GET',
            $url,
            [
                "Authorization: Bearer {$token}",
                "Content-Type: application/json"
            ]
        );
    }

}
