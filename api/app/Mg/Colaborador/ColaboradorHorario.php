<?php

namespace Mg\Colaborador;

use Mg\MgModel;

/**
 * Trecho do horário padrão do colaborador: um conjunto para segunda a sexta e outro para o sábado (doc-10).
 */
class ColaboradorHorario extends MgModel
{
    protected $table = 'tblcolaboradorhorario';
    protected $primaryKey = 'codcolaboradorhorario';

    protected $fillable = [
        'codcolaborador',
        'sabado',
        'inicio',
        'fim',
    ];

    protected $casts = [
        'codcolaboradorhorario' => 'integer',
        'codcolaborador' => 'integer',
        'sabado' => 'boolean',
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
