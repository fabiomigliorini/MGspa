<?php

namespace Mg\Portador;

use Illuminate\Http\Resources\Json\JsonResource as Resource;

class PortadorResource extends Resource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        unset($ret['bbdevappkey']);
        unset($ret['bbclientid']);
        unset($ret['bbclientsecret']);
        // investimento e cartao de credito: a conta corrente (TASK-301)
        $ret['portadorvinculado'] = optional($this->PortadorVinculado)->portador;
        $ret['gaveta'] = $this->ehGaveta();
        $ret['caixa'] = $this->ehCaixa();
        // dispositivos que apontam para ele (o que o faz gaveta)
        $ret['dispositivos'] = $this->DispositivoS()->with('EstoqueLocal.Filial')->orderBy('apelido')->get()->map(fn ($d) => [
            'coddispositivo' => $d->coddispositivo,
            'apelido' => $d->apelido,
            'filial' => $d->EstoqueLocal?->Filial?->filial,
            'inativo' => $d->inativo,
        ]);
        $ret['banco'] = $this->whenLoaded('Banco', function () {
            return optional($this->Banco)->banco;
        });
        $ret['filial'] = $this->whenLoaded('Filial', function () {
            return optional($this->Filial)->filial;
        });
        return $ret;
    }
}
