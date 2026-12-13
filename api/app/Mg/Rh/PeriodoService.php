<?php

namespace Mg\Rh;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Feriado\Feriado;

class PeriodoService
{
    const STATUS_ABERTO = 'A';
    const STATUS_FECHADO = 'F';
    const STATUS_COLABORADOR_ABERTO = 'A';
    const STATUS_COLABORADOR_ENCERRADO = 'E';

    const STATUS_DESCRICAO = [
        self::STATUS_ABERTO => 'Aberto',
        self::STATUS_FECHADO => 'Fechado',
    ];

    const STATUS_COLABORADOR_DESCRICAO = [
        self::STATUS_COLABORADOR_ABERTO => 'Aberto',
        self::STATUS_COLABORADOR_ENCERRADO => 'Encerrado',
    ];

    public static function calcularDiasUteis(Carbon $inicio, Carbon $fim): int
    {
        $feriados = Feriado::whereNull('inativo')
            ->whereBetween('data', [$inicio->format('Y-m-d'), $fim->format('Y-m-d')])
            ->pluck('data')
            ->map(fn($d) => Carbon::parse($d)->format('Y-m-d'))
            ->toArray();

        $feriadoSet = array_flip($feriados);
        $count = 0;
        $d = $inicio->copy();

        while ($d->lte($fim)) {
            // Seg a Sáb (0=dom) — exclui domingos e feriados
            if ($d->dayOfWeek !== Carbon::SUNDAY && !isset($feriadoSet[$d->format('Y-m-d')])) {
                $count++;
            }
            $d->addDay();
        }

        return $count;
    }

    /**
     * Trava a criação e a troca de datas de período até o fim da transação: duas
     * chamadas ao mesmo tempo (o robô das vendas) criavam o mesmo período duas
     * vezes (TASK-316). O banco também recusa sobreposição (EXCLUDE).
     */
    public static function travar(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(:chave)', ['chave' => 316001]);
    }

    /** Recusa as datas que encostam em outro período. */
    public static function recusaSobreposicao(Carbon $periodoinicial, Carbon $periodofinal, ?int $codperiodo = null): void
    {
        $sobreposicao = Periodo::where('codperiodo', '!=', $codperiodo ?? 0)
            ->where('periodoinicial', '<=', $periodofinal)
            ->where('periodofinal', '>=', $periodoinicial)
            ->exists();
        if ($sobreposicao) {
            throw new \Exception('Já existe um período que se sobrepõe às datas informadas.');
        }
    }

    public static function criar(array $data): Periodo
    {
        $periodoinicial = Carbon::parse($data['periodoinicial']);
        $periodofinal = Carbon::parse($data['periodofinal']);

        if ($periodofinal->lte($periodoinicial)) {
            throw new \Exception('periodofinal deve ser maior que periodoinicial.');
        }

        static::travar();
        static::recusaSobreposicao($periodoinicial, $periodofinal);

        $diasuteis = $data['diasuteis'] ?? static::calcularDiasUteis($periodoinicial, $periodofinal);

        $periodo = new Periodo([
            'periodoinicial' => $periodoinicial,
            'periodofinal' => $periodofinal,
            'diasuteis' => $diasuteis,
            'observacoes' => $data['observacoes'] ?? null,
            'status' => 'A',
        ]);
        $periodo->save();

        // Duplica colaboradores/setores/rubricas do último período
        $ultimo = Periodo::where('codperiodo', '!=', $periodo->codperiodo)
            ->orderBy('periodofinal', 'desc')
            ->first();

        if ($ultimo) {
            static::duplicarConteudo($ultimo, $periodo);
        }

        return $periodo->refresh();
    }

    public static function criarProximoPeriodo(Periodo $anterior): Periodo
    {
        $novoInicial = $anterior->periodoinicial->copy()->addMonth();
        $novoFinal = $anterior->periodofinal->copy()->addMonth();
        static::travar();
        static::recusaSobreposicao($novoInicial, $novoFinal);

        $periodo = new Periodo([
            'periodoinicial'         => $novoInicial,
            'periodofinal'           => $novoFinal,
            'diasuteis'              => static::calcularDiasUteis($novoInicial, $novoFinal),
            'observacoes'            => null,
            'status'                 => self::STATUS_ABERTO,
            'percentualmaxdesconto'  => $anterior->percentualmaxdesconto ?? 30,
        ]);
        $periodo->save();

        return $periodo->refresh();
    }

    public static function duplicarDoAnterior(int $codperiodo): Periodo
    {
        $origem = Periodo::findOrFail($codperiodo);

        $novoPeriodo = static::criarProximoPeriodo($origem);
        static::duplicarConteudo($origem, $novoPeriodo);

        return $novoPeriodo->refresh();
    }

    public static function importarEstruturaDoAnterior(int $codperiodo): Periodo
    {
        $destino = Periodo::findOrFail($codperiodo);

        if ($destino->status !== self::STATUS_ABERTO) {
            throw new \Exception('Somente períodos abertos podem receber importação.');
        }

        $origem = Periodo::where('codperiodo', '!=', $codperiodo)
            ->where('periodofinal', '<', $destino->periodoinicial)
            ->orderBy('periodofinal', 'desc')
            ->first();

        if (!$origem) {
            throw new \Exception('Não existe período anterior para importar.');
        }

        static::duplicarConteudo($origem, $destino);

        return $destino->refresh();
    }

    protected static function duplicarConteudo(Periodo $origem, Periodo $destino): void
    {
        // Duplicar indicadores e montar mapa antigo => novo
        $mapaIndicadores = [];
        $indicadoresOrigem = Indicador::where('codperiodo', $origem->codperiodo)->get();

        foreach ($indicadoresOrigem as $ind) {
            $novoInd = Indicador::firstOrNew([
                'codperiodo' => $destino->codperiodo,
                'tipo' => $ind->tipo,
                'codunidadenegocio' => $ind->codunidadenegocio,
                'codsetor' => $ind->codsetor,
                'codcolaborador' => $ind->codcolaborador,
            ]);
            $novoInd->meta = $ind->meta;
            if (!$novoInd->exists) {
                $novoInd->valoracumulado = 0;
            }
            $novoInd->save();
            $mapaIndicadores[$ind->codindicador] = $novoInd->codindicador;
        }

        // Duplicar PeriodoColaborador (somente colaboradores ativos)
        $periodosColaborador = PeriodoColaborador::where('codperiodo', $origem->codperiodo)->get();

        foreach ($periodosColaborador as $pc) {
            $colaboradorRescindido = DB::table('tblcolaborador')
                ->where('codcolaborador', $pc->codcolaborador)
                ->whereNotNull('rescisao')
                ->exists();

            if ($colaboradorRescindido) {
                continue;
            }

            $novoPC = PeriodoColaborador::firstOrNew([
                'codperiodo' => $destino->codperiodo,
                'codcolaborador' => $pc->codcolaborador,
            ]);
            if (!$novoPC->exists) {
                $novoPC->status = 'A';
                $novoPC->valortotal = 0;
            }
            // Copia o setor do colaborador (vínculo agora é 1:1 em tblperiodocolaborador)
            $novoPC->codsetor = $pc->codsetor;
            $novoPC->save();

            // Duplicar ColaboradorRubrica recorrentes
            $rubricas = ColaboradorRubrica::where('codperiodocolaborador', $pc->codperiodocolaborador)
                ->where('recorrente', true)
                ->get();

            foreach ($rubricas as $rubrica) {
                $novaRubrica = ColaboradorRubrica::firstOrNew([
                    'codperiodocolaborador' => $novoPC->codperiodocolaborador,
                    'descricao' => $rubrica->descricao,
                    'tipovalor' => $rubrica->tipovalor,
                    'recorrente' => true,
                ]);
                $novaRubrica->codrubrica = $rubrica->codrubrica;
                $novaRubrica->codindicador = isset($mapaIndicadores[$rubrica->codindicador])
                    ? $mapaIndicadores[$rubrica->codindicador]
                    : null;
                $novaRubrica->codindicadorcondicao = isset($mapaIndicadores[$rubrica->codindicadorcondicao])
                    ? $mapaIndicadores[$rubrica->codindicadorcondicao]
                    : null;
                $novaRubrica->percentual = $rubrica->percentual;
                $novaRubrica->valorfixo = $rubrica->valorfixo;
                $novaRubrica->valorunitario = $rubrica->valorunitario;
                $novaRubrica->quantidade = $rubrica->quantidade;
                // Dias no setor seguem: vazio pagaria a fatia cheia a quem só cobre alguns dias
                $novaRubrica->diastrabalhados = $rubrica->diastrabalhados;
                $novaRubrica->tipocondicao = $rubrica->tipocondicao;
                $novaRubrica->observacao = $rubrica->observacao;
                if (!$novaRubrica->exists) {
                    $novaRubrica->valorcalculado = 0;
                    $novaRubrica->concedido = true;
                }
                $novaRubrica->save();
            }
        }

        // Recalcula rubricas do período destino
        CalculoRubricaService::calcular($destino->codperiodo);
    }

    public static function atualizar(int $codperiodo, array $data): Periodo
    {
        $periodo = Periodo::findOrFail($codperiodo);

        // Validar datas se alteradas
        if (isset($data['periodoinicial']) || isset($data['periodofinal'])) {
            $periodoinicial = Carbon::parse($data['periodoinicial'] ?? $periodo->periodoinicial);
            $periodofinal = Carbon::parse($data['periodofinal'] ?? $periodo->periodofinal);

            if ($periodofinal->lte($periodoinicial)) {
                throw new \Exception('periodofinal deve ser maior que periodoinicial.');
            }

            static::travar();
            static::recusaSobreposicao($periodoinicial, $periodofinal, $codperiodo);
            static::recusaPontoGravado($periodo, 'trocar as datas');

            // Recalcular diasuteis se não informado explicitamente
            if (!isset($data['diasuteis'])) {
                $data['diasuteis'] = static::calcularDiasUteis($periodoinicial, $periodofinal);
            }
        }

        $periodo->fill($data);
        $periodo->save();

        CalculoRubricaService::calcular($codperiodo);

        return $periodo->refresh();
    }

    public static function excluir(int $codperiodo): void
    {
        $periodo = Periodo::findOrFail($codperiodo);
        static::recusaPontoGravado($periodo, 'excluir');

        // Apagar rubricas, setores, colaboradores e indicadores do período
        $pcs = PeriodoColaborador::where('codperiodo', $codperiodo)->get();
        foreach ($pcs as $pc) {
            ColaboradorRubrica::where('codperiodocolaborador', $pc->codperiodocolaborador)->delete();
        }
        PeriodoColaborador::where('codperiodo', $codperiodo)->delete();
        Indicador::where('codperiodo', $codperiodo)->delete();
        $periodo->delete();
    }

    public static function fechar(int $codperiodo): Periodo
    {
        $periodo = Periodo::findOrFail($codperiodo);

        if ($periodo->status !== 'A') {
            throw new \Exception('Somente períodos com status A (aberto) podem ser fechados.');
        }

        $periodo->status = 'F';
        $periodo->save();

        return $periodo;
    }

    public static function reabrir(int $codperiodo): Periodo
    {
        $periodo = Periodo::findOrFail($codperiodo);

        if ($periodo->status !== 'F') {
            throw new \Exception('Somente períodos com status F (fechado) podem ser reabertos.');
        }

        $periodo->status = 'A';
        $periodo->save();

        return $periodo;
    }

    /** O ponto do período fechado ou com ciente segura as datas (TASK-316). */
    protected static function recusaPontoGravado(Periodo $periodo, string $acao): void
    {
        $ponto = DB::selectOne('
            SELECT p.pontofechado,
                EXISTS (SELECT 1 FROM tblpontodia d WHERE d.codperiodo = p.codperiodo) AS dias,
                EXISTS (SELECT 1 FROM tblpontociente c WHERE c.codperiodo = p.codperiodo) AS cientes
            FROM tblperiodo p WHERE p.codperiodo = :cod
        ', ['cod' => $periodo->codperiodo]);
        if ($ponto && ($ponto->pontofechado || $ponto->dias || $ponto->cientes)) {
            throw new \Exception("O ponto deste período já foi fechado: não dá para {$acao}.");
        }
    }
}
