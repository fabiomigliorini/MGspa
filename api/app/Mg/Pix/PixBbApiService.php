<?php

namespace Mg\Pix;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

use Mg\Filial\Filial;
use Mg\Filial\CertificadoService;

class PixBbApiService
{

    private static function requisicao(Filial $filial, string $metodo, string $url, array $headers, ?string $body = null): array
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
        ] + CertificadoService::opcoesCurlMTls($filial);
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
            throw new \Exception("Erro {$httpcode} na API Pix do BB: {$response}", $httpcode);
        }
        return $ret;
    }

    /*
    * Esta rotina consome o endpoint PUT /cob do BB para emissão da cobrança Pix (v2)
    */
    public static function transmitirPixCob(
        Filial $filial,
        $token,
        $gwDevAppKey,
        $chave,
        $txid,
        $expiracao,
        $valorOriginal,
        $solicitacaoPagador,
        $nome,
        $cpf,
        $cnpj
        )
    {
        // informações da cobrança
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
            $filial,
            'PUT',
            config('services.bb.url_pix') . '/cob/' . $txid . '?gw-dev-app-key=' . $gwDevAppKey,
            [
                "Authorization: Bearer {$token}",
                "Content-Type: application/json"
            ],
            json_encode($arr)
        );
    }

    /*
    * Esta rotina consome o endpoint GET /cob do BB para consultar uma cobrança
    */
    public static function consultarPixCob(
        Filial $filial,
        $token,
        $gwDevAppKey,
        $txid
    )
    {
        return static::requisicao(
            $filial,
            'GET',
            config('services.bb.url_pix') . '/cob/' . $txid . '?gw-dev-app-key=' . $gwDevAppKey,
            [
                "Authorization: Bearer {$token}",
                "Content-Type: application/json"
            ]
        );
    }

    /*
    * Esta rotina consome o endpoint PATCH /cob do BB para cancelar a cobrança
    * (status REMOVIDA_PELO_USUARIO_RECEBEDOR): o QR para de aceitar pagamento
    */
    public static function cancelarPixCob(
        Filial $filial,
        $token,
        $gwDevAppKey,
        $txid
    )
    {
        return static::requisicao(
            $filial,
            'PATCH',
            config('services.bb.url_pix') . '/cob/' . $txid . '?gw-dev-app-key=' . $gwDevAppKey,
            [
                "Authorization: Bearer {$token}",
                "Content-Type: application/json"
            ],
            json_encode(['status' => 'REMOVIDA_PELO_USUARIO_RECEBEDOR'])
        );
    }

    /*
    * Esta rotina consome o endpoint GET /pix do BB para consultar os pix recebidos
    * no periodo de 5 dias no maximo entre o inicio e fim
    */
    public static function consultarPix(
        Filial $filial,
        string $token,
        string $gwDevAppKey,
        string $inicio = null,
        string $fim = null,
        int $paginaAtual = 0
    ){

        // monta parametros da URL
        $data = [
            'gw-dev-app-key' => $gwDevAppKey
        ];
        if (!empty($inicio)) {
            $data['inicio'] = $inicio;
        }
        if (!empty($fim)) {
            $data['fim'] = $fim;
        }
        if (!empty($paginaAtual)) {
            $data['paginacao.paginaAtual'] = $paginaAtual;
        }

        // monta URL
        $url = config('services.bb.url_pix') . '/pix?' . http_build_query($data);

        Log::info('PixBbApiService::consultarPix', [
            'url' => $url,
            'filial' => $filial->codfilial,
            'gwDevAppKey' => $gwDevAppKey,
            'pfxPath' => CertificadoService::pfxPath($filial),
        ]);

        return static::requisicao(
            $filial,
            'GET',
            $url,
            [
                "Authorization: Bearer {$token}",
                "Content-Type: application/json"
            ]
        );
    }

    public static function qrCode($qrcode)
    {

        $url = 'https://api.qrserver.com/v1/create-qr-code/?size=513x513&data=' .
        urlencode($qrcode);

        $curl = curl_init();
        $opt = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => "",
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => "GET",
        ];
        curl_setopt_array($curl, $opt);
        $img = curl_exec($curl);
        return $img;
    }

}
