<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Dispositivo\DispositivoPerfil;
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
 * Tirar a batida da conta no ponto rejeita a ocorrência, com o motivo da exclusão;
 * voltar a batida para a conta a deixa pendente de novo. A rejeição se lê da batida
 * (tblbatida.desconsiderada, motivo, tratamento), não é copiada para a ocorrência.
 *
 * A foto da batida fica 5 anos, pequena (ponto:limpar-batidas, MidiaTipo::compacto).
 */
class PontoOcorrenciaService
{
    public static function autoriza(): void
    {
        abort_unless(E::ehRh(), 403, 'Só o RH confere as ocorrências do ponto.');
    }

    // A página seguinte começa depois da última linha mostrada ($filtros['depois'], o
    // meta.proxima da anterior), nunca por offset: a que foi conferida sai dos pendentes e
    // o offset pularia uma ocorrência para cada conferida (TASK-398)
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
                $where[] = 'o.conferencia is null and b.desconsiderada is not true';
                break;
            case 'conferida':
                $where[] = 'o.conferencia is not null and b.desconsiderada is not true';
                break;
            case 'rejeitada':
                $where[] = 'b.desconsiderada is true';
                break;
        }
        $pendente = '(o.conferencia is null and b.desconsiderada is not true)';
        $depois = $filtros['depois'] ?? null;
        if ($depois) {
            $page = 1;
            $where[] = "({$pendente}, b.batida, o.codocorrencia)
                < (cast(:pendente as boolean), cast(:batida as timestamp), cast(:codocorrencia as bigint))";
            $params['pendente'] = filter_var($depois['pendente'], FILTER_VALIDATE_BOOLEAN) ? 't' : 'f';
            $params['batida'] = $depois['batida'];
            $params['codocorrencia'] = (int) $depois['codocorrencia'];
        }
        $where = implode(' and ', $where);
        $regs = DB::select(static::sql() . " where {$where}
            order by {$pendente} desc, b.batida desc, o.codocorrencia desc
            limit {$porPagina} offset " . (($page - 1) * $porPagina), $params);
        $ultima = end($regs);
        return [
            'data' => static::linhas($regs),
            'meta' => [
                'current_page' => $page,
                'per_page' => $porPagina,
                'proxima' => $ultima ? [
                    'pendente' => $ultima->conferencia === null && $ultima->desconsiderada !== true ? 1 : 0,
                    'batida' => $ultima->batida,
                    'codocorrencia' => (int) $ultima->codocorrencia,
                ] : null,
                // só para a aba aberta com a versão antiga (TASK-398)
                'last_page' => $page + (count($regs) >= $porPagina ? 1 : 0),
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

    /** Conferir a ocorrência de batida fora da conta: recusa, ela está rejeitada. */
    public static function recusaRejeitada(Ocorrencia $oc): void
    {
        $fora = DB::selectOne('select desconsiderada from tblbatida where codbatida = :cod', ['cod' => $oc->codigo]);
        abort_if(
            $fora && $fora->desconsiderada === true,
            422,
            'A batida está fora da conta no ponto: a ocorrência está rejeitada. Para conferir, volte a batida para a conta.'
        );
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
                o.codfilial, f.filial, o.coddispositivoperfil, ' . DispositivoPerfil::SQL_NOME . ' as aparelho, u.usuario,
                uc.usuario as usuarioconferencia,
                b.codbatida, b.batida, b.nsr, b.codmidia, b.latitude, b.longitude, b.precisao,
                b.desconsiderada, b.motivo as motivobatida, b.tratamento, ut.usuario as usuariotratamento,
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
            ' . DispositivoPerfil::sqlJoin('o.coddispositivoperfil') . '
            left join tblusuario u on (u.codusuario = o.codusuario)
            left join tblusuario uc on (uc.codusuario = o.codusuarioconferencia)
            left join tblusuario ut on (ut.codusuario = b.codusuariotratamento)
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
            'coddispositivoperfil' => $r->coddispositivoperfil ? (int) $r->coddispositivoperfil : null,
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
            // a batida fora da conta no ponto: a ocorrência está rejeitada, com o motivo da exclusão
            'rejeicao' => $r->desconsiderada === true ? [
                'tratamento' => $r->tratamento ? Carbon::parse($r->tratamento)->toIso8601String() : null,
                'usuario' => $r->usuariotratamento,
                'motivo' => $r->motivobatida,
            ] : null,
            // as conferências desfeitas, com o motivo (TASK-371)
            'reaberturas' => $reaberturas[$r->codocorrencia] ?? [],
            // a foto sai 5 anos depois da batida
            'fotoate' => Carbon::parse($r->batida)->addYears(PontoBatidaLimparCommand::ANOS)->toDateString(),
            'criacao' => Carbon::parse($r->criacao)->toIso8601String(),
        ], $regs);
    }
}
