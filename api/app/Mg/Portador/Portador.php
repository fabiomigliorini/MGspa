<?php
/**
 * Created by php artisan gerador:model.
 * Date: 27/May/2026 11:24:43
 */

namespace Mg\Portador;

use Mg\MgModel;
use Mg\Boleto\BoletoRetorno;
use Mg\Cheque\ChequeRepasse;
use Mg\Cobranca\Cobranca;
use Mg\Portador\ExtratoBancario;
use Mg\Titulo\MovimentoTitulo;
use Mg\Dispositivo\Dispositivo;
use Mg\Pix\Pix;
use Mg\Pix\PixCob;
use Mg\Portador\PortadorMovimento;
use Mg\Portador\PortadorSaldo;
use Mg\Titulo\Titulo;
use Mg\Titulo\TituloBoleto;
use Mg\Usuario\Usuario;
use Mg\Banco\Banco;
use Mg\Filial\Filial;
use Mg\Pessoa\Pessoa;

class Portador extends MgModel
{
    const CARTEIRA = 999;

    // encontro de contas (titulos que se anulam): pagamento de total zero
    // aqui; era o pseudoportador Programacao Pagamentos (go-live:
    // api/database/pagamento_amarracao.sql reativa e renomeia)
    const ENCONTRO_CONTAS = 202016;

    // o portador de cada meio que nao mexe com dinheiro (TASK-363: todo
    // pagamento efetivado tem portador); o da folha e' PortadorService::FOLHA
    const VALE_COMPRAS = 998;
    const PERMUTA = 202065;
    const PERDA = 202035;

    // especie do escritorio: quem opera e' o Financeiro (decisao 23)
    const CAIXA_FINANCEIRO = 100;

    const TIPO_ESPECIE = 'E';
    const TIPO_BANCO = 'B';
    const TIPO_ADQUIRENTE = 'A';
    const TIPO_CARTAO = 'C';
    const TIPO_OUTROS = 'O';
    // produto de investimento ligado a conta corrente (codportadorvinculado)
    const TIPO_INVESTIMENTO = 'I';

    const TIPOS = [
        self::TIPO_ESPECIE,
        self::TIPO_BANCO,
        self::TIPO_ADQUIRENTE,
        self::TIPO_CARTAO,
        self::TIPO_OUTROS,
        self::TIPO_INVESTIMENTO,
    ];

    protected $table = 'tblportador';
    protected $primaryKey = 'codportador';


    protected $fillable = [
        'agencia',
        'agenciadigito',
        'bbclientid',
        'bbclientsecret',
        'bbdevappkey',
        'carteira',
        'carteiravariacao',
        'codbanco',
        'codfilial',
        'codpessoa',
        'codportadorvinculado',
        'conta',
        'contadigito',
        'convenio',
        'emiteboleto',
        'inativo',
        'pixdict',
        'portador',
        'recebepixnota',
        'tipo',
        'tolerancia'
    ];

    protected $casts = [
        'agencia' => 'integer',
        'agenciadigito' => 'integer',
        'alteracao' => 'datetime',
        'carteira' => 'integer',
        'carteiravariacao' => 'integer',
        'codbanco' => 'integer',
        'codfilial' => 'integer',
        'codpessoa' => 'integer',
        'codportador' => 'integer',
        'codportadorvinculado' => 'integer',
        'codusuarioalteracao' => 'integer',
        'codusuariocriacao' => 'integer',
        'conta' => 'integer',
        'contadigito' => 'integer',
        'convenio' => 'float',
        'criacao' => 'datetime',
        'emiteboleto' => 'boolean',
        'inativo' => 'datetime',
        'pixconsultadoate' => 'datetime',
        'recebepixnota' => 'boolean',
        'saldo' => 'float',
        'tolerancia' => 'float'
    ];


    // Caixa = portador em especie (gaveta, cofre, troco, Caixa Financeiro):
    // trabalha em sessao, que abre, so' movimenta aberta, conta e fecha
    public function ehCaixa(): bool
    {
        return $this->tipo === self::TIPO_ESPECIE;
    }

    // Gaveta = caixa com PDV apontando: o que e' so' do PDV (itens do caixa,
    // o grupo Caixa operando). Lembrado na instancia: as listas do periodo
    // perguntam linha a linha
    private ?bool $gaveta = null;

    public function ehGaveta(): bool
    {
        return $this->gaveta ??= $this->tipo === self::TIPO_ESPECIE && $this->DispositivoS()->exists();
    }

    // Chaves Estrangeiras
    public function Banco()
    {
        return $this->belongsTo(Banco::class, 'codbanco', 'codbanco');
    }

    public function Filial()
    {
        return $this->belongsTo(Filial::class, 'codfilial', 'codfilial');
    }

    // investimento e cartao de credito: a conta corrente
    public function PortadorVinculado()
    {
        return $this->belongsTo(Portador::class, 'codportadorvinculado', 'codportador');
    }

    public function Pessoa()
    {
        return $this->belongsTo(Pessoa::class, 'codpessoa', 'codpessoa');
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
    public function BoletoRetornoS()
    {
        return $this->hasMany(BoletoRetorno::class, 'codportador', 'codportador');
    }

    public function ChequeRepasseS()
    {
        return $this->hasMany(ChequeRepasse::class, 'codportador', 'codportador');
    }

    public function CobrancaS()
    {
        return $this->hasMany(Cobranca::class, 'codportador', 'codportador');
    }

    public function ExtratoBancarioS()
    {
        return $this->hasMany(ExtratoBancario::class, 'codportador', 'codportador');
    }


    public function MovimentoTituloS()
    {
        return $this->hasMany(MovimentoTitulo::class, 'codportador', 'codportador');
    }

    public function DispositivoS()
    {
        return $this->hasMany(Dispositivo::class, 'codportador', 'codportador');
    }

    public function PortadorPeriodoS()
    {
        return $this->hasMany(PortadorPeriodo::class, 'codportador', 'codportador');
    }

    public function PixS()
    {
        return $this->hasMany(Pix::class, 'codportador', 'codportador');
    }

    public function PixCobS()
    {
        return $this->hasMany(PixCob::class, 'codportador', 'codportador');
    }

    public function PortadorMovimentoS()
    {
        return $this->hasMany(PortadorMovimento::class, 'codportador', 'codportador');
    }

    public function PortadorUsuarioS()
    {
        return $this->hasMany(PortadorUsuario::class, 'codportador', 'codportador');
    }

    public function PortadorSaldoS()
    {
        return $this->hasMany(PortadorSaldo::class, 'codportador', 'codportador');
    }

    public function TituloS()
    {
        return $this->hasMany(Titulo::class, 'codportador', 'codportador');
    }

    public function TituloBoletoS()
    {
        return $this->hasMany(TituloBoleto::class, 'codportador', 'codportador');
    }

    public function UsuarioS()
    {
        return $this->hasMany(Usuario::class, 'codportador', 'codportador');
    }

}
