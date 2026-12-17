<?php

namespace Mg\Pix\Safra;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

use Mg\Filial\CertificadoService;
use Mg\Pix\PixCob;
use Mg\Pix\PixService;
use Mg\Portador\Portador;

class PixSafraService
{

    public static function verificaTokenValido(Portador $portador): string
    {
        $cacheKey = "safra_token_{$portador->codportador}";
        $cached = Cache::get($cacheKey);
        if ($cached) {
            return $cached;
        }
        $token = PixSafraApiService::token($portador);
        $ttl = intval(($token['expires_in'] ?? 600) * 0.5);
        Cache::put($cacheKey, $token['access_token'], $ttl);
        return $token['access_token'];
    }

    private static function verificarErro(array $dadosPix): void
    {
        // Padrão BACEN: { "type": "...", "title": "...", "status": 400, "detail": "..." }
        if (!empty($dadosPix['detail'])) {
            $msg = 'API do Safra retornou: ' . $dadosPix['detail'];
            if (!empty($dadosPix['violacoes'])) {
                foreach ($dadosPix['violacoes'] as $v) {
                    $msg .= " | {$v['propriedade']}: {$v['razao']}";
                }
            }
            throw new \Exception($msg);
        }
        if (!empty($dadosPix['title']) && !empty($dadosPix['status']) && $dadosPix['status'] >= 400) {
            throw new \Exception('API do Safra retornou: ' . $dadosPix['title']);
        }
    }

    public static function transmitirPixCob(PixCob $pixCob): PixCob
    {
        $token = static::verificaTokenValido($pixCob->Portador);
        $dadosPix = PixSafraApiService::transmitirPixCob(
            CertificadoService::filialDoPortador($pixCob->Portador),
            $token,
            $pixCob->Portador->pixdict,
            $pixCob->txid,
            $pixCob->expiracao,
            $pixCob->valororiginal,
            $pixCob->solicitacaopagador,
            $pixCob->nome,
            $pixCob->cpf,
            $pixCob->cnpj
        );
        Log::info('PixSafraService::transmitirPixCob resposta', ['dadosPix' => $dadosPix]);
        static::verificarErro($dadosPix);

        // o status nao vem do banco: quem marca e' o PixService (TASK-328)
        $pixCob->update([
            'location' => $dadosPix['location'] ?? $dadosPix['loc']['location'] ?? null,
            'qrcode' => $dadosPix['pixCopiaECola'] ?? null,
            'txid' => $dadosPix['txid'],
        ]);
        return $pixCob;
    }

    public static function consultarPixCob(PixCob $pixCob): PixCob
    {
        $token = static::verificaTokenValido($pixCob->Portador);
        $dadosPix = PixSafraApiService::consultarPixCob(
            CertificadoService::filialDoPortador($pixCob->Portador),
            $token,
            $pixCob->txid
        );
        static::verificarErro($dadosPix);

        // o status que o banco manda nao e' gravado: o Safra ja' respondeu
        // CONCLUIDA sem a lista pix, no mesmo segundo do pagamento, e a venda
        // ficou sem o pagamento. Paga e' a que tem PIX (TASK-328)
        $pixCob->update([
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
        $token = static::verificaTokenValido($pixCob->Portador);
        $dadosPix = PixSafraApiService::cancelarPixCob(
            CertificadoService::filialDoPortador($pixCob->Portador),
            $token,
            $pixCob->txid
        );
        static::verificarErro($dadosPix);

        return $dadosPix['status'] ?? null;
    }

    public static function consultarPix(
        Portador $portador,
        Carbon $inicio = null,
        Carbon $fim = null,
        int $pagina = 0
    ): array {
        $token = static::verificaTokenValido($portador);

        // O filtro de horario do GET /pix do Safra esta' 3 horas fora (visto em
        // 17/12/2026, TASK-328): ele devolve os PIX de 3 horas DEPOIS do
        // instante pedido, em qualquer formato (Z, -03:00, -04:00); o eco em
        // parametros vem certo, e o horario dos PIX tambem. Pedindo das 18:00
        // as 18:01Z veio o PIX das 21:00:16Z, e pedindo das 21:00 as 21:01Z
        // nao veio nada. Parece que ele compara o nosso UTC com o horario do
        // PIX em Brasilia. Por isso o inicio recua 3 horas: so' recua, nunca
        // desconta, para que, se o Safra corrigir, a gente so' busque um pouco
        // a mais. O fim continua agora (ele devolve ate' agora + 3 horas, que
        // ainda nao aconteceu).
        $strInicio = null;
        if (!empty($inicio)) {
            $strInicio = $inicio->copy()->subHours(3)->toIso8601String();
        }
        $strFim = null;
        if (!empty($fim)) {
            // fim posterior ao relogio do banco e' recusado (como no Sicredi)
            $limiteFim = Carbon::now();
            if ($fim->gt($limiteFim)) {
                $fim = $limiteFim;
            }
            $strFim = $fim->toIso8601String();
        }
        $ret = PixSafraApiService::consultarPix(
            CertificadoService::filialDoPortador($portador),
            $token,
            $strInicio,
            $strFim,
            $pagina
        );
        static::verificarErro($ret);
        // sem o eco dos parametros nao e' a lista de PIX nem o erro do padrao
        // do Banco Central: mostra o que veio, em vez de a consulta parecer
        // completa (pagina 76 desde 01/12, 17/12/2026, TASK-328)
        if (!isset($ret['parametros'])) {
            throw new \Exception('O Safra respondeu fora do padrão: ' . Str::limit(json_encode($ret, JSON_UNESCAPED_UNICODE), 300));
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
