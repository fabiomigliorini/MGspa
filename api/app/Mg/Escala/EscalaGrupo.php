<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Grupo de rodízio dentro do setor: os dias de folga, na ordem do giro (1 seg ... 6 sáb), e quem está nele.
 */
class EscalaGrupo extends MgModel
{
    protected $table = 'tblescalagrupo';
    protected $primaryKey = 'codescalagrupo';

    protected $fillable = [
        'codsetor',
        'grupo',
        'dias',
        'inativo',
    ];

    protected $casts = [
        'codescalagrupo' => 'integer',
        'codsetor' => 'integer',
        'dias' => 'array',
        'inativo' => 'datetime',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Setor()
    {
        return $this->belongsTo(\Mg\Filial\Setor::class, 'codsetor', 'codsetor');
    }

    public function EscalaGrupoColaboradorS()
    {
        return $this->hasMany(EscalaGrupoColaborador::class, 'codescalagrupo', 'codescalagrupo');
    }
}
