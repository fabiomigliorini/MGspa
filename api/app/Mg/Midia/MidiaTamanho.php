<?php

namespace Mg\Midia;

/**
 * Tamanhos que a URL aceita, pelo nome (TASK-82). Nome fora da lista = 404.
 * Os tamanhos nunca aumentam a imagem: um original de 512 px sai em 512 px
 * ate no detalhe. O full e' o original inteiro, em webp.
 */
enum MidiaTamanho: string
{
    case THUMB = 'thumb';
    case CARD = 'card';
    case DETALHE = 'detalhe';
    case FULL = 'full';

    /**
     * Lado maior em pixels; nulo = o original.
     */
    public function lado(): ?int
    {
        return match ($this) {
            self::THUMB => 160,
            self::CARD => 400,
            self::DETALHE => 1024,
            self::FULL => null,
        };
    }

    /**
     * Expressao das rotas: o nome do arquivo na URL ({tamanho}.webp).
     */
    public static function regexArquivo(): string
    {
        $nomes = array_map(fn ($t) => $t->value, self::cases());
        return '(' . implode('|', $nomes) . ')\.webp';
    }
}
