<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tratamento das batidas (TASK-312, TASK-316, Portaria 671 arts. 74 e 82): a batida
 * do relógio nunca muda nem some. O RH inclui a que faltou, com motivo, ligada ao
 * colaborador (sem depender do PIS), e desconsidera a que não vale, com motivo. A
 * incluída pode ser excluída enquanto o período estiver aberto: ela é nossa, não do
 * relógio. Quem fez fica gravado. A batida pertence a um dia do ponto
 * (tblbatida.codpontodia, TASK-339), que o RH pode mudar; cada mudança regrava a
 * conta do dia.
 */
class PontoBatidaService
{
    /** O dia do ponto a que a batida pertence: até as 5h ainda é o dia anterior. */
    public static function diaDaBatida(string $batida): string
    {
        return Carbon::parse($batida)->subMinutes(PontoApuracaoService::VIRADA)->toDateString();
    }

    /** O dia do ponto da batida: o dia a que está ligada, ou pela virada das 5h. */
    public static function diaDe(object $b): string
    {
        if ($b->codpontodia) {
            $d = DB::selectOne('SELECT data FROM tblpontodia WHERE codpontodia = :cod', ['cod' => $b->codpontodia]);
            if ($d) {
                return $d->data;
            }
        }
        return static::diaDaBatida($b->batida);
    }

    public static function buscar(int $codbatida): object
    {
        // de quem é: o colaborador do dia da batida (TASK-342)
        $b = DB::selectOne('
            SELECT b.*, d.codcolaborador
            FROM tblbatida b
            LEFT JOIN tblpontodia d ON d.codpontodia = b.codpontodia
            WHERE b.codbatida = :cod
        ', ['cod' => $codbatida]);
        abort_unless($b, 404, 'Batida não encontrada.');
        return $b;
    }

    /** O colaborador da batida: o do dia dela, ou pelo PIS quem trabalhava no dia. */
    public static function colaboradorDaBatida(object $b): int
    {
        if ($b->codcolaborador) {
            return (int) $b->codcolaborador;
        }
        $dia = static::diaDaBatida($b->batida);
        $cod = DB::selectOne('
            SELECT c.codcolaborador
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE p.pispasep = :pis
              AND c.contratacao <= :dia
              AND (c.rescisao IS NULL OR c.rescisao >= :dia)
            ORDER BY c.codcolaborador DESC
            LIMIT 1
        ', ['pis' => $b->pis, 'dia' => $dia])->codcolaborador ?? null;
        abort_unless($cod, 422, 'A batida não é de nenhum colaborador contratado no dia.');
        return (int) $cod;
    }

    /** Inclui a batida que faltou, no colaborador. */
    public static function incluir(int $codcolaborador, string $batida, string $motivo): object
    {
        PontoService::autorizaRh();
        $col = DB::selectOne('
            SELECT c.codcolaborador, c.contratacao, c.rescisao, p.pispasep
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE c.codcolaborador = :cod
        ', ['cod' => $codcolaborador]);
        abort_unless($col, 404, 'Colaborador não encontrado.');

        $dia = static::diaDaBatida($batida);
        abort_if($dia < $col->contratacao, 422, 'A batida é de antes da admissão.');
        abort_if($col->rescisao && $dia > $col->rescisao, 422, 'A batida é de depois da rescisão.');
        abort_if(Carbon::parse($batida)->isFuture(), 422, 'Não dá para incluir batida no futuro.');
        PontoService::recusaDiaFechado($codcolaborador, $dia);
        abort_if(trim($motivo) === '', 422, 'Diga por que a batida foi incluída.');

        // a batida nasce no dia, que diz de quem ela é; o dia sem escala nasce com o
        // horário padrão
        $codpontodia = PontoDiaService::criar($codcolaborador, $dia, 'T', PontoDiaService::MOTIVO_BATIDA, true);
        $cod = DB::table('tblbatida')->insertGetId([
            'batida' => Carbon::parse($batida)->format('Y-m-d H:i:00'),
            'codpontodia' => $codpontodia,
            'pis' => $col->pispasep ?: null,
            'origem' => 'I',
            'motivo' => trim($motivo),
            'codusuariocriacao' => Auth::id(),
        ], 'codbatida');
        PontoDiaService::recalcular([[$codcolaborador, $dia]]);
        return static::buscar($cod);
    }

    /** Exclui a batida incluída. A do relógio não se exclui: desconsidera. */
    public static function excluir(int $codbatida): void
    {
        PontoService::autorizaRh();
        $b = static::buscar($codbatida);
        abort_unless($b->origem === 'I', 422, 'A batida do relógio não se exclui: desconsidere.');
        $dia = static::diaDe($b);
        $codcolaborador = static::colaboradorDaBatida($b);
        PontoService::recusaDiaFechado($codcolaborador, $dia);
        DB::delete('DELETE FROM tblbatida WHERE codbatida = :cod', ['cod' => $codbatida]);
        PontoDiaService::apagarSemBatida($b->codpontodia ? (int) $b->codpontodia : null);
        PontoDiaService::recalcular([[$codcolaborador, $dia]]);
    }

    /**
     * Altera a hora e o motivo da batida incluída (TASK-336). A do relógio não se
     * altera: desconsidera. Sai a incluída e entra a nova, com quem alterou: as
     * mesmas regras da inclusão, no dia antigo e no novo.
     */
    public static function alterar(int $codbatida, string $batida, string $motivo): object
    {
        PontoService::autorizaRh();
        $b = static::buscar($codbatida);
        abort_unless($b->origem === 'I', 422, 'A batida do relógio não se altera: desconsidere.');
        static::excluir($codbatida);
        return static::incluir(static::colaboradorDaBatida($b), $batida, $motivo);
    }

    /**
     * Desconsidera (true, com motivo), faz valer (false: entre as repetidas, vale
     * esta) ou volta ao automático (null).
     */
    public static function tratar(int $codbatida, ?bool $desconsiderada, ?string $motivo): object
    {
        PontoService::autorizaRh();
        $b = static::buscar($codbatida);
        abort_if($b->origem === 'I', 422, 'A batida incluída não se desconsidera: exclua.');
        $dia = static::diaDe($b);
        $codcolaborador = static::colaboradorDaBatida($b);
        PontoService::recusaDiaFechado($codcolaborador, $dia);
        if ($desconsiderada === true) {
            abort_unless(trim((string) $motivo) !== '', 422, 'Diga por que a batida não vale.');
        }

        DB::table('tblbatida')->where('codbatida', $codbatida)->update([
            'desconsiderada' => $desconsiderada,
            'motivo' => $desconsiderada === true ? $motivo : null,
            'tratamento' => $desconsiderada === null ? null : Carbon::now(),
            'codusuariotratamento' => $desconsiderada === null ? null : Auth::id(),
        ]);
        PontoDiaService::recalcular([[$codcolaborador, $dia]]);
        return static::buscar($codbatida);
    }

    /**
     * Muda o dia do ponto da batida (TASK-339): a da madrugada que é do dia
     * anterior, ou o contrário. Só para o dia da batida ou o anterior; o dia que não
     * existe nasce, como na batida em dia sem escala.
     */
    public static function mudarDia(int $codbatida, string $data): object
    {
        PontoService::autorizaRh();
        $b = static::buscar($codbatida);
        $data = Carbon::parse($data)->toDateString();
        $doDia = substr($b->batida, 0, 10);
        abort_unless(in_array($data, [$doDia, Carbon::parse($doDia)->subDay()->toDateString()], true), 422,
            'A batida só pode ser do dia dela ou do dia anterior.');
        $antes = static::diaDe($b);
        if ($antes === $data && $b->codpontodia) {
            return $b;
        }
        $codcolaborador = static::colaboradorDaBatida($b);
        PontoService::recusaDiaFechado($codcolaborador, $antes);
        PontoService::recusaDiaFechado($codcolaborador, $data);
        $codpontodia = PontoDiaService::criar($codcolaborador, $data, 'T', PontoDiaService::MOTIVO_BATIDA, true);
        abort_unless($codpontodia, 404, 'Colaborador não encontrado.');
        DB::update('UPDATE tblbatida SET codpontodia = :d WHERE codbatida = :cod', ['d' => $codpontodia, 'cod' => $codbatida]);
        PontoDiaService::apagarSemBatida($b->codpontodia ? (int) $b->codpontodia : null);
        PontoDiaService::recalcular([[$codcolaborador, min($antes, $data)], [$codcolaborador, max($antes, $data)]]);
        return static::buscar($codbatida);
    }
}
