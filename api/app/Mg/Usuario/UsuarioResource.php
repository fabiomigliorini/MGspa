<?php

namespace Mg\Usuario;

use Illuminate\Http\Resources\Json\JsonResource;
use Mg\Pessoa\PessoaResource;

class UsuarioResource extends JsonResource
{
    public function toArray($request): array
    {
        $ret = parent::toArray($request);
        unset($ret['senha'], $ret['remember_token']);

        if ($this->codpessoa) {
            $ret['Pessoa'] = new PessoaResource($this->Pessoa);
        }
        // colaborador desligado ou cadastro da pessoa inativo: aviso se o usuario segue ativo (TASK-99)
        $ret['desligamento'] = $this->Pessoa ? UsuarioService::desligamento($this->Pessoa) : null;

        $ret['portador'] = $this->Portador->portador ?? null;

        $guus = GrupoUsuarioUsuario::with(['GrupoUsuario', 'Filial'])
            ->where('codusuario', $this->codusuario)
            ->orderBy('codfilial')
            ->get();

        $usuarios = collect([]);
        foreach ($guus as $guu) {
            if (!isset($usuarios[$guu->codgrupousuario])) {
                $usuarios[$guu->codgrupousuario] = (object) [
                    'codgrupousuariousuario' => $guu->codgrupousuariousuario,
                    'grupousuario' => $guu->GrupoUsuario->grupousuario,
                    'codgrupousuario' => $guu->codgrupousuario,
                    'filiais' => [],
                ];
            }
            $usuarios[$guu->codgrupousuario]->filiais[] = [
                'codfilial' => $guu->codfilial,
                'filial' => $guu->Filial->filial ?? null,
            ];
        }

        // ->values() reseta as chaves pra 0..N-1 (lista) — caso contrário a
        // serialização JSON vira `{"1": {...}, "6": {...}}` (objeto, não array),
        // e os consumers que fazem `permissoes.map(...)` quebram.
        $ret['permissoes'] = $usuarios->sortBy('grupousuario', SORT_NATURAL | SORT_FLAG_CASE)->values()->toArray();

        if ($this->codfilial) {
            $ret['filial'] = $this->Filial->filial ?? null;
        }

        return $ret;
    }
}
