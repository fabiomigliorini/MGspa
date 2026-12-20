<?php

namespace Mg\Ponto;

use Mg\MgModel;

/**
 * O dia do ponto (TASK-339, doc-12): a escala viva e a conta do dia, um por
 * colaborador e data. T trabalha, F folga, H feriado (não trabalha e não conta
 * como folga). Os turnos ficam na tblpontodiahorario, cada um no seu setor, e as
 * contas na tblpontodiatotalizador.
 */
class PontoDia extends MgModel
{
    protected $table = 'tblpontodia';
    protected $primaryKey = 'codpontodia';

    protected $fillable = [
        'codescalasemana',
        'codcolaborador',
        'data',
        'tipo',
        'carga',
        'motivo',
        'codpontodiacompensada',
    ];

    protected $casts = [
        'codpontodia' => 'integer',
        'codescalasemana' => 'integer',
        'codcolaborador' => 'integer',
        'data' => 'date',
        'carga' => 'integer',
        'codpontodiacompensada' => 'integer',
        'correcao' => 'datetime',
        'codusuariocorrecao' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function EscalaSemana()
    {
        return $this->belongsTo(\Mg\Escala\EscalaSemana::class, 'codescalasemana', 'codescalasemana');
    }

    public function Colaborador()
    {
        return $this->belongsTo(\Mg\Colaborador\Colaborador::class, 'codcolaborador', 'codcolaborador');
    }
}
