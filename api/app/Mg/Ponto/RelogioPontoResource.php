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
        // o RH sobe o arquivo AFD em vez de ler pela rede (TASK-86)
        $ret['porarquivo'] = RelogioPontoService::porArquivo($this->modelo);
        // as unidades que batem nele (TASK-359)
        $ret['unidades'] = $this->RelogioPontoUnidadeNegocioS()->pluck('codunidadenegocio')->all();
        return $ret;
    }
}
