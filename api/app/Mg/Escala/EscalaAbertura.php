<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Horário da loja numa data (doc-10): o horário diferente do padrão (volta às aulas, Natal até mais
 * tarde) e, no sábado de quem não abre todo sábado e no domingo, a loja aberta naquele dia.
 */
class EscalaAbertura extends MgModel
{
    protected $table = 'tblescalaabertura';
    protected $primaryKey = 'codescalaabertura';

    protected $fillable = [
        'codunidadenegocio',
        'data',
        'observacao',
        'horario',
    ];

    protected $casts = [
        'codescalaabertura' => 'integer',
        'codunidadenegocio' => 'integer',
        'data' => 'date',
        // [["07:30", "12:00"], ...]
        'horario' => 'array',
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
