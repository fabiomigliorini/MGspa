<?php

namespace Mg\Pix;

use Illuminate\Support\Facades\Log;

use Carbon\Carbon;

use Mg\Portador\Bb\AuthService;
use Mg\Portador\Portador;
use Mg\Filial\CertificadoService;

class PixBbService
{

    public static function transmitirPixCob(PixCob $pixCob)
    {
        $filial = CertificadoService::filialDoPortador($pixCob->Portador);
        $bbtoken = AuthService::verificaTokenValido($pixCob->Portador);
        $dadosPix = PixBbApiService::transmitirPixCob(
            $filial,
            $bbtoken,
            $pixCob->Portador->bbdevappkey,
            $pixCob->Portador->pixdict,
            $pixCob->txid,
            $pixCob->expiracao,
            $pixCob->valororiginal,
            $pixCob->solicitacaopagador,
            $pixCob->nome,
            $pixCob->cpf,
            $pixCob->cnpj
        );
        if (!empty($dadosPix['erros'])) {
            throw new \Exception('API do BB retornou: ' . $dadosPix['erros'][0]['mensagem']);
        }
        if (!empty($dadosPix['detail'])) {
            throw new \Exception('API do BB retornou: ' . $dadosPix['detail']);
        }
        Log::info('PixBbService::transmitirPixCob resposta', ['dadosPix' => $dadosPix]);
        // o status nao vem do banco: quem marca e' o PixService (TASK-328)
        $ret = $pixCob->update([
            'location' => $dadosPix['location'] ?? $dadosPix['loc']['location'] ?? null,
            'qrcode' => $dadosPix['pixCopiaECola'] ?? null,
            'txid' => $dadosPix['txid'],
        ]);
        return $pixCob;
    }

    public static function consultarPixCob(PixCob $pixCob)
    {
        $filial = CertificadoService::filialDoPortador($pixCob->Portador);
        $bbtoken = AuthService::verificaTokenValido($pixCob->Portador);
        $dadosPix = PixBbApiService::consultarPixCob(
            $filial,
            $bbtoken,
            $pixCob->Portador->bbdevappkey,
            $pixCob->txid
        );

        if (isset($dadosPix['erros'])) {
            throw new \Exception($dadosPix['erros'][0]['mensagem']);
        }
        if (!empty($dadosPix['detail'])) {
            throw new \Exception('API do BB retornou: ' . $dadosPix['detail']);
        }

        // o status que o banco manda nao e' gravado: paga e' a que tem PIX (TASK-328)
        $ret = $pixCob->update([
            'location' => $dadosPix['location'] ?? $dadosPix['loc']['location'] ?? $pixCob->location,
            'qrcode' => $dadosPix['pixCopiaECola'] ?? $pixCob->qrcode,
        ]);

        if (isset($dadosPix['pix'])) {
            foreach ($dadosPix['pix'] as $pix) {
                PixService::importarPix($pixCob->Portador, $pix, $pixCob);
            }
        }

        $pixCob = $pixCob->fresh();
        return $pixCob;
    }

    // devolve o status que o banco respondeu; quem decide gravar e' o PixService (TASK-328)
    public static function cancelarPixCob(PixCob $pixCob): ?string
    {
        $filial = CertificadoService::filialDoPortador($pixCob->Portador);
        $bbtoken = AuthService::verificaTokenValido($pixCob->Portador);
        $dadosPix = PixBbApiService::cancelarPixCob(
            $filial,
            $bbtoken,
            $pixCob->Portador->bbdevappkey,
            $pixCob->txid
        );

        if (isset($dadosPix['erros'])) {
            throw new \Exception($dadosPix['erros'][0]['mensagem']);
        }
        if (!empty($dadosPix['detail'])) {
            throw new \Exception('API do BB retornou: ' . $dadosPix['detail']);
        }

        return $dadosPix['status'] ?? null;
    }

    public static function consultarPix(
        Portador $portador,
        Carbon $inicio = null,
        Carbon $fim = null,
        int $pagina = 0
    ) {
        $filial = CertificadoService::filialDoPortador($portador);
        $bbtoken = AuthService::verificaTokenValido($portador);

        $strInicio = null;
        if (!empty($inicio)) {
            $strInicio = $inicio->toIso8601String();
        }
        $strFim = null;
        if (!empty($fim)) {
            $strFim = $fim->toIso8601String();
        }
        $ret = PixBbApiService::consultarPix(
            $filial,
            $bbtoken,
            $portador->bbdevappkey,
            $strInicio,
            $strFim,
            $pagina
        );

        if (isset($ret['erros'][0])) {
            throw new \Exception($ret['erros'][0]['mensagem'], 1);
        }
        if (!empty($ret['detail'])) {
            if (stripos($ret['detail'], 'Nenhum resultado encontrado') !== false) {
                return [
                    'pix' => [],
                    'parametros' => [],
                    'processados' => collect([]),
                ];
            }
            throw new \Exception('API do BB retornou: ' . $ret['detail'], 1);
        }

        $processados = collect([]);
        if (isset($ret['pix'])) {
            foreach ($ret['pix'] as $item) {
                $processados[] = PixService::importarPix($portador, $item);
            }
        }

        $ret['processados'] = $processados;
        return $ret;
    }
}
