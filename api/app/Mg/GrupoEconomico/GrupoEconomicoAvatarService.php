<?php

namespace Mg\GrupoEconomico;

use Mg\Midia\MidiaService;
use Mg\Midia\MidiaTamanho;
use Mg\Midia\MidiaTipo;

/**
 * Avatar do grupo economico (TASK-317): uma imagem so, no motor midia
 * (TASK-82), publica como o logotipo da pessoa juridica. Decidido com o Fabio
 * em 12/12/2026:
 *  - ver: qualquer usuario logado;
 *  - incluir, trocar ou tirar: quem edita o grupo (Financeiro);
 *  - trocar ou tirar manda a imagem anterior para a lixeira da midia, de onde
 *    nao se restaura (o grupo nao guarda a anterior).
 */
class GrupoEconomicoAvatarService
{
    /**
     * Grava a imagem nova (ja cortada pelo editor) como o avatar do grupo; a
     * anterior vai para a lixeira.
     */
    public static function incluir(GrupoEconomico $grupo, string $arquivo): GrupoEconomico
    {
        $anterior = $grupo->Midia;
        $midia = MidiaService::criar($arquivo, MidiaTipo::GRUPOECONOMICO);
        $grupo->codmidia = $midia->codmidia;
        $grupo->save();
        if ($anterior) {
            MidiaService::excluir($anterior);
        }
        return $grupo->refresh();
    }

    /**
     * Tira o avatar: a imagem vai para a lixeira e o grupo fica sem.
     */
    public static function tirar(GrupoEconomico $grupo): GrupoEconomico
    {
        $anterior = $grupo->Midia;
        if (!$anterior) {
            return $grupo;
        }
        $grupo->codmidia = null;
        $grupo->save();
        MidiaService::excluir($anterior);
        return $grupo->refresh();
    }

    /**
     * O avatar, para o MgAvatarGrupoEconomico: as URLs prontas (ou nulas, sem
     * imagem) e o nome do grupo para a inicial.
     */
    public static function avatar(GrupoEconomico $grupo): array
    {
        $url = null;
        $midia = $grupo->Midia;
        if ($midia && empty($midia->inativo)) {
            $url = [
                MidiaTamanho::THUMB->value => MidiaService::url($midia, MidiaTamanho::THUMB),
                MidiaTamanho::CARD->value => MidiaService::url($midia, MidiaTamanho::CARD),
            ];
        }
        return [
            'codgrupoeconomico' => $grupo->codgrupoeconomico,
            'grupoeconomico' => $grupo->grupoeconomico,
            'url' => $url,
            // o MgAvatarGrupoEconomico guarda em cache ate aqui, como o da pessoa
            'expira' => MidiaService::expiracao()->toIso8601String(),
        ];
    }
}
