<?php

namespace Mg\Atendimento;

use Mg\Filial\Setor;
use Mg\MgModel;

/**
 * Arquivo do pedido de cópias (TASK-324): PDF ou foto, com as páginas contadas na subida e as
 * suas opções de impressão. Sobe antes do pedido existir (sem codatendimento e sem opções); o
 * envio do pedido amarra e grava as opções e o valor. O arquivo fica no disco atendimento até a
 * rotina diária apagar (apagado). O PDF do Só algumas lembra o inteiro de onde saiu (original e
 * selecao) e a montagem de fotos guarda como as folhas ficaram e as fotos: o colaborador reabre
 * no balcão (TASK-330).
 */
class AtendimentoArquivo extends MgModel
{
    const TIPO_PDF = 'pdf';
    const TIPO_IMAGEM = 'imagem';

    protected $table = 'tblatendimentoarquivo';
    protected $primaryKey = 'codatendimentoarquivo';

    protected $fillable = [
        'apagado',
        'arquivo',
        'codatendimento',
        'codatendimentoarquivooriginal',
        'codsetor',
        'copias',
        'cor',
        'encadernacao',
        'encadernacaoanterior',
        'fotos',
        'frenteverso',
        'montagem',
        'nome',
        'ordem',
        'paginas',
        'paginascor',
        'papel',
        'plastificacao',
        'selecao',
        'tamanho',
        'tipo',
        'token',
        'valor',
    ];

    protected $hidden = ['token', 'arquivo'];

    protected $casts = [
        'alteracao' => 'datetime',
        'apagado' => 'datetime',
        'codatendimento' => 'integer',
        'codatendimentoarquivo' => 'integer',
        'codatendimentoarquivooriginal' => 'integer',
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
        'montagem' => 'array',
        'ordem' => 'integer',
        'paginas' => 'integer',
        'plastificacao' => 'boolean',
        'tamanho' => 'integer',
        'valor' => 'float',
    ];

    // Chaves Estrangeiras
    public function Atendimento()
    {
        return $this->belongsTo(Atendimento::class, 'codatendimento', 'codatendimento');
    }

    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }

    // o PDF inteiro de onde sairam as paginas do So algumas (TASK-330)
    public function Original()
    {
        return $this->belongsTo(AtendimentoArquivo::class, 'codatendimentoarquivooriginal', 'codatendimentoarquivo');
    }

    // Tabelas Filhas
    // as fotos da montagem, na ordem (TASK-330)
    public function AtendimentoFotoS()
    {
        return $this->hasMany(AtendimentoFoto::class, 'codatendimentoarquivo', 'codatendimentoarquivo')
            ->orderBy('ordem')
            ->orderBy('codatendimentofoto');
    }
}
