<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Abertura especial da unidade numa data (domingo de dezembro, sábado da volta às aulas).
 */
class EscalaAbertura extends MgModel
{
    protected $table = 'tblescalaabertura';
    protected $primaryKey = 'codescalaabertura';

    protected $fillable = [
        'codunidadenegocio',
        'data',
        'observacao',
    ];

    protected $casts = [
        'codescalaabertura' => 'integer',
        'codunidadenegocio' => 'integer',
        'data' => 'date',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function UnidadeNegocio()
    {
        return $this->belongsTo(\Mg\Filial\UnidadeNegocio::class, 'codunidadenegocio', 'codunidadenegocio');
    }
}
