<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Filial\UnidadeNegocio;
use Mg\Filial\UnidadeNegocioHorario;

/**
 * Horário da loja (doc-10): o padrão de cada dia, de segunda (1) a sábado (6), com o abre sábado,
 * e o horário de uma data (tblescalaabertura), que no sábado fechado e no domingo abre a loja.
 * O domingo não tem padrão.
 */
class EscalaLojaService
{
    /** [codunidadenegocio => [diasemana => [[ini, fim]]]] */
    public static function padroes(): array
    {
        $ret = [];
        $linhas = DB::table('tblunidadenegociohorario')->orderBy('inicio')->get();
        foreach ($linhas as $l) {
            $ret[(int) $l->codunidadenegocio][(int) $l->diasemana][] =
                [substr($l->inicio, 0, 5), substr($l->fim, 0, 5)];
        }
        foreach ($ret as &$r) {
            $r += E::horarioVazio();
            ksort($r);
        }
        return $ret;
    }

    /** Troca o horário padrão da loja e o abre sábado: $dias = [diasemana => [[ini, fim]]]. */
    public static function salvarPadrao(int $codunidadenegocio, array $dias, bool $abresabado): array
    {
        $unidade = UnidadeNegocio::find($codunidadenegocio);
        if (!$unidade) {
            abort(404, 'Unidade de negócio não encontrada.');
        }
        E::autorizaEditar($codunidadenegocio);
        UnidadeNegocioHorario::where('codunidadenegocio', $codunidadenegocio)->delete();
        foreach (range(1, 6) as $diasemana) {
            foreach (EscalaDiaService::normalizaHorario($dias[$diasemana] ?? []) as $t) {
                (new UnidadeNegocioHorario([
                    'codunidadenegocio' => $codunidadenegocio,
                    'diasemana' => $diasemana,
                    'inicio' => $t[0],
                    'fim' => $t[1],
                ]))->save();
            }
        }
        $unidade->abresabado = $abresabado;
        $unidade->save();
        return [
            'codunidadenegocio' => $codunidadenegocio,
            'abresabado' => $abresabado,
            'loja' => static::padroes()[$codunidadenegocio] ?? E::horarioVazio(),
        ];
    }

    /** Horário de cada data: [codunidadenegocio => [data => [[ini, fim]]]]; a abertura sem horário vem []. */
    public static function horariosData(Carbon $ini, Carbon $fim): array
    {
        $ret = [];
        $linhas = DB::table('tblescalaabertura')
            ->whereBetween('data', [$ini->toDateString(), $fim->toDateString()])
            ->get();
        foreach ($linhas as $l) {
            $ret[(int) $l->codunidadenegocio][$l->data] = $l->horario ? json_decode($l->horario, true) : [];
        }
        return $ret;
    }

    /**
     * A loja na data, para a tela do dia: o horário que vale (o da data; senão, se abre, o padrão do
     * dia da semana), se é o da data, e o padrão daquele dia da semana, que a janela sugere.
     */
    public static function naData(object $unidade, string $data, array $aberturas, array $horariosData, array $padroes): array
    {
        $cod = (int) $unidade->codunidadenegocio;
        $dow = Carbon::parse($data)->dayOfWeekIso;
        $padrao = $dow < 7 ? ($padroes[$cod][$dow] ?? []) : [];
        $especial = array_key_exists($data, $horariosData[$cod] ?? []);
        $abre = E::abre($unidade, $data, $aberturas);
        $horario = [];
        if ($especial && !empty($horariosData[$cod][$data])) {
            $horario = $horariosData[$cod][$data];
        } elseif ($abre) {
            $horario = $padrao;
        }
        return [
            'horario' => $horario,
            'especial' => $especial,
            'padrao' => $padrao,
            // o dia da semana abre sem precisar do horário da data
            'abrepadrao' => $dow < 6 || ($dow === 6 && (bool) $unidade->abresabado),
        ];
    }
}
