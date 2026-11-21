<?php
/**
 * FolhaPagamento — LOTE da folha de pagamento de UMA filial (TASK-291).
 *
 * O RH registra o líquido de cada colaborador que o escritório contábil mandou
 * pagar (holerite, 13º, férias, rescisão) e o lote gera UM título a pagar,
 * anônimo, em nome da própria filial, com o total. O Financeiro baixa o título
 * pela tela normal do contas, escolhendo o portador.
 *
 * Não há competência: o lote é tipo + data de pagamento + observação. O lote se
 * altera até o título ter qualquer baixa; inativar estorna o título.
 */

namespace Mg\Rh;

use Mg\Filial\Filial;
use Mg\MgModel;
use Mg\Titulo\Titulo;

class FolhaPagamento extends MgModel
{
    protected $table = 'tblfolhapagamento';
    protected $primaryKey = 'codfolhapagamento';

    // Tipo do lote (coluna tipo): os nomes que o escritório usa no holerite.
    const TIPO_MENSAL = 1;
    const TIPO_DECIMO_PRIMEIRA = 2;
    const TIPO_DECIMO_SEGUNDA = 3;
    const TIPO_FERIAS = 4;
    const TIPO_RESCISAO = 5;

    const TIPO_DESCRICAO = [
        self::TIPO_MENSAL => 'Folha Mensal',
        self::TIPO_DECIMO_PRIMEIRA => '13º 1ª parcela',
        self::TIPO_DECIMO_SEGUNDA => '13º 2ª parcela',
        self::TIPO_FERIAS => 'Férias',
        self::TIPO_RESCISAO => 'Rescisão',
    ];

    protected $fillable = [
        'codfilial',
        'tipo',
        'pagamento',
        'valor',
        'codtitulo',
        'observacao',
        'inativo',
    ];

    protected $casts = [
        'codfolhapagamento' => 'integer',
        'codfilial' => 'integer',
        'tipo' => 'integer',
        'pagamento' => 'date',
        'valor' => 'float',
        'codtitulo' => 'integer',
        'inativo' => 'datetime',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    protected $appends = ['tipo_descricao'];

    public function getTipoDescricaoAttribute()
    {
        return self::TIPO_DESCRICAO[$this->tipo] ?? (string) $this->tipo;
    }

    // Chaves Estrangeiras
    public function Filial()
    {
        return $this->belongsTo(Filial::class, 'codfilial', 'codfilial');
    }

    // Título a pagar anônimo do lote
    public function Titulo()
    {
        return $this->belongsTo(Titulo::class, 'codtitulo', 'codtitulo');
    }

    public function FolhaPagamentoColaboradorS()
    {
        return $this->hasMany(FolhaPagamentoColaborador::class, 'codfolhapagamento', 'codfolhapagamento');
    }
}
