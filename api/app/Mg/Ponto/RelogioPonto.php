<?php

namespace Mg\Ponto;

use Mg\MgModel;

/**
 * Relógio de ponto (REP) de uma unidade. O modelo diz qual driver baixa as batidas (TASK-307).
 */
class RelogioPonto extends MgModel
{
    protected $table = 'tblrelogioponto';
    protected $primaryKey = 'codrelogioponto';

    protected $fillable = [
        'relogioponto',
        'codunidadenegocio',
        'modelo',
        'endereco',
        'usuario',
        'senha',
    ];

    protected $hidden = [
        'senha',
    ];

    protected $casts = [
        'codrelogioponto' => 'integer',
        'codunidadenegocio' => 'integer',
        'senha' => 'encrypted',   // criptografada em repouso; nunca sai na resposta
        'ultimaleitura' => 'datetime',
        'inativo' => 'datetime',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function UnidadeNegocio()
    {
        return $this->belongsTo(\Mg\Filial\UnidadeNegocio::class, 'codunidadenegocio', 'codunidadenegocio');
    }

    // Tabelas Filhas

    /** As unidades que batem neste relógio (TASK-359). */
    public function RelogioPontoUnidadeNegocioS()
    {
        return $this->hasMany(RelogioPontoUnidadeNegocio::class, 'codrelogioponto', 'codrelogioponto');
    }
}
