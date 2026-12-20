<?php

namespace Mg\Ponto;

use Illuminate\Http\Resources\Json\JsonResource;

class GestacaoResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        // até quando o banco de horas é aviso no ponto; nulo = ainda gestante
        $ret['sembancoate'] = PontoApuracaoService::fimImpedimentoGestacao($this->resource);
        return $ret;
    }
}
