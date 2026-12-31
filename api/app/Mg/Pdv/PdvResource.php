<?php

namespace Mg\Pdv;

use Illuminate\Http\Resources\Json\JsonResource;
use Carbon\Carbon;

class PdvResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        // sem o uuid: o model esconde (Pdv::$hidden)
        $ret = parent::toArray($request);

        // Chave Extrangeira
        // a do local de estoque em quem faz negocio (TASK-257), a do setor nos outros (TASK-400)
        $filial = $this->filialDispositivo();
        $ret['codfilial'] = $filial?->codfilial;
        $ret['filial'] = $filial?->filial;
        $ret['setor'] = $this->Setor?->setor ?? null;
        $ret['portador'] = $this->Portador?->portador ?? null;
        // a gaveta pode ser de outra filial (TASK-292): o cadastro do PDV avisa
        $ret['portadorcodfilial'] = $this->Portador?->codfilial;
        $ret['portadorfilial'] = $this->Portador?->Filial?->filial;

        // da ultima sincronizacao; o historico vem nos registros da pagina do dispositivo
        $ret['ip'] = $this->UltimaLocalizacao?->ip;

        // Configuracao: o PDV usa offline, sem consultar o IndexedDB
        $ret['estoquelocal'] = $this->EstoqueLocal?->estoquelocal ?? null;
        $ret['naturezaoperacao'] = $this->NaturezaOperacao?->naturezaoperacao ?? null;
        $ret['codoperacao'] = $this->NaturezaOperacao?->codoperacao ?? null;
        $ret['venda'] = $this->NaturezaOperacao?->venda ?? null;
        $ret['maquineta'] = $this->Maquineta?->apelido ?? null;
        $ret['portadorpix'] = $this->PortadorPix?->portador ?? null;
        $ret['impressora'] = $this->Impressora?->descricao ?? null;

        return $ret;
    }
}
