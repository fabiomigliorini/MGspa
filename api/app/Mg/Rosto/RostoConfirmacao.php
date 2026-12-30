<?php

namespace Mg\Rosto;

use Mg\MgModel;
use Mg\Pessoa\Pessoa;
use Mg\Usuario\Usuario;

/**
 * Uma confirmação com selfie (TASK-320) que o usuário logado pediu antes de uma
 * operação delicada: o desafio (gestos sorteados, em ordem), o código do QR code,
 * a validade do código, as tentativas e o resultado. A foto não é guardada.
 */
class RostoConfirmacao extends MgModel
{
    protected $table = 'tblrostoconfirmacao';
    protected $primaryKey = 'codrostoconfirmacao';

    protected $fillable = [
        'codpessoa',
        'codusuario',
        'token',
        'operacao',
        'codigo',
        'gestos',
        'validade',
        'tentativas',
        'confirmado',
        'semelhanca',
        'modelorosto',
        'aparelho',
        'ip',
        'foto',
    ];

    // o login, o código e o caminho da selfie não saem em resposta nenhuma por acidente
    protected $hidden = [
        'token',
        'codigo',
        'foto',
    ];

    protected $casts = [
        'codrostoconfirmacao' => 'integer',
        'codpessoa' => 'integer',
        'codusuario' => 'integer',
        'validade' => 'datetime',
        'tentativas' => 'integer',
        'confirmado' => 'datetime',
        'semelhanca' => 'float',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Pessoa()
    {
        return $this->belongsTo(Pessoa::class, 'codpessoa', 'codpessoa');
    }

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class, 'codusuario', 'codusuario');
    }
}
