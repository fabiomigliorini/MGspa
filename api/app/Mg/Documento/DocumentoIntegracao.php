<?php

namespace Mg\Documento;

use Mg\MgModel;

/**
 * O modelo que cada integração usa (TASK-337, doc-11): a tela "Integrações dos documentos"
 * marca, por exemplo, qual modelo é o termo de adesão. Uma linha por integração.
 */
class DocumentoIntegracao extends MgModel
{
    protected $table = 'tbldocumentointegracao';
    protected $primaryKey = 'coddocumentointegracao';

    protected $fillable = [
        'integracao',
        'coddocumentomodelo',
    ];

    protected $casts = [
        'coddocumentointegracao' => 'integer',
        'coddocumentomodelo' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function DocumentoModelo()
    {
        return $this->belongsTo(DocumentoModelo::class, 'coddocumentomodelo', 'coddocumentomodelo');
    }
}
