<?php

namespace Mg\Dispositivo;

use Mg\MgModel;
use Mg\Usuario\Usuario;

// Historico do IP e da localizacao que o perfil informou (TASK-46): uma linha por periodo no
// mesmo lugar, de criacao (a 1a sincronizacao) a alteracao (a ultima), com quantas foram. O atual
// e' a ultima linha.
class DispositivoPerfilLocalizacao extends MgModel
{
    protected $table = 'tbldispositivoperfillocalizacao';
    protected $primaryKey = 'coddispositivoperfillocalizacao';


    protected $fillable = [
        'coddispositivoperfil',
        'ip',
        'latitude',
        'longitude',
        'precisao',
        'sincronizacoes'
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'coddispositivoperfil' => 'integer',
        'coddispositivoperfillocalizacao' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'precisao' => 'float',
        'sincronizacoes' => 'integer'
    ];


    // Chaves Estrangeiras
    public function DispositivoPerfil()
    {
        return $this->belongsTo(DispositivoPerfil::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function UsuarioAlteracao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioalteracao', 'codusuario');
    }

    public function UsuarioCriacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocriacao', 'codusuario');
    }
}
