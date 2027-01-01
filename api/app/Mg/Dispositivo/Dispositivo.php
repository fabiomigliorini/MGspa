<?php
/**
 * Created by php artisan gerador:model.
 * Date: 31/Dec/2026 10:00:00
 */

namespace Mg\Dispositivo;

use Mg\MgModel;
use Mg\Estoque\EstoqueLocal;
use Mg\Filial\Filial;
use Mg\Filial\Setor;
use Mg\Impressora\Impressora;
use Mg\Maquineta\Maquineta;
use Mg\NaturezaOperacao\NaturezaOperacao;
use Mg\Portador\Portador;
use Mg\Usuario\Usuario;

// O computador, tablet ou POS (TASK-401): as funcoes e toda a configuracao. Os perfis do Chrome
// dele, que vendem, batem o ponto e sincronizam, sao os DispositivoPerfil
class Dispositivo extends MgModel
{
    protected $table = 'tbldispositivo';
    protected $primaryKey = 'coddispositivo';


    protected $fillable = [
        'alocacao',
        'apelido',
        'codestoquelocal',
        'codimpressora',
        'codmaquineta',
        'codnaturezaoperacao',
        'codportador',
        'codportadorpix',
        'codsetor',
        'inativo',
        'minutosesquecido',
        'monitoramento',
        'observacoes',
        'patio',
        'pdv',
        'ponto',
        'quiosque',
        'totem',
        'totempos'
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'coddispositivo' => 'integer',
        'codestoquelocal' => 'integer',
        'codimpressora' => 'integer',
        'codmaquineta' => 'integer',
        'codnaturezaoperacao' => 'integer',
        'codportador' => 'integer',
        'codportadorpix' => 'integer',
        'codsetor' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'criacao' => 'datetime',
        'inativo' => 'datetime',
        'minutosesquecido' => 'integer',
        'monitoramento' => 'date:Y-m-d',
        'patio' => 'boolean',
        'pdv' => 'boolean',
        'ponto' => 'boolean',
        'quiosque' => 'boolean',
        'totem' => 'boolean',
        'totempos' => 'boolean'
    ];


    // tira as senhas da fila, no Chrome (totem) ou no app do POS (totempos) (TASK-400)
    public function tiraSenha(): bool
    {
        return $this->totem || $this->totempos;
    }

    // PDV ou quiosque: faz negocio, e por isso usa local de estoque e natureza (TASK-400)
    public function fazNegocio(): bool
    {
        return $this->pdv || $this->quiosque;
    }

    // A filial do dispositivo: a do local de estoque em quem faz negocio (TASK-257); o que so' bate
    // o ponto, tira senha ou fica no patio nao usa local, e vale a da unidade do setor (TASK-400)
    public function filialDispositivo(): ?Filial
    {
        return $this->fazNegocio() ? $this->EstoqueLocal?->Filial : $this->Setor?->UnidadeNegocio?->Filial;
    }


    // Chaves Estrangeiras
    public function EstoqueLocal()
    {
        return $this->belongsTo(EstoqueLocal::class, 'codestoquelocal', 'codestoquelocal');
    }

    public function Impressora()
    {
        return $this->belongsTo(Impressora::class, 'codimpressora', 'codimpressora');
    }

    public function Maquineta()
    {
        return $this->belongsTo(Maquineta::class, 'codmaquineta', 'codmaquineta');
    }

    public function NaturezaOperacao()
    {
        return $this->belongsTo(NaturezaOperacao::class, 'codnaturezaoperacao', 'codnaturezaoperacao');
    }

    public function Portador()
    {
        return $this->belongsTo(Portador::class, 'codportador', 'codportador');
    }

    public function PortadorPix()
    {
        return $this->belongsTo(Portador::class, 'codportadorpix', 'codportador');
    }

    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }

    public function UsuarioAlteracao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioalteracao', 'codusuario');
    }

    public function UsuarioCriacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocriacao', 'codusuario');
    }


    // Tabelas Filhas
    public function DispositivoPerfilS()
    {
        return $this->hasMany(DispositivoPerfil::class, 'coddispositivo', 'coddispositivo');
    }
}
