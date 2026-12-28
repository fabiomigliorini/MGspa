<?php

namespace Mg\Portador;

use Mg\MgModel;
use Mg\Usuario\Usuario;

/**
 * O fluxo do dinheiro (TASK-276): para onde um portador em especie pode
 * mandar dinheiro, com sentido (A -> B nao da' B -> A). Amarra portador com
 * portador, nunca usuario com portador. Mantido pelo Financeiro no detalhe do
 * portador (PortadorFluxoService).
 */
class PortadorFluxo extends MgModel
{
    protected $table = 'tblportadorfluxo';
    protected $primaryKey = 'codportadorfluxo';

    protected $fillable = [
        'codportador',
        'codportadordestino',
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codportador' => 'integer',
        'codportadordestino' => 'integer',
        'codportadorfluxo' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
    ];

    // Chaves Estrangeiras
    public function Portador()
    {
        return $this->belongsTo(Portador::class, 'codportador', 'codportador');
    }

    public function Destino()
    {
        return $this->belongsTo(Portador::class, 'codportadordestino', 'codportador');
    }

    public function UsuarioCriacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocriacao', 'codusuario');
    }

    public function UsuarioAlteracao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioalteracao', 'codusuario');
    }
}
