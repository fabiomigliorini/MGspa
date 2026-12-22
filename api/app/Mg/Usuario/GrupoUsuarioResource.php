<?php

namespace Mg\Usuario;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

class GrupoUsuarioResource extends JsonResource
{
    public function toArray($request): array
    {
        $ret = parent::toArray($request);

        // os usuários ativos do grupo, filial por filial (TASK-360), com o aviso de quem já saiu,
        // pela regra do aviso laranja do detalhe do usuário (UsuarioService::desligamento): todas
        // as contratações da pessoa com rescisão até hoje, ou o cadastro da pessoa inativo
        $linhas = DB::select('
            select guu.codfilial, f.filial, u.codusuario, u.usuario, u.codpessoa, p.pessoa,
                   p.inativo as pessoainativo, d.rescisao
              from tblgrupousuariousuario guu
              join tblusuario u on u.codusuario = guu.codusuario and u.inativo is null
              join tblfilial f on f.codfilial = guu.codfilial
              left join tblpessoa p on p.codpessoa = u.codpessoa
              left join lateral (
                    select max(c.rescisao) as rescisao
                      from tblcolaborador c
                     where c.codpessoa = u.codpessoa
                    having bool_and(c.rescisao is not null and c.rescisao <= current_date)
                   ) d on true
             where guu.codgrupousuario = :codgrupousuario
             order by guu.codfilial, u.usuario collate "pt-BR-x-icu"
        ', ['codgrupousuario' => $this->codgrupousuario]);

        $usuarios = [];
        $filiais = [];
        $desligados = [];
        foreach ($linhas as $l) {
            // o mesmo formato do desligamento do UsuarioResource, que o AvisoDesligamento lê
            $desligamento = ($l->rescisao || $l->pessoainativo) ? [
                'rescisao' => $l->rescisao,
                'pessoainativo' => $l->pessoainativo ? substr($l->pessoainativo, 0, 19) : null,
            ] : null;
            if ($desligamento) {
                $desligados[$l->codusuario] = true;
            }

            $usuarios[$l->codusuario] ??= (object) [
                'codusuario' => $l->codusuario,
                'usuario' => $l->usuario,
                'filiais' => [],
            ];
            $usuarios[$l->codusuario]->filiais[] = ['codfilial' => $l->codfilial, 'filial' => $l->filial];

            $filiais[$l->codfilial] ??= (object) [
                'codfilial' => $l->codfilial,
                'filial' => $l->filial,
                'usuarios' => [],
            ];
            $filiais[$l->codfilial]->usuarios[] = [
                'codusuario' => $l->codusuario,
                'usuario' => $l->usuario,
                'codpessoa' => $l->codpessoa,
                'pessoa' => $l->pessoa,
                'desligamento' => $desligamento,
            ];
        }

        // um por usuário, com as filiais (a lista de grupos conta os ativos por aqui)
        $ret['Usuarios'] = collect($usuarios)->sortBy('usuario', SORT_NATURAL | SORT_FLAG_CASE)->values()->toArray();
        // um por filial, com os usuários (o detalhe do grupo)
        $ret['Filiais'] = array_values($filiais);

        // os cards do topo do detalhe: os usuários ativos de quem já saiu e a última vez que alguém
        // entrou no grupo ou mudou de filial (as ligações antigas não têm data)
        $resumo = DB::selectOne('
            select max(greatest(guu.criacao, guu.alteracao)) as alterado,
                   count(*) as ligacoes
              from tblgrupousuariousuario guu
             where guu.codgrupousuario = :codgrupousuario
        ', ['codgrupousuario' => $this->codgrupousuario]);
        $ret['resumo'] = [
            'desligados' => count($desligados),
            'alterado' => $resumo->alterado,
            'ligacoes' => (int) $resumo->ligacoes,
        ];

        return $ret;
    }
}
