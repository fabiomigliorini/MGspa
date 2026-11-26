<?php

namespace Mg\Select;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Codigo de tributacao nacional da NFS-e (TASK-279). ~340 linhas: o front filtra.
class SelectTributacaoNacionalController extends Controller
{
    const SQL = "
        select codtributacaonacional, codigo, item, descricao,
            codtributacaonacional as value,
            substr(codigo, 1, 2) || '.' || substr(codigo, 3, 2) || '.' || substr(codigo, 5, 2) || ' - ' || descricao as label
        from tbltributacaonacional
    ";

    public static function index(Request $request)
    {
        // Com codnbs, so os codigos ligados ao NBS pela correlacao oficial (TASK-292: no cadastro
        // do produto escolhe-se o NBS primeiro)
        $codnbs = (int) $request->get('codnbs');
        if ($codnbs) {
            $sql = static::SQL . '
                where inativo is null
                and item in (select ni.item from tblnbsitem ni where ni.codnbs = :codnbs)
                order by codigo
            ';
            return response()->json(DB::select($sql, ['codnbs' => $codnbs]), 200);
        }
        $sql = static::SQL . ' where inativo is null order by codigo';
        return response()->json(DB::select($sql), 200);
    }

    public static function show($id)
    {
        $rows = DB::select(static::SQL . ' where codtributacaonacional = :id limit 1', ['id' => $id]);
        if (empty($rows)) {
            abort(404);
        }
        return $rows[0];
    }
}
