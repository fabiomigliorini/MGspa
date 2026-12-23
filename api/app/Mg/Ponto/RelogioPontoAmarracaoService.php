<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Colaborador;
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

    /**
     * Os colaboradores ativos (sem rescisão) e se cada um bate no relógio, um grupo por
     * unidade do setor no período atual, por nome; quem não tem setor no período vem no
     * fim, em "Sem unidade no período".
     */
    public static function colaboradoresDoRelogio(RelogioPonto $relogio): array
    {
        $linhas = DB::select('
            SELECT c.codcolaborador, c.codpessoa, p.pessoa, s.setor,
                u.codunidadenegocio, u.descricao AS unidade,
                EXISTS (
                    SELECT 1 FROM tblcolaboradorrelogioponto cr
                    WHERE cr.codcolaborador = c.codcolaborador
                      AND cr.codrelogioponto = :codrelogioponto
                ) AS marcado
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            LEFT JOIN LATERAL (
                SELECT pc.codsetor
                FROM tblperiodocolaborador pc
                JOIN tblperiodo pe ON pe.codperiodo = pc.codperiodo
                WHERE pc.codcolaborador = c.codcolaborador
                  AND current_date BETWEEN pe.periodoinicial::date AND pe.periodofinal::date
                ORDER BY pe.periodoinicial DESC
                LIMIT 1
            ) atual ON true
            LEFT JOIN tblsetor s ON s.codsetor = atual.codsetor
            LEFT JOIN tblunidadenegocio u ON u.codunidadenegocio = s.codunidadenegocio
            WHERE c.rescisao IS NULL
            ORDER BY u.descricao NULLS LAST, p.pessoa, c.codcolaborador
        ', ['codrelogioponto' => $relogio->codrelogioponto]);

        $grupos = [];
        foreach ($linhas as $l) {
            $chave = $l->codunidadenegocio ?? 0;
            if (!isset($grupos[$chave])) {
                $grupos[$chave] = [
                    'codunidadenegocio' => $l->codunidadenegocio ? (int) $l->codunidadenegocio : null,
                    'unidade' => $l->unidade ?? 'Sem unidade no período',
                    'colaboradores' => [],
                ];
            }
            $grupos[$chave]['colaboradores'][] = [
                'codcolaborador' => (int) $l->codcolaborador,
                'codpessoa' => (int) $l->codpessoa,
                'pessoa' => $l->pessoa,
                'setor' => $l->setor,
                'marcado' => (bool) $l->marcado,
            ];
        }
        return array_values($grupos);
    }

    /**
     * Grava quem bate no relógio, pela janela do relógio: dos colaboradores ativos, os que
     * vieram ficam e os outros saem. Quem a janela não mostra (com rescisão) não muda.
     */
    public static function definirColaboradores(RelogioPonto $relogio, array $codcolaboradores): void
    {
        $codcolaboradores = array_values(array_unique(array_map('intval', $codcolaboradores)));
        $ativos = array_map('intval', array_column(DB::select('
            SELECT codcolaborador FROM tblcolaborador WHERE rescisao IS NULL
        '), 'codcolaborador'));
        ColaboradorRelogioPonto::where('codrelogioponto', $relogio->codrelogioponto)
            ->whereIn('codcolaborador', array_diff($ativos, $codcolaboradores))
            ->delete();
        foreach (array_intersect($codcolaboradores, $ativos) as $cod) {
            ColaboradorRelogioPonto::firstOrCreate([
                'codcolaborador' => $cod,
                'codrelogioponto' => $relogio->codrelogioponto,
            ]);
        }
    }

    /**
     * Amarra um colaborador ao relógio, o "um por um" da sincronização. Recusa o relógio
     * lido por arquivo e o colaborador que já saiu.
     */
    public static function amarrar(RelogioPonto $relogio, Colaborador $colaborador): void
    {
        if (RelogioPontoService::porArquivo($relogio->modelo)) {
            abort(422, 'O relógio lido por arquivo não recebe colaborador.');
        }
        if ($colaborador->rescisao && Carbon::parse($colaborador->rescisao)->lt(Carbon::today())) {
            abort(422, "{$colaborador->Pessoa->pessoa}: colaborador com rescisão não bate em relógio.");
        }
        ColaboradorRelogioPonto::firstOrCreate([
            'codcolaborador' => $colaborador->codcolaborador,
            'codrelogioponto' => $relogio->codrelogioponto,
        ]);
    }

    /** Tira a amarração de um colaborador com o relógio. */
    public static function desamarrar(RelogioPonto $relogio, Colaborador $colaborador): void
    {
        ColaboradorRelogioPonto::where('codrelogioponto', $relogio->codrelogioponto)
            ->where('codcolaborador', $colaborador->codcolaborador)
            ->delete();
    }

    /** Desligado: sai de todos os relógios. */
    public static function desligado(int $codcolaborador): void
    {
        ColaboradorRelogioPonto::where('codcolaborador', $codcolaborador)->delete();
    }

    /**
     * O setor do colaborador no período foi gravado. Se a unidade é outra que a de antes
     * (o setor que ele tinha nesta linha, ou o do período anterior quando a linha é nova
     * ou estava sem setor),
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
        // linha nova ou sem setor até agora: a unidade de antes é a do período anterior
        $antes = $nova || !$codsetorAntes ? static::unidadeAnterior($pc) : static::unidadeDoSetor($codsetorAntes);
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
