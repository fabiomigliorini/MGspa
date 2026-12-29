<?php

namespace Mg\Portador;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Conferencia\ConferenciaService;
use Mg\Pagamento\PagamentoListaService;
use Mg\Pagamento\PagamentoService;

/**
 * Conciliacao bancaria (TASK-301): casar as linhas do extrato do banco
 * (tblextratobancario) com as do razao do portador (tblportadormovimento).
 *
 * - Casamento = um registro em tblconciliacao; N linhas do extrato e M do
 *   razao apontam para ele. So' casa com a soma dos dois lados igual.
 * - Automatico: mesmo valor e mesma data, e um so' daquele valor naquele dia
 *   dos dois lados. Tem botao proprio e roda tambem a cada importacao do OFX
 *   (a pedido do Fabio).
 * - Diferenca: o lancamento que fecha a soma (ajuste ou transferencia com o
 *   investimento) nasce ja' no casamento.
 * - Ignorar: a linha do extrato que nao se casa (credito de cartao), marcada
 *   pelo usuario.
 * - Desfazer: o casamento inteiro. Linha do razao que deixa de valer
 *   (pagamento cancelado, trocado) desfaz o casamento sozinha (a pedido do
 *   Fabio).
 * - So' do inicio do razao (mg.conferencia_inicio) em diante: antes nao tem
 *   com o que casar.
 */
class ConciliacaoService
{
    const TIPO_AJUSTE = 'ajuste';
    const TIPO_TRANSFERENCIA = 'transferencia';

    // tarifa, taxa e rendimento sairam (TASK-363, 26/12/2026): nao sao
    // pagamento; voltam a ser pensados quando a conciliacao for retomada
    const TIPOS_DIFERENCA = [
        self::TIPO_AJUSTE => null,
        self::TIPO_TRANSFERENCIA => null,
    ];

    public static function inicio(): Carbon
    {
        return ConferenciaService::inicio();
    }

    private static function travar(Portador $portador): void
    {
        Portador::where('codportador', $portador->codportador)->lockForUpdate()->first();
    }

    private static function codigos(array $cods): array
    {
        return array_values(array_unique(array_map('intval', $cods)));
    }

    // ==== casar ====

    // as linhas pendentes do portador, travadas; recusa a que nao serve
    private static function carregar(Portador $portador, array $codextratos, array $codmovimentos): array
    {
        $codextratos = static::codigos($codextratos);
        $codmovimentos = static::codigos($codmovimentos);
        if (empty($codextratos) && empty($codmovimentos)) {
            abort(422, 'Marque as linhas do extrato e do razão.');
        }
        $inicio = static::inicio();
        $extratos = ExtratoBancario::whereIn('codextratobancario', $codextratos)
            ->orderBy('codextratobancario')->lockForUpdate()->get();
        if ($extratos->count() != count($codextratos)) {
            abort(422, 'Linha do extrato não encontrada: recarregue a tela.');
        }
        foreach ($extratos as $e) {
            $dia = $e->transacao->format('d/m/Y');
            if ($e->codportador != $portador->codportador) {
                abort(422, "A linha do extrato de {$dia} é de outro portador.");
            }
            if ($e->codconciliacao) {
                abort(422, "A linha do extrato de {$dia} (" . formataNumero($e->valor) . ') já está conciliada: recarregue a tela.');
            }
            if ($e->ignorado) {
                abort(422, "A linha do extrato de {$dia} (" . formataNumero($e->valor) . ') está ignorada: desmarque antes.');
            }
            if ($e->transacao->lt($inicio)) {
                abort(422, "A linha do extrato de {$dia} é anterior ao início do razão (" . $inicio->format('d/m/Y') . ').');
            }
        }
        $movimentos = PortadorMovimento::whereIn('codportadormovimento', $codmovimentos)
            ->orderBy('codportadormovimento')->lockForUpdate()->get();
        if ($movimentos->count() != count($codmovimentos)) {
            abort(422, 'Lançamento do razão não encontrado: recarregue a tela.');
        }
        foreach ($movimentos as $m) {
            $dia = $m->transacao->format('d/m/Y');
            if ($m->codportador != $portador->codportador) {
                abort(422, "O lançamento de {$dia} é de outro portador.");
            }
            if (!$m->valendo()) {
                abort(422, "O lançamento de {$dia} (" . formataNumero($m->valor) . ') foi cancelado ou trocado: recarregue a tela.');
            }
            if ($m->codconciliacao) {
                abort(422, "O lançamento de {$dia} (" . formataNumero($m->valor) . ') já está conciliado: recarregue a tela.');
            }
        }
        return [$extratos, $movimentos];
    }

    private static function soma(Collection $linhas): float
    {
        return round($linhas->sum(fn ($l) => (float) $l->valor), 2);
    }

    private static function gravar(Portador $portador, Collection $extratos, Collection $movimentos): Conciliacao
    {
        $somaExtrato = static::soma($extratos);
        $somaRazao = static::soma($movimentos);
        if (abs($somaExtrato - $somaRazao) >= 0.005) {
            abort(422, 'A soma do extrato (' . formataNumero($somaExtrato) . ') não bate com a do razão ('
                . formataNumero($somaRazao) . '): diferença de ' . formataNumero(round($somaExtrato - $somaRazao, 2)) . '.');
        }
        $conciliacao = Conciliacao::create([
            'codportador' => $portador->codportador,
        ]);
        // pela query, sem os eventos do model (o do razao desfaz casamento)
        if ($extratos->isNotEmpty()) {
            ExtratoBancario::whereIn('codextratobancario', $extratos->pluck('codextratobancario'))
                ->update(['codconciliacao' => $conciliacao->codconciliacao]);
        }
        if ($movimentos->isNotEmpty()) {
            PortadorMovimento::whereIn('codportadormovimento', $movimentos->pluck('codportadormovimento'))
                ->update(['codconciliacao' => $conciliacao->codconciliacao]);
        }
        return $conciliacao;
    }

    public static function casar(Portador $portador, array $codextratos, array $codmovimentos): Conciliacao
    {
        static::travar($portador);
        [$extratos, $movimentos] = static::carregar($portador, $codextratos, $codmovimentos);
        return static::gravar($portador, $extratos, $movimentos);
    }

    // mesmo valor e mesma data, e um so' daquele valor naquele dia dos dois
    // lados; devolve quantos casou
    public static function automatico(Portador $portador): int
    {
        static::travar($portador);
        $pares = DB::select("
            with e as (
                select transacao::date as dia, valor, min(codextratobancario) as cod, count(*) as n
                  from tblextratobancario
                 where codportador = :p1
                   and codconciliacao is null
                   and ignorado is null
                   and transacao >= :inicio1
                   and valor <> 0
                 group by 1, 2
            ), m as (
                select transacao::date as dia, valor, min(codportadormovimento) as cod, count(*) as n
                  from tblportadormovimento
                 where codportador = :p2
                   and codconciliacao is null
                   and inativo is null
                   and coalesce(estado, 'E') <> 'C'
                   and transacao >= :inicio2
                   and valor <> 0
                 group by 1, 2
            )
            select e.cod as codextratobancario, m.cod as codportadormovimento
              from e
              join m on m.dia = e.dia and m.valor = e.valor
             where e.n = 1 and m.n = 1
             order by e.dia, e.cod
        ", [
            'p1' => $portador->codportador,
            'p2' => $portador->codportador,
            'inicio1' => static::inicio()->format('Y-m-d H:i:s'),
            'inicio2' => static::inicio()->format('Y-m-d H:i:s'),
        ]);
        foreach ($pares as $par) {
            [$extratos, $movimentos] = static::carregar($portador, [$par->codextratobancario], [$par->codportadormovimento]);
            static::gravar($portador, $extratos, $movimentos);
        }
        return count($pares);
    }

    // ==== diferenca ====

    // o lancamento que fecha a soma nasce no casamento: ajuste ou
    // transferencia com outro portador (o investimento)
    public static function diferenca(Portador $portador, array $codextratos, array $codmovimentos, string $tipo, ?int $codportadoroutro = null, ?string $observacoes = null): Conciliacao
    {
        if (!array_key_exists($tipo, static::TIPOS_DIFERENCA)) {
            abort(422, 'Tipo de lançamento inválido.');
        }
        static::travar($portador);
        [$extratos, $movimentos] = static::carregar($portador, $codextratos, $codmovimentos);
        $diferenca = round(static::soma($extratos) - static::soma($movimentos), 2);
        if (abs($diferenca) < 0.005) {
            abort(422, 'Não há diferença: concilie direto.');
        }
        // a data da linha mais nova marcada
        $datas = $extratos->isNotEmpty() ? $extratos->pluck('transacao') : $movimentos->pluck('transacao');
        $transacao = $datas->max()->copy();
        $observacoes = trim($observacoes ?? '');
        $observacoes = $observacoes === '' ? null : $observacoes;
        $mov = null;
        switch ($tipo) {
            case static::TIPO_AJUSTE:
                if ($observacoes === null) {
                    abort(422, 'Diga o motivo do ajuste na observação.');
                }
                $mov = PortadorLancamentoService::ajustar(
                    PortadorPeriodoService::doMomento($portador, $transacao),
                    $diferenca,
                    $observacoes,
                    $transacao
                );
                break;
            case static::TIPO_TRANSFERENCIA:
                $outro = Portador::find($codportadoroutro);
                if (!$outro) {
                    abort(422, 'Escolha o portador da transferência.');
                }
                // saiu da conta: vai para o outro; entrou: veio dele
                $saida = $diferenca < 0
                    ? PortadorLancamentoService::transferir($portador, $outro, abs($diferenca), $observacoes, $transacao)
                    : PortadorLancamentoService::transferir($outro, $portador, $diferenca, $observacoes, $transacao);
                $mov = $saida->codportador == $portador->codportador ? $saida : $saida->Par()->first();
                break;
        }
        if (!$mov) {
            abort(500, 'O lançamento da diferença não entrou no razão.');
        }
        $movimentos->push($mov->fresh());
        return static::gravar($portador, $extratos, $movimentos, false);
    }

    // ==== desfazer ====

    public static function desfazer(Conciliacao $conciliacao): void
    {
        ExtratoBancario::where('codconciliacao', $conciliacao->codconciliacao)->update(['codconciliacao' => null]);
        PortadorMovimento::where('codconciliacao', $conciliacao->codconciliacao)->update(['codconciliacao' => null]);
        $conciliacao->delete();
    }

    public static function desfazerPorCodigo(?int $codconciliacao): void
    {
        if ($codconciliacao && ($c = Conciliacao::find($codconciliacao))) {
            static::desfazer($c);
        }
    }

    // a linha do razao deixou de valer ou mudou de valor: o casamento se
    // desfaz (evento do PortadorMovimento)
    public static function movimentoAlterado(PortadorMovimento $mov): void
    {
        if (!$mov->codconciliacao) {
            return;
        }
        if (!$mov->valendo() || $mov->wasChanged('valor') || $mov->wasChanged('codportador')) {
            static::desfazerPorCodigo($mov->codconciliacao);
        }
    }

    // ==== ignorar ====

    public static function ignorar(Portador $portador, array $codextratos, bool $ignorar): int
    {
        $codextratos = static::codigos($codextratos);
        if (empty($codextratos)) {
            abort(422, 'Marque as linhas do extrato.');
        }
        static::travar($portador);
        $extratos = ExtratoBancario::whereIn('codextratobancario', $codextratos)->lockForUpdate()->get();
        if ($extratos->count() != count($codextratos)) {
            abort(422, 'Linha do extrato não encontrada: recarregue a tela.');
        }
        foreach ($extratos as $e) {
            if ($e->codportador != $portador->codportador) {
                abort(422, 'A linha do extrato de ' . $e->transacao->format('d/m/Y') . ' é de outro portador.');
            }
            if ($ignorar && $e->codconciliacao) {
                abort(422, 'A linha do extrato de ' . $e->transacao->format('d/m/Y') . ' (' . formataNumero($e->valor) . ') já está conciliada.');
            }
        }
        return ExtratoBancario::whereIn('codextratobancario', $codextratos)->update([
            'ignorado' => $ignorar ? Carbon::now() : null,
            'codusuarioignorado' => $ignorar ? (Auth::user()->codusuario ?? null) : null,
            'alteracao' => Carbon::now(),
            'codusuarioalteracao' => Auth::user()->codusuario ?? null,
        ]);
    }

    // ==== saldo informado pelo banco (investimento) ====

    // o saldo que o app do banco mostra no dia, digitado; null apaga. Fica
    // em tblportadorsaldo.saldobancario, como o do OFX na conta corrente
    public static function informarSaldo(Portador $portador, Carbon $dia, ?float $saldo): void
    {
        if ($portador->ehCaixa()) {
            abort(422, 'Em espécie o saldo se conta no período.');
        }
        $registro = PortadorSaldo::firstOrNew([
            'codportador' => $portador->codportador,
            'dia' => $dia->format('Y-m-d'),
        ]);
        if ($saldo === null) {
            if ($registro->exists) {
                $registro->delete();
            }
            return;
        }
        $registro->saldobancario = round($saldo, 2);
        $registro->save();
    }

    // o saldo do razao no fim do dia (sem criar periodo)
    public static function saldoRazao(Portador $portador, Carbon $dia): ?float
    {
        $ate = $dia->copy()->endOfDay()->startOfSecond();
        $periodo = PortadorPeriodo::where('codportador', $portador->codportador)
            ->where('inicio', '<=', $ate)
            ->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>=', $ate))
            ->orderBy('inicio', 'desc')
            ->first();
        if (!$periodo) {
            return null;
        }
        return round((float) $periodo->saldoinicial + PortadorPeriodoService::movimento($periodo, $ate), 2);
    }

    // ==== tela ====

    // a tela de `de` a `ate`. As linhas sao as da janela de `desde` a `ate`
    // (sem `desde`, o periodo inteiro; com `limite`, os dias mais novos ate'
    // juntar as linhas: o portador banco carrega de 100 em 100, TASK-390); o
    // resumo e' do periodo inteiro. `temMais`: ha' dias antes da janela
    public static function tela(Portador $portador, Carbon $de, Carbon $ate, ?Carbon $desde = null, ?int $limite = null): array
    {
        $de = $de->copy()->startOfDay();
        $ate = $ate->copy()->endOfDay()->startOfSecond();
        $inicio = static::inicio();
        if ($limite) {
            $desde = static::desde($portador, $de, $ate, $limite);
        }
        $desde = $desde ? $desde->copy()->startOfDay()->max($de) : $de;

        $extratos = ExtratoBancario::where('codportador', $portador->codportador)
            ->whereBetween('transacao', [$desde, $ate])
            ->with('UsuarioIgnorado:codusuario,usuario')
            ->orderBy('transacao')->orderBy('codextratobancario')
            ->get();
        $movimentos = PortadorMovimento::where('codportador', $portador->codportador)
            ->whereBetween('transacao', [$desde, $ate])
            ->whereNull('inativo')
            ->whereRaw("coalesce(estado, 'E') <> 'C'")
            ->orderBy('transacao')->orderBy('codportadormovimento')
            ->get();
        // o resto dos casamentos que tocam o periodo
        $cods = $extratos->pluck('codconciliacao')->merge($movimentos->pluck('codconciliacao'))->filter()->unique()->values();
        if ($cods->isNotEmpty()) {
            $extratos = $extratos->merge(
                ExtratoBancario::whereIn('codconciliacao', $cods)
                    ->whereNotIn('codextratobancario', $extratos->pluck('codextratobancario'))
                    ->get()
            );
            $movimentos = $movimentos->merge(
                PortadorMovimento::whereIn('codconciliacao', $cods)
                    ->whereNotIn('codportadormovimento', $movimentos->pluck('codportadormovimento'))
                    ->get()
            );
        }
        $movimentos->load([
            'Pagamento' => fn ($q) => $q->with(PagamentoListaService::RELACOES),
            'Par.Portador:codportador,portador,tipo',
        ]);
        $conciliacoes = Conciliacao::whereIn('codconciliacao', $cods)
            ->with('UsuarioCriacao:codusuario,usuario')
            ->get();

        $linhasExtrato = $extratos->map(fn (ExtratoBancario $e) => [
            'codextratobancario' => $e->codextratobancario,
            'transacao' => $e->transacao->format('Y-m-d'),
            'movimento' => optional($e->movimento)->format('Y-m-d H:i:s'),
            'valor' => (float) $e->valor,
            'numero' => $e->numero,
            'historico' => $e->textodescricaohistorico,
            'observacoes' => $e->observacoes,
            'cpfcnpj' => $e->numerocpfcnpjcontrapartida,
            'codconciliacao' => $e->codconciliacao,
            'ignorado' => optional($e->ignorado)->format('Y-m-d H:i:s'),
            'usuarioignorado' => optional($e->UsuarioIgnorado)->usuario,
            'antes' => $e->transacao->lt($inicio),
            'fora' => $e->transacao->lt($desde) || $e->transacao->gt($ate),
        ])->values();

        $linhasRazao = $movimentos->map(function (PortadorMovimento $m) use ($portador, $desde, $ate) {
            $m->setRelation('Portador', $portador);
            return [
                'codportadormovimento' => $m->codportadormovimento,
                'codportadorperiodo' => $m->codportadorperiodo,
                'tipo' => $m->tipo,
                'codpagamento' => $m->codpagamento,
                'transacao' => $m->transacao->format('Y-m-d H:i:s'),
                'valor' => (float) $m->valor,
                'texto' => static::texto($m),
                'detalhe' => static::detalhe($m),
                'estado' => $m->estado,
                'codconciliacao' => $m->codconciliacao,
                'fora' => $m->transacao->lt($desde) || $m->transacao->gt($ate),
            ];
        })->values();

        $ret = [
            'portador' => static::portador($portador),
            'inicio' => $inicio->format('Y-m-d'),
            'de' => $de->format('Y-m-d'),
            'ate' => $ate->format('Y-m-d'),
            'desde' => $desde->format('Y-m-d'),
            'temMais' => $desde->gt($de),
            'extratos' => $linhasExtrato,
            'movimentos' => $linhasRazao,
            'conciliacoes' => $conciliacoes->map(fn (Conciliacao $c) => [
                'codconciliacao' => $c->codconciliacao,
                'criacao' => $c->criacao->format('Y-m-d H:i:s'),
                'usuariocriacao' => optional($c->UsuarioCriacao)->usuario,
            ])->values(),
            'resumo' => static::resumo($portador, $de, $ate, $inicio),
            'saldos' => static::saldos($portador, $desde, $ate),
            // de onde parte a coluna Saldo de cada lado: o do fim do dia anterior a' janela
            'saldoInicial' => static::saldoInicial($portador, $desde),
        ];
        return $ret;
    }

    // o comeco da janela: os dias mais novos ate' juntar `limite` linhas (as
    // do extrato e as do razao que valem), sem passar de `de`
    private static function desde(Portador $portador, Carbon $de, Carbon $ate, int $limite): Carbon
    {
        $dias = DB::select("
            select x.dia, sum(x.n) as n
            from (
                select e.transacao::date as dia, count(*) as n
                from tblextratobancario e
                where e.codportador = :codportador_e
                and e.transacao between :de_e and :ate_e
                group by 1
                union all
                select m.transacao::date, count(*)
                from tblportadormovimento m
                where m.codportador = :codportador_m
                and m.transacao between :de_m and :ate_m
                and m.inativo is null
                and coalesce(m.estado, 'E') <> 'C'
                group by 1
            ) x
            group by x.dia
            order by x.dia desc
        ", [
            'codportador_e' => $portador->codportador,
            'de_e' => $de,
            'ate_e' => $ate,
            'codportador_m' => $portador->codportador,
            'de_m' => $de,
            'ate_m' => $ate,
        ]);
        $soma = 0;
        foreach ($dias as $d) {
            $soma += (int) $d->n;
            if ($soma >= $limite) {
                return Carbon::parse($d->dia)->max($de);
            }
        }
        return $de;
    }

    // o que casou e o que falta no periodo inteiro (de a ate): as linhas do
    // extrato (sem as ignoradas e as de antes do inicio da conciliacao) e as
    // do razao que valem
    private static function resumo(Portador $portador, Carbon $de, Carbon $ate, Carbon $inicio): array
    {
        $extrato = DB::selectOne('
            select
                count(*) filter (where e.ignorado is null and e.transacao >= :inicio_t) as total,
                count(*) filter (where e.ignorado is null and e.transacao >= :inicio_c and e.codconciliacao is not null) as conciliado,
                count(*) filter (where e.ignorado is null and e.transacao >= :inicio_p and e.codconciliacao is null) as pendente,
                coalesce(sum(e.valor) filter (where e.ignorado is null and e.transacao >= :inicio_v and e.codconciliacao is null), 0) as pendentevalor,
                count(*) filter (where e.ignorado is not null) as ignoradas,
                count(*) filter (where e.transacao < :inicio_a) as antes
            from tblextratobancario e
            where e.codportador = :codportador
            and e.transacao between :de and :ate
        ', [
            'inicio_t' => $inicio,
            'inicio_c' => $inicio,
            'inicio_p' => $inicio,
            'inicio_v' => $inicio,
            'inicio_a' => $inicio,
            'codportador' => $portador->codportador,
            'de' => $de,
            'ate' => $ate,
        ]);
        $razao = DB::selectOne("
            select
                count(*) filter (where m.codconciliacao is null) as pendente,
                coalesce(sum(m.valor) filter (where m.codconciliacao is null), 0) as pendentevalor
            from tblportadormovimento m
            where m.codportador = :codportador
            and m.transacao between :de and :ate
            and m.inativo is null
            and coalesce(m.estado, 'E') <> 'C'
        ", ['codportador' => $portador->codportador, 'de' => $de, 'ate' => $ate]);
        $conciliacoes = DB::selectOne("
            select count(distinct x.codconciliacao) as n
            from (
                select e.codconciliacao
                from tblextratobancario e
                where e.codportador = :codportador_e
                and e.transacao between :de_e and :ate_e
                and e.codconciliacao is not null
                union all
                select m.codconciliacao
                from tblportadormovimento m
                where m.codportador = :codportador_m
                and m.transacao between :de_m and :ate_m
                and m.codconciliacao is not null
                and m.inativo is null
                and coalesce(m.estado, 'E') <> 'C'
            ) x
        ", [
            'codportador_e' => $portador->codportador,
            'de_e' => $de,
            'ate_e' => $ate,
            'codportador_m' => $portador->codportador,
            'de_m' => $de,
            'ate_m' => $ate,
        ]);
        return [
            'extratoTotal' => (int) $extrato->total,
            'extratoConciliado' => (int) $extrato->conciliado,
            'extratoPendente' => (int) $extrato->pendente,
            'extratoPendenteValor' => round((float) $extrato->pendentevalor, 2),
            'razaoPendente' => (int) $razao->pendente,
            'razaoPendenteValor' => round((float) $razao->pendentevalor, 2),
            'conciliacoes' => (int) $conciliacoes->n,
            'ignoradas' => (int) $extrato->ignoradas,
            'antes' => (int) $extrato->antes,
        ];
    }

    private static function saldoInicial(Portador $portador, Carbon $de): array
    {
        $vespera = $de->copy()->subDay();
        $banco = PortadorSaldo::where('codportador', $portador->codportador)
            ->where('dia', '<=', $vespera->format('Y-m-d'))
            ->whereNotNull('saldobancario')
            ->orderBy('dia', 'desc')
            ->value('saldobancario');
        return [
            'razao' => static::saldoRazao($portador, $vespera) ?? 0.0,
            'banco' => $banco === null ? 0.0 : (float) $banco,
        ];
    }

    // o que falta conciliar entre de e ate: as linhas do extrato (nem
    // conciliadas, nem ignoradas, nem antes do inicio) e as do razao
    public static function pendentes(Portador $portador, Carbon $de, Carbon $ate): int
    {
        $de = $de->copy()->max(static::inicio());
        if ($de->gt($ate)) {
            return 0;
        }
        $extrato = ExtratoBancario::where('codportador', $portador->codportador)
            ->whereBetween('transacao', [$de->copy()->startOfDay(), $ate])
            ->whereNull('codconciliacao')
            ->whereNull('ignorado')
            ->count();
        $razao = PortadorMovimento::where('codportador', $portador->codportador)
            ->whereBetween('transacao', [$de, $ate])
            ->whereNull('codconciliacao')
            ->whereNull('inativo')
            ->whereRaw("coalesce(estado, 'E') <> 'C'")
            ->count();
        return $extrato + $razao;
    }

    // o saldo do banco (OFX ou informado) e o do razao, por dia
    private static function saldos(Portador $portador, Carbon $de, Carbon $ate): array
    {
        return PortadorSaldo::where('codportador', $portador->codportador)
            ->whereBetween('dia', [$de->format('Y-m-d'), $ate->format('Y-m-d')])
            ->whereNotNull('saldobancario')
            ->orderBy('dia')
            ->get()
            ->map(function (PortadorSaldo $s) use ($portador) {
                $dia = Carbon::parse($s->dia);
                $razao = static::saldoRazao($portador, $dia);
                return [
                    'dia' => $dia->format('Y-m-d'),
                    'saldobancario' => (float) $s->saldobancario,
                    'saldorazao' => $razao,
                    'diferenca' => $razao === null ? null : round((float) $s->saldobancario - $razao, 2),
                ];
            })->all();
    }

    private static function portador(Portador $portador): array
    {
        $vinculado = $portador->PortadorVinculado;
        return [
            'codportador' => $portador->codportador,
            'portador' => $portador->portador,
            'tipo' => $portador->tipo,
            'inativo' => $portador->inativo,
            'codbanco' => $portador->codbanco,
            'banco' => optional($portador->Banco)->banco,
            'filial' => optional($portador->Filial)->filial,
            'agencia' => $portador->agencia,
            'conta' => $portador->conta,
            'contadigito' => $portador->contadigito,
            'vinculado' => $vinculado ? [
                'codportador' => $vinculado->codportador,
                'portador' => $vinculado->portador,
            ] : null,
            // os portadores para a transferencia da diferenca: os ligados a
            // esta conta (investimentos, cartao) e a conta a que este se liga
            'transferencia' => Portador::whereNull('inativo')
                ->where(fn ($q) => $q->where('codportadorvinculado', $portador->codportador)
                    ->orWhere('codportador', $portador->codportadorvinculado ?? 0))
                ->orderBy('portador')
                ->get(['codportador', 'portador', 'tipo'])
                ->map(fn ($p) => ['codportador' => $p->codportador, 'portador' => $p->portador, 'tipo' => $p->tipo])
                ->all(),
        ];
    }

    private static function texto(PortadorMovimento $m): string
    {
        switch ($m->tipo) {
            case PortadorMovimento::TIPO_AJUSTE:
                return 'Ajuste';
            case PortadorMovimento::TIPO_TRANSFERENCIA:
                return PortadorPeriodoResource::textoTransferencia($m);
            case PortadorMovimento::TIPO_ITEM:
            case PortadorMovimento::TIPO_MAQUINETA:
                return PortadorPeriodoResource::detalheItem($m) ?: 'Item do caixa';
        }
        if (!$m->Pagamento) {
            return 'Pagamento';
        }
        return PortadorPeriodoResource::texto($m->Pagamento, PagamentoListaService::origem($m->Pagamento));
    }

    private static function detalhe(PortadorMovimento $m): ?string
    {
        if ($m->tipo == PortadorMovimento::TIPO_PAGAMENTO && $m->Pagamento) {
            return PagamentoService::descricao($m->Pagamento);
        }
        return $m->observacoes;
    }
}
