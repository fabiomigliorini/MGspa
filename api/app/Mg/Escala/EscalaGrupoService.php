<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * Grupo de rodízio (doc-10): os dias de folga, na ordem do giro, quantos vêm em
 * cada dia e quem está no grupo, na ordem do rodízio. A janela do rodízio mostra
 * os dias e a fila da próxima semana; a tela do grupo (painel) mostra o extrato,
 * a fila e as trocas, e é onde o grupo se altera.
 */
class EscalaGrupoService
{
    public static function listar(?int $codsetor = null): array
    {
        E::autorizaVer();
        $q = EscalaGrupo::whereNull('inativo')->with(['Setor:codsetor,setor,codunidadenegocio', 'EscalaGrupoColaboradorS']);
        if ($codsetor) {
            $q->where('codsetor', $codsetor);
        }
        return $q->orderBy('grupo')->get()->all();
    }

    /** $dados: codsetor, grupo, dias [1..6], vem {dia: quantos}, colaboradores [codcolaborador] na ordem do rodízio */
    public static function salvar(?EscalaGrupo $grupo, array $dados): EscalaGrupo
    {
        $codunidade = (int) DB::table('tblsetor')->where('codsetor', $dados['codsetor'])->value('codunidadenegocio');
        E::autorizaEditar($codunidade);
        if ($grupo && $grupo->codsetor != $dados['codsetor']) {
            E::autorizaEditar((int) $grupo->Setor->codunidadenegocio);
        }
        $dias = array_values(array_unique(array_map('intval', $dados['dias'] ?? [])));
        foreach ($dias as $d) {
            if ($d < 1 || $d > 6) {
                throw new \Exception('Os dias de folga do grupo vão de segunda a sábado: o domingo já é folga de todos.');
            }
        }
        if (empty($dias)) {
            throw new \Exception('Escolha pelo menos um dia de folga para o grupo.');
        }
        // quantos vêm em cada dia: só dia do grupo; um dia ao menos fica sem número, para a folga de quem vem
        $vem = [];
        foreach ($dados['vem'] ?? [] as $d => $qtd) {
            if ($qtd === null || $qtd === '') {
                continue;
            }
            if (!in_array((int) $d, $dias, true)) {
                throw new \Exception('Quantos vêm só se diz para um dia de folga do grupo.');
            }
            if ((int) $qtd < 1) {
                throw new \Exception('Quantos vêm é um número de 1 para cima.');
            }
            $vem[(int) $d] = (int) $qtd;
        }
        ksort($vem);
        if ($vem && count($vem) >= count($dias)) {
            throw new \Exception('Deixe ao menos um dia sem número: é nele que folga quem vem nos outros dias.');
        }
        // os números fecham com quem está no grupo: cada dia com número deixa alguém de folga, e
        // sobra ao menos um para os dias sem número
        $n = count(array_unique(array_map('intval', $dados['colaboradores'] ?? [])));
        $noDia = fn(array $ds) => static::juntaComE(array_map(
            fn($d) => ($d === 6 ? 'no ' : 'na ') . ['', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][$d],
            $ds
        ));
        if ($vem && $n > 0) {
            foreach ($vem as $d => $qtd) {
                if ($qtd < $n) {
                    continue;
                }
                if ($n === 1) {
                    throw new \Exception('Com 1 no grupo não cabe número: ele nunca folgaria ' . $noDia([$d]) . '.');
                }
                throw new \Exception("Com {$n} no grupo, " . ($n === 2 ? 'vem' : 'vêm') . ' no máximo ' . ($n - 1)
                    . ' ' . $noDia([$d]) . '.');
            }
            if (array_sum(array_map(fn($qtd) => $n - $qtd, $vem)) > $n - 1) {
                $livres = array_values(array_diff($dias, array_keys($vem)));
                sort($livres);
                throw new \Exception("Com {$n} no grupo, com esses números todos já folgam "
                    . $noDia(array_keys($vem)) . ': ninguém folga ' . $noDia($livres) . '.');
            }
        }
        $grupo = $grupo ?: new EscalaGrupo();
        $grupo->fill([
            'codsetor' => (int) $dados['codsetor'],
            'grupo' => trim($dados['grupo']),
            'dias' => $dias,
            'vem' => $vem ?: null,
        ]);
        $grupo->save();

        $novos = array_values(array_unique(array_map('intval', $dados['colaboradores'] ?? [])));
        // quem estava em outro grupo é movido para este (um grupo por colaborador)
        $outros = EscalaGrupoColaborador::whereIn('codcolaborador', $novos)
            ->where('codescalagrupo', '<>', $grupo->codescalagrupo)
            ->with('EscalaGrupo.Setor')
            ->get();
        foreach ($outros as $o) {
            E::autorizaEditar((int) $o->EscalaGrupo->Setor->codunidadenegocio);
            $o->delete();
        }
        EscalaGrupoColaborador::where('codescalagrupo', $grupo->codescalagrupo)
            ->whereNotIn('codcolaborador', $novos ?: [0])
            ->delete();
        // a ordem é a da lista; quem já estava mantém a data em que entrou (criacao), que conta na fila do sábado
        $atuais = EscalaGrupoColaborador::where('codescalagrupo', $grupo->codescalagrupo)->get()->keyBy('codcolaborador');
        foreach ($novos as $i => $cod) {
            $gc = $atuais[$cod] ?? new EscalaGrupoColaborador([
                'codescalagrupo' => $grupo->codescalagrupo,
                'codcolaborador' => $cod,
            ]);
            if ($gc->exists && $gc->ordem === $i + 1) {
                continue;
            }
            $gc->ordem = $i + 1;
            $gc->save();
        }
        return $grupo->fresh(['Setor', 'EscalaGrupoColaboradorS']);
    }

    public static function inativar(EscalaGrupo $grupo): EscalaGrupo
    {
        E::autorizaEditar((int) $grupo->Setor->codunidadenegocio);
        $grupo->inativo = Carbon::now();
        $grupo->save();
        EscalaGrupoColaborador::where('codescalagrupo', $grupo->codescalagrupo)->delete();
        return $grupo->fresh(['Setor', 'EscalaGrupoColaboradorS']);
    }

    /** Janela do rodízio do grupo do colaborador: os dias e a fila da próxima semana. */
    public static function rodizio(int $codcolaborador): array
    {
        E::autorizaVer();
        $hoje = Carbon::today();
        $gc = EscalaGrupoColaborador::where('codcolaborador', $codcolaborador)->first();
        $col = collect(E::colaboradores($hoje, $hoje))->firstWhere('codcolaborador', $codcolaborador);
        $base = [
            'codcolaborador' => $codcolaborador,
            'nome' => $col->pessoa ?? null,
            'codsetor' => $col->codsetor ?? null,
            'setor' => $col->setor ?? null,
            'codunidadenegocio' => $col->codunidadenegocio ?? null,
            'podeeditar' => $col ? E::podeEditar($col->codunidadenegocio) : false,
            'colaboradores' => $col ? static::colaboradoresParaGrupo($hoje) : [],
        ];
        if (!$gc || $gc->EscalaGrupo->inativo) {
            return $base + ['grupo' => null];
        }
        $grupo = $gc->EscalaGrupo;
        $membros = static::membros($grupo);
        $proxima = static::proximaSemana($membros);
        $nomes = static::nomes($membros);
        $fila = [];
        foreach (static::fila($grupo, $membros, $proxima) as $f) {
            $fila[] = $f + ['nome' => $nomes[$f['codcolaborador']] ?? ''];
        }

        return $base + [
            'grupo' => [
                'codescalagrupo' => (int) $grupo->codescalagrupo,
                'grupo' => $grupo->grupo,
                'dias' => $grupo->dias,
                'vem' => (object) ($grupo->vem ?? []),
                'codsetor' => (int) $grupo->codsetor,
                'setor' => $grupo->Setor->setor,
            ],
            'proxima' => $proxima->toDateString(),
            'fila' => $fila,
        ];
    }

    /**
     * Tela do grupo de rodízio: o extrato das semanas (duas voltas para trás e até
     * duas para frente, as que já estão montadas), a fila da próxima semana e as
     * trocas. Uma volta é o número de semanas até todos passarem por todos os
     * dias: com número de quantos vêm, uma semana por pessoa; sem, uma por dia do grupo.
     */
    public static function painel(EscalaGrupo $grupo): array
    {
        E::autorizaVer();
        if ($grupo->inativo) {
            abort(404, 'Este grupo de rodízio foi inativado.');
        }
        $hoje = Carbon::today();
        $setor = $grupo->Setor;
        $codunidade = (int) $setor->codunidadenegocio;
        $membros = static::membros($grupo);
        $nomes = static::nomes($membros);
        $podeeditar = E::podeEditar($codunidade);

        $volta = max(!empty($grupo->vem) ? count($membros) : count($grupo->dias), 1);
        $atual = E::segunda($hoje);
        $ini = $atual->copy()->subWeeks(2 * $volta);
        $fim = $atual->copy();
        // as semanas antes da primeira montada não entram (a escala começou depois), mas esta entra
        $primeira = $membros ? DB::table('tblpontodia')->whereIn('codcolaborador', $membros)
            ->where('data', '>=', $ini->toDateString())->min('data') : null;
        $comeco = $primeira && E::segunda($primeira) < $atual ? E::segunda($primeira) : $atual->copy();
        if ($comeco > $ini) {
            $ini = $comeco;
        }
        $ultima = $membros ? DB::table('tblpontodia')->whereIn('codcolaborador', $membros)->max('data') : null;
        if ($ultima && E::segunda($ultima) > $fim) {
            $limite = $atual->copy()->addWeeks(2 * $volta);
            $fim = E::segunda($ultima) < $limite ? E::segunda($ultima) : $limite;
        }

        $semanasGravadas = E::semanasGravadas($ini, $fim);
        $semanas = [];
        for ($s = $ini->copy(); $s <= $fim; $s->addWeek()) {
            $semanas[] = [
                'inicio' => $s->toDateString(),
                'situacao' => $semanasGravadas[$codunidade][$s->toDateString()]['status'] ?? null,
                'atual' => $s->eq($atual),
            ];
        }

        $fimDias = $fim->copy()->addDays(6);
        $dias = E::diasGravados($membros, $ini, $fimDias);
        $afast = E::afastamentos($membros, $ini, $fimDias);
        $trocas = static::trocas($membros, $ini, $fimDias);
        $comTroca = [];
        foreach (static::trocas($membros, $ini, $fimDias, false) as $t) {
            $comTroca[$t->codcolaborador][$t->semana] = true;
        }

        $linhas = [];
        foreach ($membros as $cod) {
            $celulas = [];
            foreach ($semanas as $sem) {
                $s = Carbon::parse($sem['inicio']);
                $folgas = [];
                $montada = false;
                $afastamento = null;
                for ($d = 0; $d < 7; $d++) {
                    $data = $s->copy()->addDays($d)->toDateString();
                    $dia = $dias[$cod][$data] ?? null;
                    $montada = $montada || $dia !== null;
                    $afastamento = $afastamento ?? E::afastamentoNoDia($afast[$cod] ?? [], $data);
                    if ($d < 6 && ($dia->tipo ?? null) === 'F') {
                        $folgas[] = E::textoDia($data);
                    }
                }
                // o tipo de cada dia, de segunda a sábado: "TTTTTF" ("-" sem escala)
                $tipos = '';
                for ($d = 0; $d < 6; $d++) {
                    $tipos .= $dias[$cod][$s->copy()->addDays($d)->toDateString()]->tipo ?? '-';
                }
                $celulas[] = [
                    'montada' => $montada,
                    'folgas' => $folgas,
                    'tipos' => $tipos,
                    'afastamento' => $afastamento,
                    'troca' => $comTroca[$cod][$sem['inicio']] ?? false,
                ];
            }
            $linhas[] = ['codcolaborador' => $cod, 'nome' => $nomes[$cod] ?? '', 'semanas' => $celulas];
        }

        $proxima = static::proximaSemana($membros);
        $fila = [];
        foreach (static::fila($grupo, $membros, $proxima) as $f) {
            $fila[] = $f + ['nome' => $nomes[$f['codcolaborador']] ?? ''];
        }

        $unidade = collect(E::unidades())->firstWhere('codunidadenegocio', $codunidade);
        return [
            'grupo' => [
                'codescalagrupo' => (int) $grupo->codescalagrupo,
                'grupo' => $grupo->grupo,
                'dias' => $grupo->dias,
                'vem' => (object) ($grupo->vem ?? []),
                'codsetor' => (int) $grupo->codsetor,
                'setor' => $setor->setor,
                'codunidadenegocio' => $codunidade,
                'unidade' => $unidade->descricao ?? null,
                'membros' => $membros,
                'criacao' => $grupo->criacao,
                'codusuariocriacao' => $grupo->codusuariocriacao,
                'alteracao' => $grupo->alteracao,
                'codusuarioalteracao' => $grupo->codusuarioalteracao,
            ],
            'podeeditar' => $podeeditar,
            'colaboradores' => $podeeditar ? static::colaboradoresParaGrupo($hoje) : [],
            'volta' => $volta,
            'semanas' => $semanas,
            'linhas' => $linhas,
            'proxima' => $proxima->toDateString(),
            'fila' => $fila,
            'trocas' => array_map(fn($t) => [
                'criacao' => $t->criacao,
                'motivo' => $t->motivo,
                'usuario' => $t->usuario,
                'nome' => $t->nome,
                'troca' => $t->troca,
                'semana' => $t->semana,
            ], $trocas),
        ];
    }

    /** Os codcolaborador do grupo, na ordem do rodízio. */
    private static function membros(EscalaGrupo $grupo): array
    {
        return DB::table('tblescalagrupocolaborador as gc')
            ->join('tblcolaborador as c', 'c.codcolaborador', '=', 'gc.codcolaborador')
            ->join('tblpessoa as p', 'p.codpessoa', '=', 'c.codpessoa')
            ->where('gc.codescalagrupo', $grupo->codescalagrupo)
            ->orderByRaw('gc.ordem NULLS LAST, p.pessoa')
            ->pluck('gc.codcolaborador')
            ->map(fn($c) => (int) $c)
            ->all();
    }

    /** [codcolaborador => nome] */
    private static function nomes(array $membros): array
    {
        return DB::table('tblcolaborador as c')->join('tblpessoa as p', 'p.codpessoa', '=', 'c.codpessoa')
            ->whereIn('c.codcolaborador', $membros ?: [0])->pluck('p.pessoa', 'c.codcolaborador')->all();
    }

    /** A semana que o próximo "Montar rascunho" monta: a seguinte à última montada, e não antes desta. */
    private static function proximaSemana(array $membros): Carbon
    {
        $atual = E::segunda(Carbon::today());
        $ultima = $membros ? DB::table('tblpontodia')->whereIn('codcolaborador', $membros)->max('data') : null;
        $seguinte = $ultima ? E::segunda($ultima)->addWeek() : $atual;
        return $seguinte > $atual ? $seguinte : $atual;
    }

    /**
     * Fila da semana de $proxima, na ordem do rodízio (por dia de folga e, no mesmo
     * dia, quem sai primeiro): [codcolaborador, data (a folga), vem (os dias com
     * número em que a pessoa vem), afastamento]. O grupo pode ter gente de outros
     * setores e de outras unidades.
     */
    private static function fila(EscalaGrupo $grupo, array $membros, Carbon $proxima): array
    {
        $fimSemana = $proxima->copy()->addDays(6);
        $cols = array_values(array_filter(
            E::colaboradores($proxima, $fimSemana),
            fn($c) => in_array($c->codcolaborador, $membros, true)
        ));
        $afast = E::afastamentos($membros, $proxima, $fimSemana);
        ['folgas' => $folgas, 'ordem' => $ordem] = EscalaMontagemService::filaDoGrupo($cols, $proxima, $afast);
        // quem ficou sem folga (afastado) vai no fim
        foreach ($cols as $c) {
            if (!in_array($c->codcolaborador, $ordem, true)) {
                $ordem[] = $c->codcolaborador;
            }
        }
        $comNumero = array_keys($grupo->vem ?? []);
        $ret = [];
        foreach ($ordem as $cod) {
            $data = $folgas[$cod] ?? null;
            $dow = $data ? Carbon::parse($data)->dayOfWeekIso : null;
            $ret[] = [
                'codcolaborador' => (int) $cod,
                'data' => $data,
                'vem' => $data ? array_values(array_filter($comNumero, fn($d) => $d !== $dow)) : [],
                'afastamento' => $data ? null : E::afastamentoNoDia($afast[$cod] ?? [], $proxima->toDateString())
                    ?? E::afastamentoNoDia($afast[$cod] ?? [], $proxima->copy()->addDays(5)->toDateString()),
            ];
        }
        return $ret;
    }

    /**
     * As trocas de folga dos do grupo no período: a folga que veio da troca guarda
     * o motivo "Troca com ..." (EscalaDiaService::trocar), com quem alterou e quando.
     * Sem histórico (TASK-339): o dia alterado depois deixa de contar como troca.
     */
    private static function trocas(array $membros, Carbon $ini, Carbon $fim, bool $umaPorTroca = true): array
    {
        if (empty($membros)) {
            return [];
        }
        $linhas = DB::select("
            SELECT d.alteracao AS criacao, u.usuario, p.pessoa AS nome, d.codcolaborador,
                substring(d.motivo from '^Troca com (.*?): ') AS troca,
                substring(d.motivo from '^Troca com .*?: (.*)$') AS motivo,
                date_trunc('week', d.data)::date AS semana
            FROM tblpontodia d
            JOIN tblcolaborador c ON c.codcolaborador = d.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            LEFT JOIN tblusuario u ON u.codusuario = d.codusuarioalteracao
            WHERE d.codcolaborador IN (" . implode(',', array_map('intval', $membros)) . ")
              AND d.tipo = 'F' AND d.motivo LIKE 'Troca com %: %'
              AND d.data BETWEEN :ini AND :fim
            ORDER BY d.alteracao DESC, p.pessoa
        ", ['ini' => $ini->toDateString(), 'fim' => $fim->toDateString()]);
        if (!$umaPorTroca) {
            return $linhas;
        }
        // a troca muda a folga dos dois na mesma hora: uma linha por troca
        $ret = [];
        foreach ($linhas as $l) {
            $ret[$l->semana . '|' . $l->criacao . '|' . $l->motivo] ??= $l;
        }
        return array_values($ret);
    }

    /**
     * Para escolher quem entra no grupo: todos os colaboradores, de qualquer
     * setor e unidade. A janela lista os do setor do grupo e busca os demais.
     */
    public static function colaboradoresParaGrupo(Carbon $data): array
    {
        $unidades = collect(E::unidades())->pluck('descricao', 'codunidadenegocio');
        return array_map(fn($c) => [
            'codcolaborador' => $c->codcolaborador,
            'nome' => $c->pessoa,
            'cargo' => $c->cargo,
            'codsetor' => $c->codsetor,
            'setor' => $c->setor,
            'unidade' => $unidades[$c->codunidadenegocio] ?? null,
            'grupo' => $c->grupo,
            'codescalagrupo' => $c->codescalagrupo,
        ], E::colaboradores($data, $data));
    }

    /** "a", "a e b", "a, b e c" */
    private static function juntaComE(array $partes): string
    {
        return count($partes) <= 1
            ? implode('', $partes)
            : implode(', ', array_slice($partes, 0, -1)) . ' e ' . end($partes);
    }
}
