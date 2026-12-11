<?php

namespace Mg\Ponto;

use Mg\MgModel;

/**
 * Atestado e os outros abonos do colaborador (TASK-312): atestado médico,
 * amamentação, consulta de filho, vestibular ou abono. Em dias inteiros ou em
 * horas; a foto ou o PDF do documento no disco `atestado`. O ponto e a escala leem.
 */
class Atestado extends MgModel
{
    protected $table = 'tblatestado';
    protected $primaryKey = 'codatestado';

    protected $fillable = [
        'codcolaborador',
        'tipo',
        'inicio',
        'fim',
        'horainicio',
        'horafim',
        'emissao',
        'medico',
        'crm',
        'cid',
        'motivo',
        'arquivo',
        'observacoes',
    ];

    protected $casts = [
        'codatestado' => 'integer',
        'codcolaborador' => 'integer',
        'inicio' => 'date',
        'fim' => 'date',
        'emissao' => 'date',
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
