<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Diária: prevista (percentual null) ou executada (percentual), com o título a pagar da executada.
 */
class Diaria extends MgModel
{
    protected $table = 'tbldiaria';
    protected $primaryKey = 'coddiaria';

    protected $fillable = [
        'codpessoa',
        'codcolaborador',
        'data',
        'codunidadenegocio',
        'codsetor',
        'horario',
        'valor',
        'percentual',
        'execucao',
        'codusuarioexecucao',
        'codtitulo',
        'observacao',
    ];

    protected $casts = [
        'coddiaria' => 'integer',
        'codpessoa' => 'integer',
        'codcolaborador' => 'integer',
        'data' => 'date',
        'codunidadenegocio' => 'integer',
        'codsetor' => 'integer',
        'horario' => 'array',
        'valor' => 'float',
        'percentual' => 'float',
        'execucao' => 'datetime',
        'codusuarioexecucao' => 'integer',
        'codtitulo' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Pessoa()
    {
        return $this->belongsTo(\Mg\Pessoa\Pessoa::class, 'codpessoa', 'codpessoa');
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

    public function Titulo()
    {
        return $this->belongsTo(\Mg\Titulo\Titulo::class, 'codtitulo', 'codtitulo');
    }
}
