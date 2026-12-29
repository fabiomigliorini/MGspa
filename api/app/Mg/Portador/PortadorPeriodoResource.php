<?php

namespace Mg\Portador;

use Illuminate\Http\Resources\Json\JsonResource as Resource;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Mg\Caixa\CaixaItem;
use Mg\Caixa\CaixaItemService;
use Mg\Caixa\CaixaService;
use Mg\Pagamento\Pagamento;
use Mg\Pagamento\PagamentoListaResource;
use Mg\Pagamento\PagamentoListaService;
use Mg\Pagamento\PagamentoService;

// Periodo do portador (tela /portador/{cod}/{codperiodo}; doc-4, redefinicao
// do dinheiro). Situacao aberto/pendente/fechado; com `comLancamentos`: o
// resumo por origem do periodo inteiro e, na especie, as linhas todas, as
// contagens e a diferenca (com os itens do caixa e os precos que ja' passaram
// pelo portador). A lista das linhas como extrato (pagamento, ajuste,
// transferencia, item) vem de 100 em 100 pela pagina(), a mais nova primeiro
// (TASK-390: o banco junta milhares num periodo).
class PortadorPeriodoResource extends Resource
{
    // origem da linha: as do pagamento (V, T) e as do movimento
    const ORIGEM_AJUSTE = 'J';
    const ORIGEM_TRANSFERENCIA = 'X';
    const ORIGEM_ITEM = 'I';
    const ORIGEM_MAQUINETA = 'M';

    // o resumo, na ordem do formulario de papel
    const RESUMO = [
        PagamentoListaService::ORIGEM_VENDA => 'Vendas',
        PagamentoListaService::ORIGEM_TITULO => 'Títulos e vales',
        self::ORIGEM_ITEM => 'Itens do caixa',
        self::ORIGEM_MAQUINETA => 'Maquinetas de parceiros',
        self::ORIGEM_TRANSFERENCIA => 'Transferências',
        self::ORIGEM_AJUSTE => 'Ajustes',
    ];

    // em SQL, sobre tblportadormovimento m (e tblpagamento pg, para a origem):
    // a linha que vale, como PortadorMovimento::valendo(), e a origem da linha
    // (a do pagamento pelo negocio, como PagamentoListaService::origem(); a do
    // movimento pelo tipo)
    const SQL_VALENDO = "(m.inativo is null and coalesce(m.estado, 'E') <> 'C')";
    const SQL_ORIGEM = "case m.tipo
            when 'P' then case when pg.codnegocio is null then 'T' else 'V' end
            when 'A' then 'J'
            when 'T' then 'X'
            else m.tipo end";

    public bool $comLancamentos = false;

    public function comLancamentos(): self
    {
        $this->comLancamentos = true;
        return $this;
    }

    // R14: os periodos afetados por um movimento, completos
    public static function lista(Collection $periodos): array
    {
        return $periodos->map(fn ($p) => (new static($p->fresh()))->comLancamentos()->resolve())->all();
    }

    public static function situacao(PortadorPeriodo $p): string
    {
        return $p->fechado() ? 'fechado' : ($p->aberto() ? 'aberto' : 'pendente');
    }

    public function toArray($request)
    {
        $caixa = $this->Portador->ehCaixa();
        $ret = [
            'codportadorperiodo' => $this->codportadorperiodo,
            'codportador' => $this->codportador,
            'portador' => $this->Portador->portador,
            'tipo' => $this->Portador->tipo,
            'codfilial' => $this->Portador->codfilial,
            'filial' => optional($this->Portador->Filial)->filial,
            'ehGaveta' => $this->Portador->ehGaveta(),
            'ehCaixa' => $caixa,
            'descricao' => PortadorPeriodoService::descricao($this->resource),
            'situacao' => static::situacao($this->resource),
            'inicio' => $this->inicio,
            'fim' => $this->fim,
            'corrente' => empty($this->fim),
            // nao fechado: aceita lancamento
            'aberto' => !$this->fechado(),
            'fechamento' => $this->fechamento,
            'usuarioabertura' => optional($this->UsuarioAbertura)->usuario,
            'usuariofechamento' => optional($this->UsuarioFechamento)->usuario,
            'saldoinicial' => (float) $this->saldoinicial,
            'movimento' => round((float) $this->saldofinal - (float) $this->saldoinicial, 2),
            'saldofinal' => (float) $this->saldofinal,
            'diferenca' => $this->diferenca,
            'tolerancia' => (float) $this->Portador->tolerancia,
            'observacoes' => $this->observacoes,
            'criacao' => $this->criacao,
            'codusuariocriacao' => $this->codusuariocriacao,
            'usuariocriacao' => $this->usuariocriacao,
            'alteracao' => $this->alteracao,
            'codusuarioalteracao' => $this->codusuarioalteracao,
            'usuarioalteracao' => $this->usuarioalteracao,
        ];
        if (!$this->comLancamentos) {
            return $ret;
        }
        $ret['resumo'] = static::resumo($this->codportadorperiodo);
        // os cancelados, para o "Mostrar cancelados (N)" da lista
        $ret['cancelados'] = PortadorMovimento::where('codportadorperiodo', $this->codportadorperiodo)
            ->where(fn ($q) => $q->whereNotNull('inativo')->orWhere('estado', PortadorMovimento::ESTADO_CANCELADO))
            ->count();
        if ($caixa) {
            // a especie (periodo curto) leva as linhas todas: o quadro, a copia
            // da contagem final, a regua do dividir e o total cancelado
            $ret['lancamentos'] = $this->lancamentos();
            $anterior = PortadorPeriodoService::anterior($this->resource);
            $ret['contagem'] = $this->contagem($anterior);
            $ret['pendentes'] = PortadorLancamentoService::pendentes($this->resource);
            $ret['itens'] = $this->itens($anterior);
            $ret['quadro'] = $this->quadro($ret['contagem'], $ret['resumo'], $ret['lancamentos'], $ret['itens']);
            // so' as maquinetas da filial do portador
            $ret['maquinetas'] = CaixaItemService::ativos(CaixaItem::MODO_MAQUINETA)
                ->where('codfilial', $this->Portador->codfilial)
                ->map(fn (CaixaItem $i) => ['codcaixaitem' => $i->codcaixaitem, 'item' => $i->item])
                ->values()->all();
        }
        return $ret;
    }

    // o contado (cedulas, moedas e itens) no inicio e no fim e a diferenca
    // para o saldo inicial e final (a inicial so' confere), com os totais de
    // moedas, cedulas e itens; `anterior`: a contagem final do periodo
    // anterior, para copiar na inicial; `abertura`: os totais da contagem que
    // deu o saldo inicial (a final do anterior; sem ela, a inicial deste),
    // null quando nao somam o saldo inicial (dividir sem contagem)
    private function contagem(?PortadorPeriodo $anterior): array
    {
        $ret = [];
        foreach (['inicial' => 'saldoinicial', 'final' => 'saldofinal'] as $momento => $saldo) {
            $contado = PortadorPeriodoService::contado($this->resource, $momento);
            $ret[$momento] = array_merge([
                'contagem' => static::objeto($this->{"contagem{$momento}"}),
                'itens' => static::objeto($this->{"contagemitens{$momento}"}),
                'contado' => $contado,
                'diferenca' => $contado === null ? null : round($contado - (float) $this->$saldo, 2),
            ], static::totais($this->{"contagem{$momento}"}, $this->{"contagemitens{$momento}"}));
        }
        $ret['anterior'] = $anterior && ($anterior->contagemfinal !== null || $anterior->contagemitensfinal !== null) ? array_merge([
            'contagem' => static::objeto($anterior->contagemfinal),
            'itens' => static::objeto($anterior->contagemitensfinal),
        ], static::totais($anterior->contagemfinal, $anterior->contagemitensfinal)) : null;
        $abertura = $ret['anterior'] ?? ($ret['inicial']['contado'] !== null ? $ret['inicial'] : null);
        $ret['abertura'] = $abertura
            && round($abertura['moedas'] + $abertura['cedulas'] + $abertura['itensvalor'], 2) == round((float) $this->saldoinicial, 2)
            ? array_intersect_key($abertura, array_flip(['moedas', 'cedulas', 'itensvalor', 'valoritens']))
            : null;
        return $ret;
    }

    // o quadro da especie, no jeito do formulario "Movimento do Caixa" de papel
    // (a tela do periodo e o bordero), linha a linha na ordem do papel: Moedas e
    // Cedulas; por item do caixa, o titulo, "Abertura e fechamento" e a
    // "Movimentacao" (as entradas e saidas lancadas do item, se teve); depois as
    // origens do resumo, com as maquinetas de parceiros sob o titulo
    // "Parceiros", uma linha cada (os borderos e as devolucoes). Entrada = o contado
    // no comeco (a contagem que deu o saldo inicial), saida = o contado no fim.
    // `bloco`: o que a contagem daquela linha abre; `confere`: a contagem
    // inicial do bloco bate com a abertura (null sem contagem inicial);
    // `filtro`: o que a linha filtra na lista (a origem, ou "I:cod"/"M:cod"),
    // com o `rotulo` do filtro. Os totais somam tudo, com o saldo inicial
    // quando a contagem nao o divide (sem `abertura`)
    private function quadro(array $contagem, array $resumo, array $lancamentos, array $itens): array
    {
        $a = $contagem['abertura'];
        $i = $contagem['inicial']['contado'] !== null ? $contagem['inicial'] : null;
        $f = $contagem['final']['contado'] !== null ? $contagem['final'] : null;
        $contada = fn (string $descricao, string $nome, $bloco, callable $v, bool $recuo = false) => [
            'tipo' => 'contagem',
            'chave' => "c{$bloco}{$nome}",
            'descricao' => $descricao,
            'nome' => $nome,
            'bloco' => $bloco,
            'entrada' => $v($a),
            'saida' => $v($f),
            'confere' => $a && $i ? round($v($i) - $v($a), 2) == 0 : null,
            'recuo' => $recuo,
        ];
        $movimento = fn (string $filtro, string $descricao, string $rotulo, bool $recuo, int $quantidade, float $entrada, float $saida) => [
            'tipo' => 'movimento',
            'chave' => "m{$filtro}",
            'descricao' => $descricao,
            'rotulo' => $rotulo,
            'filtro' => $filtro,
            'recuo' => $recuo,
            'quantidade' => $quantidade,
            'entrada' => round($entrada, 2),
            'saida' => round($saida, 2),
        ];
        // as linhas que valem de um tipo (item ou maquineta), por codcaixaitem
        $porItem = fn (string $tipo) => collect($lancamentos)
            ->filter(fn ($l) => $l['tipo'] == $tipo && !$l['cancelado'])
            ->groupBy('codcaixaitem');
        $movimentacao = fn (string $filtro, string $nome, Collection $ls) => $movimento(
            $filtro,
            'Movimentação',
            "Movimentação: {$nome}",
            true,
            $ls->count(),
            $ls->sum(fn ($l) => max($l['valor'], 0)),
            $ls->sum(fn ($l) => max(-$l['valor'], 0))
        );

        $linhas = [
            $contada('Moedas', 'moedas', 'moedas', fn ($c) => $c ? (float) $c['moedas'] : null),
            $contada('Cédulas', 'cédulas', 'cedulas', fn ($c) => $c ? (float) $c['cedulas'] : null),
        ];
        $movItens = $porItem(PortadorMovimento::TIPO_ITEM);
        foreach ($itens as $it) {
            $cod = $it['codcaixaitem'];
            $v = fn ($c) => $c ? (float) (((array) $c['valoritens'])[$cod] ?? 0) : null;
            $doItem = $movItens->get($cod, collect());
            if (!$it['contar'] && $doItem->isEmpty() && !$v($a) && !$v($f)) {
                continue;
            }
            $linhas[] = ['tipo' => 'titulo', 'chave' => "t{$cod}", 'descricao' => $it['item']];
            $linhas[] = $contada('Abertura e fechamento', $it['item'], $it['contar'] ? $cod : null, $v, true);
            if ($doItem->isNotEmpty()) {
                $linhas[] = $movimentacao("I:{$cod}", $it['item'], $doItem);
            }
        }
        $movMaquinetas = $porItem(PortadorMovimento::TIPO_MAQUINETA);
        $nomes = CaixaItem::whereIn('codcaixaitem', $movMaquinetas->keys())->pluck('item', 'codcaixaitem');
        foreach ($resumo as $r) {
            if ($r['origem'] == static::ORIGEM_ITEM) {
                continue;
            }
            if ($r['origem'] != static::ORIGEM_MAQUINETA) {
                $linhas[] = $movimento($r['origem'], $r['descricao'], $r['descricao'], false, $r['quantidade'], $r['entrada'], $r['saida']);
                continue;
            }
            $linhas[] = ['tipo' => 'titulo', 'chave' => 'tM', 'descricao' => 'Parceiros'];
            foreach ($movMaquinetas->sortBy(fn ($ls, $cod) => $nomes[$cod] ?? '') as $cod => $ls) {
                $nome = $nomes[$cod] ?? 'Maquineta';
                $linhas[] = $movimento(
                    "M:{$cod}",
                    $nome,
                    $nome,
                    true,
                    $ls->count(),
                    $ls->sum(fn ($l) => max($l['valor'], 0)),
                    $ls->sum(fn ($l) => max(-$l['valor'], 0))
                );
            }
        }
        $saldo = (float) $this->saldoinicial;
        $soma = fn ($campo) => round(
            ($a ? 0 : max($campo == 'entrada' ? $saldo : -$saldo, 0))
            + array_sum(array_map(fn ($l) => $l[$campo] ?? 0, $linhas)),
            2
        );
        return [
            'linhas' => $linhas,
            'totalentrada' => $soma('entrada'),
            'totalsaida' => $soma('saida'),
        ];
    }

    // moedas, cedulas e itens (preco x quantidade) de uma contagem; `valoritens`:
    // o valor de cada item {codcaixaitem: valor}
    private static function totais(?array $contagem, ?array $itens): array
    {
        [, $moedas, $cedulas] = CaixaService::contagem($contagem ?? []);
        return [
            'moedas' => $moedas,
            'cedulas' => $cedulas,
            'itensvalor' => CaixaItemService::totalContagem($itens),
            'valoritens' => (object) array_map(fn ($ls) => CaixaItemService::totalLinhas($ls), $itens ?? []),
        ];
    }

    // os itens que contam como cedula (a maquineta de parceiro nao se conta)
    // para lancar (todos os ativos) e contar (`contar`: os que estao
    // no portador, de um dia para o outro ate' zerar), cada um com os precos (e
    // descricoes) que ja' passaram: a contagem final do anterior, as deste
    // periodo e as entradas e saidas dele que valem; `saida`: o que tem dele
    // no caixa (saldo inicial + entradas - saidas), o que pode sair
    private function itens(?PortadorPeriodo $anterior): array
    {
        $fontes = [$this->contagemitensinicial, $this->contagemitensfinal];
        if ($anterior) {
            $fontes[] = $anterior->contagemitensfinal;
        }
        $linhas = [];
        foreach ($fontes as $contagem) {
            foreach ($contagem ?? [] as $cod => $ls) {
                $linhas[(int) $cod] = array_merge($linhas[(int) $cod] ?? [], $ls);
            }
        }
        PortadorMovimento::where('codportadorperiodo', $this->codportadorperiodo)
            ->where('tipo', PortadorMovimento::TIPO_ITEM)
            ->where('estado', '<>', PortadorMovimento::ESTADO_CANCELADO)
            ->get(['codcaixaitem', 'itens'])
            ->each(function ($m) use (&$linhas) {
                $linhas[$m->codcaixaitem] = array_merge($linhas[$m->codcaixaitem] ?? [], $m->itens ?? []);
            });
        $itens = CaixaItemService::ativos(CaixaItem::MODO_CEDULA)
            ->concat(CaixaItem::whereIn('codcaixaitem', array_keys($linhas))
                ->where('modo', CaixaItem::MODO_CEDULA)->get())
            ->unique('codcaixaitem')
            ->sortBy('item');
        $disponivel = CaixaItemService::disponivel($this->resource, $anterior);
        return $itens->map(fn (CaixaItem $i) => [
            'codcaixaitem' => $i->codcaixaitem,
            'item' => $i->item,
            'inativo' => $i->inativo,
            'contar' => !empty($linhas[$i->codcaixaitem]),
            'linhas' => array_map(
                fn ($l) => ['preco' => $l['preco'], 'descricao' => $l['descricao']],
                CaixaItemService::linhas(array_map(fn ($l) => array_merge($l, ['quantidade' => 1]), $linhas[$i->codcaixaitem] ?? []))
            ),
            'saida' => $disponivel[$i->codcaixaitem] ?? [],
        ])->values()->all();
    }

    // {cedula: quantidade} como objeto: o resource reindexa array de chave
    // numerica ({"50": 1} viraria [1])
    private static function objeto(?array $contagem): ?object
    {
        return $contagem === null ? null : (object) $contagem;
    }

    // as linhas do periodo todas, na ordem, com o saldo corrente (a especie)
    private function lancamentos(): array
    {
        $movimentos = PortadorMovimento::where('codportadorperiodo', $this->codportadorperiodo)
            ->orderBy('transacao')
            ->orderBy('codportadormovimento')
            ->get();
        $saldo = (float) $this->saldoinicial;
        $saldos = [];
        foreach ($movimentos as $m) {
            if ($m->valendo()) {
                $saldo = round($saldo + (float) $m->valor, 2);
                $saldos[$m->codportadormovimento] = $saldo;
            }
        }
        return static::linhas($this->resource, $movimentos, $saldos);
    }

    // uma pagina da lista, a linha mais nova primeiro (TASK-390). `origem`
    // filtra como o resumo e o quadro (V, T, I, M, X, J; "I:cod"/"M:cod": o
    // item ou a maquineta); sem `cancelados`, so' as que valem. O saldo
    // corrente e' o do periodo inteiro, antes do filtro. A linha a mais diz se
    // tem outra pagina (`temMais`)
    public static function pagina(PortadorPeriodo $periodo, ?string $origem, bool $cancelados, int $deslocamento, int $limite): array
    {
        $where = [];
        $params = ['codportadorperiodo' => $periodo->codportadorperiodo];
        if ($origem) {
            [$o, $cod] = array_pad(explode(':', $origem, 2), 2, null);
            $where[] = 'x.origem = :origem';
            $params['origem'] = $o;
            if ($cod !== null) {
                $where[] = 'x.codcaixaitem = :codcaixaitem';
                $params['codcaixaitem'] = (int) $cod;
            }
        }
        if (!$cancelados) {
            $where[] = 'x.valendo';
        }
        $where = empty($where) ? 'true' : implode(' and ', $where);
        $params['limite'] = $limite + 1;
        $params['deslocamento'] = $deslocamento;
        $linhas = collect(DB::select('
            select x.codportadormovimento, x.valendo, x.saldo
            from (
                select m.codportadormovimento, m.transacao, m.codcaixaitem,
                    ' . static::SQL_ORIGEM . ' as origem,
                    ' . static::SQL_VALENDO . ' as valendo,
                    p.saldoinicial + sum(case when ' . static::SQL_VALENDO . ' then m.valor else 0 end)
                        over (order by m.transacao, m.codportadormovimento) as saldo
                from tblportadormovimento m
                join tblportadorperiodo p on (p.codportadorperiodo = m.codportadorperiodo)
                left join tblpagamento pg on (pg.codpagamento = m.codpagamento)
                where m.codportadorperiodo = :codportadorperiodo
            ) x
            where ' . $where . '
            order by x.transacao desc, x.codportadormovimento desc
            limit :limite offset :deslocamento
        ', $params));
        $temMais = $linhas->count() > $limite;
        $linhas = $linhas->take($limite);
        $saldos = $linhas->filter(fn ($l) => $l->valendo)
            ->mapWithKeys(fn ($l) => [$l->codportadormovimento => round((float) $l->saldo, 2)])
            ->all();
        $ordem = $linhas->pluck('codportadormovimento')->flip();
        $movimentos = PortadorMovimento::whereIn('codportadormovimento', $ordem->keys())
            ->get()
            ->sortBy(fn ($m) => $ordem[$m->codportadormovimento])
            ->values();
        return [
            'data' => static::linhas($periodo, $movimentos, $saldos),
            'temMais' => $temMais,
        ];
    }

    // as linhas como extrato: o fato, a origem em texto, o detalhe, o valor e
    // o saldo corrente (`saldos`: o de cada linha que vale). No caixa do PDV
    // (a gaveta dele, livre), as acoes da linha sao so' as do caixa: cancelar
    // a transferencia a confirmar e o bordero da maquineta e anexar a foto
    private static function linhas(PortadorPeriodo $periodo, EloquentCollection $linhas, array $saldos): array
    {
        $linhas->load([
            'Pagamento' => fn ($q) => $q->with(PagamentoListaService::RELACOES),
            'Par.Portador:codportador,portador,tipo',
            'CaixaItem:codcaixaitem,item',
            'UsuarioCriacao:codusuario,usuario',
            'UsuarioCancelamento:codusuario,usuario',
        ]);
        $portador = $periodo->Portador;
        $mutavel = !$periodo->fechado();
        $pdv = PortadorAutorizador::livre() == $portador->codportador;
        $operador = !$pdv && PortadorAutorizador::pode($portador->codportador, PortadorUsuario::PAPEL_OPERADOR);
        // alterar a data (TASK-204): o gestor de cada portador da linha; no
        // PDV, so' o que e' so' da gaveta dele
        $livre = PortadorAutorizador::livre() ?? 0;
        $alteradas = LancamentoDataService::alteracoesMovimento(
            $linhas->where('tipo', '<>', PortadorMovimento::TIPO_PAGAMENTO)->pluck('codportadormovimento')->all()
        );
        $alteradosPag = LancamentoDataService::alteracoesPagamento($linhas->pluck('codpagamento')->filter()->all());
        return $linhas->map(function (PortadorMovimento $l) use ($saldos, $portador, $mutavel, $operador, $pdv, $livre, $alteradas, $alteradosPag) {
            $l->setRelation('Portador', $portador);
            $valendo = $l->valendo();
            $ret = [
                'codportadormovimento' => $l->codportadormovimento,
                'tipo' => $l->tipo,
                'codpagamento' => $l->codpagamento,
                'valor' => (float) $l->valor,
                // a hora de Cuiaba sem fuso (como o "era..."): a tela mostra e
                // devolve a mesma hora, em qualquer aparelho
                'transacao' => optional($l->transacao)->format('Y-m-d\TH:i:s'),
                'cancelado' => !$valendo,
                'saldo' => $valendo ? ($saldos[$l->codportadormovimento] ?? null) : null,
                'estado' => $l->estado,
                'observacoes' => $l->observacoes,
                'justificativa' => $l->justificativa,
                'usuariocriacao' => $l->usuariocriacao,
                'usuariocancelamento' => optional($l->UsuarioCancelamento)->usuario,
                'contraparte' => null,
                'podeConfirmar' => false,
                'podeCancelar' => false,
                'podeAlterarData' => $valendo && $mutavel && LancamentoDataService::podeMovimento($l, $livre),
                // a ultima data alterada: {de, usuario, justificativa}
                'dataAlterada' => $l->tipo == PortadorMovimento::TIPO_PAGAMENTO
                    ? ($alteradosPag[$l->codpagamento] ?? null)
                    : ($alteradas[$l->codportadormovimento] ?? null),
            ];
            switch ($l->tipo) {
                case PortadorMovimento::TIPO_AJUSTE:
                    return array_merge($ret, [
                        'origem' => static::ORIGEM_AJUSTE,
                        'texto' => 'Ajuste',
                        'detalhe' => $l->observacoes,
                        'podeCancelar' => $valendo && $mutavel && $operador,
                    ]);
                case PortadorMovimento::TIPO_ITEM:
                    return array_merge($ret, [
                        'origem' => static::ORIGEM_ITEM,
                        'texto' => ($l->valor < 0 ? 'Saída: ' : 'Entrada: ') . optional($l->CaixaItem)->item,
                        'detalhe' => static::detalheItem($l),
                        'codcaixaitem' => $l->codcaixaitem,
                        'itens' => $l->itens,
                        'podeCancelar' => $valendo && $mutavel && $operador,
                    ]);
                case PortadorMovimento::TIPO_MAQUINETA:
                    $fotos = PortadorLancamentoService::fotos($l->codportadormovimento);
                    return array_merge($ret, [
                        'origem' => static::ORIGEM_MAQUINETA,
                        'texto' => ($l->valor < 0 ? 'Devolução: ' : 'Borderô: ') . optional($l->CaixaItem)->item,
                        'detalhe' => $l->observacoes,
                        'codcaixaitem' => $l->codcaixaitem,
                        'fotos' => $fotos,
                        'semBordero' => $valendo && empty($fotos),
                        'podeAnexar' => $valendo && ($operador || $pdv),
                        'podeCancelar' => $valendo && $mutavel && ($operador || $pdv),
                    ]);
                case PortadorMovimento::TIPO_TRANSFERENCIA:
                    return array_merge($ret, [
                        'origem' => static::ORIGEM_TRANSFERENCIA,
                        'texto' => static::textoTransferencia($l),
                        'detalhe' => $l->observacoes,
                        'contraparte' => $l->Par ? [
                            'codportador' => $l->Par->codportador,
                            'portador' => optional($l->Par->Portador)->portador,
                            'codportadorperiodo' => $l->Par->codportadorperiodo,
                        ] : null,
                        'podeConfirmar' => !$pdv && PortadorLancamentoService::podeConfirmar($l),
                        'podeCancelar' => $valendo && $mutavel && ($pdv
                            ? PortadorLancamentoService::cancelaNoPdv($l)
                            : PortadorLancamentoService::podeCancelar($l)),
                    ]);
            }
            $pag = $l->Pagamento;
            $origem = PagamentoListaService::origem($pag);
            return array_merge($ret, [
                'origem' => $origem,
                'estado' => $pag->estado,
                // a linha leva ao negocio; sem ele, ao pagamento
                'codnegocio' => $pag->codnegocio,
                'texto' => static::texto($pag, $origem),
                'detalhe' => PagamentoService::descricao($pag),
                'documento' => PagamentoListaResource::documento($pag, $origem),
                // venda com o pagamento noutro dia: a data do negocio (a da NFC-e)
                'dataVenda' => $pag->Negocio && $pag->Negocio->lancamento
                    && $pag->transacao && $pag->Negocio->lancamento->format('Y-m-d') != $pag->transacao->format('Y-m-d')
                    ? $pag->Negocio->lancamento : null,
                // conferido: so' reabrindo a conferencia
                'podeAlterarData' => $valendo && $mutavel && empty($pag->conferencia)
                    && LancamentoDataService::podeMovimento($l, $livre),
                // o pagamento se cancela no detalhe dele, nao no periodo
                'podeCancelar' => false,
            ]);
        })->all();
    }

    // "10 × 10,00 Claro pré · 5 × 20,00 · observacao"
    public static function detalheItem(PortadorMovimento $l): string
    {
        $partes = static::partesLinhas($l->itens ?? []);
        if ($l->observacoes) {
            $partes[] = $l->observacoes;
        }
        return implode(' · ', $partes);
    }

    // "10 × 10,00 Claro pré · 5 × 20,00"
    public static function textoLinhas(array $linhas): string
    {
        return implode(' · ', static::partesLinhas($linhas));
    }

    private static function partesLinhas(array $linhas): array
    {
        return array_map(
            fn ($i) => trim($i['quantidade'] . ' × ' . formataNumero($i['preco']) . ' ' . ($i['descricao'] ?? '')),
            $linhas
        );
    }

    // "Sangria → Cofre Centro", "Reforço ← Cofre", "Depósito → BB",
    // "Transferência ← Caixa Atacado"
    public static function textoTransferencia(PortadorMovimento $l): string
    {
        $saida = $l->valor < 0;
        $outro = optional($l->Par)->Portador;
        $origem = $saida ? $l->Portador : $outro;
        $destino = $saida ? $outro : $l->Portador;
        if ($origem && $destino && $origem->tipo == Portador::TIPO_ESPECIE && $destino->tipo == Portador::TIPO_BANCO) {
            $tipo = 'Depósito';
        } elseif ($origem && $origem->ehGaveta()) {
            $tipo = 'Sangria';
        } elseif ($destino && $destino->ehGaveta()) {
            $tipo = 'Reforço';
        } else {
            $tipo = 'Transferência';
        }
        $nome = optional($outro)->portador;
        return $saida ? "{$tipo} → {$nome}" : "{$tipo} ← {$nome}";
    }

    // "Venda 123456 · João", "Baixa de 3 titulos · José"
    public static function texto(Pagamento $pag, string $origem): string
    {
        $pessoa = optional(PagamentoListaService::pessoa($pag))->fantasia;
        $comPessoa = fn ($t) => $pessoa ? "{$t} · {$pessoa}" : $t;
        if ($origem == PagamentoListaService::ORIGEM_VENDA) {
            return $comPessoa('Venda ' . formataCodigo($pag->codnegocio));
        }
        $numeros = collect($pag->MovimentoTituloS)
            ->filter(fn ($m) => !$m->ehEstorno())
            ->map(fn ($m) => optional($m->Titulo)->numero)
            ->filter()->unique()->values();
        if ($numeros->isEmpty()) {
            return $comPessoa(!empty($pag->codperiodocolaboradoracerto) ? 'Acerto RH' : 'Títulos');
        }
        return $comPessoa($numeros->count() == 1
            ? 'Título ' . $numeros->first()
            : 'Baixa de ' . $numeros->count() . ' títulos');
    }

    // entradas e saidas das linhas que valem, por origem, do periodo inteiro
    private static function resumo(int $codportadorperiodo): array
    {
        $totais = collect(DB::select('
            select ' . static::SQL_ORIGEM . ' as origem,
                sum(greatest(m.valor, 0)) as entrada,
                sum(greatest(-m.valor, 0)) as saida,
                count(*) as quantidade
            from tblportadormovimento m
            left join tblpagamento pg on (pg.codpagamento = m.codpagamento)
            where m.codportadorperiodo = :codportadorperiodo
            and ' . static::SQL_VALENDO . '
            group by 1
        ', ['codportadorperiodo' => $codportadorperiodo]))->keyBy('origem');
        $ret = [];
        foreach (static::RESUMO as $origem => $descricao) {
            $t = $totais->get($origem);
            if (!$t) {
                continue;
            }
            $ret[] = [
                'origem' => $origem,
                'descricao' => $descricao,
                'entrada' => round((float) $t->entrada, 2),
                'saida' => round((float) $t->saida, 2),
                'quantidade' => (int) $t->quantidade,
            ];
        }
        return $ret;
    }
}
