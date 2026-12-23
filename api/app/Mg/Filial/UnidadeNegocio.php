<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:42:55
 */

namespace Mg\Filial;

use Mg\MgModel;
use Mg\Rh\Indicador;
use Mg\Filial\Setor;
use Mg\Filial\Filial;

class UnidadeNegocio extends MgModel
{
    protected $table = 'tblunidadenegocio';
    protected $primaryKey = 'codunidadenegocio';


    protected $fillable = [
        'codfilial',
        'descricao',
        'inativo',
        'abresabado'
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codfilial' => 'integer',
        'codunidadenegocio' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'inativo' => 'datetime',
        'abresabado' => 'boolean'
    ];


    // Chaves Estrangeiras
    public function Filial()
    {
        return $this->belongsTo(Filial::class, 'codfilial', 'codfilial');
    }


    // Tabelas Filhas
    public function IndicadorS()
    {
        return $this->hasMany(Indicador::class, 'codunidadenegocio', 'codunidadenegocio');
    }

    public function SetorS()
    {
        return $this->hasMany(Setor::class, 'codunidadenegocio', 'codunidadenegocio');
    }

}
