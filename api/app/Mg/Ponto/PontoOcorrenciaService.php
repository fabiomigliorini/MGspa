<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Midia\Midia;
use Mg\Midia\MidiaService;
use Mg\Ocorrencia\Ocorrencia;
use Mg\Ocorrencia\OcorrenciaService;

/**
 * Ocorrências do ponto para o RH (TASK-313): a batida com usuário e senha no
 * aparelho da loja, com a foto de quem bateu e a do cadastro, para conferir. O
 * Conferir e o Reabrir são os do livro de ocorrências (TASK-205).
 *
 * A foto da batida sai 60 dias depois de conferida (ponto:limpar-batidas).
 */
class PontoOcorrenciaService
{
    const DIAS_FOTO = 60;

    public static function autoriza(): void
    {
        abort_unless(E::ehRh(), 403, 'Só o RH confere as ocorrências do ponto.');
    }

    public static function listagem(array $filtros, int $page = 1, int $porPagina = 50): array
    {
        static::autoriza();
        $where = ['o.tipo in (' . implode(',', OcorrenciaService::TIPOS_PONTO) . ')'];
        $params = [];
        if (!empty($filtros['codfilial'])) {
            $where[] = 'o.codfilial = :codfilial';
            $params['codfilial'] = (int) $filtros['codfilial'];
        }
        switch ($filtros['situacao'] ?? 'pendente') {
            case 'pendente':
                $where[] = 'o.conferencia is null';
                break;
            case 'conferida':
                $where[] = 'o.conferencia is not null';
                break;
        }
        $where = implode(' and ', $where);
        $total = DB::selectOne("select count(*) as total from tblocorrencia o where {$where}", $params)->total;
        $regs = DB::select(static::sql() . " where {$where}
            order by (o.conferencia is not null), b.batida desc, o.codocorrencia desc
            limit {$porPagina} offset " . (($page - 1) * $porPagina), $params);
        return [
            'data' => static::linhas($regs),
            'meta' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $porPagina)),
                'per_page' => $porPagina,
                'total' => (int) $total,
            ],
        ];
    }

    public static function carregar(int $codocorrencia): array
    {
        $reg = DB::selectOne(static::sql() . ' where o.codocorrencia = :id and o.tipo in ('
            . implode(',', OcorrenciaService::TIPOS_PONTO) . ')', ['id' => $codocorrencia]);
        abort_unless($reg, 404, 'Ocorrência não encontrada.');
        return static::linhas([$reg])[0];
    }

    public static function ocorrencia(int $codocorrencia): Ocorrencia
    {
        static::autoriza();
        $oc = Ocorrencia::findOrFail($codocorrencia);
        abort_unless(in_array((int) $oc->tipo, OcorrenciaService::TIPOS_PONTO), 404, 'Ocorrência não encontrada.');
        return $oc;
    }

    private static function sql(): string
    {
        return '
            select o.codocorrencia, o.tipo, o.descricao, o.conferencia, o.observacao, o.criacao,
                o.codfilial, f.filial, o.codpdv, pdv.apelido as aparelho, u.usuario,
                uc.usuario as usuarioconferencia,
                b.codbatida, b.batida, b.nsr, b.codmidia, b.latitude, b.longitude, b.precisao,
                d.codcolaborador, p.codpessoa, p.pessoa, p.fantasia, pm.codmidia as codmidiacadastro,
                (select pe.codperiodo from tblperiodo pe
                    where d.data between pe.periodoinicial::date and pe.periodofinal::date
                    limit 1) as codperiodo
            from tblocorrencia o
            join tblbatida b on (b.codbatida = o.codigo)
            join tblpontodia d on (d.codpontodia = b.codpontodia)
            join tblcolaborador c on (c.codcolaborador = d.codcolaborador)
            join tblpessoa p on (p.codpessoa = c.codpessoa)
            join tblfilial f on (f.codfilial = o.codfilial)
            left join tblpessoamidia pm on (pm.codpessoamidia = p.codpessoamidia)
            left join tblpdv pdv on (pdv.codpdv = o.codpdv)
            left join tblusuario u on (u.codusuario = o.codusuario)
            left join tblusuario uc on (uc.codusuario = o.codusuarioconferencia)
        ';
    }

    private static function linhas(array $regs): array
    {
        $cods = array_filter(array_merge(array_column($regs, 'codmidia'), array_column($regs, 'codmidiacadastro')));
        $midias = $cods ? Midia::whereIn('codmidia', $cods)->whereNull('inativo')->get()->keyBy('codmidia') : collect();
        $url = fn($cod) => ($cod && isset($midias[$cod])) ? MidiaService::urls($midias[$cod]) : null;
        $reaberturas = OcorrenciaService::reaberturasDe(array_column($regs, 'codocorrencia'));
        return array_map(fn($r) => [
            'codocorrencia' => (int) $r->codocorrencia,
            'descricao' => $r->descricao,
            'codbatida' => (int) $r->codbatida,
            'batida' => $r->batida,
            'nsr' => (int) $r->nsr,
            'codcolaborador' => (int) $r->codcolaborador,
            // o período do RH do dia da batida, para abrir a escala do colaborador nele
            'codperiodo' => $r->codperiodo ? (int) $r->codperiodo : null,
            'codpessoa' => (int) $r->codpessoa,
            'nome' => $r->fantasia ?: $r->pessoa,
            'pessoa' => $r->pessoa,
            'codfilial' => (int) $r->codfilial,
            'filial' => $r->filial,
            'codpdv' => $r->codpdv ? (int) $r->codpdv : null,
            'aparelho' => $r->aparelho,
            'usuario' => $r->usuario,
            'latitude' => $r->latitude !== null ? (float) $r->latitude : null,
            'longitude' => $r->longitude !== null ? (float) $r->longitude : null,
            'precisao' => $r->precisao !== null ? (float) $r->precisao : null,
            // a foto de quem bateu e a do cadastro, para comparar
            'foto' => $url($r->codmidia),
            'fotocadastro' => $url($r->codmidiacadastro),
            'conferencia' => $r->conferencia ? Carbon::parse($r->conferencia)->toIso8601String() : null,
            'usuarioconferencia' => $r->usuarioconferencia,
            'observacao' => $r->observacao,
            // as conferências desfeitas, com o motivo (TASK-371)
            'reaberturas' => $reaberturas[$r->codocorrencia] ?? [],
            // a foto sai 60 dias depois de conferida
            'fotoate' => $r->conferencia
                ? Carbon::parse($r->conferencia)->addDays(static::DIAS_FOTO)->toDateString() : null,
            'criacao' => Carbon::parse($r->criacao)->toIso8601String(),
        ], $regs);
    }
}
