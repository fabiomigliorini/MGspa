<?php

namespace Mg\Documento;

use Mg\MgModel;

/**
 * O modelo de documento (TASK-337, doc-11): o nome e o texto, em HTML do editor, com os
 * campos do cadastro marcados (<span data-campo="pessoa.nome">). Na emissão, os campos se
 * preenchem com o cadastro e o texto fica congelado no documento.
 */
class DocumentoModelo extends MgModel
{
    protected $table = 'tbldocumentomodelo';
    protected $primaryKey = 'coddocumentomodelo';

    protected $fillable = [
        'documentomodelo',
        'texto',
        'inativo',
    ];

    protected $casts = [
        'coddocumentomodelo' => 'integer',
        'inativo' => 'datetime',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function DocumentoS()
    {
        return $this->hasMany(Documento::class, 'coddocumentomodelo', 'coddocumentomodelo');
    }
}
