<?php

namespace Mg\Escala;

use Illuminate\Http\Resources\Json\JsonResource;

class DiariaResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        $ret['valorpagar'] = DiariaService::valorPagar($this->resource);
        return $ret;
    }

    /**
     * O registro tem a coluna "data", e o Laravel não embrulha em "data" o que já
     * tem uma chave "data": a tela receberia a data no lugar do registro.
     */
    public function toResponse($request)
    {
        return response()->json(['data' => $this->resolve($request)]);
    }
}
