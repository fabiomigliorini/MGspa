<?php

namespace Mg\Ponto;

use Illuminate\Http\Resources\Json\JsonResource;

class RelogioPontoResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        $ret['unidade'] = $this->UnidadeNegocio->descricao ?? null;
        $ret['nomemodelo'] = RelogioPontoService::MODELOS[$this->modelo] ?? $this->modelo;
        return $ret;
    }
}
