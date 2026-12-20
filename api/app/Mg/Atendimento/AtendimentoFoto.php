<?php

namespace Mg\Atendimento;

use Mg\Filial\Setor;
use Mg\MgModel;

/**
 * Foto da montagem do pedido de cópias (TASK-330). O celular sobe cada foto enquanto o cliente
 * monta as folhas (sem pedido ainda); o envio amarra no arquivo da montagem, com a chave dela no
 * estado guardado. Com as fotos, o colaborador reabre a montagem no balcão como estava. A foto
 * sai do disco junto com o arquivo da montagem; a que nunca virou pedido, no dia seguinte.
 */
class AtendimentoFoto extends MgModel
{
    protected $table = 'tblatendimentofoto';
    protected $primaryKey = 'codatendimentofoto';

    protected $fillable = [
        'apagado',
        'arquivo',
        'chave',
        'codatendimentoarquivo',
        'codsetor',
        'nome',
        'ordem',
        'tamanho',
        'token',
    ];

    protected $hidden = ['token', 'arquivo'];

    protected $casts = [
        'alteracao' => 'datetime',
        'apagado' => 'datetime',
        'codatendimentoarquivo' => 'integer',
        'codatendimentofoto' => 'integer',
        'codsetor' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'ordem' => 'integer',
        'tamanho' => 'integer',
    ];

    // Chaves Estrangeiras
    public function AtendimentoArquivo()
    {
        return $this->belongsTo(AtendimentoArquivo::class, 'codatendimentoarquivo', 'codatendimentoarquivo');
    }

    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }
}
