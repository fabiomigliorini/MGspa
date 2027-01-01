<?php

namespace Mg\Dispositivo;

use Illuminate\Http\Resources\Json\JsonResource;

// O que o perfil recebe sobre ele mesmo ao cadastrar e sincronizar: a configuracao do dispositivo
// dele, com o nome de tela no apelido e, no inativo, se ele entra (perfil e dispositivo ativos).
// Sem dispositivo, so' o codigo para pedir a liberacao
class MeuPerfilResource extends JsonResource
{
    public function toArray($request)
    {
        $dispositivo = $this->Dispositivo;
        $ret = $dispositivo ? (new DispositivoResource($dispositivo))->resolve($request) : [];
        $ret['coddispositivoperfil'] = $this->coddispositivoperfil;
        $ret['coddispositivo'] = $this->coddispositivo;
        $ret['apelido'] = $dispositivo ? $this->nome() : null;
        $ret['inativo'] = $this->semAcessoDesde();
        return $ret;
    }
}
