<?php

namespace Mg\Ponto;

use Illuminate\Http\Resources\Json\JsonResource;

class AtestadoResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        // CID, médico e CRM são dado de saúde: só o RH vê (TASK-316)
        if (!PontoService::ehRh()) {
            unset($ret['cid'], $ret['medico'], $ret['crm']);
        }
        return $ret;
    }
}
