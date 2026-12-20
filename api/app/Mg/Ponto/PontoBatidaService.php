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
 * relógio. Quem fez fica gravado.
 */
class PontoBatidaService
{
    /** O dia do ponto a que a batida pertence: até as 5h ainda é o dia anterior. */
    public static function diaDaBatida(string $batida): string
    {
        return Carbon::parse($batida)->subMinutes(PontoApuracaoService::VIRADA)->toDateString();
    }

    public static function buscar(int $codbatida): object
    {
        $b = DB::selectOne('SELECT * FROM tblbatida WHERE codbatida = :cod', ['cod' => $codbatida]);
        abort_unless($b, 404, 'Batida não encontrada.');
        return $b;
    }

    /** O colaborador da batida: o dela, ou pelo PIS quem trabalhava no dia. */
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
        PontoService::recusaDiaFechado($dia);
        abort_if(trim($motivo) === '', 422, 'Diga por que a batida foi incluída.');

        $cod = DB::table('tblbatida')->insertGetId([
            'batida' => Carbon::parse($batida)->format('Y-m-d H:i:00'),
            'codcolaborador' => $codcolaborador,
            'pis' => $col->pispasep ?: null,
            'origem' => 'I',
            'motivo' => trim($motivo),
            'codusuariocriacao' => Auth::id(),
        ], 'codbatida');
        // o dia sem escala ganha o dia da escala com o horário padrão
        PontoService::garantirDiasDaEscala([[$codcolaborador, $dia]]);
        return static::buscar($cod);
    }

    /** Exclui a batida incluída. A do relógio não se exclui: desconsidera. */
    public static function excluir(int $codbatida): void
    {
        PontoService::autorizaRh();
        $b = static::buscar($codbatida);
        abort_unless($b->origem === 'I', 422, 'A batida do relógio não se exclui: desconsidere.');
        $dia = static::diaDaBatida($b->batida);
        PontoService::recusaDiaFechado($dia);
        DB::delete('DELETE FROM tblbatida WHERE codbatida = :cod', ['cod' => $codbatida]);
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
        return static::incluir((int) $b->codcolaborador, $batida, $motivo);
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
        $dia = static::diaDaBatida($b->batida);
        static::colaboradorDaBatida($b);
        PontoService::recusaDiaFechado($dia);
        if ($desconsiderada === true) {
            abort_unless(trim((string) $motivo) !== '', 422, 'Diga por que a batida não vale.');
        }

        DB::table('tblbatida')->where('codbatida', $codbatida)->update([
            'desconsiderada' => $desconsiderada,
            'motivo' => $desconsiderada === true ? $motivo : null,
            'tratamento' => $desconsiderada === null ? null : Carbon::now(),
            'codusuariotratamento' => $desconsiderada === null ? null : Auth::id(),
        ]);
        return static::buscar($codbatida);
    }
}
