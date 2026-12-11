<?php

namespace Mg\Escala;

use Illuminate\Http\Resources\Json\JsonResource;

class EscalaGrupoResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        $ret['Setor'] = $this->whenLoaded('Setor', fn() => [
            'codsetor' => $this->Setor->codsetor,
            'setor' => $this->Setor->setor,
            'codunidadenegocio' => $this->Setor->codunidadenegocio,
        ]);
        $ret['colaboradores'] = $this->relationLoaded('EscalaGrupoColaboradorS')
            ? $this->EscalaGrupoColaboradorS->pluck('codcolaborador')->map(fn($c) => (int) $c)->values()
            : [];
        unset($ret['escala_grupo_colaborador_s'], $ret['setor']);
        return $ret;
    }
}
