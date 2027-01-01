<?php

namespace Mg\Pdv;

use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\NaturezaOperacao\NaturezaOperacao;
use Mg\Estoque\EstoqueLocal;
use Mg\Estoque\EstoqueMovimentoTipo;
use Mg\Negocio\Negocio;
use Mg\Negocio\NegocioParcelaService;
use Mg\Caixa\CaixaService;
use Mg\Pagamento\PagamentoService;
use Mg\Negocio\NegocioProdutoBarra;
use Mg\Negocio\NegocioService;
use Mg\Auditoria\AuditoriaService;
use Mg\Negocio\NegocioVale;
use Mg\Negocio\NegocioValeProdutoBarra;
use Mg\NotaFiscal\NotaFiscalService;
use Mg\NotaFiscal\NotaFiscalStatusService;
use Mg\NotaFiscal\NotaFiscalNegocioService;
use Mg\NotaFiscalServico\NotaFiscalServicoNegocioService;
use Mg\Ocorrencia\OcorrenciaPdvService;
use Mg\Ocorrencia\OcorrenciaService;
use Mg\Produto\UnidadeMedidaService;
use Mg\Titulo\BoletoBb\BoletoBbService;
use Mg\Titulo\TituloService;
use Illuminate\Support\Facades\Log;
use Mg\Rh\ProcessarVendaJob;
use Mg\Requisicao\RequisicaoNegocioService;
use Mg\Requisicao\RequisicaoProcessamentoService;

class PdvNegocioService
{
    // acima disso o PDV fica lento e a Sefaz rejeita a nota (TASK-249); o
    // front do negocios recusa o 201o item com o mesmo numero
    const LIMITE_ITENS = 200;

    public static function negocio($data, DispositivoPerfil $pdv)
    {
        // Procura se já existe um negocio com o uuid na base
        $negocio = Negocio::firstOrNew(['uuid' => $data['uuid']]);

        // Verifica se o Status do Front e Backend conferem
        if ($negocio->exists && $negocio->codnegociostatus != $data['codnegociostatus']) {
            if (PdvNegocioReaberturaService::reaberto($negocio)) {
                throw new Exception('Este negócio foi reaberto pelo gerente: recarregue (Botão Roxo)!');
            }
            $back = NegocioService::CODNEGOCIOSTATUS_DESCRICAO[$negocio->codnegociostatus] ?? $negocio->codnegociostatus;
            $front = NegocioService::CODNEGOCIOSTATUS_DESCRICAO[$data['codnegociostatus']] ?? $data['codnegociostatus'];
            throw new Exception("Negocio consta como {$back} no Servidor, mas {$front} no dispositivo. Verifique com o suporte!");
        }

        // Se Fechado/Cancelado
        if (in_array($negocio->codnegociostatus, [NegocioService::STATUS_FECHADO, NegocioService::STATUS_CANCELADO])) {
            return static::negocioFechado($negocio, $data, $pdv);
        }

        // Se Aberto
        return static::negocioAberto($negocio, $data, $pdv);
    }

    // Verifica se o somatorio dos itens bate com o negocio
    //
    // O negocio tem DUAS colecoes que somam: os itens de mercadoria e os
    // vales compras (decisao 2 do plano). Cada lado tem o seu totalizador
    // bruto -- valorprodutos para a mercadoria, valorvales para a face dos
    // vales -- e o DESCONTO de cabecalho soma as duas fatias (decisao 20).
    // Frete, seguro e "outras" nao sao rateados para o vale e continuam
    // batendo so' contra a mercadoria.
    //
    // Negocio sem vale: as somas do vale dao zero e a conferencia fica
    // identica ao que sempre foi.
    public static function confereTotais(Negocio $negocio)
    {
        $sql = '
            select 
                sum(npb.valorprodutos) as valorprodutos,
                sum(npb.valordesconto) as valordesconto,
                sum(npb.valorfrete ) as valorfrete,
                sum(npb.valoroutras ) as valoroutras,
                sum(npb.valorseguro) as valorseguro,
                sum(npb.valorjuros) as valorjuros,
                sum(npb.valortotal) as valortotal
            from tblnegocioprodutobarra npb
            where npb.codnegocio = :codnegocio
            and npb.inativo is null
        ';
        $tot = DB::select($sql, [
            'codnegocio' => $negocio->codnegocio
        ])[0];

        // Frete, seguro e "outras" nao entram: eles nao sao rateados para o
        // vale (nao se cobra frete de vale compras), entao continuam sendo
        // 100% da mercadoria.
        $sqlVale = '
            select
                coalesce(sum(nv.valorvale), 0) as valorvales,
                coalesce(sum(nv.valordesconto), 0) as valordesconto,
                coalesce(sum(nv.valorjuros), 0) as valorjuros,
                coalesce(sum(nv.valortotal), 0) as valortotal
            from tblnegociovale nv
            where nv.codnegocio = :codnegocio
            and nv.inativo is null
        ';
        $totVale = DB::select($sqlVale, [
            'codnegocio' => $negocio->codnegocio
        ])[0];

        // Qual total divergiu fica no log: a mensagem que chega no PDV e'
        // sempre a mesma ("nao bate"), e sem isso descobrir qual dos sete
        // valores brigou custava reproduzir o negocio inteiro na mao.
        $divergencias = [];
        $confere = function ($campo, $cabecalho, $somado) use (&$divergencias) {
            if (!static::valoresBatem($cabecalho, $somado)) {
                $divergencias[$campo] = [
                    'cabecalho' => round(floatval($cabecalho), 2),
                    'itens' => round(floatval($somado), 2),
                ];
            }
        };

        $confere('valorprodutos', $negocio->valorprodutos, $tot->valorprodutos);
        $confere('valorvales', $negocio->valorvales, $totVale->valorvales);
        $confere('valordesconto', $negocio->valordesconto, floatval($tot->valordesconto) + floatval($totVale->valordesconto));
        $confere('valorfrete', $negocio->valorfrete, $tot->valorfrete);
        $confere('valoroutras', $negocio->valoroutras, $tot->valoroutras);
        $confere('valorseguro', $negocio->valorseguro, $tot->valorseguro);
        $confere('valortotal', $negocio->valortotal - $negocio->valorjuros, floatval($tot->valortotal) + floatval($totVale->valortotal));

        // O juros do parcelamento nasce no pagamento, no cabecalho, e e'
        // rateado entre os itens e os vales -- e' o item que a nota fiscal
        // le depois. Ele NAO entra no valortotal do item (por isso a linha
        // acima subtrai o do cabecalho); esta checagem so' garante que a
        // distribuicao nao se perdeu no caminho.
        //
        // Sem item e sem vale nao ha' onde ratear (existe negocio assim na
        // base: cancelado, so' com pagamento). Ai a checagem nao se aplica.
        $baseJuros = floatval($tot->valorprodutos) + floatval($totVale->valorvales);
        if ($baseJuros > 0) {
            $confere('valorjuros', $negocio->valorjuros, floatval($tot->valorjuros) + floatval($totVale->valorjuros));
        }

        if (count($divergencias) > 0) {
            Log::warning("Totais do negocio {$negocio->codnegocio} nao batem com os itens", $divergencias);
            return false;
        }

        return true;
    }

    // Dois valores de dinheiro conferem?
    //
    // Comparar float com == nao serve aqui. Todo valor deste negocio tem no
    // maximo 2 casas, mas os dois lados chegam como float e QUALQUER conta
    // entre eles vira ruido de ponto flutuante: 12.90 + 86.26 da
    // 99.16000000000001, que para o PHP e diferente de 99.16. Com duas
    // colecoes somando (mercadoria + vale) isso deixou de ser raro e virou o
    // "Total do Negocio nao bate" aleatorio.
    //
    // Meio centavo de folga mata o ruido e nao deixa passar divergencia de
    // verdade: o front arredonda tudo para 2 casas, entao erro real e de
    // um centavo para cima.
    public static function valoresBatem($esperado, $obtido)
    {
        return abs(floatval($esperado) - floatval($obtido)) < 0.005;
    }

    // Importa os vales do negocio vindos do PDV.
    //
    // Upsert por uuid, igual aos itens de mercadoria: o PDV offline pode
    // retransmitir o mesmo negocio varias vezes e nada pode duplicar. Vale
    // excluido no PDV chega com "inativo" carimbado -- nunca some da lista,
    // pela mesma razao.
    public static function importarVales(Negocio $negocio, $vales)
    {
        // Vale so existe onde ha financeiro: ele vira titulo de credito no
        // fechamento, e em natureza sem financeiro nunca viraria credito
        // nenhum -- seria dinheiro cobrado do cliente sem contrapartida.
        // Vale que esta sendo EXCLUIDO passa, senao um negocio que trocou de
        // natureza nao conseguiria mais se livrar do vale.
        $ativos = array_filter($vales, function ($vale) {
            return empty($vale['inativo']);
        });
        if (count($ativos) > 0 && !$negocio->NaturezaOperacao->financeiro) {
            throw new Exception('A Natureza de Operação deste negócio não gera financeiro: não é possível vender Vale Compras nela!', 1);
        }

        foreach ($vales as $vale) {
            $nv = NegocioVale::firstOrNew(['uuid' => $vale['uuid']]);
            if (!empty($nv->codnegocio) && $nv->codnegocio != $negocio->codnegocio) {
                throw new Exception("Tentando atualizar um vale de outro negocio {$nv->codnegocio}/{$negocio->codnegocio}!", 1);
            }
            $nv->fill($vale);
            $nv->codnegocio = $negocio->codnegocio;
            $nv->save();

            foreach ($vale['itens'] ?? [] as $item) {
                $nvpb = NegocioValeProdutoBarra::firstOrNew(['uuid' => $item['uuid']]);
                if (!empty($nvpb->codnegociovale) && $nvpb->codnegociovale != $nv->codnegociovale) {
                    throw new Exception("Tentando atualizar um item de outro vale {$nvpb->codnegociovale}/{$nv->codnegociovale}!", 1);
                }
                $nvpb->fill($item);
                $nvpb->codnegociovale = $nv->codnegociovale;
                $nvpb->save();
            }
        }
    }

    // a natureza gera movimento no destino quando o tipo de movimento dela tem tipo filho
    // (transferencia, venda entre empresas do grupo)
    public static function naturezaMovimentaDestino(?NaturezaOperacao $nat): bool
    {
        return !empty($nat?->codestoquemovimentotipo)
            && EstoqueMovimentoTipo::where('codestoquemovimentotipoorigem', $nat->codestoquemovimentotipo)->exists();
    }

    // loja destino so' em natureza que gera movimento no destino; a pessoa (a filial da
    // loja destino) vem do PDV e o fechar confere
    public static function normalizarDestino(Negocio $negocio): void
    {
        $nat = NaturezaOperacao::find($negocio->codnaturezaoperacao);
        if (!static::naturezaMovimentaDestino($nat)) {
            $negocio->codestoquelocaldestino = null;
        }
    }

    public static function validarDestino(Negocio $negocio): void
    {
        $nat = $negocio->NaturezaOperacao;
        if ($nat->transferencia && empty($negocio->codestoquelocaldestino)) {
            throw new Exception('Informe a Loja destino da transferência!', 1);
        }
        if (empty($negocio->codestoquelocaldestino)) {
            return;
        }
        $destino = EstoqueLocal::with('Filial')->findOrFail($negocio->codestoquelocaldestino);
        if (!empty($destino->inativo)) {
            throw new Exception("A loja destino {$destino->estoquelocal} está inativa!", 1);
        }
        if ($destino->codestoquelocal == $negocio->codestoquelocal) {
            throw new Exception('A loja destino tem que ser outra!', 1);
        }
        if ($nat->transferencia && $destino->Filial->codempresa != $negocio->Filial->codempresa) {
            throw new Exception('Transferência só entre lojas da mesma empresa!', 1);
        }
        if ($negocio->codpessoa != $destino->Filial->codpessoa) {
            $filial = $destino->Filial->Pessoa->fantasia;
            throw new Exception("A pessoa do negócio tem que ser {$filial}, a filial da loja destino {$destino->estoquelocal}!", 1);
        }
    }

    public static function negocioAberto(Negocio $negocio, $data, DispositivoPerfil $pdv)
    {

        // só considera o status do frontend caso seja novo
        if ($negocio->exists) {
            unset($data['codnegociostatus']);
        }

        // venda reaberta (TASK-30): o fechamento original fica (data, caixa
        // e PDV), e a natureza nao troca de lado (os titulos e pagamentos
        // que ja' existem ficariam errados)
        $reaberta = PdvNegocioReaberturaService::reaberto($negocio);
        if ($reaberta) {
            static::exigirMesmaNatureza($negocio, $data);
            unset($data['codusuario'], $data['lancamento'], $data['coddispositivoperfil']);
        }

        // negocio aberto de outro PDV so' muda de PDV pelo Apropriar (TASK-187)
        if (!$reaberta && !empty($negocio->coddispositivoperfil) && $negocio->coddispositivoperfil != $pdv->coddispositivoperfil) {
            $outro = $negocio->DispositivoPerfil->nome();
            throw new Exception("Este negócio está aberto no dispositivo {$outro}! Para continuar nele aqui, use o Apropriar (botão vermelho).", 1);
        }

        // importa os dados do negocio
        $negocio->fill($data);
        if (!$reaberta) {
            $negocio->coddispositivoperfil = $pdv->coddispositivoperfil;
            $negocio->codusuario = Auth::user()->codusuario;
        }
        $negocio->codfilial = $negocio->EstoqueLocal->codfilial;
        static::normalizarDestino($negocio);
        $negocio->save();

        // importa os itens
        foreach ($data['itens'] as $item) {
            $npb = NegocioProdutoBarra::firstOrNew(['uuid' => $item['uuid']]);
            if (!empty($npb->codnegocio) && $npb->codnegocio != $negocio->codnegocio) {
                throw new Exception("Tentando atualizar um item de outro negocio {$npb->codnegocio}/{$negocio->codnegocio}!", 1);
            }
            // quantidade menor que a gravada vai para o gerente (TASK-205)
            OcorrenciaPdvService::quantidadeAlterada($negocio, $npb, $item);
            $npb->fill($item);
            // item novo com fracao que a unidade nao aceita (1,5 UN): recusa, como o
            // itemAdicionar do PDV. O que ja' esta' gravado passa como esta' (TASK-53)
            if (!$npb->exists) {
                $recusa = UnidadeMedidaService::fracaoRecusada($npb->ProdutoBarra, $npb->quantidade);
                if ($recusa) {
                    throw new Exception($recusa, 1);
                }
            }
            $npb->codnegocio = $negocio->codnegocio;
            $npb->save();
        }

        // importa os vales compras (bloco proprio, nao e' item)
        // Antes da conferencia de totais: o valorvales do negocio e' somado
        // a partir do que esta' gravado aqui.
        static::importarVales($negocio, $data['vales'] ?? []);

        // requisicoes que este negocio atende (TASK-55): o negocio so' guarda a lista e
        // avisa; quem calcula o atendido e o status e' o processo da requisicao
        RequisicaoNegocioService::importar($negocio, $data['requisicoes'] ?? []);
        RequisicaoProcessamentoService::aoMudarNegocio($negocio->codnegocio, 'alterado');

        // importa os pagamentos e as parcelas (M5 doc-3); o desconto do
        // pagamento ja' vem rateado no valordesconto dos itens e vales
        PdvNegocioPagamentoService::importar($negocio, $data['pagamentos'] ?? [], $data['parcelas'] ?? []);

        if (!static::confereTotais($negocio)) {
            throw new Exception('Total do Negócio não bate com o Total dos Itens! Tente transmitir novamente para o servidor (Botão Roxo)!', 1);
        }

        return $negocio;
    }

    public static function negocioFechado(Negocio $negocio, $data, DispositivoPerfil $pdv)
    {
        // Vale do sistema antigo convertido em negocio (vale_conversao.sql):
        // e' registro historico. O loop do fim reescreveria tipo e conta dos
        // titulos a prazo dele com os da natureza Venda.
        if ($negocio->NegocioValeS()->whereNotNull('codvalecompra')->exists()) {
            throw new Exception('Este negócio é um Vale Compras convertido do sistema antigo e não pode ser alterado!', 1);
        }
        if ($negocio->valortotal != $data['valortotal']) {
            throw new Exception("Não é permitido alterar os valores de um negocio Fechado ou Cancelado {$negocio->codnegocio} {$negocio->valortotal} != {$data['valortotal']}!", 1);
        }
        $natNova = static::exigirMesmaNatureza($negocio, $data);

        // Ignorar do front:
        // Usuario
        // PDV 
        // Data de lançamento
        // Status
        unset($data['codusuario']);
        unset($data['lancamento']);
        unset($data['codnegociostatus']);
        unset($data['coddispositivoperfil']);
        $negocio->fill($data);
        $negocio->codfilial = $negocio->EstoqueLocal->codfilial;
        static::normalizarDestino($negocio);
        $negocio->save();

        foreach (NegocioParcelaService::titulos($negocio) as $titulo) {
            $titulo->codpessoa = $negocio->codpessoa;
            $titulo->codtipotitulo = $natNova->codtipotitulo;
            $titulo->codcontacontabil = $natNova->codcontacontabil;
            $titulo->save();
        }

        // agenda movimentacao de estoque
        static::movimentarEstoque($negocio);

        // setor, natureza ou vendedor trocados na venda fechada: os indicadores do RH acompanham
        // (TASK-8). Depois do commit do putNegocio, para o job ler o negocio gravado
        ProcessarVendaJob::dispatch($negocio->codnegocio)->afterCommit();

        return $negocio;
    }


    // a natureza nova nao troca de lado: com/sem financeiro, saida/entrada
    private static function exigirMesmaNatureza(Negocio $negocio, $data): NaturezaOperacao
    {
        if ($negocio->NaturezaOperacao->financeiro != $data['financeiro']) {
            throw new Exception("Não é permitido alterar de uma Natureza que não gera financeiro para outra que gera, ou vice-versa {$negocio->codnegocio}!", 1);
        }
        $natNova = NaturezaOperacao::findOrFail($data['codnaturezaoperacao']);
        if ($negocio->NaturezaOperacao->codoperacao !== $natNova->codoperacao) {
            throw new Exception("Não é permitido alterar de uma Natureza de Saída para outra de Entrada ou vice-versa {$negocio->codnegocio}!", 1);
        }
        return $natNova;
    }

    public static function movimentarEstoque(Negocio $negocio)
    {
        // Chama MGLara para fazer movimentacao do estoque com delay de 10 segundos
        $url = config('services.mglara.url') . "estoque/gera-movimento-negocio/{$negocio->codnegocio}?delay=10";
        try {
            $ret = json_decode(file_get_contents($url, false, stream_context_create([
                "ssl" => [
                    "verify_peer" => false,
                    "verify_peer_name" => false,
                ]
            ])));
            if (@$ret->response !== 'Agendado') {
                Log::error("Erro ao agendar movimentacao de estoque do negocio {$negocio->codnegocio}: ", (array) $ret);
                return false;
            }
        } catch (\Throwable $th) {
            Log::error("Erro ao agendar movimentacao de estoque do negocio {$negocio->codnegocio}: {$th->getMessage()}");
            return false;
        }
        return true;
    }

    // Mercadoria nao sai de local sem estoque (TASK-292): o Fdf, do xerox na FDF, so' vende servico.
    // Mercadoria = item de tipo que movimenta estoque (tbltipoproduto.estoque). So' no fechamento: o
    // PDV lanca e transmite livre, para nao perder o que foi feito offline
    public static function validarMercadoriaSemEstoque(Negocio $negocio): void
    {
        $item = DB::selectOne('
            select p.produto, el.estoquelocal
            from tblnegocio n
            inner join tblestoquelocal el on (el.codestoquelocal = n.codestoquelocal)
            inner join tblnegocioprodutobarra npb on (npb.codnegocio = n.codnegocio)
            inner join tblprodutobarra pb on (pb.codprodutobarra = npb.codprodutobarra)
            inner join tblproduto p on (p.codproduto = pb.codproduto)
            inner join tbltipoproduto tp on (tp.codtipoproduto = p.codtipoproduto)
            where n.codnegocio = :codnegocio
            and npb.inativo is null
            and tp.estoque
            and not el.controlaestoque
            order by npb.codnegocioprodutobarra
            limit 1
        ', ['codnegocio' => $negocio->codnegocio]);
        if ($item) {
            throw new Exception("O local {$item->estoquelocal} não controla estoque: {$item->produto} não pode ser vendido aqui. Troque o local do negócio para a loja ou leve pela comanda ao caixa.", 1);
        }
    }

    public static function fechar(Negocio $negocio, DispositivoPerfil $pdv)
    {
        // inicia transacao no Banco
        DB::beginTransaction();

        // validacao de status
        if ($negocio->codnegociostatus != NegocioService::STATUS_ABERTO) {
            throw new Exception('O Status do Negócio não permite Fechamento!', 1);
        }

        // cobrancas ainda abertas (SafraPay, Stone, PIX QR): a paga entra como
        // pagamento da venda e os totais abaixo acusam se sobrar; o resto e'
        // cancelado (TASK-233, TASK-306)
        NegocioService::cancelarCobrancasAbertas($negocio);

        // venda reaberta (TASK-30): as mesmas validacoes, mas o que ja' foi
        // validado e gerado no primeiro fechamento nao se valida de novo; e o
        // fechamento original (data, caixa, PDV) fica
        $reaberta = PdvNegocioReaberturaService::reaberto($negocio);

        // validacao de itens informados
        //
        // Um vale compras sozinho E' conteudo: a venda avulsa de vale sem
        // nenhuma mercadoria junto e' o caso mais comum do vale (era assim
        // no MGLara, e sao 3.718 vales historicos quase todos assim).
        if (
            $negocio->NegocioProdutoBarraS()->whereNull('inativo')->count() == 0
            && !$negocio->NegocioValeS()->whereNull('inativo')->exists()
        ) {
            throw new Exception('Não foi informado nenhum produto neste negócio!', 1);
        }

        // limite de itens: segura tambem a comanda unificada e a venda
        // duplicada, que nao passam pelo itemAdicionar do PDV. A reaberta
        // fica de fora: a nota dela ja' saiu e nao da' mais pra dividir (TASK-249)
        $itens = $negocio->NegocioProdutoBarraS()->whereNull('inativo')->count();
        if (!$reaberta && $itens > static::LIMITE_ITENS) {
            throw new Exception("Este negócio tem {$itens} itens e o limite é " . static::LIMITE_ITENS . '! Divida em mais de um negócio.', 1);
        }

        static::validarMercadoriaSemEstoque($negocio);

        if (!static::confereTotais($negocio)) {
            throw new Exception('Total do Negócio não bate com o Total dos Itens! Tente transmitir novamente para o servidor (Botão Roxo)!', 1);
        }

        // vale compras: natureza tem que gerar financeiro e vale nao pode
        // estar zerado (negocio sem vale passa reto)
        PdvNegocioValeService::validarFechamento($negocio);

        // validacoes de venda
        if ($negocio->NaturezaOperacao->venda == true) {
            // valida se tem CPF/CNPJ
            if (($negocio->valortotal >= 1000) && (empty($negocio->Pessoa->cnpj)) && (empty($negocio->cpf))) {
                throw new Exception('Obrigatório Identificar CPF para vendas acima de R$ 1.000,00!', 1);
            }
        }

        if ($negocio->NaturezaOperacao->financeiro == true) {

            // 1. Totais dos pagamentos (o que ficou, sem troco) e das parcelas
            $tolerancia = 0.009999999999999; // 1 centavo
            $pagamentos = $negocio->PagamentoS()
                ->where('estado', '!=', PagamentoService::ESTADO_CANCELADO)
                ->get();
            $parcelas = $negocio->NegocioParcelaS()->get();
            $valorPagamentos = 0;
            $valorJuros = 0;
            $valorLimiteCredito = 0;

            // 2. Validações de cada pagamento (o efetivado ja' foi validado)
            foreach ($pagamentos as $pag) {
                $novo = $pag->estado == PagamentoService::ESTADO_PENDENTE;

                // cartão manual sempre com a maquineta (M3 doc-3)
                if ($novo && in_array($pag->meio, PagamentoService::MEIOS_CARTAO) && !$pag->ehIntegrado() && empty($pag->codmaquineta)) {
                    abort(422, 'Cartão manual sem maquineta! Exclua o pagamento e lance de novo escolhendo a maquininha.');
                }

                // cheque: cliente identificado, sem troco, CMC7 válido
                if ($novo && PdvNegocioChequeService::ehCheque($pag)) {
                    PdvNegocioChequeService::validar($negocio, $pag);
                }

                // o total tem sinal (o contrario e' negativo); a venda conta no
                // sentido dela (a devolucao paga)
                $sinal = PagamentoService::sinalDaVenda($negocio);
                $valorPagamentos += $sinal * $pag->total;
                $valorJuros += $sinal * PagamentoService::sinal($pag->total) * $pag->juros;
            }

            // 3. Validações das parcelas (prazo); vencimento editado no PDV
            //    não pode ter ficado para trás
            PdvNegocioPagamentoService::validarVencimentos($negocio);
            $valorPagamentosPrazo = 0;
            foreach ($parcelas as $np) {
                if ($negocio->codpessoa == 1) { // Consumidor final
                    if ($np->condicao == NegocioParcelaService::CONDICAO_PARCELADO && $np->numero > 1) {
                        throw new Exception('Somente é permitido Parcelamento para Pessoas ou Empresas Cadastradas!', 1);
                    }
                    if ($np->condicao == NegocioParcelaService::CONDICAO_BOLETO) {
                        throw new Exception('Somente é permitido Boleto para Pessoas ou Empresas Cadastradas!', 1);
                    }
                    if ($np->condicao == NegocioParcelaService::CONDICAO_FECHAMENTO) {
                        throw new Exception('Somente é permitido Fechamento para Pessoas ou Empresas Cadastradas!', 1);
                    }
                }
                $valorPagamentosPrazo += $np->valor;
                $valorJuros += $np->juros;
                // so' o que vai virar titulo em aberto agora: o titulo vivo
                // ja' esta' no saldo da pessoa (venda reaberta)
                $tituloVivo = !empty($np->codtitulo) && empty(optional($np->Titulo)->estornado);
                // Boleto em filial sem conta de boleto (TASK-300): o PDV mostra a
                // condicao desabilitada; aqui segura a lancada antes de trocar o
                // local e a do PDV que ainda nao sincronizou
                if (
                    !$tituloVivo
                    && $np->condicao == NegocioParcelaService::CONDICAO_BOLETO
                    && BoletoBbService::portadorDaFilial($negocio->codfilial) === null
                ) {
                    throw new Exception("A filial {$negocio->Filial->filial} não tem conta de boleto! Troque a condição do prazo.", 1);
                }
                if (!$tituloVivo && !in_array($np->condicao, [NegocioParcelaService::CONDICAO_ENTREGA, NegocioParcelaService::CONDICAO_PIX])) {
                    $valorLimiteCredito += $np->valor - $np->juros;
                }
            }

            // 4. Σ total dos pagamentos + Σ parcelas = total do negócio
            //    (o troco fica fora do total; juros e desconto do pagamento
            //    estão rateados nos itens, conferidos no confereTotais)
            $valorPago = $valorPagamentos + $valorPagamentosPrazo;
            if (abs($valorPago - $negocio->valortotal) > $tolerancia) {
                $valorPagamentosFormatado = formataNumero($valorPago, 2);
                $valorTotalFormatado = formataNumero($negocio->valortotal, 2);
                throw new Exception("O valor dos Pagamentos ({$valorPagamentosFormatado}) não bate com o Total ({$valorTotalFormatado})!", 1);
            }
            if (abs($valorJuros - floatval($negocio->valorjuros)) > $tolerancia) {
                $valorJurosFormatado = formataNumero($valorJuros, 2);
                $valorJurosNegocio = formataNumero($negocio->valorjuros, 2);
                throw new Exception("O juros dos Pagamentos ({$valorJurosFormatado}) não bate com o juros do Negócio ({$valorJurosNegocio})! Tente transmitir novamente para o servidor (Botão Roxo)!", 1);
            }

            // Validação do valor total à prazo
            $diferencaPrazo = abs($valorPagamentosPrazo - $negocio->valortotal);
            if ($valorPagamentosPrazo > $negocio->valortotal && $diferencaPrazo >= $tolerancia) {
                $valorPagamentosPrazoFormatado = formataNumero($valorPagamentosPrazo, 2);
                $valorTotalFormatado = formataNumero($negocio->valortotal, 2);
                throw new Exception("O valor à prazo ({$valorPagamentosPrazoFormatado}) é superior ao Total ({$valorTotalFormatado})!", 1);
            }

            // 5. Validação de limite de crédito
            if (!PdvNegocioPrazoService::avaliaLimiteCredito($negocio->Pessoa, $valorLimiteCredito)) {
                throw new Exception('Solicite Liberação de Crédito ao Departamento Financeiro!', 1);
            }
        }

        // loja destino (TASK-55): obrigatoria na transferencia, e e' por ela que o estoque
        // entra no destino
        static::validarDestino($negocio);

        // requisicoes ligadas (TASK-55): abertas, desta loja e para a loja destino
        RequisicaoNegocioService::conferirCoerencia($negocio);

        // marca negocio como fechado (a reaberta mantem o fechamento original)
        $negocio->codnegociostatus = NegocioService::STATUS_FECHADO;
        if (!$reaberta) {
            if ($usuario = Auth::user()) {
                $negocio->codusuario = $usuario->codusuario;
            }
            $negocio->coddispositivoperfil = $pdv->coddispositivoperfil;
            $negocio->lancamento = Carbon::now();
        }
        $negocio->save();
        AuditoriaService::registrar(
            'tblnegocio',
            $negocio->codnegocio,
            AuditoriaService::TIPO_NEGOCIO_FECHADO,
            ['codnegociostatus' => NegocioService::STATUS_ABERTO],
            ['codnegociostatus' => NegocioService::STATUS_FECHADO]
        );

        // gera titulos do financeiro
        if ($negocio->NaturezaOperacao->financeiro) {
            // venda reaberta: o que foi cancelado sai do razao, do lote, da
            // baixa do vale, do cheque; a parcela tirada tem o titulo estornado
            if ($reaberta) {
                PdvNegocioReaberturaService::desfazerCancelados($negocio);
            }
            // os pagamentos pendentes se efetivam com a venda; o dinheiro vai
            // para a gaveta do PDV, na sessao aberta (M9 doc-3). Na reaberta
            // o novo e' da data da venda, no dinheiro e no lote daquela data
            // o pagamento da venda e' do cliente dela, inclusive o integrado
            // que chegou antes de o cliente ser informado (TASK-363)
            foreach ($negocio->PagamentoS()->where('estado', '!=', PagamentoService::ESTADO_PENDENTE)->get() as $pag) {
                if ($pag->codpessoa != $negocio->codpessoa) {
                    $pag->codpessoa = $negocio->codpessoa;
                    $pag->save();
                }
            }
            foreach ($negocio->PagamentoS()->where('estado', PagamentoService::ESTADO_PENDENTE)->get() as $pag) {
                $pag->codpessoa = $negocio->codpessoa;
                if ($pag->meio == PagamentoService::MEIO_DINHEIRO && empty($pag->codportador)) {
                    $pag->codportador = $reaberta
                        ? (PdvNegocioReaberturaService::portadorDinheiro($negocio)
                            ?? abort(422, 'O dispositivo desta venda não tem gaveta: não há onde receber o dinheiro.'))
                        : CaixaService::gavetaAberta($pdv)->codportador;
                }
                if ($reaberta) {
                    PdvNegocioReaberturaService::loteDaData($pag);
                    PdvNegocioChequeService::reativarDoPagamento($pag);
                }
                PagamentoService::efetivar($pag, $reaberta ? null : $negocio->lancamento);
            }
            $prazo = NegocioParcelaService::gerarTitulos($negocio);
            if ($reaberta) {
                NegocioParcelaService::sincronizarTitulos($negocio);
            }
            $negocio->valoraprazo = $prazo;
            $negocio->valoravista = $negocio->valortotal - $prazo;
            $negocio->save();
            // Reconfere, COM LOCK, o saldo de cada vale usado como pagamento
            // -- antes de baixar. Com o consumo por escopo, dois PDVs montam
            // o FIFO sobre o mesmo pool da escola e os dois passam na
            // validacao da tela; quem separa e' esta trava.
            PdvValeEscopoService::reconferirSaldos($negocio);
            PdvNegocioPrazoService::baixarVales($negocio);
            PdvNegocioChequeService::gerar($negocio);
            // emite o credito de cada vale VENDIDO neste negocio (titulo
            // tipo 3 / conta 83 em nome do favorecido). Vem depois do
            // baixarVales de proposito: aquele consome vale ANTIGO como
            // forma de pagamento, este cria o vale NOVO. Na reaberta, antes
            // estorna o credito do vale que saiu ou mudou.
            if ($reaberta) {
                PdvNegocioValeService::reconciliarCreditos($negocio);
            }
            PdvNegocioValeService::emitirCreditos($negocio);
        } else {
            $negocio->valoraprazo = 0;
            $negocio->valoravista = 0;
            $negocio->save();
        }

        // o que o gerente confere: item e vale excluidos, preco fora do
        // cadastro, saida sem financeiro e desconto acima (TASK-205)
        OcorrenciaPdvService::noFechamento($negocio);

        // salva transacao no banco de dados
        DB::commit();

        // Dispara processamento de indicadores RH
        ProcessarVendaJob::dispatch($negocio->codnegocio);

        // busca dados atualizados no banco de dados
        $negocio = $negocio->fresh();

        // registra boletos se houver (so' os ainda nao registrados: o F3 da
        // venda reaberta passa aqui de novo)
        try {
            BoletoBbService::registrarPeloNegocio($negocio, true);
        } catch (\Throwable $th) {
        }

        // agenda movimentacao de estoque
        static::movimentarEstoque($negocio);

        // requisicoes que ele atende (TASK-55)
        RequisicaoProcessamentoService::aoMudarNegocio($negocio->codnegocio, 'fechado');

        // retorna
        return $negocio;
    }

    public static function apropriar(Negocio $negocio, DispositivoPerfil $pdv)
    {
        if (!in_array($negocio->codnegociostatus, [NegocioService::STATUS_ABERTO])) {
            throw new Exception("Status do Negócio Não Permite Troca do Perfil!", 1);
        }

        if ($negocio->coddispositivoperfil == $pdv->coddispositivoperfil) {
            throw new Exception("Este negócio já está vinculado a este perfil!", 1);
        }

        // a reaberta mantem o PDV e a data do fechamento original (TASK-30)
        if (PdvNegocioReaberturaService::reaberto($negocio)) {
            throw new Exception("Venda reaberta não muda de perfil!", 1);
        }

        $negocio->coddispositivoperfil = $pdv->coddispositivoperfil;
        $negocio->lancamento = Carbon::now();
        $negocio->save();

        return $negocio;
    }


    public static function cancelar(Negocio $negocio, DispositivoPerfil $pdv, String $justificativa)
    {
        if (!in_array($negocio->codnegociostatus, [NegocioService::STATUS_ABERTO, NegocioService::STATUS_FECHADO])) {
            throw new Exception("Status do Negócio Não Permite Cancelamento!", 1);
        }

        // separacao de requisicao: so' a loja que separou, e nao depois de entregue
        RequisicaoNegocioService::validarCancelamento($negocio, $pdv);

        // vale ja' usado nao volta: avisa antes de comecar a estornar
        // qualquer coisa
        PdvNegocioValeService::validarCancelamento($negocio);

        $nfs = NotaFiscalNegocioService::notasDoNegocio($negocio->codnegocio);
        foreach ($nfs as $nf) {
            if (NotaFiscalStatusService::isAtiva($nf)) {
                throw new Exception("Negócio possui Nota Fiscal ativa!", 1);
            } else if (NotaFiscalStatusService::isDigitacao($nf)) {
                NotaFiscalService::excluir($nf);
            }
        }

        // nota de servico do negocio, a do botao dele (TASK-292) ou a do agrupamento (TASK-384): a
        // mesma regra. ERR conta como ativa: a DPS numerada pode ter sido autorizada sem a
        // resposta chegar
        NotaFiscalServicoNegocioService::validarCancelamento($negocio);

        // todas as parcelas: a inativa da venda reaberta ainda pode ter o
        // titulo vivo (o F3 e' que estornaria)
        foreach (NegocioParcelaService::titulos($negocio, true) as $tit) {
            if (!empty($tit->estornado)) {
                continue;
            }
            if ($tit->valor != $tit->saldo) {
                throw new Exception("O Título {$tit->numero} já foi movimentado. Impossível cancelar!", 1);
            }
            TituloService::estornar($tit);
        }
        // venda reaberta: o pagamento cancelado e ainda sem F3 continua no
        // razao, no lote, na baixa do vale e no cheque (TASK-30)
        foreach ($negocio->PagamentoS()->where('estado', PagamentoService::ESTADO_CANCELADO)->where('indevido', true)->get() as $pag) {
            PdvNegocioReaberturaService::desfazerPagamento($pag);
        }
        PdvNegocioPrazoService::estornarBaixaVales($negocio);
        // o credito emitido por ESTE negocio e' titulo solto: so'
        // tblnegociovale.codtitulo aponta para ele, entao o loop dos
        // pagamentos acima nunca o alcanca
        PdvNegocioValeService::estornarCreditos($negocio);
        PdvNegocioChequeService::cancelar($negocio);

        // cobrancas ainda abertas (SafraPay, Stone, PIX QR): a paga vira
        // pagamento e e' cancelada junto com os outros abaixo; o resto e'
        // cancelado (TASK-233, TASK-306)
        NegocioService::cancelarCobrancasAbertas($negocio);

        // o que o negocio tinha, para o livro de ocorrencias (TASK-205)
        $foto = OcorrenciaService::fotoCancelamento($negocio);

        // pagamentos da venda: todos cancelados junto. O PIX volta a ficar sem
        // uso, na tela PIX (TASK-219); o estorno do cartao na maquininha e' 'a
        // mao (TASK-220)
        foreach ($negocio->PagamentoS()->where('estado', '!=', PagamentoService::ESTADO_CANCELADO)->get() as $pag) {
            PagamentoService::cancelar($pag, $justificativa);
        }

        $negocio->codnegociostatus = NegocioService::STATUS_CANCELADO;
        $negocio->justificativa = $justificativa;
        $negocio->save();
        OcorrenciaService::negocioCancelado($negocio, $foto, $justificativa);
        static::movimentarEstoque($negocio);
        RequisicaoProcessamentoService::aoMudarNegocio($negocio->codnegocio, 'cancelado');
        return $negocio;
    }
}
