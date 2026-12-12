<?php

namespace Mg\Pessoa;

use Mg\MgModel;
use Mg\Midia\Midia;

/**
 * Uma foto da galeria da pessoa (TASK-82): a pessoa tem varias, cada midia e'
 * de uma pessoa so. A principal (avatar) e' a tblpessoa.codpessoamidia.
 * Rosto: assinaturarosto preenchida (a assinatura da Human, que reconhece a
 * pessoa no ponto); nunca sai na resposta da API.
 */
class PessoaMidia extends MgModel
{
    protected $table = 'tblpessoamidia';
    protected $primaryKey = 'codpessoamidia';

    protected $fillable = [
        'codpessoa',
        'codmidia',
        'ordem',
        'assinaturarosto',
        'modelorosto',
    ];

    protected $hidden = [
        'assinaturarosto',
    ];

    protected $casts = [
        'codpessoamidia' => 'integer',
        'codpessoa' => 'integer',
        'codmidia' => 'integer',
        'ordem' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Pessoa()
    {
        return $this->belongsTo(Pessoa::class, 'codpessoa', 'codpessoa');
    }

    public function Midia()
    {
        return $this->belongsTo(Midia::class, 'codmidia', 'codmidia');
    }
}
