<?php

namespace Mg\Atendimento;

use Mg\MgModel;
use Mg\Negocio\Negocio;

/**
 * Um negócio da senha (TASK-331). A senha pode ter mais de um: o cancelado e o que nasceu no
 * lugar dele, o duplicado.
 */
class AtendimentoSenhaNegocio extends MgModel
{
    protected $table = 'tblatendimentosenhanegocio';
    protected $primaryKey = 'codatendimentosenhanegocio';

    protected $fillable = [
        'codatendimentosenha',
        'codnegocio',
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codatendimentosenha' => 'integer',
        'codatendimentosenhanegocio' => 'integer',
        'codnegocio' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
    ];

    // Chaves Estrangeiras
    public function AtendimentoSenha()
    {
        return $this->belongsTo(AtendimentoSenha::class, 'codatendimentosenha', 'codatendimentosenha');
    }

    public function Negocio()
    {
        return $this->belongsTo(Negocio::class, 'codnegocio', 'codnegocio');
    }
}
