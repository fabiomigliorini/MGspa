<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * Grupo de rodízio (doc-10): os dias de folga, na ordem do giro, e quem está
 * no grupo. A janela do rodízio mostra a fila da próxima semana, como girou e
 * as trocas autorizadas.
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

    /** $dados: codsetor, grupo, dias [1..6], colaboradores [codcolaborador] */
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
        $grupo = $grupo ?: new EscalaGrupo();
        $grupo->fill([
            'codsetor' => (int) $dados['codsetor'],
            'grupo' => trim($dados['grupo']),
            'dias' => $dias,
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
        $atuais = EscalaGrupoColaborador::where('codescalagrupo', $grupo->codescalagrupo)->pluck('codcolaborador')->all();
        foreach (array_diff($novos, $atuais) as $cod) {
            (new EscalaGrupoColaborador(['codescalagrupo' => $grupo->codescalagrupo, 'codcolaborador' => $cod]))->save();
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

    /** Janela do rodízio do grupo do colaborador. */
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
        $setor = $grupo->Setor;
        $membros = EscalaGrupoColaborador::where('codescalagrupo', $grupo->codescalagrupo)->pluck('codcolaborador')->all();

        // últimas 4 semanas até a última montada
        $ultima = DB::table('tblescaladia')->whereIn('codcolaborador', $membros)->max('data');
        $fimHist = $ultima ? E::segunda($ultima) : E::segunda($hoje);
        $iniHist = $fimHist->copy()->subWeeks(3);
        $dias = E::diasGravados($membros, $iniHist, $fimHist->copy()->addDays(6));
        $semanasGravadas = E::semanasGravadas($iniHist, $fimHist);

        $proxima = $fimHist->copy()->addWeek();
        if (!$ultima) {
            $proxima = E::segunda($hoje);
        }
        // o grupo pode ter gente de outros setores e de outras unidades
        $cols = collect(E::colaboradores($proxima, $proxima->copy()->addDays(6)))
            ->filter(fn($c) => in_array($c->codcolaborador, $membros))
            ->values()->all();
        $afast = E::afastamentos($membros, $proxima, $proxima->copy()->addDays(6));
        $fila = EscalaMontagemService::rodizio($cols, $proxima, $afast);

        $nomes = DB::table('tblcolaborador as c')->join('tblpessoa as p', 'p.codpessoa', '=', 'c.codpessoa')
            ->whereIn('c.codcolaborador', $membros)->pluck('p.pessoa', 'c.codcolaborador')->all();

        $semanas = [];
        for ($s = $iniHist->copy(); $s <= $fimHist; $s->addWeek()) {
            $situacao = $semanasGravadas[$setor->codunidadenegocio][$s->toDateString()]['status'] ?? null;
            $semanas[] = ['inicio' => $s->toDateString(), 'situacao' => $situacao];
        }
        $linhas = [];
        foreach ($membros as $cod) {
            $folgas = [];
            foreach ($semanas as $sem) {
                $txt = [];
                $s = Carbon::parse($sem['inicio']);
                for ($d = 0; $d < 6; $d++) {
                    $data = $s->copy()->addDays($d)->toDateString();
                    if (($dias[$cod][$data]->tipo ?? null) === 'F') {
                        $txt[] = E::textoDia($data);
                    }
                }
                $folgas[] = implode(' e ', $txt);
            }
            $linhas[] = ['codcolaborador' => (int) $cod, 'nome' => $nomes[$cod] ?? '', 'folgas' => $folgas];
        }
        usort($linhas, fn($a, $b) => strcmp($a['nome'], $b['nome']));

        $filaLista = [];
        foreach ($fila as $cod => $data) {
            $filaLista[] = ['codcolaborador' => (int) $cod, 'nome' => $nomes[$cod] ?? '', 'data' => $data];
        }
        usort($filaLista, fn($a, $b) => strcmp($a['data'], $b['data']) ?: strcmp($a['nome'], $b['nome']));

        $trocas = DB::select("
            SELECT DISTINCT ON (a.criacao, least(d.codcolaborador, a.codcolaboradortroca), greatest(d.codcolaborador, a.codcolaboradortroca))
                a.criacao, a.motivo, u.usuario, pa.pessoa AS nome, pb.pessoa AS troca,
                date_trunc('week', d.data)::date AS semana
            FROM tblescalaalteracao a
            JOIN tblescaladia d ON d.codescaladia = a.codescaladia
            JOIN tblcolaborador ca ON ca.codcolaborador = d.codcolaborador
            JOIN tblpessoa pa ON pa.codpessoa = ca.codpessoa
            JOIN tblcolaborador cb ON cb.codcolaborador = a.codcolaboradortroca
            JOIN tblpessoa pb ON pb.codpessoa = cb.codpessoa
            LEFT JOIN tblusuario u ON u.codusuario = a.codusuariocriacao
            WHERE d.codcolaborador IN (" . implode(',', array_map('intval', $membros)) . ")
              AND a.codcolaboradortroca IS NOT NULL
              AND a.criacao >= now() - interval '120 days'
            ORDER BY a.criacao DESC, least(d.codcolaborador, a.codcolaboradortroca), greatest(d.codcolaborador, a.codcolaboradortroca)
            LIMIT 20
        ");

        return $base + [
            'grupo' => [
                'codescalagrupo' => (int) $grupo->codescalagrupo,
                'grupo' => $grupo->grupo,
                'dias' => $grupo->dias,
                'codsetor' => (int) $grupo->codsetor,
                'setor' => $setor->setor,
                'membros' => array_map('intval', $membros),
            ],
            'proxima' => $proxima->toDateString(),
            'fila' => $filaLista,
            'semanas' => $semanas,
            'linhas' => $linhas,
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
}
