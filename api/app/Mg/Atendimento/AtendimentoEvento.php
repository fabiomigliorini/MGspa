<?php

namespace Mg\Atendimento;

use Mg\MgModel;
use Mg\Negocio\Negocio;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Usuario\Usuario;

/**
 * Um passo da história do atendimento (TASK-331), na ordem em que aconteceu: a mudança de
 * situação, o negócio e as alterações. A hora é a criação e quem fez é o codusuariocriacao, como
 * na auditoria; vazio é o cliente (ou o totem). A situação de agora continua nas colunas do
 * atendimento.
 */
class AtendimentoEvento extends MgModel
{
    // o pedido e o cliente
    const PEDIDO = 'pedido';
    const ARQUIVOS = 'arquivos';
    const PEDIDO_ALTERADO = 'pedidoalterado';
    const CLIENTE = 'cliente';
    const CHEGADA = 'chegada';
    // a senha
    const SENHA = 'senha';
    const RETIRADA = 'retirada';
    const NAO_VEIO = 'naoveio';
    const DEVOLVIDA = 'devolvida';
    const ADIANTADO = 'adiantado';
    const CHAMADA = 'chamada';
    const ASSUMIDA = 'assumida';
    // o negócio
    const NEGOCIO_GERADO = 'negociogerado';
    const NEGOCIO_FECHADO = 'negociofechado';
    const NEGOCIO_CANCELADO = 'negociocancelado';
    const NEGOCIO_REABERTO = 'negocioreaberto';
    // o serviço e a entrega
    const PRONTO = 'pronto';
    const PRONTO_DESFEITO = 'prontodesfeito';
    const ENTREGUE = 'entregue';
    const REABERTA = 'reaberta';
    const CANCELADA = 'cancelada';
    const DESCANCELADA = 'descancelada';

    // as alterações: não mudam a situação e entram na etapa em que ela estava
    const ALTERACOES = [
        self::ARQUIVOS,
        self::PEDIDO_ALTERADO,
        self::CLIENTE,
        self::RETIRADA,
        self::CANCELADA,
        self::DESCANCELADA,
    ];

    protected $table = 'tblatendimentoevento';
    protected $primaryKey = 'codatendimentoevento';

    protected $fillable = [
        'codatendimento',
        'codnegocio',
        'coddispositivoperfil',
        'evento',
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codatendimentoevento' => 'integer',
        'codatendimento' => 'integer',
        'codnegocio' => 'integer',
        'coddispositivoperfil' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
    ];

    // Chaves Estrangeiras
    public function Atendimento()
    {
        return $this->belongsTo(Atendimento::class, 'codatendimento', 'codatendimento');
    }

    public function Negocio()
    {
        return $this->belongsTo(Negocio::class, 'codnegocio', 'codnegocio');
    }

    public function DispositivoPerfil()
    {
        return $this->belongsTo(DispositivoPerfil::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function UsuarioCriacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocriacao', 'codusuario');
    }
}
