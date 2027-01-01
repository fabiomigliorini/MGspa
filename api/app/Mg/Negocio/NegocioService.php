<?php

namespace Mg\Negocio;

use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Exception;

use Mg\Auditoria\AuditoriaService;
use Mg\Pagamento\PagamentoService;
use Mg\PagarMe\PagarMeService;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Pdv\PdvNegocioService;
use Mg\Pix\PixService;
use Mg\Filial\SetorService;
use Mg\Rh\ProcessarVendaJob;
use Mg\Saurus\SaurusService;

class NegocioService
{
    const STATUS_ABERTO = 1;
    const STATUS_FECHADO = 2;
    const STATUS_CANCELADO = 3;

    const CODNEGOCIOSTATUS_DESCRICAO = [
        1 => 'Aberto',
        2 => 'Fechado',
        3 => 'Cancelado'
    ];

    public static function fecharSePago (Negocio $negocio)
    {
        static::recalcularTotal($negocio);
        if ($negocio->codnegociostatus != static::STATUS_ABERTO) {
            return false;
        }
        $valorpagamento = static::valorPago($negocio);
        if (($negocio->valortotal - $valorpagamento) > 0.01) {
            return false;
        }
        // se for de um PDV, deixa o usuario fechar pela interface
        if (!empty($negocio->coddispositivoperfil)) {
            return false;
        }
        return static::fechar($negocio);
    }

    // fechar ou cancelar a venda cancela as cobrancas dela que ficaram abertas
    // (SafraPay, Stone, PIX QR). Roda no comeco: cada integracao pergunta antes
    // e o que ja' foi pago vira pagamento da venda, entao os totais do
    // fechamento acusam se sobrar; so' o resto e' cancelado. Integracao fora
    // do ar nao segura a venda: registra no log e segue (TASK-233, TASK-306)
    public static function cancelarCobrancasAbertas(Negocio $negocio)
    {
        SaurusService::cancelarPedidosAbertosNegocio($negocio);
        PagarMeService::cancelarPedidosAbertosNegocio($negocio);
        PixService::cancelarPixCobAtivasNegocio($negocio);
    }

    public static function recalcularTotal(Negocio $negocio)
    {
        $negocio->valorjuros = round(
            floatval($negocio->PagamentoS()->where('estado', '!=', PagamentoService::ESTADO_CANCELADO)->sum('juros'))
                + floatval($negocio->NegocioParcelaS()->sum('juros')),
            2
        );
        // valorvales e a face dos vales compras do negocio, bruta e simetrica
        // ao valorprodutos (decisao 20 do plano). Sem vale ela vale 0 e a
        // conta e a mesma de sempre -- mas sem ela um negocio com vale que
        // passasse por aqui (unificacao de comanda, por exemplo) perderia a
        // face do vale do total, em silencio.
        $negocio->valortotal = 
            $negocio->valorprodutos 
            + $negocio->valorvales
            - $negocio->valordesconto
            + $negocio->valorfrete
            + $negocio->valorseguro
            + $negocio->valoroutras
            + $negocio->valorjuros;
        $negocio->save();
    }

    public static function fechar (Negocio $negocio)
    {
        // se for PDV, utiliza rotina de fechamento daquela classe
        if (!empty($negocio->coddispositivoperfil)) {
            return PdvNegocioService::fechar($negocio, $negocio->DispositivoPerfil);
        }

        if ($negocio->codnegociostatus != static::STATUS_ABERTO) {
            throw new \Exception("O Status do Negócio não permite Fechamento!", 1);
        }

        if ($negocio->NegocioProdutoBarras()->count() == 0) {
            throw new \Exception("Não foi informado nenhum produto neste negócio!", 1);
        }

        if ($negocio->NaturezaOperacao->venda) {
            if (!\Mg\Pessoa\PessoaService::podeVenderAPrazo($negocio->Pessoa, $negocio->valoraprazo)) {
                throw new \Exception("Solicite Liberação de Crédito ao Departamento Financeiro!", 1);
            }
        }

        //Calcula total pagamentos à vista e à prazo
        $valorPagamentos = static::valorPago($negocio);
        $valorPagamentosPrazo = floatval($negocio->NegocioParcelaS()->sum('valor'));

        //valida total pagamentos
        if (($negocio->valortotal - $valorPagamentos) >= 0.01) {
            throw new \Exception("O valor dos Pagamentos ({$valorPagamentos}) é inferior ao Total ({$negocio->valortotal})!", 1);
        }

        //valida total à prazo
        if ($valorPagamentosPrazo > $negocio->valortotal) {
            throw new \Exception("O valor a prazo ({$valorPagamentosPrazo}) é superior ao Total ({$negocio->valortotal})!", 1);
        }

        //efetiva os pagamentos e gera os títulos das parcelas
        foreach ($negocio->PagamentoS()->where('estado', PagamentoService::ESTADO_PENDENTE)->get() as $pag) {
            PagamentoService::efetivar($pag);
        }
        NegocioParcelaService::gerarTitulos($negocio);

        //atualiza status
        $negocio->update([
            'codnegociostatus' => static::STATUS_FECHADO,
            'codusuario' => Auth::user()->codusuario??$negocio->codusuario,
            'lancamento' => Carbon::now()
        ]);
        AuditoriaService::registrar(
            'tblnegocio',
            $negocio->codnegocio,
            AuditoriaService::TIPO_NEGOCIO_FECHADO,
            ['codnegociostatus' => static::STATUS_ABERTO],
            ['codnegociostatus' => static::STATUS_FECHADO]
        );

        // Dispara processamento de indicadores RH
        ProcessarVendaJob::dispatch($negocio->codnegocio);

        return static::movimentaEstoque($negocio);

    }

    // Troca de PDV ou usuario, em qualquer venda, e de vendedor, filial, local
    // de estoque, natureza ou pessoa depois do fechamento (fechada, cancelada
    // ou reaberta pelo gerente) grava quem e quando (TASK-29). Com a venda
    // aberta, esses sao o atendimento: nao grava. Chamado pelo
    // Negocio::booted, depois do save.
    // Setor do negocio (TASK-292): a separacao gerencial, enquanto a filial e' a fiscal. O do PDV
    // so' quando o negocio chega sem setor
    public static function preencherSetor(Negocio $negocio): void
    {
        if (!empty($negocio->codsetor) || empty($negocio->coddispositivoperfil)) {
            return;
        }
        $codsetor = DispositivoPerfil::find($negocio->coddispositivoperfil)?->Dispositivo?->codsetor;
        if (!empty($codsetor)) {
            $negocio->codsetor = $codsetor;
        }
    }

    // Filial gerencial do negocio (TASK-292): a da unidade de negocio do setor (Xerox Centro ->
    // Centro), que e' por onde se confere a permissao. Sem setor, a filial fiscal.
    public static function filialGerencial(Negocio $negocio): ?int
    {
        if (!empty($negocio->codsetor)) {
            $codfilial = SetorService::filial($negocio->codsetor);
            if (!empty($codfilial)) {
                return $codfilial;
            }
        }
        return $negocio->codfilial;
    }

    public static function auditarTroca(Negocio $negocio)
    {
        $campos = ['coddispositivoperfil', 'codusuario'];
        if ($negocio->getOriginal('codnegociostatus') != static::STATUS_ABERTO || !empty($negocio->getOriginal('reabertura'))) {
            $campos = array_merge($campos, ['codpessoavendedor', 'codfilial', 'codestoquelocal', 'codestoquelocaldestino', 'codsetor', 'codnaturezaoperacao', 'codpessoa']);
        }
        $campos = array_intersect($campos, array_keys($negocio->getChanges()));
        if (empty($campos)) {
            return;
        }
        $antes = [];
        $depois = [];
        foreach ($campos as $campo) {
            $antes[$campo] = $negocio->getOriginal($campo);
            $depois[$campo] = $negocio->$campo;
        }
        AuditoriaService::registrar(
            'tblnegocio',
            $negocio->codnegocio,
            AuditoriaService::TIPO_NEGOCIO_ALTERADO,
            $antes,
            $depois
        );
    }

    public static function movimentaEstoque(Negocio $negocio)
    {
        // Chama MGLara para fazer movimentacao do estoque com delay de 10 segundos
        $url = config('services.mglara.url') . "estoque/gera-movimento-negocio/{$negocio->codnegocio}?delay=10";
        $ret = json_decode(file_get_contents($url));
        if (@$ret->response !== 'Agendado') {
            dd($ret);
            return false;
        }
        return true;
    }

    // Σ total dos pagamentos (com sinal: o contrario subtrai), no sentido
    // da venda, + Σ parcelas
    public static function valorPago(Negocio $negocio): float
    {
        $pago = PagamentoService::sinalDaVenda($negocio)
            * floatval($negocio->PagamentoS()->where('estado', '!=', PagamentoService::ESTADO_CANCELADO)->sum('total'));
        return round($pago + floatval($negocio->NegocioParcelaS()->sum('valor')), 2);
    }

}
