<?php

namespace Mg\Dfe;

use Illuminate\Http\Resources\Json\JsonResource as Resource;
use Illuminate\Support\Arr;

class DistribuicaoDfeResource extends Resource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        // só as colunas: as relações vêm carregadas do controller e entram uma a uma abaixo
        $ret = $this->resource->attributesToArray();

        $ret['DfeTipo'] = $this->DfeTipo;
        $ret['Filial'] = $this->Filial;

        // Eventos
        $ret['DistribuicaoDfeEvento'] = [];
        if ($dde = $this->DistribuicaoDfeEvento) {
            $ret['DistribuicaoDfeEvento'] = $dde->attributesToArray();
            $ret['DistribuicaoDfeEvento']['DfeEvento'] = $dde->DfeEvento;
        }

        // NfeTerceiro
        $ret['NfeTerceiro'] = [];
        if ($nft = $this->NfeTerceiro) {
            $ret['NfeTerceiro'] = Arr::except($nft->attributesToArray(), 'codnfeterceiro');
            $ret['NfeTerceiro']['Pessoa'] = $nft->Pessoa;
        }

        return $ret;
    }
}
