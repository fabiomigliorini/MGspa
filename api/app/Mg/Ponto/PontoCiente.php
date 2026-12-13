<?php

namespace Mg\Ponto;

use Mg\MgModel;

/**
 * Ciente do espelho do ponto do período (TASK-312, TASK-316): pedido no fechamento, com a
 * assinatura desenhada, igual ao ciente da escala.
 */
class PontoCiente extends MgModel
{
    protected $table = 'tblpontociente';
    protected $primaryKey = 'codpontociente';

    protected $fillable = [
        'codperiodo',
        'codcolaborador',
        'descricao',
        'assinatura',
        'assinado',
        'aparelho',
        'ip',
        'codusuarioassinatura',
    ];

    protected $casts = [
        'codpontociente' => 'integer',
        'codperiodo' => 'integer',
        'codcolaborador' => 'integer',
        'assinado' => 'datetime',
        'codusuarioassinatura' => 'integer',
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
