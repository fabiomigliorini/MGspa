<?php

namespace Mg\Escala;

use Illuminate\Http\Resources\Json\JsonResource;

class EscalaSemanaResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        return $ret;
    }
}
