<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:30:22
 */

namespace Mg\Pix;

use Mg\MgModel;
use Mg\Pix\PixDevolucao;
use Mg\Pix\PixCob;
use Mg\Portador\Portador;
use Mg\Usuario\Usuario;
use Mg\Dispositivo\DispositivoPerfil;

class Pix extends MgModel
{
    protected $table = 'tblpix';
    protected $primaryKey = 'codpix';


    protected $fillable = [
        'cnpj',
        'coddispositivoperfil',
        'codpixcob',
        'codportador',
        'cpf',
        'e2eid',
        'horario',
        'infopagador',
        'nome',
        'txid',
        'utilizacao',
        'codusuarioutilizacao',
        'valor'
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'coddispositivoperfil' => 'integer',
        'codpix' => 'integer',
        'codpixcob' => 'integer',
        'codportador' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'codusuarioutilizacao' => 'integer',
        'cpf' => 'float',
        'criacao' => 'datetime',
        'horario' => 'datetime',
        'utilizacao' => 'datetime',
        'valor' => 'float'
    ];


    // Chaves Estrangeiras
    public function DispositivoPerfil()
    {
        return $this->belongsTo(DispositivoPerfil::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function PixCob()
    {
        return $this->belongsTo(PixCob::class, 'codpixcob', 'codpixcob');
    }

    public function Portador()
    {
        return $this->belongsTo(Portador::class, 'codportador', 'codportador');
    }

    public function UsuarioAlteracao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioalteracao', 'codusuario');
    }

    public function UsuarioCriacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocriacao', 'codusuario');
    }

    public function UsuarioUtilizacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioutilizacao', 'codusuario');
    }


    // Tabelas Filhas

    public function PixDevolucaoS()
    {
        return $this->hasMany(PixDevolucao::class, 'codpix', 'codpix');
    }

}
