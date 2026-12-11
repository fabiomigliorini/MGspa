<?php

namespace Mg\Escala;

use Mg\MgModel;

/**
 * Ciente da escala pedido ao colaborador (na publicação ou quando o dia dele muda) e a assinatura desenhada.
 */
class EscalaCiente extends MgModel
{
    protected $table = 'tblescalaciente';
    protected $primaryKey = 'codescalaciente';

    protected $fillable = [
        'codescalasemana',
        'codcolaborador',
        'descricao',
        'assinatura',
        'assinado',
        'aparelho',
        'ip',
        'codusuarioassinatura',
    ];

    protected $casts = [
        'codescalaciente' => 'integer',
        'codescalasemana' => 'integer',
        'codcolaborador' => 'integer',
        'assinado' => 'datetime',
        'codusuarioassinatura' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function EscalaSemana()
    {
        return $this->belongsTo(EscalaSemana::class, 'codescalasemana', 'codescalasemana');
    }

    public function Colaborador()
    {
        return $this->belongsTo(\Mg\Colaborador\Colaborador::class, 'codcolaborador', 'codcolaborador');
    }

    public function UsuarioAssinatura()
    {
        return $this->belongsTo(\Mg\Usuario\Usuario::class, 'codusuarioassinatura', 'codusuario');
    }
}
