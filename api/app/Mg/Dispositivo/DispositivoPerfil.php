<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:37:00
 */

namespace Mg\Dispositivo;

use Carbon\Carbon;
use Mg\MgModel;
use Mg\Negocio\Negocio;
use Mg\PagarMe\PagarMePagamento;
use Mg\PagarMe\PagarMePedido;
use Mg\Pix\Pix;
use Mg\Pix\PixCob;
use Mg\Usuario\Usuario;

// O perfil do Chrome de um dispositivo, antigo tblpdv (TASK-401): e' quem vende, bate o ponto e
// sincroniza, e o negocio guarda de que perfil saiu. As funcoes e a configuracao sao do Dispositivo.
// Sem coddispositivo, aguarda o Administrador liberar
class DispositivoPerfil extends MgModel
{
    protected $table = 'tbldispositivoperfil';
    protected $primaryKey = 'coddispositivoperfil';


    protected $fillable = [
        'apelido',
        'coddispositivo',
        'desktop',
        'inativo',
        'navegador',
        'plataforma',
        'uuid',
        'versaonavegador'
    ];

    // o uuid e' a senha do perfil (TASK-197): nao sai em resposta nenhuma, so' o proprio Chrome
    // conhece o dele
    protected $hidden = ['uuid'];

    protected $casts = [
        'alteracao' => 'datetime',
        'coddispositivo' => 'integer',
        'coddispositivoperfil' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'desktop' => 'boolean',
        'inativo' => 'datetime',
        'sincronizacaocompleta' => 'datetime'
    ];

    // o nome() no SQL, para as consultas que mostram o dispositivo: vai com o sqlJoin()
    const SQL_NOME = "coalesce(nullif(concat_ws(' · ', disp.apelido, dp.apelido), ''), '#' || lpad(dp.coddispositivoperfil::text, 8, '0'))";

    // o perfil (dp) e o dispositivo (disp) da coluna informada, ex.: n.coddispositivoperfil
    public static function sqlJoin(string $coluna, string $tipo = 'left'): string
    {
        return " {$tipo} join tbldispositivoperfil dp on (dp.coddispositivoperfil = {$coluna})
            {$tipo} join tbldispositivo disp on (disp.coddispositivo = dp.coddispositivo) ";
    }

    // Como o perfil aparece nas telas: o apelido do dispositivo e, quando tem, o do perfil
    // (Centro Caixa 06 · E); sem nenhum dos dois, o codigo
    public function nome(): string
    {
        return implode(' · ', array_filter([$this->Dispositivo?->apelido, $this->apelido]))
            ?: '#' . str_pad($this->coddispositivoperfil, 8, '0', STR_PAD_LEFT);
    }

    // Desde quando nao entra: o perfil inativo, o dispositivo inativo ou, sem dispositivo, desde
    // que foi cadastrado. Vazio = entra
    public function semAcessoDesde(): ?Carbon
    {
        return $this->inativo ?? ($this->Dispositivo ? $this->Dispositivo->inativo : $this->criacao);
    }


    // Chaves Estrangeiras
    public function Dispositivo()
    {
        return $this->belongsTo(Dispositivo::class, 'coddispositivo', 'coddispositivo');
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

    // IP e localizacao de cada sincronizacao; o atual e' a ultima
    public function DispositivoPerfilLocalizacaoS()
    {
        return $this->hasMany(DispositivoPerfilLocalizacao::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function UltimaLocalizacao()
    {
        return $this->hasOne(DispositivoPerfilLocalizacao::class, 'coddispositivoperfil', 'coddispositivoperfil')
            ->latestOfMany('coddispositivoperfillocalizacao');
    }

    public function NegocioS()
    {
        return $this->hasMany(Negocio::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function PagarMePagamentoS()
    {
        return $this->hasMany(PagarMePagamento::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function PagarMePedidoS()
    {
        return $this->hasMany(PagarMePedido::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function PixS()
    {
        return $this->hasMany(Pix::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function PixCobS()
    {
        return $this->hasMany(PixCob::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }
}
