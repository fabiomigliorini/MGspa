<?php

namespace Mg\Filial;

use Mg\MgModel;

/**
 * Trecho do horário padrão da loja, em cada dia de segunda (diasemana 1) a sábado (6) (doc-10).
 * O domingo não tem padrão: domingo aberto é o horário de uma data (tblescalaabertura).
 */
class UnidadeNegocioHorario extends MgModel
{
    protected $table = 'tblunidadenegociohorario';
    protected $primaryKey = 'codunidadenegociohorario';

    protected $fillable = [
        'codunidadenegocio',
        'diasemana',
        'inicio',
        'fim',
    ];

    protected $casts = [
        'codunidadenegociohorario' => 'integer',
        'codunidadenegocio' => 'integer',
        'diasemana' => 'integer',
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
