<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:43:34
 */

namespace Mg\Rh;

use Mg\MgModel;
use Mg\Rh\ColaboradorRubrica;
use Mg\Colaborador\Colaborador;
use Mg\Filial\Setor;
use Mg\Rh\Periodo;
use Mg\Titulo\Titulo;
use Mg\Ponto\RelogioPontoAmarracaoService;

class PeriodoColaborador extends MgModel
{
    protected $table = 'tblperiodocolaborador';
    protected $primaryKey = 'codperiodocolaborador';


    protected $fillable = [
        'codcolaborador',
        'codperiodo',
        'codsetor',
        'codtitulo',
        'encerramento',
        'faltas',
        'gestor',
        'status',
        'valortotal'
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codcolaborador' => 'integer',
        'codperiodo' => 'integer',
        'codperiodocolaborador' => 'integer',
        'codsetor' => 'integer',
        'codtitulo' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'encerramento' => 'datetime',
        'faltas' => 'integer',
        'gestor' => 'boolean',
        'valortotal' => 'float'
    ];


    /**
     * Setor gravado em outra unidade: o colaborador ganha os relógios de ponto dela
     * (TASK-359). Vale para as três portas: incluir no período, mudar o setor e copiar
     * o período (essa não muda a unidade).
     */
    protected static function booted()
    {
        static::created(function (PeriodoColaborador $pc) {
            RelogioPontoAmarracaoService::setorGravado($pc, null, true);
        });
        static::updated(function (PeriodoColaborador $pc) {
            if ($pc->wasChanged('codsetor')) {
                RelogioPontoAmarracaoService::setorGravado($pc, $pc->getOriginal('codsetor'), false);
            }
        });
    }

    // Chaves Estrangeiras
    public function Colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'codcolaborador', 'codcolaborador');
    }

    public function Periodo()
    {
        return $this->belongsTo(Periodo::class, 'codperiodo', 'codperiodo');
    }

    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }

    public function Titulo()
    {
        return $this->belongsTo(Titulo::class, 'codtitulo', 'codtitulo');
    }


    // Tabelas Filhas
    public function ColaboradorRubricaS()
    {
        return $this->hasMany(ColaboradorRubrica::class, 'codperiodocolaborador', 'codperiodocolaborador');
    }

    public function PeriodoColaboradorAcertoS()
    {
        return $this->hasMany(PeriodoColaboradorAcerto::class, 'codperiodocolaborador', 'codperiodocolaborador');
    }
}
