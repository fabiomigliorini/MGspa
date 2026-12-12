<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Grupo de rodízio dentro do setor: os dias de folga, na ordem do giro (1 seg ... 6 sáb), e quem está nele.
 * vem: quantos do grupo vêm (trabalham) em cada dia de folga, {dia: quantos}; no dia com número folgam os
 * outros, e os dias sem número dividem por igual quem sobra. Vazio = folgas divididas por igual.
 */
class EscalaGrupo extends MgModel
{
    protected $table = 'tblescalagrupo';
    protected $primaryKey = 'codescalagrupo';

    protected $fillable = [
        'codsetor',
        'grupo',
        'dias',
        'vem',
        'inativo',
    ];

    protected $casts = [
        'codescalagrupo' => 'integer',
        'codsetor' => 'integer',
        'dias' => 'array',
        'vem' => 'array',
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
