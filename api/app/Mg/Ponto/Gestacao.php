<?php

namespace Mg\Ponto;

use Mg\MgModel;

/**
 * Gestação da colaboradora (TASK-312): até 5 meses depois do parto (convenção) a
 * hora no banco vira aviso no ponto, e o RH decide (TASK-336). Na perda, até a 23ª semana conta como aborto (2 semanas);
 * dali em diante, como parto.
 */
class Gestacao extends MgModel
{
    protected $table = 'tblgestacao';
    protected $primaryKey = 'codgestacao';

    protected $fillable = [
        'codcolaborador',
        'inicio',
        'previsaoparto',
        'parto',
        'perda',
        'semanasperda',
        'observacoes',
    ];

    protected $casts = [
        'codgestacao' => 'integer',
        'codcolaborador' => 'integer',
        'inicio' => 'date',
        'previsaoparto' => 'date',
        'parto' => 'date',
        'perda' => 'date',
        'semanasperda' => 'integer',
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
