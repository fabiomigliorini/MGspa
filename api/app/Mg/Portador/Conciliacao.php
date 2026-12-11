<?php

namespace Mg\Portador;

use Mg\MgModel;
use Mg\Usuario\Usuario;

/**
 * Casamento da conciliacao bancaria (TASK-301): N linhas do extrato
 * (tblextratobancario) e M linhas do razao (tblportadormovimento) apontam
 * para ele por codconciliacao, com a mesma soma. Desfazer apaga o registro
 * (as linhas voltam a pendente, ON DELETE SET NULL). Conciliado ou nao: quem
 * casou (o usuario ou o automatico) nao faz diferenca.
 */
class Conciliacao extends MgModel
{
    protected $table = 'tblconciliacao';
    protected $primaryKey = 'codconciliacao';

    protected $fillable = [
        'codportador',
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codconciliacao' => 'integer',
        'codportador' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
    ];

    // Chaves Estrangeiras
    public function Portador()
    {
        return $this->belongsTo(Portador::class, 'codportador', 'codportador');
    }

    public function UsuarioCriacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocriacao', 'codusuario');
    }

    public function UsuarioAlteracao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioalteracao', 'codusuario');
    }

    // Tabelas Filhas
    public function ExtratoBancarioS()
    {
        return $this->hasMany(ExtratoBancario::class, 'codconciliacao', 'codconciliacao');
    }

    public function PortadorMovimentoS()
    {
        return $this->hasMany(PortadorMovimento::class, 'codconciliacao', 'codconciliacao');
    }
}
