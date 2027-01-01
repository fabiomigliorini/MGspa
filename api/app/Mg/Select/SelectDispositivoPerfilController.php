<?php

namespace Mg\Select;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Os perfis de um dispositivo, para os filtros (TASK-401): vem tambem os inativos, porque o que
// eles fizeram continua na lista. Sem apelido, o nome e' o codigo
class SelectDispositivoPerfilController extends Controller
{
    const SQL = "
        select
            dp.coddispositivoperfil, dp.coddispositivo, dp.apelido, dp.inativo,
            dp.coddispositivoperfil as value,
            coalesce(dp.apelido, '#' || lpad(dp.coddispositivoperfil::text, 8, '0')) as label
        from tbldispositivoperfil dp
    ";

    public static function index(Request $request)
    {
        $dados = $request->validate(['coddispositivo' => 'required|integer']);
        $sql = static::SQL . '
            where dp.coddispositivo = :coddispositivo
            order by (dp.inativo is null) desc, dp.coddispositivoperfil desc
        ';
        return response()->json(DB::select($sql, $dados), 200);
    }

    public static function show($id)
    {
        $rows = DB::select(static::SQL . ' where dp.coddispositivoperfil = :id limit 1', ['id' => $id]);
        if (empty($rows)) {
            abort(404);
        }
        return $rows[0];
    }
}
