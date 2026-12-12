<?php

namespace Mg\Midia;

use Mg\MgModel;
use Mg\Pessoa\PessoaMidia;
use Mg\Usuario\Usuario;

/**
 * Um arquivo de imagem do motor midia (TASK-82). O arquivo mora no disco,
 * pelo uuid; a linha guarda o tipo e as medidas do original.
 * inativo = na lixeira.
 */
class Midia extends MgModel
{
    protected $table = 'tblmidia';
    protected $primaryKey = 'codmidia';

    protected $fillable = [
        'uuid',
        'tipo',
        'extensao',
        'largura',
        'altura',
        'bytes',
        'inativo',
    ];

    protected $casts = [
        'codmidia' => 'integer',
        'tipo' => MidiaTipo::class,
        'largura' => 'integer',
        'altura' => 'integer',
        'bytes' => 'integer',
        'inativo' => 'datetime',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function PessoaMidia()
    {
        return $this->hasOne(PessoaMidia::class, 'codmidia', 'codmidia');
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
