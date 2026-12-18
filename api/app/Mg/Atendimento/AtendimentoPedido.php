<?php

namespace Mg\Atendimento;

use Mg\Filial\Setor;
use Mg\MgModel;
use Mg\Usuario\Usuario;

/**
 * Pedido do xerox pelo celular (TASK-324). O cliente manda os arquivos, cada um com as suas
 * opções, de qualquer lugar. Na chegada (o envio feito na loja pelo QR do totem, ou o "Já estou
 * na loja") o pedido vira uma senha da fila (rápido, normal ou preferencial). O valor é a
 * estimativa do envio: o atendente confere no balcão.
 */
class AtendimentoPedido extends MgModel
{
    protected $table = 'tblatendimentopedido';
    protected $primaryKey = 'codatendimentopedido';

    protected $fillable = [
        'cancelado',
        'celular',
        'chegada',
        'cnpj',
        'codatendimentosenha',
        'codsetor',
        'codusuariocancelado',
        'fisica',
        'nome',
        'observacoes',
        'observacoesatendimento',
        'paginas',
        'indicadorwhatsapp',
        'preferencial',
        'token',
        'valor',
    ];

    // o token e' o endereco da pagina do pedido: so' o cliente tem
    protected $hidden = ['token'];

    protected $casts = [
        'alteracao' => 'datetime',
        'cancelado' => 'datetime',
        'chegada' => 'datetime',
        'codatendimentopedido' => 'integer',
        'codatendimentosenha' => 'integer',
        'codsetor' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocancelado' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'fisica' => 'boolean',
        'paginas' => 'integer',
        'indicadorwhatsapp' => 'boolean',
        'preferencial' => 'boolean',
        'valor' => 'float',
    ];

    // Chaves Estrangeiras
    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }

    public function AtendimentoSenha()
    {
        return $this->belongsTo(AtendimentoSenha::class, 'codatendimentosenha', 'codatendimentosenha');
    }

    public function UsuarioCancelado()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocancelado', 'codusuario');
    }

    // Tabelas Filhas
    public function AtendimentoPedidoArquivoS()
    {
        // os pedidos de antes da TASK-330 nao tem ordem: seguem a do envio
        return $this->hasMany(AtendimentoPedidoArquivo::class, 'codatendimentopedido', 'codatendimentopedido')
            ->orderByRaw('ordem nulls first')
            ->orderBy('codatendimentopedidoarquivo');
    }
}
