<?php

namespace Mg\Ponto;

use Mg\Colaborador\Colaborador;
use Mg\MgModel;

/**
 * Um relógio de ponto em que o colaborador bate (TASK-359). O Sincronizar só manda o
 * colaborador aos relógios dele.
 */
class ColaboradorRelogioPonto extends MgModel
{
    protected $table = 'tblcolaboradorrelogioponto';
    protected $primaryKey = 'codcolaboradorrelogioponto';

    protected $fillable = [
        'codcolaborador',
        'codrelogioponto',
    ];

    protected $casts = [
        'codcolaboradorrelogioponto' => 'integer',
        'codcolaborador' => 'integer',
        'codrelogioponto' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'codcolaborador', 'codcolaborador');
    }

    public function RelogioPonto()
    {
        return $this->belongsTo(RelogioPonto::class, 'codrelogioponto', 'codrelogioponto');
    }
}
