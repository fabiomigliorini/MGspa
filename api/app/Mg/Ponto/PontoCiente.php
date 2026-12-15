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
        'codrostoconfirmacao',
        'semrosto',
    ];

    protected $casts = [
        'codpontociente' => 'integer',
        'codperiodo' => 'integer',
        'codcolaborador' => 'integer',
        'assinado' => 'datetime',
        'codusuarioassinatura' => 'integer',
        'codrostoconfirmacao' => 'integer',
        'semrosto' => 'boolean',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Colaborador()
    {
        return $this->belongsTo(\Mg\Colaborador\Colaborador::class, 'codcolaborador', 'codcolaborador');
    }

    /** A selfie que confirmou a assinatura (TASK-320). */
    public function RostoConfirmacao()
    {
        return $this->belongsTo(\Mg\Rosto\RostoConfirmacao::class, 'codrostoconfirmacao', 'codrostoconfirmacao');
    }
}
