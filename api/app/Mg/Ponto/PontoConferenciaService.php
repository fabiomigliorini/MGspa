<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * O dia conferido (TASK-379): o RH marca, por unidade, que já conferiu o ponto do dia.
 * É só a marca da rotina diária, com quem e quando: não trava nada. Quem trava é o
 * fechamento do colaborador (PontoFechamentoService).
 */
class PontoConferenciaService
{
    /** As unidades conferidas no dia: [codunidadenegocio => ['conferido', 'usuario']]. */
    public static function doDia(string $data): array
    {
        $ret = [];
        foreach (DB::select('
            SELECT c.codunidadenegocio, c.criacao, u.usuario
            FROM tblpontoconferencia c
            LEFT JOIN tblusuario u ON u.codusuario = c.codusuariocriacao
            WHERE c.data = :data
        ', ['data' => $data]) as $l) {
            $ret[(int) $l->codunidadenegocio] = ['conferido' => $l->criacao, 'usuario' => $l->usuario];
        }
        return $ret;
    }

    public static function conferir(int $codunidadenegocio, string $data): void
    {
        PontoService::autorizaRh();
        abort_unless((bool) DB::selectOne('SELECT 1 FROM tblunidadenegocio WHERE codunidadenegocio = :uni',
            ['uni' => $codunidadenegocio]), 404, 'Unidade de negócio não encontrada.');
        abort_if($data < PontoService::inicio(), 422, PontoService::textoInicio());
        abort_unless($data < Carbon::today()->toDateString(), 422, 'O dia só se confere depois que acaba.');
        DB::insert('
            INSERT INTO tblpontoconferencia (codunidadenegocio, data, codusuariocriacao, codusuarioalteracao)
            VALUES (:uni, :data, :u1, :u2)
            ON CONFLICT (data, codunidadenegocio) DO NOTHING
        ', ['uni' => $codunidadenegocio, 'data' => $data, 'u1' => Auth::id(), 'u2' => Auth::id()]);
    }

    public static function desmarcar(int $codunidadenegocio, string $data): void
    {
        PontoService::autorizaRh();
        DB::delete('DELETE FROM tblpontoconferencia WHERE codunidadenegocio = :uni AND data = :data',
            ['uni' => $codunidadenegocio, 'data' => $data]);
    }
}
