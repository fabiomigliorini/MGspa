<?php

namespace Mg;

use Illuminate\Pagination\Paginator;

/**
 * Paginador do simplePaginate(): nao conta registros. Lista nao mostra total e a tela sabe que
 * acabou quando vem menos do que ela pediu (TASK-398).
 *
 * O last_page e' so' para quem ainda anda por ele (aba ou aparelho com a versao antiga do app, que
 * senao pararia na primeira pagina): a proxima, se houver, ou esta. Nao e' a ultima de verdade.
 */
class PaginadorSemTotal extends Paginator
{
    public function toArray()
    {
        return array_merge(parent::toArray(), [
            'last_page' => $this->currentPage() + ($this->hasMorePages() ? 1 : 0),
        ]);
    }
}
