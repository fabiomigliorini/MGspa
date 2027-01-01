<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:30:15
 */

namespace Mg\Pix;

use Mg\MgModel;
use Mg\Pagamento\Pagamento;
use Mg\Pix\Pix;
use Mg\Negocio\Negocio;
use Mg\Pix\PixCobStatus;
use Mg\Portador\Portador;
use Mg\Usuario\Usuario;
use Mg\Dispositivo\DispositivoPerfil;

class PixCob extends MgModel
{
    protected $table = 'tblpixcob';
    protected $primaryKey = 'codpixcob';


    protected $fillable = [
        'cnpj',
        'codnegocio',
        'coddispositivoperfil',
        'codpixcobstatus',
        'codportador',
        'cpf',
        'expiracao',
        'location',
        'locationid',
        'nome',
        'qrcode',
        'solicitacaopagador',
        'txid',
        'valororiginal'
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codnegocio' => 'integer',
        'coddispositivoperfil' => 'integer',
        'codpixcob' => 'integer',
        'codpixcobstatus' => 'integer',
        'codportador' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'cpf' => 'float',
        'criacao' => 'datetime',
        'expiracao' => 'integer',
        'locationid' => 'integer',
        'valororiginal' => 'float'
    ];


    // Chaves Estrangeiras
    public function Negocio()
    {
        return $this->belongsTo(Negocio::class, 'codnegocio', 'codnegocio');
    }

    public function DispositivoPerfil()
    {
        return $this->belongsTo(DispositivoPerfil::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function PixCobStatus()
    {
        return $this->belongsTo(PixCobStatus::class, 'codpixcobstatus', 'codpixcobstatus');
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


    // Tabelas Filhas
    public function PagamentoS()
    {
        return $this->hasMany(Pagamento::class, 'codpixcob', 'codpixcob');
    }

    public function PixS()
    {
        return $this->hasMany(Pix::class, 'codpixcob', 'codpixcob');
    }

}
