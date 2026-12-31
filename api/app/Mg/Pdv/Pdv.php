<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:37:00
 */

namespace Mg\Pdv;

use Mg\MgModel;
use Mg\Negocio\Negocio;
use Mg\PagarMe\PagarMePagamento;
use Mg\PagarMe\PagarMePedido;
use Mg\Pix\Pix;
use Mg\Pix\PixCob;
use Mg\Usuario\Usuario;
use Mg\Portador\Portador;
use Mg\Filial\Filial;
use Mg\Filial\Setor;
use Mg\Estoque\EstoqueLocal;
use Mg\NaturezaOperacao\NaturezaOperacao;
use Mg\Maquineta\Maquineta;

class Pdv extends MgModel
{
    protected $table = 'tblpdv';
    protected $primaryKey = 'codpdv';


    protected $fillable = [
        'alocacao',
        'apelido',
        'codestoquelocal',
        'codmaquineta',
        'codnaturezaoperacao',
        'codportador',
        'codportadorpix',
        'codsetor',
        'desktop',
        'codimpressora',
        'inativo',
        'minutosesquecido',
        'monitoramento',
        'navegador',
        'observacoes',
        'patio',
        'pdv',
        'plataforma',
        'ponto',
        'quiosque',
        'totem',
        'totempos',
        'uuid',
        'versaonavegador'
    ];

    // o uuid e' a senha do dispositivo (TASK-197): nao sai em resposta nenhuma (o PdvResource e o
    // Pdv dentro do NegocioResource), so' o proprio navegador conhece o dele
    protected $hidden = ['uuid'];

    protected $casts = [
        'alteracao' => 'datetime',
        'codestoquelocal' => 'integer',
        'codimpressora' => 'integer',
        'codmaquineta' => 'integer',
        'codnaturezaoperacao' => 'integer',
        'codpdv' => 'integer',
        'codportador' => 'integer',
        'codportadorpix' => 'integer',
        'codsetor' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'desktop' => 'boolean',
        'inativo' => 'datetime',
        'patio' => 'boolean',
        'pdv' => 'boolean',
        'ponto' => 'boolean',
        'quiosque' => 'boolean',
        'totem' => 'boolean',
        'totempos' => 'boolean',
        'sincronizacaocompleta' => 'datetime',
        'minutosesquecido' => 'integer',
        'monitoramento' => 'date:Y-m-d'
    ];


    // Chaves Estrangeiras
    // impressora do cadastro (TASK-255)
    public function Impressora()
    {
        return $this->belongsTo(\Mg\Impressora\Impressora::class, 'codimpressora', 'codimpressora');
    }

    public function Portador()
    {
        return $this->belongsTo(Portador::class, 'codportador', 'codportador');
    }

    public function EstoqueLocal()
    {
        return $this->belongsTo(EstoqueLocal::class, 'codestoquelocal', 'codestoquelocal');
    }

    public function NaturezaOperacao()
    {
        return $this->belongsTo(NaturezaOperacao::class, 'codnaturezaoperacao', 'codnaturezaoperacao');
    }

    public function Maquineta()
    {
        return $this->belongsTo(Maquineta::class, 'codmaquineta', 'codmaquineta');
    }

    public function PortadorPix()
    {
        return $this->belongsTo(Portador::class, 'codportadorpix', 'codportador');
    }

    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }

    public function UsuarioAlteracao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioalteracao', 'codusuario');
    }

    public function UsuarioCriacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocriacao', 'codusuario');
    }


    // tira as senhas da fila, no navegador (totem) ou no app do POS (totempos) (TASK-400)
    public function tiraSenha(): bool
    {
        return $this->totem || $this->totempos;
    }

    // PDV ou quiosque: faz negocio, e por isso usa local de estoque e natureza (TASK-400)
    public function fazNegocio(): bool
    {
        return $this->pdv || $this->quiosque;
    }

    // A filial do dispositivo: a do local de estoque em quem faz negocio (TASK-257); o que so' bate
    // o ponto, tira senha ou fica no patio nao usa local, e vale a da unidade do setor (TASK-400)
    public function filialDispositivo(): ?Filial
    {
        return $this->fazNegocio() ? $this->EstoqueLocal?->Filial : $this->Setor?->UnidadeNegocio?->Filial;
    }

    // Tabelas Filhas

    public function NegocioS()
    {
        return $this->hasMany(Negocio::class, 'codpdv', 'codpdv');
    }

    public function PagarMePagamentoS()
    {
        return $this->hasMany(PagarMePagamento::class, 'codpdv', 'codpdv');
    }

    public function PagarMePedidoS()
    {
        return $this->hasMany(PagarMePedido::class, 'codpdv', 'codpdv');
    }

    public function PixS()
    {
        return $this->hasMany(Pix::class, 'codpdv', 'codpdv');
    }

    public function PixCobS()
    {
        return $this->hasMany(PixCob::class, 'codpdv', 'codpdv');
    }

    // IP e localizacao de cada sincronizacao; o atual e' a ultima
    public function PdvLocalizacaoS()
    {
        return $this->hasMany(PdvLocalizacao::class, 'codpdv', 'codpdv');
    }

    public function UltimaLocalizacao()
    {
        return $this->hasOne(PdvLocalizacao::class, 'codpdv', 'codpdv')->latestOfMany('codpdvlocalizacao');
    }

}
