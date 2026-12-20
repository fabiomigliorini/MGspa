<?php

namespace Mg\Documento;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O documento no detalhe: o texto, a situação e quem assina. A pessoa que falta assinar no
 * celular leva o link e o QR code, para a tela copiar a mensagem e mostrar o QR; à mão, quem
 * anexou o papel assinado.
 */
class DocumentoResource extends JsonResource
{
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        $ret['situacao'] = DocumentoService::situacao($this->resource);
        $ret['filial'] = $this->Filial?->filial;
        $ret['documentomodelo'] = $this->DocumentoModelo?->documentomodelo;
        $ret['usuariocancelamento'] = $this->UsuarioCancelamento?->usuario;
        $ret['assinaturas'] = $this->DocumentoAssinaturaS->map(function (DocumentoAssinatura $a) use ($ret) {
            $item = [
                'coddocumentoassinatura' => $a->coddocumentoassinatura,
                'ordem' => $a->ordem,
                'codpessoa' => $a->codpessoa,
                'codfilial' => $a->codfilial,
                'nome' => $a->codpessoa ? $a->Pessoa?->pessoa : $a->Filial?->Pessoa?->pessoa,
                'assinado' => $a->assinado?->format('Y-m-d H:i:s'),
                'semelhanca' => $a->RostoConfirmacao?->semelhanca,
                'papel' => $a->papel,
                'usuariopapel' => $a->UsuarioPapel?->usuario,
                'link' => null,
                'qrcode' => null,
            ];
            if ($a->codpessoa && !$a->papel && !$a->assinado && $ret['situacao'] === DocumentoService::SITUACAO_PENDENTE) {
                $item['link'] = DocumentoService::link($a);
                $item['qrcode'] = DocumentoService::qrcode($item['link']);
            }
            return $item;
        });
        $ret['papel'] = $this->DocumentoAssinaturaS->contains('papel', true);
        $ret['concluivel'] = DocumentoService::prontoParaConcluir($this->resource);
        // as relações saem em snake_case: no lugar delas, só o que a tela usa (acima)
        unset($ret['documento_modelo'], $ret['usuario_cancelamento'], $ret['documento_assinatura_s']);
        return $ret;
    }
}
