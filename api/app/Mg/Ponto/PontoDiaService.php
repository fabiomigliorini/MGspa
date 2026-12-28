<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * O dia do ponto (TASK-339, doc-12): a escala viva e a conta gravada. Um por
 * colaborador e data (tblpontodia), com os turnos (tblpontodiahorario, cada um no
 * seu setor), as contas (tblpontodiatotalizador) e as batidas (tblbatida.codpontodia).
 *
 * A conta do ponto é a sugestão. Sem correcao, o ponto regrava a carga e os
 * totalizadores do dia do período aberto; com correcao, ficam os do RH. No
 * período fechado, ou com o ponto do colaborador fechado, nada se regrava.
 */
class PontoDiaService
{
    /** O motivo do dia que nasceu da batida, sem escala. */
    const MOTIVO_BATIDA = 'Batida em dia sem escala';

    // ------------------------------------------------------------------
    // Turnos
    // ------------------------------------------------------------------

    /**
     * Os turnos dos dias, na ordem: [codpontodia => [[entrada, saida, codsetor,
     * setor, codtiposetor, codunidadenegocio, unidade]]], entrada e saída em HH:MM.
     */
    public static function turnos(array $codpontodias): array
    {
        $codpontodias = array_values(array_unique(array_map('intval', $codpontodias)));
        if (!$codpontodias) {
            return [];
        }
        $ret = [];
        foreach (array_chunk($codpontodias, 5000) as $lote) {
            foreach (DB::select('
                SELECT h.codpontodia, to_char(h.entrada, \'HH24:MI\') AS entrada, to_char(h.saida, \'HH24:MI\') AS saida,
                    h.codsetor, s.setor, s.codtiposetor, s.codunidadenegocio, u.descricao AS unidade
                FROM tblpontodiahorario h
                JOIN tblsetor s ON s.codsetor = h.codsetor
                JOIN tblunidadenegocio u ON u.codunidadenegocio = s.codunidadenegocio
                WHERE h.codpontodia IN (' . implode(',', $lote) . ')
                ORDER BY h.codpontodia, h.entrada
            ') as $t) {
                $ret[(int) $t->codpontodia][] = [
                    'entrada' => $t->entrada,
                    'saida' => $t->saida,
                    'codsetor' => (int) $t->codsetor,
                    'setor' => $t->setor,
                    'codtiposetor' => $t->codtiposetor !== null ? (int) $t->codtiposetor : null,
                    'codunidadenegocio' => (int) $t->codunidadenegocio,
                    'unidade' => $t->unidade,
                ];
            }
        }
        return $ret;
    }

    /**
     * Grava os turnos do dia no lugar dos que tinha: [[entrada, saida, codsetor], ...]
     * em HH:MM. O turno sem setor fica no $codsetor. Marca o dia como alterado.
     */
    public static function salvarTurnos(int $codpontodia, string $data, array $trechos, int $codsetor): void
    {
        DB::delete('DELETE FROM tblpontodiahorario WHERE codpontodia = :cod', ['cod' => $codpontodia]);
        foreach ($trechos as $t) {
            DB::insert('
                INSERT INTO tblpontodiahorario (codpontodia, entrada, saida, codsetor, codusuariocriacao, codusuarioalteracao)
                VALUES (:cod, :entrada, :saida, :setor, :u1, :u2)
            ', [
                'cod' => $codpontodia,
                'entrada' => "{$data} {$t[0]}:00",
                'saida' => "{$data} {$t[1]}:00",
                'setor' => (int) (($t[2] ?? null) ?: $codsetor),
                'u1' => Auth::id(),
                'u2' => Auth::id(),
            ]);
        }
    }

    /** O setor do colaborador no último período do RH que começou até a data. */
    public static function setorDoCadastro(int $codcolaborador, string $data): ?object
    {
        return DB::selectOne("
            SELECT s.codsetor, s.codunidadenegocio
            FROM tblperiodocolaborador pc
            JOIN tblperiodo per ON per.codperiodo = pc.codperiodo
            JOIN tblsetor s ON s.codsetor = pc.codsetor
            WHERE pc.codcolaborador = :cod AND per.periodoinicial <= :data
            ORDER BY per.periodoinicial DESC, per.codperiodo DESC
            LIMIT 1
        ", ['cod' => $codcolaborador, 'data' => $data . ' 23:59:59']);
    }

    /**
     * A semana da escala da unidade, para o dia que nasce fora da montagem: a que
     * existe, ou, a partir do início do ponto, uma publicada (o dia já aconteceu ou o RH
     * decidiu). Antes do início do ponto não nasce semana. Sai com a TASK-341.
     */
    private static function semanaDaUnidade(int $codunidadenegocio, string $data): ?int
    {
        $segunda = E::segunda($data)->toDateString();
        if ($data >= PontoService::inicio()) {
            DB::insert("
                INSERT INTO tblescalasemana (codunidadenegocio, inicio, status, publicacao, codusuariopublicacao,
                    codusuariocriacao, codusuarioalteracao)
                VALUES (:uni, :ini, 'P', now(), :u1, :u2, :u3)
                ON CONFLICT (codunidadenegocio, inicio) DO NOTHING
            ", ['uni' => $codunidadenegocio, 'ini' => $segunda, 'u1' => Auth::id(), 'u2' => Auth::id(), 'u3' => Auth::id()]);
        }
        $s = DB::selectOne('SELECT codescalasemana FROM tblescalasemana WHERE codunidadenegocio = :uni AND inicio = :ini',
            ['uni' => $codunidadenegocio, 'ini' => $segunda]);
        return $s ? (int) $s->codescalasemana : null;
    }

    /** A carga do dia de trabalho pelo cargo (carga semanal ÷ 5), em minutos. */
    public static function cargaDoCargo(int $codcolaborador, string $data): int
    {
        $cc = DB::selectOne('
            SELECT cargasemanal FROM tblcolaboradorcargo
            WHERE codcolaborador = :cod AND inicio <= :data
            ORDER BY inicio DESC LIMIT 1
        ', ['cod' => $codcolaborador, 'data' => $data]);
        return (int) round((float) ($cc->cargasemanal ?? 42) * 60 / 5);
    }

    // ------------------------------------------------------------------
    // As batidas apontam para o dia
    // ------------------------------------------------------------------

    /**
     * Liga ao dia do ponto as batidas do relógio sem dia de [ini, fim]: a de até as 5h
     * é do dia anterior. O dono é quem tinha o PIS no dia; a batida cujo dono não tem
     * o dia fica sem dia. A incluída e a do celular já nascem no dia.
     */
    public static function ligarBatidas(string $ini, string $fim, ?array $codcolaboradores = null): int
    {
        $virada = (int) PontoApuracaoService::VIRADA;
        $filtro = '';
        if ($codcolaboradores !== null) {
            $codcolaboradores = array_values(array_unique(array_map('intval', $codcolaboradores)));
            if (!$codcolaboradores) {
                return 0;
            }
            $filtro = 'AND d.codcolaborador IN (' . implode(',', $codcolaboradores) . ')';
        }
        return DB::affectingStatement("
            UPDATE tblbatida b
            SET codpontodia = d.codpontodia
            FROM tblpontodia d
            WHERE b.codpontodia IS NULL
              AND b.batida >= :ini AND b.batida < :fim
              AND b.pis IS NOT NULL
              AND d.data = (b.batida - interval '{$virada} minutes')::date
              AND d.codcolaborador = (
                  SELECT c.codcolaborador
                  FROM tblcolaborador c
                  JOIN tblpessoa p ON p.codpessoa = c.codpessoa
                  WHERE p.pispasep = b.pis
                    AND c.contratacao <= (b.batida - interval '{$virada} minutes')::date
                    AND (c.rescisao IS NULL OR c.rescisao >= (b.batida - interval '{$virada} minutes')::date)
                  ORDER BY c.contratacao DESC, c.codcolaborador DESC
                  LIMIT 1
              )
              {$filtro}
        ", [
            'ini' => $ini . ' 00:00:00',
            'fim' => Carbon::parse($fim)->addDays(2)->toDateString() . ' 00:00:00',
        ]);
    }

    // ------------------------------------------------------------------
    // A conta gravada
    // ------------------------------------------------------------------

    /**
     * Regrava a carga e os totalizadores dos dias passados de [ini, fim] que o RH
     * não corrigiu, com a conta do ponto, e as ocorrências de todos, também dos
     * corrigidos (TASK-375). O período fechado não muda. No fechamento, o domingo
     * guarda o DSR da semana (o totalizador dsr, também no domingo corrigido; sem o
     * dia, ganha o dia de folga). Devolve quantos mudaram.
     */
    public static function regravar(array $codcolaboradores, string $ini, string $fim, bool $fechando = false): int
    {
        $codcolaboradores = array_values(array_unique(array_map('intval', $codcolaboradores)));
        if (!$codcolaboradores) {
            return 0;
        }
        $ini = max($ini, PontoService::inicio());
        if (!$fechando && ($fechado = PontoService::ultimoDiaFechado()) && $fechado >= $ini) {
            $ini = Carbon::parse($fechado)->addDay()->toDateString();
        }
        if ($ini > $fim) {
            return 0;
        }
        $mudaram = 0;
        foreach (array_chunk($codcolaboradores, 50) as $lote) {
            $ap = PontoService::apuracoes($lote, Carbon::parse($ini), Carbon::parse($fim));
            foreach ($ap as $cod => $a) {
                $fechadoate = $a['ctx']['fechadoate'];
                foreach ($a['apuracao']['dias'] as $d) {
                    // o dia de hoje e o futuro ainda não têm conta
                    if ($d['futuro'] || $d['hoje'] || $d['data'] < $ini || $d['data'] > $fim) {
                        continue;
                    }
                    // o ponto do colaborador fechado não muda (TASK-379)
                    if ($fechadoate && $d['data'] <= $fechadoate) {
                        continue;
                    }
                    $codpontodia = $d['codpontodia'] ?? null;
                    $ocorrenciasMudaram = $codpontodia && static::gravarOcorrencias($codpontodia, $d['ocorrencias']);
                    if (!empty($d['corrigido']) || $d['situacao'] === 'fora') {
                        $mudaram += $ocorrenciasMudaram ? 1 : 0;
                        continue;
                    }
                    if (!$codpontodia) {
                        if (!$d['totalizadores']) {
                            continue;
                        }
                        $codpontodia = static::criar($cod, $d['data'], 'F', 'DSR');
                        if (!$codpontodia) {
                            continue;
                        }
                    }
                    $mudaram += static::gravarConta($codpontodia, (int) $d['cargasugerida'], $d['totalizadores'])
                        || $ocorrenciasMudaram ? 1 : 0;
                }
                if ($fechando) {
                    foreach ($a['apuracao']['semanas'] as $sem) {
                        if ($sem['fim'] >= $ini && $sem['fim'] <= $fim) {
                            static::gravarDsr($cod, $sem['fim'], $sem['dsr'] === 'desconta' ? (int) $sem['carga'] : 0);
                        }
                    }
                }
            }
        }
        return $mudaram;
    }

    /**
     * Regrava a conta dos dias que mudaram e dos que dependem deles: o dia de antes
     * (que era hoje na última batida dele), os 6 seguintes (interjornada e o 7º dia
     * seguido) e, no domingo, os 2 domingos seguintes (domingo sem folga, TASK-375).
     * $pares = [[codcolaborador, data], ...].
     */
    public static function recalcular(array $pares): int
    {
        if (!$pares) {
            return 0;
        }
        $cods = [];
        $ini = null;
        $fim = null;
        foreach ($pares as [$cod, $data]) {
            $cods[] = (int) $cod;
            $dt = Carbon::parse($data);
            $ate = $dt->copy()->addDays($dt->isSunday() ? 14 : 6)->toDateString();
            $de = $dt->copy()->subDay()->toDateString();
            $ini = $ini === null ? $de : min($ini, $de);
            $fim = $fim === null ? $ate : max($fim, $ate);
        }
        return static::regravar($cods, $ini, $fim);
    }

    /**
     * Grava a carga e os totalizadores do dia, se mudaram. Não mexe na alteração
     * do dia: a conta não é mudança da escala.
     */
    private static function gravarConta(int $codpontodia, int $carga, array $totalizadores): bool
    {
        $atual = DB::selectOne('SELECT carga FROM tblpontodia WHERE codpontodia = :cod', ['cod' => $codpontodia]);
        $linhas = DB::select('
            SELECT totalizador, percentual, minutos FROM tblpontodiatotalizador WHERE codpontodia = :cod
        ', ['cod' => $codpontodia]);
        $chave = fn($t) => $t['totalizador'] . '|' . ($t['percentual'] !== null
            ? PontoApuracaoService::chavePercentual((float) $t['percentual']) : '') . '|' . (int) $t['minutos'];
        $antes = array_map(fn($l) => $chave((array) $l), $linhas);
        $depois = array_map($chave, $totalizadores);
        sort($antes);
        sort($depois);
        if ($atual && (int) $atual->carga === $carga && $antes === $depois) {
            return false;
        }
        DB::update('UPDATE tblpontodia SET carga = :c WHERE codpontodia = :cod', ['c' => $carga, 'cod' => $codpontodia]);
        static::gravarTotalizadores($codpontodia, $totalizadores);
        return true;
    }

    /**
     * Grava as ocorrências do dia, se mudaram. A que o RH ignorou continua ignorada
     * com os mesmos minutos; com outros, volta a valer.
     */
    private static function gravarOcorrencias(int $codpontodia, array $ocorrencias): bool
    {
        $atuais = [];
        foreach (DB::select('
            SELECT codpontodiaocorrencia, ocorrencia, minutos, ignorada, minutosignorada
            FROM tblpontodiaocorrencia WHERE codpontodia = :cod
        ', ['cod' => $codpontodia]) as $l) {
            $atuais[$l->ocorrencia] = $l;
        }
        $mudou = false;
        foreach ($ocorrencias as $o) {
            $minutos = (int) $o['minutos'];
            $l = $atuais[$o['ocorrencia']] ?? null;
            unset($atuais[$o['ocorrencia']]);
            if (!$l) {
                DB::insert('
                    INSERT INTO tblpontodiaocorrencia
                        (codpontodia, ocorrencia, minutos, codusuariocriacao, codusuarioalteracao)
                    VALUES (:cod, :o, :m, :u1, :u2)
                ', ['cod' => $codpontodia, 'o' => $o['ocorrencia'], 'm' => $minutos, 'u1' => Auth::id(),
                    'u2' => Auth::id()]);
                $mudou = true;
                continue;
            }
            $volta = $l->ignorada !== null && (int) $l->minutosignorada !== $minutos;
            if ((int) $l->minutos === $minutos && !$volta) {
                continue;
            }
            $limpa = $volta ? ', ignorada = NULL, codusuarioignorada = NULL, minutosignorada = NULL' : '';
            DB::update("
                UPDATE tblpontodiaocorrencia SET minutos = :m, alteracao = now(), codusuarioalteracao = :u{$limpa}
                WHERE codpontodiaocorrencia = :id
            ", ['m' => $minutos, 'u' => Auth::id(), 'id' => $l->codpontodiaocorrencia]);
            $mudou = true;
        }
        foreach ($atuais as $l) {
            DB::delete('DELETE FROM tblpontodiaocorrencia WHERE codpontodiaocorrencia = :id',
                ['id' => $l->codpontodiaocorrencia]);
            $mudou = true;
        }
        return $mudou;
    }

    /** O DSR descontado da semana, no domingo (no fechamento): o totalizador dsr com os minutos, ou nenhum. */
    private static function gravarDsr(int $codcolaborador, string $domingo, int $minutos): void
    {
        $codpontodia = static::codpontodia($codcolaborador, $domingo);
        if (!$codpontodia) {
            if (!$minutos || !($codpontodia = static::criar($codcolaborador, $domingo, 'F', 'DSR'))) {
                return;
            }
        }
        DB::delete("DELETE FROM tblpontodiatotalizador WHERE codpontodia = :cod AND totalizador = 'dsr'",
            ['cod' => $codpontodia]);
        if ($minutos) {
            static::gravarTotalizadores($codpontodia, [PontoApuracaoService::totalizador('dsr', null, $minutos)], false);
        }
    }

    private static function gravarTotalizadores(int $codpontodia, array $totalizadores, bool $apaga = true): void
    {
        if ($apaga) {
            DB::delete('DELETE FROM tblpontodiatotalizador WHERE codpontodia = :cod', ['cod' => $codpontodia]);
        }
        foreach ($totalizadores as $t) {
            DB::insert('
                INSERT INTO tblpontodiatotalizador
                    (codpontodia, totalizador, percentual, minutos, codusuariocriacao, codusuarioalteracao)
                VALUES (:cod, :t, :p, :m, :u1, :u2)
            ', ['cod' => $codpontodia, 't' => $t['totalizador'], 'p' => $t['percentual'], 'm' => (int) $t['minutos'],
                'u1' => Auth::id(), 'u2' => Auth::id()]);
        }
    }

    /**
     * O RH assume a conta do dia: a carga e os totalizadores dele, no lugar dos do
     * ponto. A conta do ponto não sobrescreve mais o dia até desfazer.
     */
    public static function gravarCorrecao(int $codpontodia, int $carga, array $totalizadores): void
    {
        DB::update('
            UPDATE tblpontodia SET carga = :c, correcao = now(), codusuariocorrecao = :u WHERE codpontodia = :cod
        ', ['c' => $carga, 'u' => Auth::id(), 'cod' => $codpontodia]);
        static::gravarTotalizadores($codpontodia, $totalizadores);
    }

    /** Volta a conta do ponto no dia. */
    public static function desfazerCorrecao(int $codpontodia): void
    {
        DB::update('
            UPDATE tblpontodia SET correcao = NULL, codusuariocorrecao = NULL WHERE codpontodia = :cod
        ', ['cod' => $codpontodia]);
    }

    // ------------------------------------------------------------------
    // O dia
    // ------------------------------------------------------------------

    /**
     * O dia que deixou de ser folga não compensa mais o domingo ou o feriado
     * trabalhado: a ligação sai e ele volta a pedir a folga a mais.
     */
    public static function soltarFolgaAMais(int $codpontodia): void
    {
        $c = DB::selectOne("
            UPDATE tblpontodia f SET codpontodiacompensada = NULL
            FROM tblpontodia c
            WHERE f.codpontodia = :cod AND f.tipo <> 'F' AND c.codpontodia = f.codpontodiacompensada
            RETURNING c.codcolaborador, c.data
        ", ['cod' => $codpontodia]);
        if ($c) {
            static::regravar([(int) $c->codcolaborador], $c->data, $c->data);
        }
    }

    /**
     * O dia que nasceu da batida e ficou sem batida não aconteceu: sai. Fica o que
     * o RH mexeu (escala, correção, folga a mais).
     */
    public static function apagarSemBatida(?int $codpontodia): void
    {
        if (!$codpontodia) {
            return;
        }
        DB::delete('
            DELETE FROM tblpontodia d
            WHERE d.codpontodia = :cod
              AND d.motivo = :motivo
              AND d.correcao IS NULL
              AND d.codpontodiacompensada IS NULL
              AND NOT EXISTS (SELECT 1 FROM tblbatida b WHERE b.codpontodia = d.codpontodia)
        ', ['cod' => $codpontodia, 'motivo' => static::MOTIVO_BATIDA]);
    }

    public static function codpontodia(int $codcolaborador, string $data): ?int
    {
        $d = DB::selectOne('SELECT codpontodia FROM tblpontodia WHERE codcolaborador = :col AND data = :data',
            ['col' => $codcolaborador, 'data' => $data]);
        return $d ? (int) $d->codpontodia : null;
    }

    /**
     * Cria o dia (se ainda não existe) com o tipo, a carga do cargo no dia de
     * trabalho e, no dia de trabalho, o horário padrão no setor do cadastro; sem
     * setor no período do RH, o dia nasce sem turno. Fora do contrato só nasce o dia
     * da batida ($daBatida): a batida sempre tem dia, que diz de quem ela é. Devolve
     * o dia (o que já existia, se for o caso) ou null.
     */
    public static function criar(int $codcolaborador, string $data, string $tipo, ?string $motivo,
        bool $daBatida = false): ?int
    {
        if ($cod = static::codpontodia($codcolaborador, $data)) {
            return $cod;
        }
        $col = DB::selectOne('SELECT contratacao, rescisao FROM tblcolaborador WHERE codcolaborador = :cod',
            ['cod' => $codcolaborador]);
        if (!$col) {
            return null;
        }
        if (!$daBatida && ($data < $col->contratacao || ($col->rescisao && $data > $col->rescisao))) {
            return null;
        }
        $setor = static::setorDoCadastro($codcolaborador, $data);
        $horario = [];
        if ($tipo === 'T' && $setor) {
            $horario = E::horariosPadrao([$codcolaborador])[$codcolaborador][Carbon::parse($data)->dayOfWeekIso] ?? [];
        }
        $novo = DB::selectOne("
            INSERT INTO tblpontodia (codescalasemana, codcolaborador, data, tipo, carga, motivo, codusuariocriacao,
                codusuarioalteracao)
            VALUES (:sem, :cod, :data, :tipo, :carga, :motivo, :u1, :u2)
            ON CONFLICT (codcolaborador, data) DO NOTHING
            RETURNING codpontodia
        ", [
            'sem' => $setor ? static::semanaDaUnidade((int) $setor->codunidadenegocio, $data) : null,
            'cod' => $codcolaborador, 'data' => $data, 'tipo' => $tipo,
            'carga' => $tipo === 'T' ? static::cargaDoCargo($codcolaborador, $data) : 0,
            'motivo' => $motivo, 'u1' => Auth::id(), 'u2' => Auth::id(),
        ]);
        if (!$novo) {
            return static::codpontodia($codcolaborador, $data);
        }
        if ($horario) {
            static::salvarTurnos((int) $novo->codpontodia, $data, $horario, (int) $setor->codsetor);
        }
        static::ligarBatidas($data, $data, [$codcolaborador]);
        return (int) $novo->codpontodia;
    }
}
