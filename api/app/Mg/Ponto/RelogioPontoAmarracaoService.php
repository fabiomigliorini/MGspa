<?php

namespace Mg\Ponto;

use Illuminate\Support\Facades\DB;
use Mg\Rh\PeriodoColaborador;

/**
 * Quem bate em qual relógio de ponto (TASK-359). Duas amarrações:
 * - unidade × relógio: as unidades que batem em cada relógio (cadastro do relógio);
 * - colaborador × relógio: os relógios em que cada um bate (cadastro do colaborador),
 *   a lista que o Sincronizar usa.
 * Quando o colaborador entra numa unidade (o setor dele no período passa a ser de outra
 * unidade), ganha os relógios dela; os que já tinha ficam. Sai de todos só quando é
 * desligado. Fora isso, quem inclui e tira é o RH, à mão.
 */
class RelogioPontoAmarracaoService
{
    /** Grava as unidades que batem no relógio: as que não vieram saem. */
    public static function definirUnidades(RelogioPonto $relogio, array $codunidadenegocios): void
    {
        $codunidadenegocios = array_values(array_unique(array_map('intval', $codunidadenegocios)));
        $relogio->RelogioPontoUnidadeNegocioS()
            ->whereNotIn('codunidadenegocio', $codunidadenegocios)
            ->delete();
        foreach ($codunidadenegocios as $cod) {
            RelogioPontoUnidadeNegocio::firstOrCreate([
                'codrelogioponto' => $relogio->codrelogioponto,
                'codunidadenegocio' => $cod,
            ]);
        }
    }

    /** Grava os relógios do colaborador, à mão: os que não vieram saem. */
    public static function definirRelogios(int $codcolaborador, array $codrelogiopontos): void
    {
        $codrelogiopontos = array_values(array_unique(array_map('intval', $codrelogiopontos)));
        ColaboradorRelogioPonto::where('codcolaborador', $codcolaborador)
            ->whereNotIn('codrelogioponto', $codrelogiopontos)
            ->delete();
        static::incluir($codcolaborador, $codrelogiopontos);
    }

    /** Desligado: sai de todos os relógios. */
    public static function desligado(int $codcolaborador): void
    {
        ColaboradorRelogioPonto::where('codcolaborador', $codcolaborador)->delete();
    }

    /**
     * O setor do colaborador no período foi gravado. Se a unidade é outra que a de antes
     * (o setor que ele tinha nesta linha, ou o do período anterior quando a linha é nova),
     * ele entrou na unidade: ganha os relógios ativos dela. Copiar o setor para o período
     * novo não muda a unidade, e o que o RH tirou à mão não volta.
     */
    public static function setorGravado(PeriodoColaborador $pc, ?int $codsetorAntes, bool $nova): void
    {
        if (!$pc->codsetor) {
            return;
        }
        $unidade = static::unidadeDoSetor($pc->codsetor);
        if (!$unidade) {
            return;
        }
        $antes = $nova ? static::unidadeAnterior($pc) : static::unidadeDoSetor($codsetorAntes);
        if ($antes === $unidade) {
            return;
        }
        // com a rescisão gravada ele está desligado, mesmo trabalhando o aviso
        $ativo = DB::selectOne('
            SELECT 1 AS ok FROM tblcolaborador WHERE codcolaborador = :cod AND rescisao IS NULL
        ', ['cod' => $pc->codcolaborador]);
        if (!$ativo) {
            return;
        }
        $relogios = DB::select('
            SELECT ru.codrelogioponto
            FROM tblrelogiopontounidadenegocio ru
            JOIN tblrelogioponto r ON r.codrelogioponto = ru.codrelogioponto
            WHERE ru.codunidadenegocio = :unidade AND r.inativo IS NULL
        ', ['unidade' => $unidade]);
        static::incluir($pc->codcolaborador, array_column($relogios, 'codrelogioponto'));
    }

    private static function incluir(int $codcolaborador, array $codrelogiopontos): void
    {
        foreach ($codrelogiopontos as $cod) {
            ColaboradorRelogioPonto::firstOrCreate([
                'codcolaborador' => $codcolaborador,
                'codrelogioponto' => (int) $cod,
            ]);
        }
    }

    private static function unidadeDoSetor(?int $codsetor): ?int
    {
        if (!$codsetor) {
            return null;
        }
        $s = DB::selectOne('SELECT codunidadenegocio FROM tblsetor WHERE codsetor = :cod', ['cod' => $codsetor]);
        return $s?->codunidadenegocio ? (int) $s->codunidadenegocio : null;
    }

    /** A unidade do setor do colaborador no período anterior a este, se tinha. */
    private static function unidadeAnterior(PeriodoColaborador $pc): ?int
    {
        $s = DB::selectOne('
            SELECT s.codunidadenegocio
            FROM tblperiodocolaborador pc
            JOIN tblperiodo p ON p.codperiodo = pc.codperiodo
            JOIN tblsetor s ON s.codsetor = pc.codsetor
            WHERE pc.codcolaborador = :codcolaborador
              AND pc.codperiodocolaborador <> :codpc
              AND p.periodoinicial < (SELECT periodoinicial FROM tblperiodo WHERE codperiodo = :codperiodo)
            ORDER BY p.periodoinicial DESC
            LIMIT 1
        ', [
            'codcolaborador' => $pc->codcolaborador,
            'codpc' => $pc->codperiodocolaborador,
            'codperiodo' => $pc->codperiodo,
        ]);
        return $s?->codunidadenegocio ? (int) $s->codunidadenegocio : null;
    }
}
