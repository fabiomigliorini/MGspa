<?php

namespace Mg\NotaFiscalServico;

use Mg\MgModel;
use Mg\Negocio\Negocio;

/**
 * Um negocio de uma nota de servico (TASK-384). A do botao do negocio tem um; a do agrupamento
 * de titulos, todos os negocios que entraram nela.
 */
class NotaFiscalServicoNegocio extends MgModel
{
    protected $table = 'tblnotafiscalserviconegocio';
    protected $primaryKey = 'codnotafiscalserviconegocio';

    protected $fillable = [
        'codnotafiscalservico',
        'codnegocio',
    ];

    protected $casts = [
        'codnotafiscalserviconegocio' => 'integer',
        'codnotafiscalservico' => 'integer',
        'codnegocio' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function NotaFiscalServico()
    {
        return $this->belongsTo(NotaFiscalServico::class, 'codnotafiscalservico', 'codnotafiscalservico');
    }

    public function Negocio()
    {
        return $this->belongsTo(Negocio::class, 'codnegocio', 'codnegocio');
    }
}
