<?php

namespace Mg\Marca;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A marca para a lista e o detalhe do estoque (TASK-348). Os numeros
 * congelados da tblmarca (ABC, vendas, faltando/sobrando) ficam de fora ate a
 * TASK-347; as contagens de produtos vem do MarcaService quando calculadas.
 */
class MarcaResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'codmarca' => $this->codmarca,
            'marca' => $this->marca,
            'site' => (bool) $this->site,
            'controlada' => (bool) $this->controlada,
            'abcignorar' => (bool) $this->abcignorar,
            'descricaosite' => $this->descricaosite,
            'codmidia' => $this->codmidia,
            'inativo' => $this->inativo,
            'criacao' => $this->criacao,
            'codusuariocriacao' => $this->codusuariocriacao,
            'alteracao' => $this->alteracao,
            'codusuarioalteracao' => $this->codusuarioalteracao,
            // na lista: produtos ativos e quantos deles no site
            'produtosativos' => $this->when(isset($this->produtosativos), fn () => (int) $this->produtosativos),
            'produtossite' => $this->when(isset($this->produtossite), fn () => (int) $this->produtossite),
            // no detalhe: o resumo
            'resumo' => $this->when(isset($this->resumo), fn () => $this->resumo),
        ];
    }
}
