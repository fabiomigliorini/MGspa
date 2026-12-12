<?php

namespace Mg\Pessoa;

use Illuminate\Http\Resources\Json\JsonResource;
use Mg\Midia\MidiaService;

/**
 * Uma foto da galeria, com as URLs prontas de todos os tamanhos (o front nunca
 * monta endereco de imagem). "principal" vem do codpessoamidia da pessoa,
 * passado pelo controller.
 */
class PessoaMidiaResource extends JsonResource
{
    public static ?int $codpessoamidiaPrincipal = null;

    public function toArray($request)
    {
        $midia = $this->Midia;
        return [
            'codpessoamidia' => $this->codpessoamidia,
            'codpessoa' => $this->codpessoa,
            'codmidia' => $this->codmidia,
            'ordem' => $this->ordem,
            'principal' => $this->codpessoamidia === static::$codpessoamidiaPrincipal,
            'rosto' => !is_null($this->assinaturarosto),
            'largura' => $midia->largura,
            'altura' => $midia->altura,
            'bytes' => $midia->bytes,
            'criacao' => $this->criacao,
            'url' => MidiaService::urls($midia),
        ];
    }
}
