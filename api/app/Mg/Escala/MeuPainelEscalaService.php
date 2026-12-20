<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Rh\MeuPainelService;

/**
 * Minha escala, no Meu Painel do colaborador (doc-10, fase 3).
 *
 * O colaborador só vê semana publicada: a de rascunho aparece como "Ainda
 * não publicada". O dia alterado depois da publicação leva o selo "mudou".
 */
class MeuPainelEscalaService
{
    const SEMANAS = 3;

    public static function painel(): array
    {
        $col = MeuPainelService::resolverColaborador();
        if (!$col) {
            abort(404, 'Você não tem cadastro de colaborador.');
        }
        $hoje = Carbon::today();
        $ini = E::segunda($hoje);
        $fim = $ini->copy()->addWeeks(static::SEMANAS)->subDay();
        $dados = collect(E::colaboradores($hoje, $hoje))->firstWhere('codcolaborador', (int) $col->codcolaborador);

        $dias = E::diasGravados([(int) $col->codcolaborador], $ini->copy()->subWeeks(5), $fim)[(int) $col->codcolaborador] ?? [];
        $afast = E::afastamentos([(int) $col->codcolaborador], $ini, $fim)[(int) $col->codcolaborador] ?? [];
        $nomeUnidade = DB::table('tblunidadenegocio')->pluck('descricao', 'codunidadenegocio')->all();
        $nomeSetor = DB::table('tblsetor')->pluck('setor', 'codsetor')->all();

        $semanas = [];
        $proximaFolga = null;
        for ($i = 0; $i < static::SEMANAS; $i++) {
            $s = $ini->copy()->addWeeks($i);
            $publicada = false;
            $mudou = null;
            $linhas = [];
            for ($d = 0; $d < 7; $d++) {
                $data = $s->copy()->addDays($d)->toDateString();
                $dia = $dias[$data] ?? null;
                if ($dia && $dia->status === 'P') {
                    $publicada = true;
                }
                $mot = E::afastamentoNoDia($afast, $data);
                $linha = static::linha($data, $dia, $mot, $dados, $nomeUnidade, $nomeSetor);
                if ($dia && $dia->status === 'P') {
                    // mudou depois de publicada (TASK-339: sem histórico, vale a última alteração)
                    if ($dia->alterada && (!$mudou || $dia->alteracao > $mudou)) {
                        $mudou = $dia->alteracao;
                    }
                    // o domingo é folga como as outras: pode ser a próxima
                    if ($dia->tipo === 'F' && !$mot && $data >= $hoje->toDateString() && !$proximaFolga) {
                        $proximaFolga = $data;
                    }
                }
                $linhas[] = $linha;
            }
            $semanas[] = [
                'inicio' => $s->toDateString(),
                'fim' => $s->copy()->addDays(6)->toDateString(),
                'publicada' => $publicada,
                'mudou' => $mudou ? substr($mudou, 0, 10) : null,
                'dias' => $publicada ? $linhas : [],
            ];
        }

        // folgas do mês (o do sábado da semana atual)
        [$ano, $mes] = array_map('intval', explode('-', E::mesDaSemana($ini)));
        $tiradas = 0;
        $devidas = 0;
        if ($dados) {
            $segundas = E::semanasDoMes($ano, $mes);
            $diasMes = E::diasGravados([(int) $col->codcolaborador], $segundas[0], end($segundas)->copy()->addDays(6))[(int) $col->codcolaborador] ?? [];
            $afMes = E::afastamentos([(int) $col->codcolaborador], $segundas[0], end($segundas)->copy()->addDays(6))[(int) $col->codcolaborador] ?? [];
            foreach ($segundas as $s) {
                $tem = false;
                for ($d = 0; $d < 7; $d++) {
                    $data = $s->copy()->addDays($d)->toDateString();
                    $dia = $diasMes[$data] ?? null;
                    if ($dia && $dia->status === 'P') {
                        $tem = true;
                        // a folga em dia de afastamento não conta, como na coluna Folgas do mês
                        if ($dia->tipo === 'F' && !E::afastamentoNoDia($afMes, $data)) {
                            $tiradas++;
                        }
                    }
                }
                if ($tem) {
                    $devidas += E::folgasDevidas($dados, $afMes, $s);
                }
            }
        }

        $cientes = DB::select("
            SELECT c.codescalaciente, c.descricao, c.assinado, c.criacao, s.inicio
            FROM tblescalaciente c
            JOIN tblescalasemana s ON s.codescalasemana = c.codescalasemana
            WHERE c.codcolaborador = :cod
            ORDER BY c.assinado IS NULL DESC, c.criacao DESC
            LIMIT 12
        ", ['cod' => $col->codcolaborador]);

        return [
            'codcolaborador' => (int) $col->codcolaborador,
            // sem setor no período do RH o colaborador fica fora da escala, mas tem nome
            'nome' => $dados->pessoa ?? DB::table('tblpessoa')->where('codpessoa', $col->codpessoa)->value('pessoa'),
            'cargo' => $dados->cargo ?? null,
            'setor' => $dados->setor ?? null,
            'unidade' => $dados ? ($nomeUnidade[$dados->codunidadenegocio] ?? null) : null,
            'proximafolga' => $proximaFolga,
            'mes' => sprintf('%04d-%02d', $ano, $mes),
            'tiradas' => $tiradas,
            'devidas' => $devidas,
            'semanas' => $semanas,
            'cientes' => array_map(fn($c) => [
                'codescalaciente' => (int) $c->codescalaciente,
                'descricao' => $c->descricao,
                'assinado' => $c->assinado,
                'criacao' => $c->criacao,
                'inicio' => $c->inicio,
            ], $cientes),
        ];
    }

    /**
     * Um dia da escala como o colaborador vê, no Minha escala e na janela do
     * ciente: o onde, o motivo e o selo de mudou só na semana publicada.
     * $dia é a linha do E::diasGravados.
     */
    public static function linha(string $data, ?object $dia, ?string $afastamento, ?object $dados, array $nomeUnidade, array $nomeSetor): array
    {
        $linha = [
            'data' => $data,
            'tipo' => $dia->tipo ?? null,
            'horario' => $dia->horario ?? null,
            'onde' => null,
            'afastamento' => $afastamento,
            'motivo' => null,
            'mudou' => false,
        ];
        if ($dia && $dia->status === 'P') {
            // cada turno no seu setor (TASK-339); sem turno, o setor do cadastro
            $lugares = [];
            foreach ($dia->turnos ?: [null] as $t) {
                $ondeU = $t['codunidadenegocio'] ?? ($dados->codunidadenegocio ?? null);
                $ondeS = $t['codsetor'] ?? ($dados->codsetor ?? null);
                $lugares[] = trim(($nomeSetor[$ondeS] ?? '') . ' · ' . ($nomeUnidade[$ondeU] ?? ''), ' ·');
            }
            $linha['onde'] = implode(' / ', array_unique(array_filter($lugares))) ?: null;
            if ($dia->alterada) {
                $linha['mudou'] = true;
                $linha['motivo'] = $dia->motivo;
            }
        }
        return $linha;
    }
}
