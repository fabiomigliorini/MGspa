<?php

namespace Mg\Atendimento;

use Mg\Filial\Setor;
use Mg\MgModel;

/**
 * Arquivo do pedido do xerox pelo celular (TASK-324): PDF ou foto, com as páginas contadas na
 * subida e as suas opções de impressão. Sobe antes do pedido existir (sem codatendimentopedido
 * e sem opções); o envio do pedido amarra e grava as opções e o valor. O arquivo fica no disco
 * atendimento até a rotina diária apagar (apagado).
 */
class AtendimentoPedidoArquivo extends MgModel
{
    const TIPO_PDF = 'pdf';
    const TIPO_IMAGEM = 'imagem';

    protected $table = 'tblatendimentopedidoarquivo';
    protected $primaryKey = 'codatendimentopedidoarquivo';

    protected $fillable = [
        'apagado',
        'arquivo',
        'codatendimentopedido',
        'codsetor',
        'copias',
        'cor',
        'encadernacao',
        'encadernacaoanterior',
        'fotos',
        'frenteverso',
        'nome',
        'paginas',
        'paginascor',
        'papel',
        'plastificacao',
        'tamanho',
        'tipo',
        'token',
        'valor',
    ];

    protected $hidden = ['token', 'arquivo'];

    protected $casts = [
        'alteracao' => 'datetime',
        'apagado' => 'datetime',
        'codatendimentopedido' => 'integer',
        'codatendimentopedidoarquivo' => 'integer',
        'codsetor' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'copias' => 'integer',
        'cor' => 'boolean',
        'criacao' => 'datetime',
        'encadernacao' => 'boolean',
        'encadernacaoanterior' => 'boolean',
        'fotos' => 'integer',
        'frenteverso' => 'boolean',
        'paginas' => 'integer',
        'plastificacao' => 'boolean',
        'tamanho' => 'integer',
        'valor' => 'float',
    ];

    // Chaves Estrangeiras
    public function AtendimentoPedido()
    {
        return $this->belongsTo(AtendimentoPedido::class, 'codatendimentopedido', 'codatendimentopedido');
    }

    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }
}
