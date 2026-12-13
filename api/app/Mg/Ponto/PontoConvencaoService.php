<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Convenção coletiva em cadastro, com vigência (TASK-316): vale a de início mais
 * recente até o dia. Dá os percentuais da hora extra, do domingo e do feriado, o
 * prazo da folga a mais, os meses do banco e o nome que sai no relatório. O dia
 * apurado grava o percentual que valeu: o período fechado não muda com a troca.
 */
class PontoConvencaoService
{
    const CAMPOS = ['convencao', 'inicio', 'percentualextra', 'percentualdomingo', 'percentualferiado',
        'prazofolga', 'mesesbanco', 'observacoes'];

    public static function listar(): array
    {
        PontoService::autorizaVer();
        return array_map(fn($c) => static::json($c), DB::select('
            SELECT c.*
            FROM tblconvencao c
            ORDER BY c.inicio DESC
        '));
    }

    private static function json(object $c): array
    {
        return [
            'codconvencao' => (int) $c->codconvencao,
            'convencao' => $c->convencao,
            'inicio' => $c->inicio,
            'percentualextra' => (float) $c->percentualextra,
            'percentualdomingo' => (float) $c->percentualdomingo,
            'percentualferiado' => (float) $c->percentualferiado,
            'prazofolga' => (int) $c->prazofolga,
            'mesesbanco' => (int) $c->mesesbanco,
            'observacoes' => $c->observacoes,
            'criacao' => $c->criacao,
            'codusuariocriacao' => $c->codusuariocriacao ? (int) $c->codusuariocriacao : null,
            'alteracao' => $c->alteracao,
            'codusuarioalteracao' => $c->codusuarioalteracao ? (int) $c->codusuarioalteracao : null,
        ];
    }

    private static function buscar(int $codconvencao): object
    {
        $c = DB::selectOne('SELECT * FROM tblconvencao WHERE codconvencao = :cod', ['cod' => $codconvencao]);
        abort_unless($c, 404, 'Convenção não encontrada.');
        return $c;
    }

    private static function recusaInicioRepetido(string $inicio, int $codconvencao = 0): void
    {
        $outra = DB::selectOne('SELECT 1 FROM tblconvencao WHERE inicio = :ini AND codconvencao <> :cod',
            ['ini' => $inicio, 'cod' => $codconvencao]);
        abort_if((bool) $outra, 422, 'Já existe convenção começando em ' . Carbon::parse($inicio)->format('d/m/Y') . '.');
    }

    public static function criar(array $dados): array
    {
        PontoService::autorizaRh();
        static::recusaInicioRepetido($dados['inicio']);
        $linha = array_intersect_key($dados, array_flip(static::CAMPOS));
        $cod = DB::table('tblconvencao')->insertGetId($linha + [
            'codusuariocriacao' => Auth::id(),
            'codusuarioalteracao' => Auth::id(),
        ], 'codconvencao');
        return static::json(static::buscar($cod));
    }

    public static function alterar(int $codconvencao, array $dados): array
    {
        PontoService::autorizaRh();
        static::buscar($codconvencao);
        static::recusaInicioRepetido($dados['inicio'], $codconvencao);
        $linha = array_intersect_key($dados, array_flip(static::CAMPOS));
        DB::table('tblconvencao')->where('codconvencao', $codconvencao)->update($linha + [
            'alteracao' => Carbon::now(),
            'codusuarioalteracao' => Auth::id(),
        ]);
        return static::json(static::buscar($codconvencao));
    }

    public static function excluir(int $codconvencao): void
    {
        PontoService::autorizaRh();
        static::buscar($codconvencao);
        $total = (int) DB::selectOne('SELECT count(*) AS n FROM tblconvencao')->n;
        abort_if($total <= 1, 422, 'O ponto precisa de uma convenção: cadastre outra antes de excluir esta.');
        DB::delete('DELETE FROM tblconvencao WHERE codconvencao = :cod', ['cod' => $codconvencao]);
    }
}
