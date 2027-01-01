<?php

namespace Mg\PagarMe;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

use Mg\Filial\Filial;
use Mg\Negocio\Negocio;
use Mg\Pessoa\Pessoa;
use Mg\Pagamento\Pagamento;
use Mg\Pagamento\PagamentoService;
use Mg\Pagamento\PagamentoTituloService;
use Mg\Maquineta\Maquineta;
use Mg\Maquineta\MaquinetaService;
use Mg\Negocio\NegocioService;

use Carbon\Carbon;

class PagarMeService
{

    const TYPE_DESCRIPTION = [
        1 => 'debit',
        2 => 'credit',
        3 => 'voucher',
        4 => 'prepaid',
    ];

    const TYPE_NUMBER = [
        'debit' => 1,
        'credit' => 2,
        'voucher' => 3,
        'prepaid' => 4,
    ];

    const STATUS_DESCRIPTION = [
        1 => 'pending',
        2 => 'paid',
        3 => 'canceled',
        4 => 'failed'
    ];

    const STATUS_NUMBER = [
        'pending' => 1,
        'paid' => 2,
        'canceled' => 3,
        'failed' => 4
    ];

    public static function buscaFilial(string $id)
    {
        $reg = Filial::where('pagarmeid', $id)->first();
        return $reg;
    }

    // POS do serial na conta da filial: serial e filial moram na maquineta (TASK-264), a mesma
    // chave de antes (o mesmo POS pode estar em duas contas). Sem maquineta, nasce o POS (so' o
    // codigo) e a maquineta.
    public static function buscaOuCriaPos(int $codfilial, string $serial)
    {
        $maquineta = Maquineta::where('integracao', Maquineta::INTEGRACAO_PAGARME)
            ->where('serial', $serial)
            ->where('codfilial', $codfilial)
            ->orderByRaw('inativo is null desc')
            ->orderBy('codmaquineta', 'desc')
            ->first();
        if ($maquineta) {
            return $maquineta->PagarMePos;
        }
        $reg = PagarMePos::create();
        MaquinetaService::daPagarMePos($reg, $serial, $codfilial);
        return $reg;
    }

    // Cadastra se Bandeira nova
    public static function buscaOuCriaBandeira(string $scheme)
    {
        $reg = PagarMeBandeira::firstOrNew([
            'scheme' => $scheme
        ]);
        if (empty($reg->codpagarmebandeira)) {
            $reg->bandeira = $scheme;
            $reg->save();
        }
        return $reg;
    }

    // Altera ou Cadastra pedido
    public static function alteraOuCriaPedido(
        int $codfilial,
        string $idpedido,
        int $status,
        ?int $codnegocio,
        ?int $coddispositivoperfil,
        ?int $codpagarmepos,
        ?int $codpessoa,
        ?string $descricao,
        bool $fechado,
        ?bool $jurosloja,
        ?int $parcelas,
        int $tipo,
        ?float $valor,
        ?float $valorjuros,
        float $valortotal,
        ?float $valorparcela,
        ?float $valorpago,
        ?float $valorcancelado
    ) {
        $reg = PagarMePedido::firstOrNew([
            'codfilial' => $codfilial,
            'idpedido' => $idpedido,
        ]);
        $reg->status = $status;
        if (!empty($codnegocio)) {
            $reg->codnegocio = $codnegocio;
        }
        if (!empty($coddispositivoperfil)) {
            $reg->coddispositivoperfil = $coddispositivoperfil;
        }
        $reg->codpagarmepos = $codpagarmepos;
        if (!empty($codpessoa)) {
            $reg->codpessoa = $codpessoa;
        }
        if (!empty($descricao)) {
            $reg->descricao = $descricao;
        }
        $reg->fechado = $fechado;
        if (!empty($jurosloja)) {
            $reg->jurosloja = $jurosloja;
        }
        if (!empty($parcelas)) {
            $reg->parcelas = $parcelas;
        }
        $reg->tipo = $tipo;
        if (!empty($valor)) {
            $reg->valor = $valor;
        }
        if (empty($reg->valor)) {
            $reg->valor = $valortotal - $valorjuros;
        }
        if (!empty($valorjuros)) {
            $reg->valorjuros = $valorjuros;
        }
        $reg->valortotal = $valortotal;
        if (!empty($valorparcela)) {
            $reg->valorparcela = $valorparcela;
        }
        if (!empty($valorpago)) {
            $reg->valorpago = $valorpago;
        }
        if (!empty($valorcancelado)) {
            $reg->valorcancelado = $valorcancelado;
        }
        $reg->valorpagoliquido = $reg->valorpago - $reg->valorcancelado;
        $reg->save();
        return $reg;
    }

    // Confere Totais do pedido
    // Vale o maior entre o que veio no objeto order do WebHook e a soma dos PagarMePagamentoS
    // E executado pra corrigir BUG quando webhook do cancelamento chega antes do webhook do pagamento
    public static function confereTotaisPedido(PagarMePedido $ped)
    {
        $ped = $ped->fresh();
        $pag = $ped->PagarMePagamentoS()->sum('valorpagamento');
        if ($pag > $ped->valorpago) {
            $ped->valorpago = $pag;
            $ped->valorpagoliquido = $ped->valorpago - $ped->valorcancelado;
        }
        $canc = $ped->PagarMePagamentoS()->sum('valorcancelamento');
        if ($canc > $ped->valorcancelado) {
            $ped->valorcancelado = $canc;
            $ped->valorpagoliquido = $ped->valorpago - $ped->valorcancelado;
        }
        if ($ped->isDirty()) {
            $ped->save();
        }
        return true;
    }

    public static function criarPedido(
        ?int $codfilial,
        int $codpagarmepos,
        int $tipo,
        float $valor,
        float $valorjuros,
        float $valortotal,
        float $valorparcela,
        int $parcelas,
        bool $jurosloja,
        ?string $descricao,
        ?int $codnegocio,
        ?int $coddispositivoperfil,
        ?int $codpessoa
    ) {

        // Traz Pessoa e Filial do Negocio
        if (!empty($codnegocio)) {
            $neg = Negocio::findOrFail($codnegocio);
            $codpessoa = $neg->codpessoa;
            $codfilial = $neg->codfilial;
            if (empty($descricao)) {
                $descricao = 'Negocio ' . formataCodigo($codnegocio);
            }
        }

        // Se nao tiver pessoa, usa o COnsumidor
        if (empty($codpessoa)) {
            $codpessoa = 1;
        }
        $pes = Pessoa::findOrFail($codpessoa);

        // Monta uma descricao caso seja branca
        if (empty($descricao)) {
            $descricao = 'Valor Avulso';
        }

        // Busca POS e Filial: a conta (chave) e o serial sao os da maquineta do POS
        $pos = PagarMePos::findOrFail($codpagarmepos);
        $maquineta = $pos->Maquineta;
        if (!empty($maquineta->codfilial)) {
            $codfilial = $maquineta->codfilial;
        }

        // Pega Secret da Filial
        $fil = Filial::findOrFail($codfilial);
        $api = new PagarMeApi($fil->pagarmesk);

        $ret = $api->postOrders(
            $pes->pessoa,
            $pes->email ?? config('mail.destinatarios.nfe'),
            $valortotal,
            $descricao,
            1,
            false,
            true,
            $maquineta->serial ?? null,
            static::TYPE_DESCRIPTION[$tipo],
            $parcelas,
            $jurosloja ? 'merchant' : 'issuer'
        );

        $ped = static::alteraOuCriaPedido(
            $codfilial,
            $api->response->id,
            static::STATUS_NUMBER[$api->response->status],
            $codnegocio,
            $coddispositivoperfil,
            $codpagarmepos,
            $codpessoa,
            $descricao,
            $api->response->closed,
            $jurosloja,
            $parcelas,
            $tipo,
            $valor,
            $valorjuros,
            $valortotal,
            $valorparcela,
            0,
            0
        );

        return $ped;
    }

    public static function cancelarPedido(PagarmePedido $ped)
    {
        if ($ped->status != 1) {
            throw new \Exception("Pedido não consta como pendente! Status {$ped->status}!", 1);
        }

        $api = new PagarMeApi($ped->Filial->pagarmesk);

        // Opcoes Disponiveis: paid, canceled ou failed.
        if (!$api->patchOrdersClosed($ped->idpedido, 'canceled')) {
            return false;
        }

        $ret = $ped->update([
            'fechado' => $api->response->closed,
            'status' => static::STATUS_NUMBER[$api->response->status]
        ]);

        return $ped->fresh();
    }

    public static function cancelarPedidosAbertosPos(int $codpagarmepos)
    {
        $peds = PagarMePedido::where([
            'codpagarmepos' => $codpagarmepos,
            'status' => 1,
        ])->get();
        foreach ($peds as $ped) {
            try {
                static::cancelarPedido($ped);
            } catch (\Exception $e) {
                static::consultarPedido($ped);
            }
        }
        return true;
    }

    // fechar ou cancelar a venda (NegocioService::cancelarCobrancasAbertas):
    // pergunta 'a Stone antes; o pago vira pagamento da venda e fica, so' o
    // pendente e' cancelado. Stone fora do ar nao segura a venda: registra no
    // log e o pedido fica pendente (TASK-306)
    public static function cancelarPedidosAbertosNegocio(Negocio $negocio)
    {
        foreach ($negocio->PagarMePedidoS()->where('status', 1)->get() as $ped) {
            try {
                $ped = static::consultarPedido($ped);
                if ($ped && $ped->status == 1 && empty($ped->valorpago)) {
                    static::cancelarPedido($ped);
                }
            } catch (\Throwable $th) {
                Log::error("Erro ao cancelar o pedido Stone {$ped->codpagarmepedido} do negócio {$negocio->codnegocio}: {$th->getMessage()}");
            }
        }
    }

    public static function consultarPedidosAbertosPos(int $codpagarmepos)
    {
        $peds = PagarMePedido::where([
            'codpagarmepos' => $codpagarmepos,
            'status' => 1,
        ])->get();
        foreach ($peds as $ped) {
            try {
                static::consultarPedido($ped);
            } catch (\Exception $e) {
            }
        }
        return true;
    }

    public static function fecharPedidoSePago(PagarmePedido $ped)
    {

        if ($ped->valorpagoliquido < $ped->valor) {
            return false;
        }

        if ($ped->fechado) {
            return true;
        }

        $api = new PagarMeApi($ped->Filial->pagarmesk);

        // tenta marcar "paid"
        // trata o erro, pq se webhook vier fora de ordem
        // api retorna erro: 404: This order is closed.
        try {
            // Opcoes Disponiveis: paid, canceled ou failed.
            if (!$api->patchOrdersClosed($ped->idpedido, 'paid')) {
                return false;
            }
        } catch (\Exception $e) {
            return false;
        }

        $ret = $ped->update([
            'fechado' => $api->response->closed,
            'status' => static::STATUS_NUMBER[$api->response->status]
        ]);

        return $ped->fresh();
    }


    // Pedido pago da venda aberta vira o pagamento efetivado da venda (M4
    // doc-3). Fora de uma venda (baixa de titulos, adiantamento, ou passado
    // direto na maquininha) nao vira pagamento sozinho: a tela que cobrou
    // grava o pagamento ao finalizar (pagar); fechada antes, o cartao se
    // lanca 'a mao (TASK-220). Venda cancelada: o pagamento foi cancelado
    // junto e nao volta.
    public static function vincularPagamento(PagarMePedido $ped)
    {
        if ($ped->valorpagoliquido <= 0) {
            foreach (Pagamento::where('codpagarmepedido', $ped->codpagarmepedido)->get() as $pag) {
                PagamentoService::cancelar($pag, 'Pedido PagarMe cancelado ou sem pagamento');
            }
            return true;
        }
        if (empty($ped->codnegocio) || $ped->Negocio->codnegociostatus == NegocioService::STATUS_CANCELADO) {
            return true;
        }

        $pag = Pagamento::firstOrNew(['codpagarmepedido' => $ped->codpagarmepedido]);
        PagamentoService::preencher($pag, array_merge(static::cartaoDoPedido($ped), [
            'codnegocio' => $ped->codnegocio,
            'codfilial' => $ped->Negocio->codfilial ?? $ped->codfilial,
            'coddispositivoperfil' => $ped->Negocio->coddispositivoperfil ?? $ped->coddispositivoperfil,
            'estado' => ($pag->estado == PagamentoService::ESTADO_CANCELADO) ? PagamentoService::ESTADO_PENDENTE : $pag->estado,
            'cancelamento' => null,
            'codusuariocancelamento' => null,
            'justificativa' => null,
            'codpessoa' => $ped->Negocio->codpessoa,
        ]));
        $pag->save();
        PagamentoService::efetivar($pag);
        NegocioService::fecharSePago($ped->Negocio);

        return true;
    }

    // Cartao cobrado na baixa de titulos ou no adiantamento: o pagamento
    // nasce quando a tela grava, um por pedido (TASK-220). $campos: codpessoa,
    // observacoes, referente, coddispositivoperfil, codfilial.
    public static function pagar(int $codpagarmepedido, float $valor, array $campos): Pagamento
    {
        $ped = PagarMePedido::lockForUpdate()->findOrFail($codpagarmepedido);
        if ($ped->valorpagoliquido <= 0) {
            abort(422, 'O pedido da Stone não está pago!');
        }
        if (!empty($ped->codnegocio)) {
            abort(422, "O pedido da Stone é da venda #{$ped->codnegocio}!");
        }
        $pag = Pagamento::lockForUpdate()->firstOrNew(['codpagarmepedido' => $ped->codpagarmepedido]);
        if ($pag->exists && $pag->estado != PagamentoService::ESTADO_CANCELADO) {
            abort(422, "O cartão deste pedido já está no pagamento #{$pag->codpagamento}!");
        }
        $cartao = static::cartaoDoPedido($ped);
        if (abs($cartao['principal'] - round($valor, 2)) > 0.005) {
            abort(422, 'O cartão é de R$ ' . number_format($cartao['principal'], 2, ',', '.')
                . ' e a baixa é de R$ ' . number_format($valor, 2, ',', '.') . '!');
        }
        // a hora em que o cartao passou
        $passou = $ped->PagarMePagamentoS->filter(fn ($p) => !$p->valorcancelamento)->max('transacao');
        PagamentoService::preencher($pag, array_merge($cartao, [
            'codnegocio' => null,
            'codfilial' => $campos['codfilial'] ?? $ped->codfilial,
            'coddispositivoperfil' => $campos['coddispositivoperfil'] ?? $ped->coddispositivoperfil,
            'estado' => PagamentoService::ESTADO_PENDENTE,
            'transacao' => $passou ? Carbon::parse($passou) : Carbon::now(),
            // o pedido volta a ser usado depois do cancelamento (TASK-218):
            // a mesma linha (um pagamento por pedido), sem o cancelamento
            'cancelamento' => null,
            'codusuariocancelamento' => null,
            'justificativa' => null,
            'codmaquinetalotecancelamento' => null,
            'codpessoa' => $campos['codpessoa'] ?? null,
            'observacoes' => $campos['observacoes'] ?? null,
            'referente' => $campos['referente'] ?? null,
        ]));
        $pag->save();
        PagamentoService::efetivar($pag);
        return $pag;
    }

    // O cartao do pedido: meio, principal e juros do parcelamento,
    // autorizacao, NSU, parcelas, bandeira e maquineta
    private static function cartaoDoPedido(PagarMePedido $ped): array
    {
        $tipo = 99; //Outros
        $autorizacao = null;
        $nsu = null;
        $bandeira = null;
        // POS que cobrou; sem ele, o do pedido
        $pos = $ped->PagarMePos;
        foreach ($ped->PagarMePagamentoS as $pag) {
            if ($pag->valorcancelamento) {
                continue;
            }
            $pos = $pag->PagarMePos ?? $pos;
            // o meio e' o que a Stone mostra: pre-pago ela trata como debito
            // (relatorio, recebimento D+1 e taxa de debito); voucher e' Outros,
            // como na Saurus (TASK-228)
            switch ($pag->tipo) {
                case 1: //debit
                case 4: //prepaid
                    $tipo = 4; //Cartão de Débito
                    break;
                case 2: //credit
                    $tipo = 3; //Cartão de Crédito
                    break;
                case 3: //voucher
                    $tipo = 99; //Outros
                    break;
            }
            $autorizacao = $pag->autorizacao;
            $nsu = $pag->nsu;
            $bandeira = static::converteBandeiraPagarMeParaBandeiraNfe(
                $pag->PagarMeBandeira->bandeira
            );
        }

        // o que andou e' o pago liquido (menos cancelamento); o juros e' do
        // parcelamento, o resto e' principal
        $juros = min(floatval($ped->valorjuros), floatval($ped->valorpagoliquido));
        $maquineta = $pos->Maquineta ?? null;
        return [
            'meio' => $tipo,
            'principal' => round($ped->valorpagoliquido - $juros, 2),
            'juros' => $juros,
            'valortroco' => null,
            'autorizacao' => $autorizacao,
            // NSU e parcelas, como no relatorio da maquineta (M9.8)
            'nsu' => $nsu,
            'parcelas' => $ped->parcelas,
            'bandeira' => $bandeira,
            'codmaquineta' => $maquineta->codmaquineta ?? null,
            // a adquirente da maquineta; sem ela, a Stone
            'codportador' => ($maquineta
                ? PagamentoTituloService::portadorDaMaquineta($maquineta)
                : PagamentoTituloService::portadorDaAdquirente((int) config('services.pagarme.codpessoa'), null))->codportador ?? null,
        ];
    }

    // a maquineta do pedido (o POS que cobrou; sem ele, o do pedido)
    public static function maquinetaDoPedido(PagarMePedido $ped): ?Maquineta
    {
        return Maquineta::find(static::cartaoDoPedido($ped)['codmaquineta']);
    }

    public static function converteBandeiraPagarMeParaBandeiraNfe($bandeiraPagarMe)
    {
        switch (strtoupper($bandeiraPagarMe)) {
            case 'VISA':
                return 1; // Visa
            case 'MASTERCARD':
                return 2; // Mastercard
            case 'AMERICANEXPRESS':
                return 3; // American Express
            case 'SOROCRED':
                return 4; // Sorocred
            case 'DINERSCLUB':
                return 5; // Diners Club
            case 'ELO':
                return 6; // Elo
            case 'HIPERCARD':
                return 7; // Hipercard
            case 'AURA':
                return 8; // Aura
            case 'CABAL':
                return 9; // Cabal
            case 'TICKET':
            default:
                return 99; //Outros
        }
    }

    public static function alteraOuCriaPagamento(
        string $idtransacao,
        int $codfilial,
        ?string $codpagarmepos,
        ?string $bandeira,
        ?bool $jurosloja,
        ?int $parcelas,
        ?int $tipo,
        ?int $codpagarmepedido,
        ?string $autorizacao,
        ?string $identificador,
        ?string $nsu,
        ?string $nome,
        ?string $transacao,
        ?string $status,
        ?float $valor
    ) {

        // Bandeira
        $codpagarmebandeira = null;
        if (!empty($bandeira)) {
            $band = PagarMeService::buscaOuCriaBandeira($bandeira);
            $codpagarmebandeira = $band->codpagarmebandeira;
        }

        // data da transacao: desde jan/2026 a Stone manda a hora de Sao Paulo
        // sem fuso (lida como Cuiaba, ficava 1h adiantada); com Z ou com o
        // fuso, vale o que veio (TASK-228)
        $transacao = Carbon::parse($transacao, 'America/Sao_Paulo');
        $transacao->setTimezone(config('app.timezone'));

        // decide se é pagamento ou cancelamento pelo status da transacao
        $valorpagamento = null;
        $valorcancelamento = null;
        switch (strtolower($status)) {
            case 'canceled':
            case 'refunded':
                $valorcancelamento = $valor;
                break;
            case 'paid':
            case 'captured':
            default:
                $valorpagamento = $valor;
                break;
        }

        // Busca na filial transacao com aquele id
        $q = PagarMePagamento::where('nsu', $nsu)->where('autorizacao', $autorizacao);
        if ($valorcancelamento > 0) {
            $q->where('valorcancelamento', $valorcancelamento);
        } else {
            $q->where('valorpagamento', $valorpagamento);
        }
        $pp = $q->firstOrNew();

        // popula os dados da transacao
        $pp->idtransacao = $idtransacao;
        $pp->codfilial = $codfilial;
        $pp->codpagarmebandeira = $codpagarmebandeira;
        $pp->codpagarmepos = $codpagarmepos;
        $pp->jurosloja = $jurosloja;
        $pp->parcelas = $parcelas;
        $pp->tipo = $tipo;
        $pp->codpagarmepedido = $codpagarmepedido;
        $pp->autorizacao = $autorizacao;
        $pp->identificador = $identificador;
        $pp->nsu = $nsu;
        $pp->nome = $nome;
        $pp->transacao = $transacao;
        $pp->valorpagamento = $valorpagamento;
        $pp->valorcancelamento = $valorcancelamento;

        // salva e retorna
        $pp->save();        
        return $pp;
    }

    public static function consultarPedido(PagarmePedido $ped)
    {

        $api = new PagarMeApi($ped->Filial->pagarmesk);

        // Opcoes Disponiveis: paid, canceled ou failed.
        if (!$api->getOrdersId($ped->idpedido)) {
            return false;
        }

        $ped->valortotal = $api->response->amount / 100;
        $ped->valor = $ped->valortotal - $ped->valorjuros;
        $valorpago = null;
        $valorcancelado = null;
        foreach ($api->response->charges ?? [] as $charge) {
            if (isset($charge->paid_amount)) {
                $valorpago = $charge->paid_amount / 100;
            }
            if (isset($charge->canceled_amount)) {
                $valorcancelado = $charge->canceled_amount / 100;
            }

            if (isset($charge->last_transaction)) {

                // POS
                $pos = PagarMeService::buscaOuCriaPos(
                    $ped->codfilial,
                    $charge->metadata->terminal_serial_number
                );

                PagarMeService::alteraOuCriaPagamento(
                    $charge->last_transaction->id,
                    $ped->codfilial,
                    $pos->codpagarmepos,
                    $charge->metadata->scheme_name,
                    ($charge->metadata->installment_type == 'MerchantFinanced'),
                    $charge->metadata->installment_quantity ?? 1,
                    static::TYPE_NUMBER[strtolower($charge->metadata->account_funding_source)] ?? 1,
                    $ped->codpagarmepedido,
                    $charge->metadata->authorization_code,
                    $charge->metadata->initiator_transaction_key,
                    $charge->code,
                    $charge->metadata->account_holder_name,
                    $charge->metadata->transaction_timestamp,
                    $charge->last_transaction->status,
                    $charge->last_transaction->amount / 100
                );
            }
        }

        // pago sem o cartao (a Stone ainda nao mandou a transacao, com tipo e
        // bandeira): continua pendente e a proxima consulta do PDV traz o
        // cartao; sem isso o pagamento nascia Outros e a nota saia assim (TASK-228)
        // O valor pago fica gravado: quem cancela o que a venda deixou aberto nao
        // cancela este (TASK-306)
        if ($valorpago > 0 && !$ped->PagarMePagamentoS()->whereNull('valorcancelamento')->exists()) {
            $ped->update(['valorpago' => $valorpago]);
            return $ped->fresh();
        }

        $ped->valorpago = $valorpago;
        $ped->valorcancelado = $valorcancelado;
        $ped->valorpagoliquido = $valorpago - $valorcancelado;
        $ped->fechado = $api->response->closed;
        $ped->status = static::STATUS_NUMBER[$api->response->status];
        $ped->save();

        // se está pago, fecha o pedido
        static::fecharPedidoSePago($ped);

        // cria forma de pagamento e atrela ao negocio
        static::vincularPagamento($ped);

        return $ped->fresh();
    }

    public static function importarPendentes()
    {
        $filiais = Filial::whereNotNull('pagarmesk')
            ->whereNull('inativo')
            ->orderBy('codfilial')
            ->get();
        $peds = [];
        foreach ($filiais as $filial) {
            $api = new PagarMeApi($filial->pagarmesk);
            $api->getOrders('pending');
            foreach ($api->response->data as $ret) {
                $status = 1;
                if (isset($ret->status)) {
                    $status = static::STATUS_NUMBER[$ret->status];
                }
                $codnegocio = null;
                if (isset($ret->items[0]->description)) {
                    if (substr($ret->items[0]->description, 0, 8) == "Negocio ") {
                        $codnegocio = @intval(substr($ret->items[0]->description, 8));
                        if (Negocio::where(['codnegocio' => $codnegocio])->count() == 0) {
                            $codnegocio = null;
                        }
                    }
                }
                $codpagarmepos = null;
                if (isset($ret->poi_payment_settings->devices_serial_number)) {
                    foreach ($ret->poi_payment_settings->devices_serial_number as $serial) {
                        $pos = static::buscaOuCriaPos($filial->codfilial, $serial);
                        $codpagarmepos = $pos->codpagarmepos;
                    }
                }
                $jurosloja = true;
                if (isset($ret->poi_payment_settings->payment_setup->installment_type)) {
                    $jurosloja = ($ret->poi_payment_settings->payment_setup->installment_type == 'merchant') ? true : false;
                }
                $parcelas = 1;
                if (isset($ret->poi_payment_settings->payment_setup->installments)) {
                    $parcelas = $ret->poi_payment_settings->payment_setup->installments;
                }
                $tipo = 1;
                if (isset($ret->poi_payment_settings->payment_setup->type)) {
                    $tipo = static::TYPE_NUMBER[$ret->poi_payment_settings->payment_setup->type];
                }

                $ped = static::alteraOuCriaPedido(
                    $filial->codfilial,
                    $ret->id,
                    $status,
                    $codnegocio,
                    null,
                    $codpagarmepos,
                    null,
                    null,
                    $ret->closed,
                    $jurosloja,
                    $parcelas,
                    $tipo,
                    $ret->amount / 100,
                    null,
                    $ret->amount / 100,
                    null,
                    null,
                    null
                );
                $peds[] = $ped;
            }
        }
        return $peds;
    }
}
