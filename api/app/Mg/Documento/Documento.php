<?php

namespace Mg\Documento;

use Mg\Colaborador\Colaborador;
use Mg\Filial\Filial;
use Mg\MgModel;
use Mg\Usuario\Usuario;

/**
 * O documento emitido (TASK-337, doc-11): o texto preenchido e congelado na emissão, com o
 * hash, a filial e quem assina. Concluído quando todos assinaram e a filial assinou por último
 * com o certificado; o PDF final fica guardado (arquivo). Cancelado guarda o motivo.
 * À mão: o arquivo é o papel assinado e digitalizado, com o hash (hasharquivo). Integração: a
 * que o documento atende (o termo de adesão), congelada na emissão. Colaborador: o contrato do
 * documento (o acordo 5x2), de onde vêm a admissão e o cargo do texto. Período: o do
 * espelho do ponto (TASK-341), que sai sem modelo nem texto: é o
 * PDF do ponto, congelado na emissão (original).
 */
class Documento extends MgModel
{
    protected $table = 'tbldocumento';
    protected $primaryKey = 'coddocumento';

    protected $fillable = [
        'coddocumentomodelo',
        'codfilial',
        'titulo',
        'texto',
        'original',
        'hash',
        'cancelado',
        'codusuariocancelamento',
        'motivocancelamento',
        'concluido',
        'arquivo',
        'hasharquivo',
        'integracao',
        'codcolaborador',
        'codperiodo',
    ];

    // o caminho dos PDFs no servidor não sai em resposta nenhuma
    protected $hidden = [
        'arquivo',
        'original',
    ];

    protected $casts = [
        'coddocumento' => 'integer',
        'coddocumentomodelo' => 'integer',
        'codfilial' => 'integer',
        'codcolaborador' => 'integer',
        'codperiodo' => 'integer',
        'cancelado' => 'datetime',
        'codusuariocancelamento' => 'integer',
        'concluido' => 'datetime',
        'criacao' => 'datetime',
        'alteracao' => 'datetime',
        'codusuariocriacao' => 'integer',
        'codusuarioalteracao' => 'integer',
    ];

    public function DocumentoModelo()
    {
        return $this->belongsTo(DocumentoModelo::class, 'coddocumentomodelo', 'coddocumentomodelo');
    }

    public function Filial()
    {
        return $this->belongsTo(Filial::class, 'codfilial', 'codfilial');
    }

    public function Colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'codcolaborador', 'codcolaborador');
    }

    public function UsuarioCancelamento()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocancelamento', 'codusuario');
    }

    public function DocumentoAssinaturaS()
    {
        return $this->hasMany(DocumentoAssinatura::class, 'coddocumento', 'coddocumento')->orderBy('ordem');
    }
}
