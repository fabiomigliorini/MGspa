<?php

namespace Mg\Rosto;

/**
 * O gesto do desafio do rosto, conferido no servidor (TASK-396): o ponto e a selfie dos
 * documentos sorteiam o gesto aqui, e cada foto do gesto se mede contra a foto de frente da
 * mesma tentativa, pelos 5 pontos que o InsightFace Server devolve (InsightFaceService::
 * medidas). Medir contra a foto de frente, e não contra a galeria, é o que deixa a conta
 * valer para qualquer rosto: o nariz de cada um fica num lugar.
 *
 * O piscar saiu: os 5 pontos não mostram o olho fechado.
 *
 * As réguas são mais folgadas que as da tela (components/midia/rosto.js), que mede pela malha
 * da Human: a tela só manda a foto quando ela mesma viu o gesto, e o servidor não recusa o
 * gesto que a tela aceitou por diferença de medida. A tela mede pelos cantos de fora dos olhos;
 * aqui, pelo meio dos olhos, que ficam mais perto: a mesma virada dá um número maior aqui.
 */
class RostoGestoService
{
    const GESTOS = ['esquerda', 'direita', 'cima'];

    /** Virar o rosto: uns 20 graus, em distâncias entre os olhos. */
    const VIRADA_MIN = 0.15;

    /** Levantar a cabeça: uns 10 graus. */
    const LEVANTAR_MIN = 0.08;

    /** A foto de frente: o nariz perto do meio dos olhos. */
    const FRENTE_MAX = 0.20;

    /**
     * A foto do gesto é da mesma pessoa da foto de frente: o rosto virado se parece menos
     * consigo mesmo, e pessoas diferentes não passaram de 0,35 nos testes da TASK-396.
     */
    const MESMO_ROSTO = 0.40;

    /** Sorteia os gestos, sem repetir, fora os de $fora (se sobrar algum). */
    public static function sortear(int $quantidade, array $fora = []): array
    {
        $disponiveis = array_values(array_diff(static::GESTOS, $fora)) ?: static::GESTOS;
        $gestos = [];
        for ($i = 0; $i < $quantidade && $disponiveis; $i++) {
            $k = random_int(0, count($disponiveis) - 1);
            $gestos[] = $disponiveis[$k];
            array_splice($disponiveis, $k, 1);
        }
        return $gestos;
    }

    /** O quanto a cabeça andou para o lado pedido, desde a foto de frente (positivo: o lado certo). */
    public static function medida(string $gesto, array $frente, array $agora): float
    {
        return round(match ($gesto) {
            'esquerda' => $agora['virada'] - $frente['virada'],
            'direita' => $frente['virada'] - $agora['virada'],
            'cima' => $frente['inclinacao'] - $agora['inclinacao'],
            default => 0.0,
        }, 4);
    }

    public static function cumpriu(string $gesto, array $frente, array $agora): bool
    {
        $minimo = $gesto === 'cima' ? static::LEVANTAR_MIN : static::VIRADA_MIN;
        return in_array($gesto, static::GESTOS, true) && static::medida($gesto, $frente, $agora) >= $minimo;
    }

    public static function deFrente(array $medidas): bool
    {
        return abs($medidas['virada']) <= static::FRENTE_MAX;
    }

    /** O que dizer quando a foto chegou e o gesto ainda não. */
    public static function falta(string $gesto): string
    {
        return match ($gesto) {
            'esquerda' => 'Vire mais o rosto para a sua esquerda.',
            'direita' => 'Vire mais o rosto para a sua direita.',
            'cima' => 'Levante mais a cabeça.',
            default => 'Faça o gesto pedido.',
        };
    }
}
