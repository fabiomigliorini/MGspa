<?php
/**
 * Linha do lote da folha — o líquido de um colaborador (TASK-291).
 *
 * Não guarda CPF nem conta: o arquivo do BB lê o CPF do cadastro da pessoa.
 */

namespace Mg\Rh;

use Mg\Colaborador\Colaborador;
use Mg\MgModel;

class FolhaPagamentoColaborador extends MgModel
{
    protected $table = 'tblfolhapagamentocolaborador';
    protected $primaryKey = 'codfolhapagamentocolaborador';

    protected $fillable = [
        'codfolhapagamento',
        'codcolaborador',
        'valor',
    ];

    protected $casts = [
        'codfolhapagamentocolaborador' => 'integer',
        'codfolhapagamento' => 'integer',
        'codcolaborador' => 'integer',
        'valor' => 'float',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    // Chaves Estrangeiras
    public function FolhaPagamento()
    {
        return $this->belongsTo(FolhaPagamento::class, 'codfolhapagamento', 'codfolhapagamento');
    }

    public function Colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'codcolaborador', 'codcolaborador');
    }
}
