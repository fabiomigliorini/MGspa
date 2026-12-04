<?php

namespace Mg\Caixa;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Auditoria\AuditoriaService;
use Mg\Portador\PortadorLancamentoService;
use Mg\Titulo\TituloService;

/**
 * Conta corrente da maquineta de parceiro (doc-4, "Itens de parceiro";
 * TASK-39 #22): o que devemos ao parceiro por aquela maquineta.
 *   Credito: o bordero que o caixa lanca (tipo M no movimento do portador).
 *   Debito: o titulo a pagar gerado aqui (tblcaixaitemacerto tipo T).
 *   Ajuste: com sinal e observacao (comissao que o parceiro desconta, saldo
 *   inicial) (tblcaixaitemacerto tipo A).
 * Gerar titulo cria o titulo (em aberto, pago pelo caminho normal do contas)
 * e o debito ligado a ele; o titulo e' desta tela: cancelar o debito estorna o
 * titulo (pedido do Fabio, 07/10/2026) e a tela de titulos nao o estorna.
 *
 * Periodos (TASK-305): de acerto a acerto, pelos cortes (CaixaItemCorte), sem
 * status. O periodo vai do corte anterior (exclusive) ate' o corte
 * (inclusive); depois do ultimo, o periodo em aberto. Cada lancamento cai no
 * periodo pela data dele. Dividir cria um corte, Juntar apaga.
 */
class CaixaItemContaService
{
    // origem da linha do extrato
    const ORIGEM_BORDERO = 'B';

    private static function usuario(): ?int
    {
        return Auth::user()->codusuario ?? null;
    }

    public static function exigirMaquineta(CaixaItem $item): void
    {
        if (!$item->ehMaquineta()) {
            abort(422, "{$item->item} não é maquineta de parceiro: não tem conta corrente.");
        }
    }

    // trava o item: as escritas na conta corrente da maquineta sao em fila
    private static function travar(CaixaItem $item): void
    {
        CaixaItem::whereKey($item->codcaixaitem)->lockForUpdate()->first();
    }

    // o que devemos ao parceiro ate' $ate, inclusive (sem ele, tudo):
    // borderos que valem + acertos nao cancelados
    public static function saldo(CaixaItem $item, ?Carbon $ate = null): float
    {
        $ate = $ate ?? Carbon::create(9999);
        $r = DB::selectOne("
            select
                coalesce((
                    select sum(m.valor) from tblportadormovimento m
                    where m.codcaixaitem = :item1 and m.tipo = 'M' and m.estado <> 'C'
                    and m.transacao <= :ate1
                ), 0)
                + coalesce((
                    select sum(a.valor) from tblcaixaitemacerto a
                    where a.codcaixaitem = :item2 and a.cancelamento is null
                    and a.transacao <= :ate2
                ), 0) as saldo
        ", [
            'item1' => $item->codcaixaitem,
            'item2' => $item->codcaixaitem,
            'ate1' => $ate,
            'ate2' => $ate,
        ]);
        return round((float) $r->saldo, 2);
    }

    // ==== periodos: de corte a corte (TASK-305) ====

    // o saldo gravado de cada corte da maquineta (CaixaItemService::recalcularSaldo
    // chama, a cada lancamento)
    public static function recalcularCortes(CaixaItem $item): void
    {
        DB::update("
            update tblcaixaitemcorte c set saldo =
                coalesce((
                    select sum(m.valor) from tblportadormovimento m
                    where m.codcaixaitem = c.codcaixaitem and m.tipo = 'M' and m.estado <> 'C'
                    and m.transacao <= c.corte
                ), 0)
                + coalesce((
                    select sum(a.valor) from tblcaixaitemacerto a
                    where a.codcaixaitem = c.codcaixaitem and a.cancelamento is null
                    and a.transacao <= c.corte
                ), 0)
            where c.codcaixaitem = :item
        ", ['item' => $item->codcaixaitem]);
    }

    // os periodos da maquineta, do mais antigo para o mais novo: um por corte
    // (fim = o corte) e o em aberto (fim nulo, saldo de hoje); o primeiro nao
    // tem inicio
    public static function periodos(CaixaItem $item): array
    {
        $cortes = CaixaItemCorte::where('codcaixaitem', $item->codcaixaitem)
            ->orderBy('corte')
            ->get(['codcaixaitemcorte', 'corte', 'saldo']);
        $ret = [];
        $inicio = null;
        foreach ($cortes as $c) {
            $ret[] = [
                'codcaixaitemcorte' => $c->codcaixaitemcorte,
                'inicio' => $inicio,
                'fim' => $c->corte->format('Y-m-d H:i:s'),
                'saldo' => (float) $c->saldo,
            ];
            $inicio = $c->corte->format('Y-m-d H:i:s');
        }
        $ret[] = [
            'codcaixaitemcorte' => null,
            'inicio' => $inicio,
            'fim' => null,
            'saldo' => static::saldo($item),
        ];
        return $ret;
    }

    // o corte da maquineta, ou 404
    public static function corte(CaixaItem $item, int $codcaixaitemcorte): CaixaItemCorte
    {
        return CaixaItemCorte::where('codcaixaitem', $item->codcaixaitem)
            ->findOrFail($codcaixaitemcorte);
    }

    // o extrato do periodo que termina no corte (sem ele, o em aberto): a
    // lista dos periodos (as abas), o saldo anterior, as linhas (canceladas
    // tambem, sem saldo) com o saldo corrente, o saldo no fim e o de hoje
    public static function extrato(CaixaItem $item, ?int $codcaixaitemcorte = null): array
    {
        $periodos = static::periodos($item);
        $periodo = collect($periodos)->firstWhere('codcaixaitemcorte', $codcaixaitemcorte);
        if (!$periodo) {
            abort(404, 'Período não encontrado nesta maquineta.');
        }
        $de = $periodo['inicio'] ? Carbon::parse($periodo['inicio']) : null;
        $ate = $periodo['fim'] ? Carbon::parse($periodo['fim']) : null;
        $regs = DB::select("
            select * from (
                select
                    'B' as origem,
                    m.codportadormovimento as codigo,
                    m.transacao,
                    m.valor,
                    m.estado = 'C' as cancelado,
                    m.observacoes,
                    m.justificativa,
                    m.codportador,
                    po.portador,
                    m.codportadorperiodo,
                    null::bigint as codtitulo,
                    null::varchar as numero,
                    null::numeric as titulovalor,
                    null::numeric as titulosaldo,
                    null::timestamp as tituloestornado,
                    null::numeric as comissao,
                    null::numeric as outros,
                    null::varchar as outrosdescricao,
                    uc.usuario as usuariocriacao,
                    ucan.usuario as usuariocancelamento
                from tblportadormovimento m
                join tblportador po on po.codportador = m.codportador
                left join tblusuario uc on uc.codusuario = m.codusuariocriacao
                left join tblusuario ucan on ucan.codusuario = m.codusuariocancelamento
                where m.codcaixaitem = :item1 and m.tipo = 'M'
                and (cast(:de1 as timestamp) is null or m.transacao > cast(:de1b as timestamp))
                and (cast(:ate1 as timestamp) is null or m.transacao <= cast(:ate1b as timestamp))
                union all
                select
                    a.tipo,
                    a.codcaixaitemacerto,
                    a.transacao,
                    a.valor,
                    a.cancelamento is not null,
                    a.observacoes,
                    a.justificativa,
                    null, null, null,
                    a.codtitulo,
                    t.numero,
                    abs(t.valor),
                    t.saldo,
                    t.estornado,
                    a.comissao,
                    a.outros,
                    a.outrosdescricao,
                    uc.usuario,
                    ucan.usuario
                from tblcaixaitemacerto a
                left join tbltitulo t on t.codtitulo = a.codtitulo
                left join tblusuario uc on uc.codusuario = a.codusuariocriacao
                left join tblusuario ucan on ucan.codusuario = a.codusuariocancelamento
                where a.codcaixaitem = :item2
                and (cast(:de2 as timestamp) is null or a.transacao > cast(:de2b as timestamp))
                and (cast(:ate2 as timestamp) is null or a.transacao <= cast(:ate2b as timestamp))
            ) x
            order by transacao, origem, codigo
        ", [
            'item1' => $item->codcaixaitem,
            'item2' => $item->codcaixaitem,
            'de1' => $de, 'de1b' => $de,
            'ate1' => $ate, 'ate1b' => $ate,
            'de2' => $de, 'de2b' => $de,
            'ate2' => $ate, 'ate2b' => $ate,
        ]);
        $anterior = $de ? static::saldo($item, $de) : 0.0;
        $saldo = $anterior;
        $linhas = array_map(function ($r) use (&$saldo) {
            $cancelado = (bool) $r->cancelado;
            if (!$cancelado) {
                $saldo = round($saldo + (float) $r->valor, 2);
            }
            $bordero = $r->origem == static::ORIGEM_BORDERO;
            $fotos = $bordero ? PortadorLancamentoService::fotos((int) $r->codigo) : [];
            return [
                'origem' => $r->origem,
                'texto' => static::texto($r),
                'codigo' => (int) $r->codigo,
                'transacao' => Carbon::parse($r->transacao)->toIso8601String(),
                'valor' => (float) $r->valor,
                'saldo' => $cancelado ? null : $saldo,
                'cancelado' => $cancelado,
                'observacoes' => $r->observacoes,
                'justificativa' => $r->justificativa,
                'codportador' => $r->codportador,
                'portador' => $r->portador,
                'codportadorperiodo' => $r->codportadorperiodo,
                'fotos' => $fotos,
                'semBordero' => $bordero && !$cancelado && empty($fotos),
                'codtitulo' => $r->codtitulo,
                'numero' => $r->numero,
                'titulovalor' => $r->titulovalor === null ? null : (float) $r->titulovalor,
                'titulosaldo' => $r->titulosaldo === null ? null : (float) $r->titulosaldo,
                'tituloestornado' => $r->tituloestornado ? Carbon::parse($r->tituloestornado)->toIso8601String() : null,
                'comissao' => $r->comissao === null ? null : (float) $r->comissao,
                'outros' => $r->outros === null ? null : (float) $r->outros,
                'outrosdescricao' => $r->outrosdescricao,
                'usuariocriacao' => $r->usuariocriacao,
                'usuariocancelamento' => $r->usuariocancelamento,
                // o bordero se cancela e muda de data na tela do caixa
                'podeCancelar' => !$bordero && !$cancelado,
                'podeEditar' => !$bordero && !$cancelado,
            ];
        }, $regs);
        return [
            'periodos' => $periodos,
            'periodo' => $periodo,
            'saldoanterior' => $anterior,
            'linhas' => $linhas,
            'saldofinal' => $saldo,
            'saldo' => static::saldo($item),
        ];
    }

    // Dividir (Fechar periodo): um corte na data; o periodo que a contem vira
    // dois. Nao no futuro, nem em cima de outro corte
    public static function dividir(CaixaItem $item, Carbon $corte): CaixaItemCorte
    {
        static::exigirMaquineta($item);
        static::travar($item);
        $corte = $corte->copy()->startOfSecond();
        if ($corte->gt(Carbon::now())) {
            abort(422, 'O corte não pode ser no futuro.');
        }
        if (CaixaItemCorte::where('codcaixaitem', $item->codcaixaitem)->where('corte', $corte)->exists()) {
            abort(422, 'Já existe um corte em ' . $corte->format('d/m/Y H:i:s') . '.');
        }
        $novo = CaixaItemCorte::create([
            'codcaixaitem' => $item->codcaixaitem,
            'corte' => $corte,
        ]);
        CaixaItemService::recalcularSaldo($item);
        return $novo->fresh();
    }

    // Juntar ao anterior: apaga o corte, o periodo que termina nele e o
    // seguinte viram um so'. Devolve o corte do periodo que ficou (nulo: o
    // em aberto)
    public static function juntar(CaixaItemCorte $corte): ?int
    {
        $item = $corte->CaixaItem;
        static::travar($item);
        $seguinte = CaixaItemCorte::where('codcaixaitem', $item->codcaixaitem)
            ->where('corte', '>', $corte->corte)
            ->orderBy('corte')
            ->value('codcaixaitemcorte');
        $corte->delete();
        CaixaItemService::recalcularSaldo($item);
        return $seguinte;
    }

    // "Borderô: Caixa 1", "Devolução: Caixa 1", "Título 2026-10-06", "Ajuste"
    private static function texto(object $r): string
    {
        switch ($r->origem) {
            case static::ORIGEM_BORDERO:
                return ($r->valor < 0 ? 'Devolução: ' : 'Borderô: ') . $r->portador;
            case CaixaItemAcerto::TIPO_TITULO:
                return "Título {$r->numero}";
        }
        return 'Ajuste';
    }

    // o titulo a pagar ao parceiro (pessoa, filial e conta do item), em aberto
    // e sem portador, e o debito ligado a ele. $valor = o debito na conta
    // (sugere o saldo do periodo); o titulo sai por valor - comissao + outros
    // (TASK-305: a comissao que o parceiro desconta e a taxa de fechamento,
    // gravadas no proprio debito, sem ajuste). $transacao = quando o parceiro
    // fechou (sugere o fim do periodo da tela): a data do debito no extrato, a
    // transacao e o numero do titulo; emissao e' hoje. Vencimento no passado
    // vale: e' o boleto que o parceiro mandou
    public static function gerarTitulo(
        CaixaItem $item,
        float $valor,
        Carbon $vencimento,
        ?string $observacoes = null,
        ?Carbon $transacao = null,
        float $comissao = 0,
        float $outros = 0,
        ?string $outrosdescricao = null
    ): CaixaItemAcerto {
        static::exigirMaquineta($item);
        static::travar($item);
        $valor = round($valor, 2);
        $comissao = round($comissao, 2);
        $outros = round($outros, 2);
        if ($valor <= 0) {
            abort(422, 'O valor precisa ser maior que zero.');
        }
        if ($comissao < 0) {
            abort(422, 'A comissão não pode ser negativa.');
        }
        $outrosdescricao = trim($outrosdescricao ?? '');
        if ($outros != 0 && $outrosdescricao === '') {
            abort(422, 'Diga o que é o valor em Outros.');
        }
        $valorTitulo = round($valor - $comissao + $outros, 2);
        if ($valorTitulo <= 0) {
            abort(422, 'O título ficaria sem valor: a comissão e os outros passam do valor.');
        }
        $agora = Carbon::now()->startOfSecond();
        $transacao = $transacao ?? $agora;
        if ($transacao->gt($agora)) {
            abort(422, 'A data do fechamento não pode ser no futuro.');
        }
        $observacoes = trim($observacoes ?? '');
        $titulo = TituloService::criar([
            'codtipotitulo' => TituloService::TIPO_DUPLICATA_PAGAR,
            'codfilial' => $item->codfilial,
            'codportador' => null,
            'codpessoa' => $item->codpessoa,
            'codcontacontabil' => $item->codcontacontabil,
            'valor' => $valorTitulo,
            // o numero e' a data do fechamento, como no extrato ("2026-10-03 (1)" se repetir)
            'numero' => $transacao->toDateString(),
            'sufixo' => true,
            'transacao' => $transacao->toDateString(),
            'emissao' => $agora->toDateString(),
            'vencimento' => $vencimento->toDateString(),
            'observacao' => mb_substr(static::observacaoTitulo($item, $valor, $comissao, $outros, $outrosdescricao, $observacoes), 0, 255),
        ]);
        $acerto = CaixaItemAcerto::create([
            'codcaixaitem' => $item->codcaixaitem,
            'tipo' => CaixaItemAcerto::TIPO_TITULO,
            'valor' => -$valor,
            'comissao' => $comissao == 0 ? null : $comissao,
            'outros' => $outros == 0 ? null : $outros,
            'outrosdescricao' => $outros == 0 ? null : mb_substr($outrosdescricao, 0, 100),
            'codtitulo' => $titulo->codtitulo,
            'transacao' => $transacao,
            'observacoes' => $observacoes === '' ? null : mb_substr($observacoes, 0, 300),
        ]);
        CaixaItemService::recalcularSaldo($item);
        return $acerto;
    }

    // "Repasse da maquineta X: 160,00 - comissão 4,64 + taxa de fechamento 2,00 - obs"
    private static function observacaoTitulo(CaixaItem $item, float $valor, float $comissao, float $outros, string $outrosdescricao, string $observacoes): string
    {
        $num = fn ($v) => number_format(abs($v), 2, ',', '.');
        $texto = "Repasse da maquineta {$item->item}";
        if ($comissao != 0 || $outros != 0) {
            $texto .= ': ' . $num($valor);
            if ($comissao != 0) {
                $texto .= ' - comissão ' . $num($comissao);
            }
            if ($outros != 0) {
                $texto .= ($outros > 0 ? ' + ' : ' - ') . "{$outrosdescricao} " . $num($outros);
            }
        }
        return $texto . ($observacoes !== '' ? " - {$observacoes}" : '');
    }

    // valor com sinal: positivo aumenta o que devemos
    public static function ajustar(CaixaItem $item, float $valor, string $observacoes, ?Carbon $transacao = null): CaixaItemAcerto
    {
        static::exigirMaquineta($item);
        static::travar($item);
        $valor = round($valor, 2);
        if ($valor == 0) {
            abort(422, 'Informe o valor do ajuste.');
        }
        $observacoes = trim($observacoes);
        if (mb_strlen($observacoes) < 3) {
            abort(422, 'Diga o motivo do ajuste na observação.');
        }
        $agora = Carbon::now()->startOfSecond();
        $transacao = $transacao ?? $agora;
        if ($transacao->gt($agora)) {
            abort(422, 'A data não pode ser no futuro.');
        }
        $acerto = CaixaItemAcerto::create([
            'codcaixaitem' => $item->codcaixaitem,
            'tipo' => CaixaItemAcerto::TIPO_AJUSTE,
            'valor' => $valor,
            'transacao' => $transacao,
            'observacoes' => mb_substr($observacoes, 0, 300),
        ]);
        CaixaItemService::recalcularSaldo($item);
        return $acerto;
    }

    // ajuste: so' cancela. Titulo: o titulo nasceu aqui, entao cancelar o
    // debito estorna o titulo junto (a tela de titulos nao estorna titulo de
    // maquineta); titulo ja' pago recusa: desfaca o pagamento antes
    public static function cancelar(CaixaItemAcerto $acerto, string $justificativa): CaixaItemAcerto
    {
        static::travar($acerto->CaixaItem);
        $acerto->refresh();
        if ($acerto->cancelamento) {
            abort(422, 'Lançamento já cancelado.');
        }
        $titulo = $acerto->tipo == CaixaItemAcerto::TIPO_TITULO ? $acerto->Titulo : null;
        if ($titulo && empty($titulo->estornado)
            && round((float) $titulo->valor, 2) != round((float) $titulo->saldo, 2)) {
            abort(422, "O título {$titulo->numero} já foi pago (total ou parte): desfaça o pagamento antes de cancelar o débito.");
        }
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 5) {
            abort(422, 'Diga por que está cancelando.');
        }
        $acerto->fill([
            'cancelamento' => Carbon::now(),
            'codusuariocancelamento' => static::usuario(),
            'justificativa' => mb_substr($justificativa, 0, 300),
        ]);
        $acerto->save();
        if ($titulo && empty($titulo->estornado)) {
            TituloService::estornar($titulo, "Débito cancelado na maquineta {$acerto->CaixaItem->item}: {$acerto->justificativa}");
        }
        CaixaItemService::recalcularSaldo($acerto->CaixaItem);
        return $acerto;
    }

    // a data de um ajuste ou titulo (TASK-305): o lancamento vai para o
    // periodo da data nova; no titulo, a transacao e o numero do titulo a
    // pagar mudam junto (o numero e' a data), mesmo pago. Justificativa
    // obrigatoria, com o antes/depois na auditoria
    public static function alterarData(CaixaItemAcerto $acerto, Carbon $transacao, string $justificativa): CaixaItemAcerto
    {
        static::travar($acerto->CaixaItem);
        $acerto->refresh();
        if ($acerto->cancelamento) {
            abort(422, 'Lançamento cancelado não muda de data.');
        }
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 5) {
            abort(422, 'Diga por que está mudando a data.');
        }
        $transacao = $transacao->copy()->startOfSecond();
        if ($transacao->gt(Carbon::now())) {
            abort(422, 'A data não pode ser no futuro.');
        }
        $antes = ['transacao' => $acerto->transacao->format('Y-m-d H:i:s')];
        $acerto->transacao = $transacao;
        $acerto->save();
        $titulo = $acerto->tipo == CaixaItemAcerto::TIPO_TITULO ? $acerto->Titulo : null;
        if ($titulo) {
            $antes['numero'] = $titulo->numero;
            $titulo->transacao = $transacao->toDateString();
            $titulo->numero = $transacao->toDateString();
            TituloService::aplicarSufixoNumero($titulo);
            $titulo->save();
        }
        AuditoriaService::registrar(
            'tblcaixaitemacerto',
            $acerto->codcaixaitemacerto,
            AuditoriaService::TIPO_DATA_ALTERADA,
            $antes,
            array_filter([
                'transacao' => $transacao->format('Y-m-d H:i:s'),
                'numero' => $titulo->numero ?? null,
            ], fn ($v) => $v !== null),
            $justificativa
        );
        CaixaItemService::recalcularSaldo($acerto->CaixaItem);
        return $acerto;
    }

    // corrige o motivo do ajuste (no Editar da linha, junto da data): o ajuste continua com
    // motivo, e o cancelado não muda
    public static function alterarMotivo(CaixaItemAcerto $acerto, string $observacoes): CaixaItemAcerto
    {
        static::travar($acerto->CaixaItem);
        $acerto->refresh();
        if ($acerto->tipo != CaixaItemAcerto::TIPO_AJUSTE) {
            abort(422, 'Só o ajuste tem motivo para corrigir.');
        }
        if ($acerto->cancelamento) {
            abort(422, 'Lançamento cancelado não muda.');
        }
        $observacoes = trim($observacoes);
        if (mb_strlen($observacoes) < 3) {
            abort(422, 'Diga o motivo do ajuste (mínimo 3 letras).');
        }
        $acerto->observacoes = mb_substr($observacoes, 0, 300);
        $acerto->save();
        return $acerto;
    }
}
