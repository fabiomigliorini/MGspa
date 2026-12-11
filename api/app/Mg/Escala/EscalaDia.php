<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Dia de um colaborador na escala: T trabalha, F folga, H feriado (não trabalha e não conta como folga).
 */
class EscalaDia extends MgModel
{
    protected $table = 'tblescaladia';
    protected $primaryKey = 'codescaladia';

    protected $fillable = [
        'codescalasemana',
        'codcolaborador',
        'data',
        'tipo',
        'codunidadenegocio',
        'codsetor',
        'horario',
        'motivo',
        'confirmada',
        'confirmacao',
        'codusuarioconfirmacao',
    ];

    protected $casts = [
        'codescaladia' => 'integer',
        'codescalasemana' => 'integer',
        'codcolaborador' => 'integer',
        'data' => 'date',
        'codunidadenegocio' => 'integer',
        'codsetor' => 'integer',
        'horario' => 'array',
        'confirmada' => 'boolean',
        'confirmacao' => 'datetime',
        'codusuarioconfirmacao' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function EscalaSemana()
    {
        return $this->belongsTo(EscalaSemana::class, 'codescalasemana', 'codescalasemana');
    }

    public function Colaborador()
    {
        return $this->belongsTo(\Mg\Colaborador\Colaborador::class, 'codcolaborador', 'codcolaborador');
    }

    public function UnidadeNegocio()
    {
        return $this->belongsTo(\Mg\Filial\UnidadeNegocio::class, 'codunidadenegocio', 'codunidadenegocio');
    }

    public function Setor()
    {
        return $this->belongsTo(\Mg\Filial\Setor::class, 'codsetor', 'codsetor');
    }

    public function EscalaAlteracaoS()
    {
        return $this->hasMany(EscalaAlteracao::class, 'codescaladia', 'codescaladia');
    }
}
