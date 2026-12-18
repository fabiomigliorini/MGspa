<?php

namespace Mg\Atendimento;

use Mg\Filial\Setor;
use Mg\MgModel;
use Mg\Pdv\Pdv;
use Mg\Usuario\Usuario;

/**
 * Senha da fila de atendimento de cópias (TASK-323). O totem emite; o atendente toca na que
 * quer e chama, gera o negócio, marca pronta (o cliente vem buscar depois) e entrega (a coluna
 * atendida). A história fica na tblatendimentoevento e os negócios, na tblatendimentosenhanegocio
 * (TASK-331).
 * O "Não veio" devolve a chamada para a fila, com a espera contando de novo (retorno). Não
 * vence: fica até ser atendida ou cancelada. O número é contínuo por setor e fila. A senha do
 * pedido pelo celular (TASK-324) nasce no "Já estou na loja", no adiantamento ou no WhatsApp;
 * a de retirada aponta para a do serviço pronto que ela vem buscar.
 */
class AtendimentoSenha extends MgModel
{
    const FILA_PREFERENCIAL = 'preferencial';
    const FILA_RAPIDO = 'rapido';
    const FILA_NORMAL = 'normal';
    const FILA_RETIRADA = 'retirada';

    const FILAS = [
        self::FILA_PREFERENCIAL => 'Preferencial',
        self::FILA_RAPIDO => 'Rápido',
        self::FILA_NORMAL => 'Normal',
        self::FILA_RETIRADA => 'Retirada',
    ];

    // a letra da senha impressa (P0012)
    const PREFIXOS = [
        self::FILA_PREFERENCIAL => 'P',
        self::FILA_RAPIDO => 'R',
        self::FILA_NORMAL => 'N',
        self::FILA_RETIRADA => 'T',
    ];

    // o que o totem emite: o rápido nasce só pelo celular (TASK-324); a retirada é o "Vim buscar"
    const FILAS_TOTEM = [
        self::FILA_PREFERENCIAL,
        self::FILA_NORMAL,
        self::FILA_RETIRADA,
    ];

    protected $table = 'tblatendimentosenha';
    protected $primaryKey = 'codatendimentosenha';

    protected $fillable = [
        'atendida',
        'cancelada',
        'chamada',
        'codatendimentosenhaorigem',
        'codpdv',
        'codpdvchamada',
        'codsetor',
        'codusuarioatendida',
        'codusuariocancelada',
        'codusuariochamada',
        'codusuariopronto',
        'emissao',
        'fila',
        'numero',
        'pronto',
        'retorno',
        'token',
    ];

    // o token e' o endereco publico da senha: so' sai para quem emitiu (o totem) e no QR
    protected $hidden = ['token'];

    protected $casts = [
        'alteracao' => 'datetime',
        'atendida' => 'datetime',
        'cancelada' => 'datetime',
        'chamada' => 'datetime',
        'codatendimentosenha' => 'integer',
        'codatendimentosenhaorigem' => 'integer',
        'codpdv' => 'integer',
        'codpdvchamada' => 'integer',
        'codsetor' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuarioatendida' => 'integer',
        'codusuariocancelada' => 'integer',
        'codusuariochamada' => 'integer',
        'codusuariocriacao' => 'integer',
        'codusuariopronto' => 'integer',
        'criacao' => 'datetime',
        'emissao' => 'datetime',
        'numero' => 'integer',
        'pronto' => 'datetime',
        'retorno' => 'datetime',
    ];

    /** A senha como sai no papel e o atendente fala: a letra da fila e o número (N0123). */
    public function getSenhaAttribute(): string
    {
        return (self::PREFIXOS[$this->fila] ?? '?') . str_pad((string) $this->numero, 3, '0', STR_PAD_LEFT);
    }

    // Chaves Estrangeiras
    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }

    public function Pdv()
    {
        return $this->belongsTo(Pdv::class, 'codpdv', 'codpdv');
    }

    public function PdvChamada()
    {
        return $this->belongsTo(Pdv::class, 'codpdvchamada', 'codpdv');
    }

    public function UsuarioChamada()
    {
        return $this->belongsTo(Usuario::class, 'codusuariochamada', 'codusuario');
    }

    public function UsuarioAtendida()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioatendida', 'codusuario');
    }

    public function UsuarioPronto()
    {
        return $this->belongsTo(Usuario::class, 'codusuariopronto', 'codusuario');
    }

    public function UsuarioCancelada()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocancelada', 'codusuario');
    }

    /** A senha de retirada: a do serviço pronto que o cliente veio buscar. */
    public function AtendimentoSenhaOrigem()
    {
        return $this->belongsTo(AtendimentoSenha::class, 'codatendimentosenhaorigem', 'codatendimentosenha');
    }

    // Tabelas Filhas
    /** O pedido do celular desta senha (TASK-324). */
    public function AtendimentoPedido()
    {
        return $this->hasOne(AtendimentoPedido::class, 'codatendimentosenha', 'codatendimentosenha');
    }

    /** Os negócios da senha (TASK-331): o cancelado e o que nasceu no lugar dele, o duplicado. */
    public function AtendimentoSenhaNegocioS()
    {
        return $this->hasMany(AtendimentoSenhaNegocio::class, 'codatendimentosenha', 'codatendimentosenha');
    }

    /** As senhas de retirada que vieram buscar este serviço pronto. */
    public function AtendimentoSenhaRetiradaS()
    {
        return $this->hasMany(AtendimentoSenha::class, 'codatendimentosenhaorigem', 'codatendimentosenha');
    }
}
