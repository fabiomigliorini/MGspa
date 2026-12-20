<?php

namespace Mg\Documento;

use Illuminate\Http\Resources\Json\JsonResource;

class DocumentoModeloResource extends JsonResource
{
    public function toArray($request)
    {
        return parent::toArray($request);
    }
}
