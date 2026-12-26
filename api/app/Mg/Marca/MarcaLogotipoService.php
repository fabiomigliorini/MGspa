<?php

namespace Mg\Marca;

use Mg\Midia\MidiaService;
use Mg\Midia\MidiaTamanho;
use Mg\Midia\MidiaTipo;

/**
 * Logotipo da marca (TASK-348): uma imagem so, no motor midia (TASK-82),
 * publica, no molde do avatar do grupo economico (TASK-317). Trocar ou tirar
 * manda a imagem anterior para a lixeira da midia, de onde nao se restaura (a
 * marca nao guarda a anterior). A imagem antiga da tblimagem
 * (tblmarca.codimagem) fica como esta: o quiosque do MGLara ainda le.
 */
class MarcaLogotipoService
{
    /**
     * Grava a imagem nova (ja cortada pelo editor) como o logotipo da marca;
     * a anterior vai para a lixeira.
     */
    public static function incluir(Marca $marca, string $arquivo): Marca
    {
        $anterior = $marca->Midia;
        $midia = MidiaService::criar($arquivo, MidiaTipo::MARCA);
        $marca->codmidia = $midia->codmidia;
        $marca->save();
        if ($anterior) {
            MidiaService::excluir($anterior);
        }
        return $marca->refresh();
    }

    /**
     * Tira o logotipo: a imagem vai para a lixeira e a marca fica sem.
     */
    public static function tirar(Marca $marca): Marca
    {
        $anterior = $marca->Midia;
        if (!$anterior) {
            return $marca;
        }
        $marca->codmidia = null;
        $marca->save();
        MidiaService::excluir($anterior);
        return $marca->refresh();
    }

    /**
     * O logotipo, para o MgAvatarMarca: as URLs prontas (ou nulas, sem
     * imagem) e o nome da marca para a inicial.
     */
    public static function logotipo(Marca $marca): array
    {
        $url = null;
        $midia = $marca->Midia;
        if ($midia && empty($midia->inativo)) {
            $url = [
                MidiaTamanho::THUMB->value => MidiaService::url($midia, MidiaTamanho::THUMB),
                MidiaTamanho::CARD->value => MidiaService::url($midia, MidiaTamanho::CARD),
            ];
        }
        return [
            'codmarca' => $marca->codmarca,
            'marca' => $marca->marca,
            'url' => $url,
            // o MgAvatarMarca guarda em cache ate aqui, como o do grupo
            'expira' => MidiaService::expiracao()->toIso8601String(),
        ];
    }
}
