<?php

namespace Mg\Negocio;

use Illuminate\Http\Resources\Json\JsonResource as Resource;

use Mg\PagarMe\PagarMePedidoResource;
use Mg\Pix\PixCobResource;
use Mg\Titulo\TituloResource;
use Mg\Pagamento\PagamentoResource;
use Mg\Pdv\PdvNegocioPagamentoService;
use Mg\Saurus\SaurusPedidoResource;
use Mg\Woo\WooPedidoResource;
use Mg\NotaFiscal\NotaFiscal;
use Mg\NotaFiscal\Resources\NotaFiscalResource;
use Mg\NotaFiscalServico\NotaFiscalServicoNegocioService;
use Mg\NotaFiscalServico\Resources\NotaFiscalServicoResource;

class NegocioResource extends Resource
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
        $ret['percentualdesconto'] = null;
        if ($ret['valordesconto'] > 0 && $ret['valorprodutos'] > 0) {
            $ret['percentualdesconto'] = ($ret['valordesconto'] / $ret['valorprodutos']) * 100;
        }
        $ret['sincronizado'] = true;
        $ret['usuario'] = $this->Usuario->usuario;
        $ret['Pdv'] = null;
        if (!empty($this->coddispositivoperfil)) {
            $ret['Pdv'] = [
                'coddispositivoperfil' => $this->coddispositivoperfil,
                'coddispositivo' => $this->DispositivoPerfil->coddispositivo,
                'apelido' => $this->DispositivoPerfil->nome(),
                'setor' => $this->DispositivoPerfil->Dispositivo?->Setor?->setor,
            ];
        }
        $ret['Pessoa'] = $this->Pessoa->toArray();
        $ret['Pessoa']['formapagamento'] = $this->Pessoa->FormaPagamento->formapagamento??null;
        $ret['Pessoa']['cidade'] = $this->Pessoa->Cidade->cidade??null;
        $ret['Pessoa']['uf'] = $this->Pessoa->Cidade->Estado->sigla??null;
        $ret['naturezaoperacao'] = $this->NaturezaOperacao->naturezaoperacao;
        $ret['venda'] = $this->NaturezaOperacao->venda;
        $ret['financeiro'] = $this->NaturezaOperacao->financeiro;
        $ret['operacao'] = $this->Operacao->operacao;
        $ret['negociostatus'] = $this->NegocioStatus->negociostatus;
        $ret['estoquelocal'] = $this->EstoqueLocal->estoquelocal;
        $ret['estoquelocaldestino'] = $this->EstoqueLocalDestino->estoquelocal ?? null;
        $ret['fantasia'] = $this->Pessoa->fantasia;
        $ret['fantasiavendedor'] = $this->PessoaVendedor->fantasia ?? null;
        // fatia de cada item/vale no desconto do pagamento (o PDV refaz o
        // rateio com ela, M5 doc-3)
        $fatias = PdvNegocioPagamentoService::ratearDesconto($this->resource);
        $ret['itens'] = NegocioProdutoBarraResource::collection($this->NegocioProdutoBarraS()->orderBy('alteracao', 'desc')->get())->resolve();
        foreach ($ret['itens'] as &$item) {
            $item['valordescontopagamento'] = $fatias[$item['uuid']] ?? null;
        }
        unset($item);
        // pagamentos e parcelas como o PDV le' (M5 doc-3)
        $ret['pagamentos'] = PdvNegocioPagamentoService::pagamentos($this->resource);
        $ret['parcelas'] = PdvNegocioPagamentoService::parcelas($this->resource);
        // formato novo (M4 doc-3)
        $ret['PagamentoS'] = PagamentoResource::collection($this->PagamentoS()->orderBy('codpagamento')->get());
        $ret['NegocioParcelaS'] = NegocioParcelaResource::collection($this->NegocioParcelaS()->orderBy('codnegocioparcela')->get());
        // Vale compras: bloco proprio do negocio, com os itens dentro de cada vale.
        // Vale inativo (excluido no PDV) viaja junto, como o item de mercadoria, para
        // o offline saber que a linha existe e nao tentar criar outra pelo mesmo uuid.
        // requisicoes que este negocio atende (TASK-55), no formato que o PDV manda
        $ret['requisicoes'] = \Mg\Requisicao\RequisicaoNegocioService::doNegocio($this->codnegocio);
        $ret['vales'] = NegocioValeResource::collection($this->NegocioValeS)->resolve();
        foreach ($ret['vales'] as &$vale) {
            $vale['valordescontopagamento'] = $fatias[$vale['uuid']] ?? null;
        }
        unset($vale);
        $ret['pixCob'] = PixCobResource::collection($this->PixCobS()->orderBy('criacao', 'desc')->get());
        $ret['PagarMePedidoS'] = PagarMePedidoResource::collection($this->PagarMePedidoS()->orderBy('criacao', 'desc')->get());
        $ret['SaurusPedidoS'] = SaurusPedidoResource::collection($this->SaurusPedidoS()->orderBy('criacao', 'desc')->get());
        $ret['titulos'] = TituloResource::collection(NegocioParcelaService::titulos($this->resource));
        $ret['notas'] = NotaFiscalResource::collection(
            NotaFiscal::with(['Filial', 'Pessoa', 'NaturezaOperacao', 'Operacao'])
                ->whereIn('codnotafiscal', function ($query) {
                    $query->select('nfpb.codnotafiscal')
                        ->distinct()
                        ->from('tblnegocioprodutobarra as npb')
                        ->join(
                            'tblnotafiscalprodutobarra as nfpb',
                            'nfpb.codnegocioprodutobarra',
                            '=',
                            'npb.codnegocioprodutobarra'
                        )
                        ->where('npb.codnegocio', $this->codnegocio);
                })
                ->orderBy('codnotafiscal')
                ->get()
        );
        // notas de servico do negocio: a do botao dele (TASK-292) e a do agrupamento (TASK-384)
        $ret['notasServico'] = NotaFiscalServicoResource::collection(
            NotaFiscalServicoNegocioService::doNegocio($this->codnegocio)
        );
        $ret['setor'] = $this->Setor->setor ?? null;
        $ret['anexos'] = NegocioAnexoService::listagem($this->codnegocio);
        $ret['MercosPedidoS'] = [];
        foreach ($this->MercosPedidoS as $mp) {
            $ret['MercosPedidoS'][] = $mp->only([
                'codmercospedido',
                'pedidoid',
                'numero',
                'condicaopagamento',
                'enderecoentrega',
                'faturamentoid'
            ]);
        }
        $ret['WooPedidoS'] = [];
        foreach ($this->WooPedidoNegocioS as $wpn) {
            $ret['WooPedidoS'][] = new WooPedidoResource($wpn->WooPedido);
        }        
        // o atendimento de copias que gerou o negocio (TASK-324)
        $ret['AtendimentoS'] = \Mg\Atendimento\AtendimentoSenhaService::doNegocio($this->codnegocio);
        //  = MercosPedidoResource
        return $ret;
    }

}
