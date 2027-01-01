<?php

namespace Mg\Dispositivo;

use Illuminate\Http\Resources\Json\JsonResource;

// O dispositivo e a configuracao, com os nomes; os perfis so' quando carregados (lista e pagina)
class DispositivoResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = $this->resource->attributesToArray();

        // a do local de estoque em quem faz negocio (TASK-257), a do setor nos outros (TASK-400)
        $filial = $this->filialDispositivo();
        $ret['codfilial'] = $filial?->codfilial;
        $ret['filial'] = $filial?->filial;
        $ret['setor'] = $this->Setor?->setor;
        $ret['portador'] = $this->Portador?->portador;
        // a gaveta pode ser de outra filial (TASK-292): o cadastro avisa
        $ret['portadorcodfilial'] = $this->Portador?->codfilial;
        $ret['portadorfilial'] = $this->Portador?->Filial?->filial;

        // Configuracao: o PDV usa offline, sem consultar o IndexedDB
        $ret['estoquelocal'] = $this->EstoqueLocal?->estoquelocal;
        $ret['naturezaoperacao'] = $this->NaturezaOperacao?->naturezaoperacao;
        $ret['codoperacao'] = $this->NaturezaOperacao?->codoperacao;
        $ret['venda'] = $this->NaturezaOperacao?->venda;
        $ret['maquineta'] = $this->Maquineta?->apelido;
        $ret['portadorpix'] = $this->PortadorPix?->portador;
        $ret['impressora'] = $this->Impressora?->descricao;

        $ret['perfis'] = DispositivoPerfilResource::collection($this->whenLoaded('DispositivoPerfilS'));
        return $ret;
    }
}
