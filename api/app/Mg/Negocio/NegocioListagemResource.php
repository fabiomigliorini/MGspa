<?php

namespace Mg\Negocio;

use Illuminate\Http\Resources\Json\JsonResource as Resource;


class NegocioListagemResource extends Resource
{
    // cadastros que a linha mostra: quem lista passa no with(), senao cada linha
    // busca os seus no banco (TASK-398)
    const RELACOES = [
        'Pessoa:codpessoa,fantasia,codcidade',
        'Pessoa.Cidade:codcidade,cidade,codestado',
        'Pessoa.Cidade.Estado:codestado,sigla',
        'NaturezaOperacao:codnaturezaoperacao,naturezaoperacao,financeiro',
        'Operacao:codoperacao,operacao',
        'NegocioStatus:codnegociostatus,negociostatus',
        'EstoqueLocal:codestoquelocal,estoquelocal',
        'PessoaVendedor:codpessoa,fantasia',
        'Usuario:codusuario,usuario',
        'DispositivoPerfil:coddispositivoperfil,coddispositivo,apelido',
        'DispositivoPerfil.Dispositivo:coddispositivo,apelido',
        'Setor:codsetor,setor',
    ];

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        // so os campos do negocio: o parent::toArray levaria os cadastros inteiros junto
        $ret = $this->resource->attributesToArray();
        $ret['percentualdesconto'] = null;
        if ($ret['valordesconto'] > 0 && $ret['valorprodutos'] > 0) {
            $ret['percentualdesconto'] = ($ret['valordesconto'] / $ret['valorprodutos']) * 100;
        }
        // $ret['Pessoa'] = $this->Pessoa->toArray();
        $ret['fantasia'] = $this->Pessoa->fantasia;
        $ret['Pessoa']['cidade'] = $this->Pessoa->Cidade->cidade??null;
        $ret['Pessoa']['uf'] = $this->Pessoa->Cidade->Estado->sigla??null;
        $ret['naturezaoperacao'] = $this->NaturezaOperacao->naturezaoperacao;
        $ret['financeiro'] = $this->NaturezaOperacao->financeiro;
        $ret['operacao'] = $this->Operacao->operacao;
        $ret['negociostatus'] = $this->NegocioStatus->negociostatus;
        $ret['estoquelocal'] = $this->EstoqueLocal->estoquelocal;
        $ret['fantasiavendedor'] = $this->PessoaVendedor->fantasia ?? null;
        $ret['usuario'] = $this->Usuario->usuario ?? null;
        $ret['pdv'] = $this->DispositivoPerfil?->nome();
        // o setor gravado no negocio, nao o atual do PDV (TASK-8)
        $ret['setor'] = $this->Setor->setor ?? null;
        return $ret;
    }

}
