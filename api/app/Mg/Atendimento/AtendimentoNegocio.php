<?php

namespace Mg\Atendimento;

use Mg\MgModel;
use Mg\Negocio\Negocio;

/**
 * Um negócio do atendimento (TASK-331). O atendimento pode ter mais de um: o cancelado e o que nasceu no
 * lugar dele, o duplicado.
 */
class AtendimentoNegocio extends MgModel
{
    protected $table = 'tblatendimentonegocio';
    protected $primaryKey = 'codatendimentonegocio';

    protected $fillable = [
        'codatendimento',
        'codnegocio',
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codatendimento' => 'integer',
        'codatendimentonegocio' => 'integer',
        'codnegocio' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
    ];

    // Chaves Estrangeiras
    public function Atendimento()
    {
        return $this->belongsTo(Atendimento::class, 'codatendimento', 'codatendimento');
    }

    public function Negocio()
    {
        return $this->belongsTo(Negocio::class, 'codnegocio', 'codnegocio');
    }
}
