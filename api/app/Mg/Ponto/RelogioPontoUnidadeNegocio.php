<?php

namespace Mg\Ponto;

use Mg\Filial\UnidadeNegocio;
use Mg\MgModel;

/**
 * Uma unidade de negócio que bate num relógio de ponto (TASK-359): o Administrativo
 * bate no relógio do Depósito. Quem entra na unidade ganha os relógios dela.
 */
class RelogioPontoUnidadeNegocio extends MgModel
{
    protected $table = 'tblrelogiopontounidadenegocio';
    protected $primaryKey = 'codrelogiopontounidadenegocio';

    protected $fillable = [
        'codrelogioponto',
        'codunidadenegocio',
    ];

    protected $casts = [
        'codrelogiopontounidadenegocio' => 'integer',
        'codrelogioponto' => 'integer',
        'codunidadenegocio' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function RelogioPonto()
    {
        return $this->belongsTo(RelogioPonto::class, 'codrelogioponto', 'codrelogioponto');
    }

    public function UnidadeNegocio()
    {
        return $this->belongsTo(UnidadeNegocio::class, 'codunidadenegocio', 'codunidadenegocio');
    }
}
