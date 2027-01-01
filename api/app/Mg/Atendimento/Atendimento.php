<?php

namespace Mg\Atendimento;

use Mg\Filial\Setor;
use Mg\MgModel;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Usuario\Usuario;

/**
 * O atendimento de cópias numa linha (TASK-343): a vez na fila e o que o cliente pediu.
 *
 * A vez (TASK-323): o totem emite a senha; o atendente toca na que quer e chama, gera o negócio,
 * marca pronto (o cliente vem buscar depois) e entrega (a coluna atendida). O "Não veio" devolve
 * a chamada para a fila, com a espera contando de novo (retorno). Não vence: fica até ser
 * entregue ou cancelada. O número é contínuo por setor e fila.
 *
 * O pedido (TASK-324): o cliente manda os arquivos pelo celular, cada um com as suas opções, de
 * qualquer lugar. Quem ainda está fora da loja fica sem número, com a fila gravada no envio; o
 * número sai quando ele entra na fila ("Já estou na loja", o QR do totem, o Adiantar do
 * atendente). O valor é a estimativa do envio: o atendente confere no balcão.
 *
 * A fila é onde a senha está (a ordem, a meta, o ícone); a filanumero é a do contador que deu o
 * número, a letra da senha. Só diferem na senha normal do papel que adianta um pedido pequeno:
 * ela passa para a fila rápida e continua N003, como no papel (TASK-386).
 *
 * A senha de retirada é outra linha, que aponta para o atendimento pronto que ela vem buscar. A
 * história fica na tblatendimentoevento e os negócios, na tblatendimentonegocio (TASK-331).
 */
class Atendimento extends MgModel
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

    protected $table = 'tblatendimento';
    protected $primaryKey = 'codatendimento';

    protected $fillable = [
        'atendida',
        'cancelada',
        'celular',
        'chamada',
        'chegada',
        'cnpj',
        'codatendimentoorigem',
        'coddispositivoperfil',
        'coddispositivoperfilchamada',
        'codsetor',
        'codusuarioatendida',
        'codusuariocancelada',
        'codusuariochamada',
        'codusuariopronto',
        'emissao',
        'fila',
        'filanumero',
        'fisica',
        'indicadorwhatsapp',
        'nome',
        'numero',
        'observacoes',
        'observacoesatendimento',
        'paginas',
        'pronto',
        'retorno',
        'token',
        'valor',
    ];

    // o token e' o endereco publico do atendimento: so' sai para quem emitiu (o QR do totem) e
    // para o cliente que mandou o pedido
    protected $hidden = ['token'];

    protected $casts = [
        'alteracao' => 'datetime',
        'atendida' => 'datetime',
        'cancelada' => 'datetime',
        'chamada' => 'datetime',
        'chegada' => 'datetime',
        'codatendimento' => 'integer',
        'codatendimentoorigem' => 'integer',
        'coddispositivoperfil' => 'integer',
        'coddispositivoperfilchamada' => 'integer',
        'codsetor' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuarioatendida' => 'integer',
        'codusuariocancelada' => 'integer',
        'codusuariochamada' => 'integer',
        'codusuariocriacao' => 'integer',
        'codusuariopronto' => 'integer',
        'criacao' => 'datetime',
        'emissao' => 'datetime',
        'fisica' => 'boolean',
        'indicadorwhatsapp' => 'boolean',
        'numero' => 'integer',
        'paginas' => 'integer',
        'pronto' => 'datetime',
        'retorno' => 'datetime',
        'valor' => 'float',
    ];

    /**
     * A senha como sai no papel e o atendente fala: a letra da fila do contador e o número
     * (N0123). O pedido de quem ainda está fora da loja não tem.
     */
    public function getSenhaAttribute(): ?string
    {
        if ($this->numero === null) {
            return null;
        }
        return (self::PREFIXOS[$this->filanumero] ?? '?') . str_pad((string) $this->numero, 3, '0', STR_PAD_LEFT);
    }

    // Chaves Estrangeiras
    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }

    public function DispositivoPerfil()
    {
        return $this->belongsTo(DispositivoPerfil::class, 'coddispositivoperfil', 'coddispositivoperfil');
    }

    public function DispositivoPerfilChamada()
    {
        return $this->belongsTo(DispositivoPerfil::class, 'coddispositivoperfilchamada', 'coddispositivoperfil');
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

    /** A senha de retirada: o atendimento pronto que o cliente veio buscar. */
    public function AtendimentoOrigem()
    {
        return $this->belongsTo(Atendimento::class, 'codatendimentoorigem', 'codatendimento');
    }

    // Tabelas Filhas
    public function AtendimentoArquivoS()
    {
        // os pedidos de antes da TASK-330 nao tem ordem: seguem a do envio
        return $this->hasMany(AtendimentoArquivo::class, 'codatendimento', 'codatendimento')
            ->orderByRaw('ordem nulls first')
            ->orderBy('codatendimentoarquivo');
    }

    /** Os negócios do atendimento (TASK-331): o cancelado e o que nasceu no lugar dele, o duplicado. */
    public function AtendimentoNegocioS()
    {
        return $this->hasMany(AtendimentoNegocio::class, 'codatendimento', 'codatendimento');
    }

    /** As senhas de retirada que vieram buscar este atendimento pronto. */
    public function AtendimentoRetiradaS()
    {
        return $this->hasMany(Atendimento::class, 'codatendimentoorigem', 'codatendimento');
    }
}
