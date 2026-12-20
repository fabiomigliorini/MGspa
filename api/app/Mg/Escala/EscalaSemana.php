<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Semana da escala de uma unidade (segunda a domingo): R rascunho, P publicada.
 */
class EscalaSemana extends MgModel
{
    protected $table = 'tblescalasemana';
    protected $primaryKey = 'codescalasemana';

    protected $fillable = [
        'codunidadenegocio',
        'inicio',
        'status',
        'publicacao',
        'codusuariopublicacao',
    ];

    protected $casts = [
        'codescalasemana' => 'integer',
        'codunidadenegocio' => 'integer',
        'inicio' => 'date',
        'publicacao' => 'datetime',
        'codusuariopublicacao' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function UnidadeNegocio()
    {
        return $this->belongsTo(\Mg\Filial\UnidadeNegocio::class, 'codunidadenegocio', 'codunidadenegocio');
    }

    public function PontoDiaS()
    {
        return $this->hasMany(\Mg\Ponto\PontoDia::class, 'codescalasemana', 'codescalasemana');
    }

    public function EscalaCienteS()
    {
        return $this->hasMany(EscalaCiente::class, 'codescalasemana', 'codescalasemana');
    }

    public function UsuarioPublicacao()
    {
        return $this->belongsTo(\Mg\Usuario\Usuario::class, 'codusuariopublicacao', 'codusuario');
    }
}
