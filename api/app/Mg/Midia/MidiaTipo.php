<?php

namespace Mg\Midia;

/**
 * Tipo da midia (tblmidia.tipo). Lista fixa: o banco nao tem CHECK, a fonte
 * unica e' aqui (TASK-82).
 *
 * O tipo decide se a imagem e' publica (sai direto do nginx, cache de 1 ano)
 * ou privada (link assinado que vence a meia-noite do dia seguinte), e o
 * teto do lado maior do original.
 */
enum MidiaTipo: string
{
    // foto da galeria da pessoa fisica: avatar e rosto
    case PESSOA = 'pessoa';
    // imagem da galeria da pessoa juridica: logotipo de empresa nao e' dado pessoal
    case LOGOTIPO = 'logotipo';
    // foto da batida feita com senha (TASK-313)
    case BATIDA = 'batida';
    // avatar do grupo economico (TASK-317): uma imagem so, na tblgrupoeconomico.codmidia
    case GRUPOECONOMICO = 'grupoeconomico';
    // logotipo da marca (TASK-348): uma imagem so, na tblmarca.codmidia
    case MARCA = 'marca';

    public function publico(): bool
    {
        return in_array($this, [self::LOGOTIPO, self::GRUPOECONOMICO, self::MARCA]);
    }

    /**
     * A palavra do endereco: /midia/publico/... ou /midia/privado/...
     */
    public function palavra(): string
    {
        return $this->publico() ? 'publico' : 'privado';
    }

    /**
     * O original compacto: WebP de qualidade baixa, em vez do formato em que
     * veio. A foto da batida fica guardada 5 anos (ponto:limpar-batidas).
     */
    public function compacto(): bool
    {
        return $this === self::BATIDA;
    }

    /**
     * Teto do lado maior do original, em pixels.
     */
    public function teto(): int
    {
        return match ($this) {
            self::PESSOA => 2048,
            self::LOGOTIPO => 1024,
            // fica guardada 5 anos: so' o bastante para reconhecer quem bateu
            self::BATIDA => 640,
            self::GRUPOECONOMICO => 1024,
            self::MARCA => 1024,
        };
    }
}
