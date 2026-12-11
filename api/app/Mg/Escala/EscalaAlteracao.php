<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Alteração de um dia já publicado: antes, depois, motivo e, na troca de folga, com quem.
 */
class EscalaAlteracao extends MgModel
{
    protected $table = 'tblescalaalteracao';
    protected $primaryKey = 'codescalaalteracao';

    protected $fillable = [
        'codescaladia',
        'antes',
        'depois',
        'motivo',
        'codcolaboradortroca',
    ];

    protected $casts = [
        'codescalaalteracao' => 'integer',
        'codescaladia' => 'integer',
        'antes' => 'array',
        'depois' => 'array',
        'codcolaboradortroca' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function EscalaDia()
    {
        return $this->belongsTo(EscalaDia::class, 'codescaladia', 'codescaladia');
    }

    public function ColaboradorTroca()
    {
        return $this->belongsTo(\Mg\Colaborador\Colaborador::class, 'codcolaboradortroca', 'codcolaborador');
    }
}
