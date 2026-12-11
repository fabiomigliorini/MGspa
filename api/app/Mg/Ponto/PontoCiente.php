<?php

namespace Mg\Ponto;

use Mg\MgModel;

/**
 * Ciente do espelho do mês do ponto (TASK-312): pedido no fechamento do mês, com a
 * assinatura desenhada, igual ao ciente da escala.
 */
class PontoCiente extends MgModel
{
    protected $table = 'tblpontociente';
    protected $primaryKey = 'codpontociente';

    protected $fillable = [
        'codpontomes',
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
        'codpontomes' => 'integer',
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
