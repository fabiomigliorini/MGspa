<?php

namespace Mg\Colaborador;

use Mg\MgModel;

/**
 * Trecho do horário padrão do colaborador, em cada dia de segunda (diasemana 1) a sábado (6) (doc-10).
 */
class ColaboradorHorario extends MgModel
{
    protected $table = 'tblcolaboradorhorario';
    protected $primaryKey = 'codcolaboradorhorario';

    protected $fillable = [
        'codcolaborador',
        'diasemana',
        'inicio',
        'fim',
    ];

    protected $casts = [
        'codcolaboradorhorario' => 'integer',
        'codcolaborador' => 'integer',
        'diasemana' => 'integer',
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
