<?php

namespace Mg\Caixa;

use Mg\MgModel;
use Mg\Usuario\Usuario;

/**
 * Corte da conta corrente da maquineta de parceiro (TASK-305): o periodo vai
 * do corte anterior (exclusive) ate' este (inclusive); depois do ultimo, o
 * periodo em aberto, ate' hoje. Sem status: Dividir cria, Juntar apaga.
 * `saldo` = o que deviamos ao parceiro no corte, recalculado a cada
 * lancamento da maquineta (CaixaItemContaService::recalcularCortes).
 */
class CaixaItemCorte extends MgModel
{
    protected $table = 'tblcaixaitemcorte';
    protected $primaryKey = 'codcaixaitemcorte';

    protected $fillable = [
        'codcaixaitem',
        'corte',
        'saldo',
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codcaixaitem' => 'integer',
        'codcaixaitemcorte' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'corte' => 'datetime',
        'criacao' => 'datetime',
        'saldo' => 'float',
    ];

    // Chaves Estrangeiras
    public function CaixaItem()
    {
        return $this->belongsTo(CaixaItem::class, 'codcaixaitem', 'codcaixaitem');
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
