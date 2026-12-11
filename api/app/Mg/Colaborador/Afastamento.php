<?php

namespace Mg\Colaborador;

use Mg\MgModel;

/**
 * Afastamento do colaborador fora as férias (maternidade, atestado, INSS...). Aparece na escala (doc-10).
 */
class Afastamento extends MgModel
{
    protected $table = 'tblafastamento';
    protected $primaryKey = 'codafastamento';

    protected $fillable = [
        'codcolaborador',
        'inicio',
        'fim',
        'motivo',
        'observacoes',
    ];

    protected $casts = [
        'codafastamento' => 'integer',
        'codcolaborador' => 'integer',
        'inicio' => 'date',
        'fim' => 'date',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Colaborador()
    {
        return $this->belongsTo(\Mg\Colaborador\Colaborador::class, 'codcolaborador', 'codcolaborador');
    }
}
