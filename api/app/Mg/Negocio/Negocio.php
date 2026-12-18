<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:23:09
 */

namespace Mg\Negocio;

use Mg\MgModel;
use Mg\Meta\BonificacaoEvento;
use Mg\Rh\IndicadorLancamento;
use Mg\Mercos\MercosPedido;
use Mg\Negocio\NegocioCaixaMercadoria;
use Mg\Negocio\NegocioParcela;
use Mg\Pagamento\Pagamento;
use Mg\Negocio\NegocioProdutoBarra;
use Mg\Negocio\NegocioVale;
use Mg\NfeTerceiro\NfeTerceiro;
use Mg\PagarMe\PagarMePedido;
use Mg\Pix\PixCob;
use Mg\Saurus\SaurusPedido;
use Mg\Woo\WooPedidoNegocio;
use Mg\Estoque\EstoqueLocal;
use Mg\Filial\Filial;
use Mg\NaturezaOperacao\NaturezaOperacao;
use Mg\Negocio\NegocioStatus;
use Mg\NaturezaOperacao\Operacao;
use Mg\Pessoa\Pessoa;
use Mg\Usuario\Usuario;
use Mg\Pdv\Pdv;
use Mg\Filial\Setor;

class Negocio extends MgModel
{
    protected $table = 'tblnegocio';
    protected $primaryKey = 'codnegocio';

    // a troca de PDV, usuario, vendedor, filial, local de estoque, natureza ou
    // pessoa vai para a auditoria, venha de onde vier (TASK-29). updated: o
    // original ainda e' o de antes do save.
    protected static function booted()
    {
        static::updated(function (Negocio $negocio) {
            NegocioService::auditarTroca($negocio);
            // o fechar, o cancelar e o reabrir entram na historia do atendimento de copias que
            // gerou o negocio (TASK-331)
            \Mg\Atendimento\AtendimentoEventoService::negocioMudou($negocio);
        });

        // setor do negocio (TASK-292): o PDV manda o escolhido no dialogo, como o local de estoque;
        // sem ele (aparelho com o front antigo, negocio de fora do PDV), o do PDV. Nao segue o PDV
        // no Apropriar. No updating tambem: negocio que ficar sem setor volta a ter o do PDV.
        // creating/updating: o saving do MgModel corta os ouvintes
        static::creating(function (Negocio $negocio) {
            NegocioService::preencherSetor($negocio);
        });
        static::updating(function (Negocio $negocio) {
            NegocioService::preencherSetor($negocio);
        });
    }

    protected $fillable = [
        'codestoquelocal',
        'codestoquelocaldestino',
        'codfilial',
        'codnaturezaoperacao',
        'codnegociostatus',
        'codoperacao',
        'codpdv',
        'codpessoa',
        'codpessoatransportador',
        'codpessoavendedor',
        'codsetor',
        'codusuario',
        'codusuarioconfissao',
        'codusuariorecebimento',
        'confissao',
        'cpf',
        'entrega',
        'entregue',
        'justificativa',
        'lancamento',
        'observacoes',
        'recebimento',
        'uuid',
        'valoraprazo',
        'valoravista',
        'valordesconto',
        'valorfrete',
        'valorjuros',
        'valoroutras',
        'valorprodutos',
        'valorseguro',
        'valortotal',
        'valorvales'
    ];

    protected $casts = [
        'alteracao' => 'datetime',
        'codestoquelocal' => 'integer',
        'codestoquelocaldestino' => 'integer',
        'codfilial' => 'integer',
        'codnaturezaoperacao' => 'integer',
        'codnegocio' => 'integer',
        'codnegociostatus' => 'integer',
        'codoperacao' => 'integer',
        'codpdv' => 'integer',
        'codpessoa' => 'integer',
        'codpessoatransportador' => 'integer',
        'codpessoavendedor' => 'integer',
        'codsetor' => 'integer',
        'codusuario' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuarioconfissao' => 'integer',
        'codusuariocriacao' => 'integer',
        'codusuariorecebimento' => 'integer',
        'confissao' => 'datetime',
        'cpf' => 'float',
        'criacao' => 'datetime',
        'entrega' => 'boolean',
        'entregue' => 'datetime',
        'lancamento' => 'datetime',
        'reabertura' => 'datetime',
        'recebimento' => 'datetime',
        'valoraprazo' => 'float',
        'valoravista' => 'float',
        'valordesconto' => 'float',
        'valorfrete' => 'float',
        'valorjuros' => 'float',
        'valoroutras' => 'float',
        'valorprodutos' => 'float',
        'valorseguro' => 'float',
        'valortotal' => 'float',
        'valorvales' => 'float'
    ];


    // Chaves Estrangeiras
    public function EstoqueLocal()
    {
        return $this->belongsTo(EstoqueLocal::class, 'codestoquelocal', 'codestoquelocal');
    }

    public function EstoqueLocalDestino()
    {
        return $this->belongsTo(EstoqueLocal::class, 'codestoquelocaldestino', 'codestoquelocal');
    }

    public function Filial()
    {
        return $this->belongsTo(Filial::class, 'codfilial', 'codfilial');
    }

    public function NaturezaOperacao()
    {
        return $this->belongsTo(NaturezaOperacao::class, 'codnaturezaoperacao', 'codnaturezaoperacao');
    }

    public function NegocioStatus()
    {
        return $this->belongsTo(NegocioStatus::class, 'codnegociostatus', 'codnegociostatus');
    }

    public function Operacao()
    {
        return $this->belongsTo(Operacao::class, 'codoperacao', 'codoperacao');
    }

    public function Pdv()
    {
        return $this->belongsTo(Pdv::class, 'codpdv', 'codpdv');
    }

    public function Pessoa()
    {
        return $this->belongsTo(Pessoa::class, 'codpessoa', 'codpessoa');
    }

    public function Setor()
    {
        return $this->belongsTo(Setor::class, 'codsetor', 'codsetor');
    }

    public function PessoaTransportador()
    {
        return $this->belongsTo(Pessoa::class, 'codpessoatransportador', 'codpessoa');
    }

    public function PessoaVendedor()
    {
        return $this->belongsTo(Pessoa::class, 'codpessoavendedor', 'codpessoa');
    }

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class, 'codusuario', 'codusuario');
    }

    public function UsuarioAlteracao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioalteracao', 'codusuario');
    }

    public function UsuarioConfissao()
    {
        return $this->belongsTo(Usuario::class, 'codusuarioconfissao', 'codusuario');
    }

    public function UsuarioCriacao()
    {
        return $this->belongsTo(Usuario::class, 'codusuariocriacao', 'codusuario');
    }

    public function UsuarioRecebimento()
    {
        return $this->belongsTo(Usuario::class, 'codusuariorecebimento', 'codusuario');
    }


    // Tabelas Filhas
    public function BonificacaoEventoS()
    {
        return $this->hasMany(BonificacaoEvento::class, 'codnegocio', 'codnegocio');
    }

    public function IndicadorLancamentoS()
    {
        return $this->hasMany(IndicadorLancamento::class, 'codnegocio', 'codnegocio');
    }

    public function MercosPedidoS()
    {
        return $this->hasMany(MercosPedido::class, 'codnegocio', 'codnegocio');
    }

    public function NegocioCaixaMercadoriaS()
    {
        return $this->hasMany(NegocioCaixaMercadoria::class, 'codnegocio', 'codnegocio');
    }

    // so' as ativas: a inativa e' a que saiu da venda reaberta (TASK-30)
    public function NegocioParcelaS()
    {
        return $this->hasMany(NegocioParcela::class, 'codnegocio', 'codnegocio')->whereNull('inativo');
    }

    // ativas e inativas: so' para quem reconcilia a venda reaberta
    public function NegocioParcelaTodasS()
    {
        return $this->hasMany(NegocioParcela::class, 'codnegocio', 'codnegocio');
    }

    public function PagamentoS()
    {
        return $this->hasMany(Pagamento::class, 'codnegocio', 'codnegocio');
    }

    public function NegocioProdutoBarraS()
    {
        return $this->hasMany(NegocioProdutoBarra::class, 'codnegocio', 'codnegocio');
    }

    public function NegocioValeS()
    {
        return $this->hasMany(NegocioVale::class, 'codnegocio', 'codnegocio')
            ->orderBy('codnegociovale');
    }

    public function NfeTerceiroS()
    {
        return $this->hasMany(NfeTerceiro::class, 'codnegocio', 'codnegocio');
    }

    public function PagarMePedidoS()
    {
        return $this->hasMany(PagarMePedido::class, 'codnegocio', 'codnegocio');
    }

    public function PixCobS()
    {
        return $this->hasMany(PixCob::class, 'codnegocio', 'codnegocio');
    }

    public function SaurusPedidoS()
    {
        return $this->hasMany(SaurusPedido::class, 'codnegocio', 'codnegocio');
    }

    public function WooPedidoNegocioS()
    {
        return $this->hasMany(WooPedidoNegocio::class, 'codnegocio', 'codnegocio');
    }
}
