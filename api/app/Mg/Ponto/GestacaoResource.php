<?php

namespace Mg\Ponto;

use Illuminate\Http\Resources\Json\JsonResource;

class GestacaoResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        // até quando fica sem banco de horas; nulo = ainda gestante
        $ret['sembancoate'] = PontoApuracaoService::fimImpedimentoGestacao($this->resource);
        return $ret;
    }
}
