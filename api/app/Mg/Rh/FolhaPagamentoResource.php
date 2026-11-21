<?php

namespace Mg\Rh;

use Illuminate\Http\Resources\Json\JsonResource;

class FolhaPagamentoResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);

        $filial = $this->getRelationValue('Filial');
        $titulo = $this->getRelationValue('Titulo');

        $ret['filial'] = $filial ? $filial->filial : null;

        // Situação do título, para a lista e o detalhe. Qualquer baixa trava o
        // lote (editavel = false).
        $valor = $titulo ? round(abs((float) $titulo->valor), 2) : 0;
        $saldo = $titulo ? round(abs((float) $titulo->saldo), 2) : 0;
        $ret['titulo'] = $titulo ? $titulo->numero : null;
        $ret['titulo_saldo'] = $saldo;
        if (!$titulo) {
            $situacao = null;
        } elseif ($titulo->estornado) {
            $situacao = 'Estornado';
        } elseif ($saldo == 0) {
            $situacao = 'Baixado';
        } elseif ($saldo != $valor) {
            $situacao = 'Baixado em parte';
        } else {
            $situacao = 'Aberto';
        }
        $ret['titulo_situacao'] = $situacao;
        $ret['editavel'] = !$this->inativo && $situacao === 'Aberto';

        $ret['quantidade'] = $this->folha_pagamento_colaborador_s_count
            ?? count($this->resource->colaboradores ?? []);

        // As linhas só vão no detalhe (o controller pendura em `colaboradores`).
        if (isset($this->resource->colaboradores)) {
            $ret['colaboradores'] = $this->resource->colaboradores;
            $ret['quantidade'] = count($this->resource->colaboradores);
        }

        unset($ret['Filial'], $ret['Titulo'], $ret['folha_pagamento_colaborador_s_count']);

        return $ret;
    }
}
