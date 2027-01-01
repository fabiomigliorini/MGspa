<?php

namespace Mg\Pdv;

use Carbon\Carbon;
use Mg\Auditoria\AuditoriaService;
use Mg\Conferencia\ConferenciaService;
use Mg\Conferencia\PagamentoCorrecaoService;
use Mg\Negocio\Negocio;
use Mg\Negocio\NegocioParcela;
use Mg\Negocio\NegocioParcelaService;
use Mg\Negocio\NegocioService;
use Mg\Ocorrencia\OcorrenciaPdvService;
use Mg\Pagamento\Pagamento;
use Mg\Pagamento\PagamentoService;
use Mg\Pagamento\PagamentoTituloService;
use Mg\Portador\Portador;

/**
 * Pagamentos e parcelas do negocio como o PDV manda e le' (M5 do plano
 * doc-3): o wizard de cobranca manda pagamentos (meio, principal, juros,
 * desconto, troco) e parcelas (condicao, vencimento e valor editados) por
 * uuid, e le' o mesmo formato de volta.
 */
class PdvNegocioPagamentoService
{
    // meios que o PDV lanca sozinho (os integrados vem do servidor)
    const MEIOS_PDV = [
        PagamentoService::MEIO_DINHEIRO,
        PagamentoService::MEIO_CHEQUE,
        PagamentoService::MEIO_CREDITO,
        PagamentoService::MEIO_DEBITO,
        PagamentoService::MEIO_VALE,
        PagamentoService::MEIO_OUTROS,
    ];

    // condicoes que o PDV escolhe (o vale da devolucao nasce no servidor)
    const CONDICOES_PDV = [
        NegocioParcelaService::CONDICAO_FECHAMENTO,
        NegocioParcelaService::CONDICAO_PARCELADO,
        NegocioParcelaService::CONDICAO_BOLETO,
        NegocioParcelaService::CONDICAO_ENTREGA,
        NegocioParcelaService::CONDICAO_PIX,
    ];

    // Upsert por uuid, apaga o que nao veio. Pagamento integrado ou que ja'
    // saiu de pendente e parcela que ja' virou titulo nao mudam.
    //
    // Venda reaberta (TASK-30): o manual ja' efetivado e a parcela que ja'
    // virou titulo nao se apagam, so' mudam de estado quando o PDV manda
    // (cancelado/reativado, inativo); o lote e a sessao do dinheiro ficam
    // para o F3.
    public static function importar(Negocio $negocio, array $pagamentos, array $parcelas): void
    {
        if (PdvNegocioReaberturaService::reaberto($negocio)) {
            ConferenciaService::semVincular(fn () => static::importarTudo($negocio, $pagamentos, $parcelas));
            return;
        }
        static::importarTudo($negocio, $pagamentos, $parcelas);
    }

    private static function importarTudo(Negocio $negocio, array $pagamentos, array $parcelas): void
    {
        $uuids = [];
        foreach ($pagamentos as $dados) {
            if (!empty($dados['integracao'])) {
                continue;
            }
            $uuids[] = $dados['uuid'];
            static::importarPagamento($negocio, $dados);
        }
        // so' o rascunho que nunca foi fato some; o que ja' foi efetivado (o
        // reativado da venda reaberta) so' sai cancelado, pelo estado
        $apagados = $negocio->PagamentoS()->whereNotIn('uuid', $uuids)->get()->filter(
            fn ($pag) => !$pag->ehIntegrado()
                && $pag->estado == PagamentoService::ESTADO_PENDENTE
                && empty($pag->efetivacao)
        );
        // vai para o gerente antes de sumir (TASK-205)
        OcorrenciaPdvService::pagamentosApagados($negocio, $apagados);
        foreach ($apagados as $pag) {
            $pag->delete();
        }

        $uuids = [];
        foreach ($parcelas as $dados) {
            $uuids[] = $dados['uuid'];
            static::importarParcela($negocio, $dados);
        }
        $apagadas = $negocio->NegocioParcelaTodasS()
            ->whereNull('codtitulo')
            ->whereNotIn('uuid', $uuids)
            ->get();
        OcorrenciaPdvService::parcelasApagadas($negocio, $apagadas);
        foreach ($apagadas as $np) {
            $np->delete();
        }
    }

    public static function importarPagamento(Negocio $negocio, array $dados): Pagamento
    {
        $pag = Pagamento::firstOrNew(['uuid' => $dados['uuid']]);
        if (!empty($pag->codnegocio) && $pag->codnegocio != $negocio->codnegocio) {
            abort(422, "Pagamento de outro negócio ({$pag->codnegocio})!");
        }
        $reaberta = PdvNegocioReaberturaService::reaberto($negocio);
        // venda reaberta: o manual cancela e reativa pelo estado
        if ($pag->exists && $reaberta && PdvNegocioReaberturaService::trocarEstado($negocio, $pag, $dados['estado'] ?? null)) {
            return $pag;
        }
        if ($pag->exists && ($pag->ehIntegrado() || $pag->estado != PagamentoService::ESTADO_PENDENTE)) {
            return $pag;
        }
        $meio = (int) ($dados['meio'] ?? 0);
        if (!in_array($meio, static::MEIOS_PDV)) {
            abort(422, "Meio de pagamento {$meio} não pode ser lançado pelo PDV!");
        }
        // cartao na adquirente da maquineta, cheque recebido na Carteira; o
        // dinheiro ganha a gaveta no fechamento
        $codportador = null;
        if (!empty($dados['codmaquineta'])) {
            $codportador = PagamentoTituloService::codportadorDaMaquineta((int) $dados['codmaquineta']);
        } elseif ($meio == PagamentoService::MEIO_CHEQUE) {
            if (PagamentoService::sinalDaVenda($negocio) < 0) {
                abort(422, 'Cheque da empresa não é emitido no PDV!');
            }
            $codportador = Portador::CARTEIRA;
        }
        PagamentoService::preencher($pag, [
            'uuid' => $dados['uuid'],
            'codnegocio' => $negocio->codnegocio,
            'codfilial' => $negocio->codfilial,
            'coddispositivoperfil' => $negocio->coddispositivoperfil,
            'meio' => $meio,
            'estado' => PagamentoService::ESTADO_PENDENTE,
            // o PDV manda o valor sem sinal; quem e' o cliente e onde o
            // dinheiro entrou o servidor decide
            'principal' => PagamentoService::sinalDaVenda($negocio) * abs((float) ($dados['principal'] ?? 0)),
            'juros' => $dados['juros'] ?? 0,
            'multa' => 0,
            'desconto' => $dados['desconto'] ?? 0,
            'valortroco' => $dados['valortroco'] ?? null,
            'parcelas' => $dados['parcelas'] ?? null,
            'codpessoa' => $negocio->codpessoa,
            'codportador' => $codportador,
            'bandeira' => $dados['bandeira'] ?? null,
            'autorizacao' => $dados['autorizacao'] ?? null,
            'codmaquineta' => $dados['codmaquineta'] ?? null,
            'codtitulo' => $dados['codtitulo'] ?? null,
            'cmc7' => $dados['cmc7'] ?? null,
            'chequevencimento' => $dados['chequevencimento'] ?? null,
            'chequecnpj' => cnpjCpfLimpo($dados['chequecnpj'] ?? null),
            'chequeemitente' => $dados['chequeemitente'] ?? null,
        ]);
        if ($pag->desconto > 0 && $meio != PagamentoService::MEIO_DINHEIRO) {
            abort(422, 'Desconto por forma de pagamento só no dinheiro!');
        }
        // venda reaberta: o pagamento novo e' da data da venda, e o dinheiro
        // entra (ou sai, no troco) onde o dinheiro da venda entrou
        if ($reaberta && !$pag->exists) {
            $pag->transacao = $negocio->lancamento;
            if ($meio == PagamentoService::MEIO_DINHEIRO) {
                $pag->codportador = PdvNegocioReaberturaService::portadorDinheiro($negocio);
            }
        }
        $pag->save();
        return $pag;
    }

    public static function importarParcela(Negocio $negocio, array $dados): NegocioParcela
    {
        $np = NegocioParcela::firstOrNew(['uuid' => $dados['uuid']]);
        if (!empty($np->codnegocio) && $np->codnegocio != $negocio->codnegocio) {
            abort(422, "Parcela de outro negócio ({$np->codnegocio})!");
        }
        if (!empty($np->codtitulo)) {
            // venda reaberta: a parcela que ja' virou titulo sai e volta
            // (inativo); o F3 estorna ou gera o titulo
            if (PdvNegocioReaberturaService::reaberto($negocio)) {
                PdvNegocioReaberturaService::trocarInativo($np, $dados['inativo'] ?? null);
            }
            return $np;
        }
        $condicao = $dados['condicao'] ?? null;
        if (!in_array($condicao, static::CONDICOES_PDV)) {
            abort(422, "Condição de prazo {$condicao} não pode ser lançada pelo PDV!");
        }
        $valor = round((float) ($dados['valor'] ?? 0), 2);
        $juros = round((float) ($dados['juros'] ?? 0), 2);
        if ($valor <= 0) {
            abort(422, 'O valor de cada parcela precisa ser maior que zero!');
        }
        if ($juros < 0 || $juros > $valor) {
            abort(422, 'Juros da parcela inválido!');
        }
        if (empty($dados['vencimento'])) {
            abort(422, 'Informe o vencimento de cada parcela!');
        }
        $np->fill([
            'uuid' => $dados['uuid'],
            'codnegocio' => $negocio->codnegocio,
            'condicao' => $condicao,
            'numero' => (int) ($dados['numero'] ?? 1),
            'vencimento' => Carbon::parse($dados['vencimento'])->startOfDay(),
            'valor' => $valor,
            'juros' => $juros,
        ]);
        $np->save();
        return $np;
    }

    // Cancelar o integrado da venda (TASK-30, decisao do Fabio 16/10/2026):
    // o cartao estornado na maquininha, o PIX que nao era desta venda. So' com
    // a venda aberta (a fechada se reabre antes). Sai como o registro indevido
    // da conferencia (sai do razao e do lote; o PIX volta a ficar sem uso), e
    // a cobranca se solta da venda: a consulta da Saurus/Stone e a importacao
    // do PIX nao trazem o pagamento de volta.
    public static function cancelarIntegrado(Pagamento $pag, string $justificativa): Pagamento
    {
        $negocio = Negocio::lockForUpdate()->findOrFail($pag->codnegocio);
        if ($negocio->codnegociostatus != NegocioService::STATUS_ABERTO) {
            abort(422, "Reabra a venda #{$negocio->codnegocio} antes de cancelar o pagamento.");
        }
        PagamentoCorrecaoService::exigirAberta($pag);
        $antes = $pag->estado;
        $pag->indevido = true;
        PagamentoService::cancelar($pag, $justificativa);
        foreach ([$pag->PixCob, $pag->PagarMePedido, $pag->SaurusPedido] as $cobranca) {
            if ($cobranca && $cobranca->codnegocio == $negocio->codnegocio) {
                $cobranca->codnegocio = null;
                $cobranca->save();
            }
        }
        AuditoriaService::registrar(
            'tblpagamento',
            $pag->codpagamento,
            AuditoriaService::TIPO_PAGAMENTO_INTEGRADO_CANCELADO,
            ['estado' => $antes],
            ['estado' => $pag->estado],
            $justificativa
        );
        NegocioService::recalcularTotal($negocio);
        return $pag;
    }

    // Parcela vencida nao vira titulo: o operador ajusta no Prazo
    public static function validarVencimentos(Negocio $negocio): void
    {
        $vencida = $negocio->NegocioParcelaS()
            ->whereNull('codtitulo')
            ->where('vencimento', '<', Carbon::today())
            ->orderBy('vencimento')
            ->first();
        if ($vencida) {
            $venc = $vencida->vencimento->format('d/m/Y');
            abort(422, "A parcela {$vencida->numero} vence em {$venc}, antes de hoje! Exclua o prazo e lance de novo.");
        }
    }

    // Fatia de cada item e vale (uuid => valor) no desconto dos pagamentos,
    // que o PDV rateia no valordesconto (M5 doc-3). A mesma conta do
    // negocioStore.ratearDescontoPagamento: ativos por uuid, itens e depois
    // vales, pesos valorprodutos/valorvale, sobra no ultimo, arredondamento
    // do Math.round do JS. Volta ao PDV para ele refazer o rateio sem perder
    // o desconto digitado.
    public static function ratearDesconto(Negocio $negocio): array
    {
        $r2 = fn($v) => floor((float) $v * 100 + 0.5) / 100;
        $total = $r2($negocio->PagamentoS()->where('estado', '!=', PagamentoService::ESTADO_CANCELADO)->sum('desconto'));
        if ($total <= 0) {
            return [];
        }
        $porUuid = fn($a, $b) => strcmp($a->uuid, $b->uuid);
        $itens = $negocio->NegocioProdutoBarraS()->whereNull('inativo')->get()->all();
        usort($itens, $porUuid);
        $vales = $negocio->NegocioValeS()->whereNull('inativo')->get()->all();
        usort($vales, $porUuid);
        $alvos = [];
        foreach ($itens as $i) {
            $alvos[] = [$i->uuid, $r2($i->valorprodutos)];
        }
        foreach ($vales as $v) {
            $alvos[] = [$v->uuid, $r2($v->valorvale)];
        }
        $base = $r2(array_sum(array_column($alvos, 1)));
        if ($base <= 0) {
            return [];
        }
        $ret = [];
        $soma = 0;
        $ultimo = count($alvos) - 1;
        foreach ($alvos as $n => [$uuid, $peso]) {
            $fatia = ($n == $ultimo) ? $r2($total - $soma) : $r2($total * $peso / $base);
            $soma = $r2($soma + $fatia);
            $ret[$uuid] = $fatia;
        }
        return $ret;
    }

    // ---------------------------------------------------------------
    // Formato novo devolvido ao PDV
    // ---------------------------------------------------------------

    // O cancelado (pagamento C, parcela inativa) so' fica escondido na venda
    // aberta comum; na reaberta (para reativar), na fechada e na cancelada
    // aparece riscado (TASK-30)
    private static function mostrarCancelado(Negocio $negocio): bool
    {
        return $negocio->codnegociostatus != NegocioService::STATUS_ABERTO
            || PdvNegocioReaberturaService::reaberto($negocio);
    }

    public static function pagamentos(Negocio $negocio): array
    {
        $cancelado = static::mostrarCancelado($negocio);
        $ret = [];
        foreach ($negocio->PagamentoS()->orderBy('codpagamento')->get() as $pag) {
            if (!$cancelado && $pag->estado == PagamentoService::ESTADO_CANCELADO) {
                continue;
            }
            $ret[] = static::pagamento($pag);
        }
        return $ret;
    }

    public static function pagamento(Pagamento $pag): array
    {
        $ret = [
            'codpagamento' => $pag->codpagamento,
            'uuid' => $pag->uuid,
            'codnegocio' => $pag->codnegocio,
            'meio' => $pag->meio,
            'meiodescricao' => PagamentoService::MEIOS[$pag->meio] ?? null,
            'estado' => $pag->estado,
            // o PDV trabalha com o valor sem sinal e a saida marcada
            'saida' => $pag->total < 0,
            'principal' => abs($pag->principal),
            'juros' => $pag->juros,
            'multa' => $pag->multa,
            'desconto' => $pag->desconto,
            'total' => abs($pag->total),
            'valortroco' => $pag->valortroco,
            // o PDV nao grava nem apaga: veio de integracao, ou e' um pagamento
            // ja' efetivado na venda aberta. Na venda reaberta o manual muda
            // pelo estado (TASK-30)
            'integracao' => $pag->ehIntegrado() || (
                $pag->estado == PagamentoService::ESTADO_EFETIVADO
                && optional($pag->Negocio)->codnegociostatus == NegocioService::STATUS_ABERTO
                && !PdvNegocioReaberturaService::reaberto($pag->Negocio)
            ),
            'codpessoa' => $pag->codpessoa,
            // a adquirente do cartao, o banco do PIX: o portador
            'codpessoaparceiro' => $pag->codpessoaCredenciador(),
            'parceiro' => $pag->Maquineta->Pessoa->fantasia ?? $pag->Portador->Pessoa->fantasia ?? null,
            'bandeira' => $pag->bandeira,
            'nomebandeira' => PagamentoService::BANDEIRAS[$pag->bandeira] ?? null,
            'autorizacao' => $pag->autorizacao,
            'parcelas' => $pag->parcelas,
            'codmaquineta' => $pag->codmaquineta,
            'maquineta' => $pag->Maquineta->apelido ?? null,
            'codtitulo' => $pag->codtitulo,
            'cmc7' => $pag->cmc7,
            'chequevencimento' => $pag->chequevencimento ? $pag->chequevencimento->format('Y-m-d') : null,
            'chequecnpj' => $pag->chequecnpj,
            'chequeemitente' => $pag->chequeemitente,
            'codpixcob' => $pag->codpixcob,
            'codpagarmepedido' => $pag->codpagarmepedido,
            'codsauruspedido' => $pag->codsauruspedido,
            'codliopedido' => $pag->codliopedido,
            'codportador' => $pag->codportador,
            // ja' foi fato: na venda reaberta sai cancelado, nunca apagado (TASK-30)
            'efetivacao' => $pag->efetivacao,
            // logo do banco na listagem do PDV (public/bancos/{codbanco}.svg)
            'codbanco' => $pag->PixCob->Portador->codbanco ?? null,
            'criacao' => $pag->criacao,
            'codusuariocriacao' => $pag->codusuariocriacao,
            'alteracao' => $pag->alteracao,
            'codusuarioalteracao' => $pag->codusuarioalteracao,
        ];
        // titulo de credito usado no pagamento (vale): card do Contra Vale (saldo atual do titulo)
        if (!empty($pag->codtitulo)) {
            $ret['valenumero'] = $pag->Titulo->numero;
            $ret['valefavorecido'] = $pag->Titulo->Pessoa->fantasia;
            $ret['valesaldo'] = round(-$pag->Titulo->saldo, 2);
        }
        return $ret;
    }

    public static function parcelas(Negocio $negocio): array
    {
        $ret = [];
        $parcelas = (static::mostrarCancelado($negocio)
            ? $negocio->NegocioParcelaTodasS()
            : $negocio->NegocioParcelaS())
            ->orderBy('condicao')
            ->orderBy('vencimento')
            ->orderBy('codnegocioparcela')
            ->get();
        foreach ($parcelas as $np) {
            $ret[] = [
                'codnegocioparcela' => $np->codnegocioparcela,
                'uuid' => $np->uuid,
                'codnegocio' => $np->codnegocio,
                'condicao' => $np->condicao,
                'condicaodescricao' => NegocioParcelaService::CONDICOES[$np->condicao] ?? null,
                'numero' => $np->numero,
                'vencimento' => $np->vencimento->format('Y-m-d'),
                'valor' => $np->valor,
                'juros' => $np->juros,
                'codtitulo' => $np->codtitulo,
                'titulonumero' => $np->Titulo->numero ?? null,
                'inativo' => $np->inativo,
                'criacao' => $np->criacao,
                'alteracao' => $np->alteracao,
            ];
        }
        return $ret;
    }

    // ---------------------------------------------------------------
    // Filtros da listagem do PDV: um exists por negocio, cada um com o seu "or". O whereIn com
    // subquery (e o union) lia a tblpagamento inteira, mesmo com periodo (TASK-398)
    // ---------------------------------------------------------------

    // pagamentos nao cancelados do negocio da linha, para usar dentro do exists. Na venda
    // cancelada valem os que foram cancelados com ela, que levam a mesma justificativa: sem isso
    // Dinheiro + Cancelado nao trazia nada (TASK-398)
    public static function pagamentoDoNegocio($query): void
    {
        $query->selectRaw('1')->from('tblpagamento')
            ->whereColumn('tblpagamento.codnegocio', 'tblnegocio.codnegocio')
            ->where(function ($w) {
                $w->where('tblpagamento.estado', '!=', PagamentoService::ESTADO_CANCELADO)
                    ->orWhere(function ($w) {
                        $w->where('tblnegocio.codnegociostatus', NegocioService::STATUS_CANCELADO)
                            ->whereRaw('tblpagamento.justificativa is not distinct from tblnegocio.justificativa');
                    });
            });
    }

    // parcelas ativas do negocio da linha, para usar dentro do exists
    public static function parcelaDoNegocio($query): void
    {
        $query->selectRaw('1')->from('tblnegocioparcela')
            ->whereColumn('tblnegocioparcela.codnegocio', 'tblnegocio.codnegocio')
            ->whereNull('tblnegocioparcela.inativo');
    }

    // forma = lista de "m<meio>" (pagamento) e "c<condicao>" (parcela);
    // negocio com qualquer uma delas
    public static function filtroForma($qry, array $formas): void
    {
        $meios = [];
        $condicoes = [];
        foreach ($formas as $forma) {
            if (substr($forma, 0, 1) == 'm') {
                $meios[] = (int) substr($forma, 1);
            } elseif (substr($forma, 0, 1) == 'c') {
                $condicoes[] = substr($forma, 1, 1);
            }
        }
        if (!empty($meios)) {
            $qry->orWhereExists(function ($query) use ($meios) {
                static::pagamentoDoNegocio($query);
                $query->whereIn('meio', $meios);
            });
        }
        if (!empty($condicoes)) {
            $qry->orWhereExists(function ($query) use ($condicoes) {
                static::parcelaDoNegocio($query);
                $query->whereIn('condicao', $condicoes);
            });
        }
    }

    // Integrado = pagamento de integracao (Pagamento::ehIntegrado); Manual =
    // pagamento lancado na mao ou parcela
    public static function filtroIntegracao($qry, bool $integrado): void
    {
        $integracao = 'coalesce(codpixcob, codpagarmepedido, codsauruspedido, codliopedido) is not null';
        $qry->where(function ($w) use ($integrado, $integracao) {
            $w->whereExists(function ($query) use ($integrado, $integracao) {
                static::pagamentoDoNegocio($query);
                $query->whereRaw($integrado ? $integracao : "not ({$integracao})");
            });
            if (!$integrado) {
                $w->orWhereExists(function ($query) {
                    static::parcelaDoNegocio($query);
                });
            }
        });
    }
}
