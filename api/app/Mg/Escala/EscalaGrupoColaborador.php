<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Colaborador no grupo de rodízio (um grupo por colaborador).
 */
class EscalaGrupoColaborador extends MgModel
{
    protected $table = 'tblescalagrupocolaborador';
    protected $primaryKey = 'codescalagrupocolaborador';

    protected $fillable = [
        'codescalagrupo',
        'codcolaborador',
    ];

    protected $casts = [
        'codescalagrupocolaborador' => 'integer',
        'codescalagrupo' => 'integer',
        'codcolaborador' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function EscalaGrupo()
    {
        return $this->belongsTo(EscalaGrupo::class, 'codescalagrupo', 'codescalagrupo');
    }

    public function Colaborador()
    {
        return $this->belongsTo(\Mg\Colaborador\Colaborador::class, 'codcolaborador', 'codcolaborador');
    }
}
