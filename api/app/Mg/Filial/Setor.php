<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:43:08
 */

namespace Mg\Filial;

use Mg\MgModel;
use Mg\Rh\Indicador;
use Mg\Dispositivo\Dispositivo;
use Mg\Rh\PeriodoColaborador;
use Mg\Filial\TipoSetor;
use Mg\Filial\UnidadeNegocio;

class Setor extends MgModel
{
    protected $table = 'tblsetor';
    protected $primaryKey = 'codsetor';


    protected $fillable = [
        'celular',
        'codtiposetor',
        'codunidadenegocio',
        'inativo',
        'indicadorcaixa',
        'indicadorcoletivo',
        'indicadorfila',
        'indicadorvendedor',
        'setor',
        'slug',
        'telefone'
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codsetor' => 'integer',
        'codtiposetor' => 'integer',
        'codunidadenegocio' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'inativo' => 'datetime',
        'indicadorcaixa' => 'boolean',
        'indicadorcoletivo' => 'boolean',
        'indicadorfila' => 'boolean',
        'indicadorvendedor' => 'boolean'
    ];


    // Chaves Estrangeiras
    public function TipoSetor()
    {
        return $this->belongsTo(TipoSetor::class, 'codtiposetor', 'codtiposetor');
    }

    public function UnidadeNegocio()
    {
        return $this->belongsTo(UnidadeNegocio::class, 'codunidadenegocio', 'codunidadenegocio');
    }


    // Tabelas Filhas
    public function IndicadorS()
    {
        return $this->hasMany(Indicador::class, 'codsetor', 'codsetor');
    }

    public function DispositivoS()
    {
        return $this->hasMany(Dispositivo::class, 'codsetor', 'codsetor');
    }

    public function PeriodoColaboradorS()
    {
        return $this->hasMany(PeriodoColaborador::class, 'codsetor', 'codsetor');
    }

}
