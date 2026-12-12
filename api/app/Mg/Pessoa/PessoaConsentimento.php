<?php

namespace Mg\Pessoa;

use Mg\MgModel;
use Mg\Filial\Filial;
use Mg\Usuario\Usuario;

/**
 * O termo da LGPD do rosto (TASK-82), assinado com o dedo pela pessoa. Guarda
 * o texto como foi assinado, a versao, a filial da empresa do termo e a
 * assinatura em SVG. Retirado = retirada preenchida; um ativo por pessoa.
 */
class PessoaConsentimento extends MgModel
{
    protected $table = 'tblpessoaconsentimento';
    protected $primaryKey = 'codpessoaconsentimento';

    protected $fillable = [
        'codpessoa',
        'versao',
        'codfilial',
        'texto',
        'assinatura',
        'retirada',
        'codusuarioretirada',
    ];

    protected $casts = [
        'codpessoaconsentimento' => 'integer',
        'codpessoa' => 'integer',
        'versao' => 'integer',
        'codfilial' => 'integer',
        'retirada' => 'datetime',
        'codusuarioretirada' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Pessoa()
    {
        return $this->belongsTo(Pessoa::class, 'codpessoa', 'codpessoa');
    }

    public function Filial()
    {
        return $this->belongsTo(Filial::class, 'codfilial', 'codfilial');
    }

    public function UsuarioRetirada()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioretirada', 'codusuario');
    }
}
