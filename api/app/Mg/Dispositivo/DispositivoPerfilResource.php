<?php

namespace Mg\Dispositivo;

use Illuminate\Http\Resources\Json\JsonResource;

// O perfil na lista dos que aguardam e na pagina do dispositivo. Sem o uuid: o model esconde
// (DispositivoPerfil::$hidden)
class DispositivoPerfilResource extends JsonResource
{
    const RELACOES = ['UltimaLocalizacao', 'UsuarioCriacao:codusuario,usuario'];

    public function toArray($request)
    {
        $ret = $this->resource->attributesToArray();
        // da ultima sincronizacao; o historico vem nos registros da pagina do dispositivo
        $ret['ip'] = $this->UltimaLocalizacao?->ip;
        $ret['usuariocriacao'] = $this->usuariocriacao;
        return $ret;
    }
}
