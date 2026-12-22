<?php

namespace Mg\Select;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\Ponto\RelogioPontoService;

/**
 * Os relógios de ponto que recebem colaborador (TASK-359): os da rede. O lido por
 * arquivo (o Secullum legado) fica de fora.
 */
class SelectRelogioPontoController extends Controller
{
    public static function index(Request $request)
    {
        $inativos = filter_var($request->input('inativos', false), FILTER_VALIDATE_BOOLEAN);
        $sql = '
            select codrelogioponto, relogioponto, inativo, codrelogioponto as value, relogioponto as label
            from tblrelogioponto
            where relogioponto ilike :busca
              and modelo not in (' . static::porArquivo() . ')
        ';
        if (!$inativos) {
            $sql .= ' and inativo is null';
        }
        $sql .= ' order by relogioponto';
        $busca = preg_replace('/\s+/', '%', trim((string) $request->busca));
        return response()->json(DB::select($sql, ['busca' => "%{$busca}%"]), 200);
    }

    public static function show($id)
    {
        $rows = DB::select('
            select codrelogioponto, relogioponto, inativo, codrelogioponto as value, relogioponto as label
            from tblrelogioponto
            where codrelogioponto = :id
            limit 1
        ', ['id' => $id]);
        if (empty($rows)) {
            abort(404);
        }
        return $rows[0];
    }

    private static function porArquivo(): string
    {
        return implode(', ', array_map(fn($m) => DB::getPdo()->quote($m), RelogioPontoService::POR_ARQUIVO));
    }
}
