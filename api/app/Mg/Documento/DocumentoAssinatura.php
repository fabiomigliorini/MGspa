<?php

namespace Mg\Documento;

use Mg\Filial\Filial;
use Mg\MgModel;
use Mg\Pessoa\Pessoa;
use Mg\Pessoa\PessoaMidia;
use Mg\Rosto\RostoConfirmacao;
use Mg\Usuario\Usuario;

/**
 * Quem assina o documento (TASK-337, doc-11): uma pessoa, que assina no celular pelo link
 * (token) com o desenho e a selfie, ou uma filial, que assina por último com o certificado A1.
 * Papel: a pessoa assina à mão e o RH anexa o papel digitalizado (codusuariopapel, assinado).
 * No termo de adesão, codpessoamidia é a foto do rosto impressa no papel, que vira o rosto ao
 * anexar.
 */
class DocumentoAssinatura extends MgModel
{
    protected $table = 'tbldocumentoassinatura';
    protected $primaryKey = 'coddocumentoassinatura';

    protected $fillable = [
        'coddocumento',
        'ordem',
        'codpessoa',
        'codfilial',
        'token',
        'assinatura',
        'codrostoconfirmacao',
        'assinado',
        'ip',
        'aparelho',
        'papel',
        'codusuariopapel',
        'codpessoamidia',
    ];

    // o token é a senha do link: só sai onde a tela precisa montar o link
    protected $hidden = [
        'token',
    ];

    protected $casts = [
        'coddocumentoassinatura' => 'integer',
        'coddocumento' => 'integer',
        'ordem' => 'integer',
        'codpessoa' => 'integer',
        'codfilial' => 'integer',
        'codrostoconfirmacao' => 'integer',
        'assinado' => 'datetime',
        'papel' => 'boolean',
        'codusuariopapel' => 'integer',
        'codpessoamidia' => 'integer',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function Documento()
    {
        return $this->belongsTo(Documento::class, 'coddocumento', 'coddocumento');
    }

    public function Pessoa()
    {
        return $this->belongsTo(Pessoa::class, 'codpessoa', 'codpessoa');
    }

    public function Filial()
    {
        return $this->belongsTo(Filial::class, 'codfilial', 'codfilial');
    }

    public function RostoConfirmacao()
    {
        return $this->belongsTo(RostoConfirmacao::class, 'codrostoconfirmacao', 'codrostoconfirmacao');
    }

    // quem anexou o papel assinado
    public function UsuarioPapel()
    {
        return $this->belongsTo(Usuario::class, 'codusuariopapel', 'codusuario');
    }

    // a foto do rosto impressa no termo de adesão
    public function PessoaMidia()
    {
        return $this->belongsTo(PessoaMidia::class, 'codpessoamidia', 'codpessoamidia');
    }
}
