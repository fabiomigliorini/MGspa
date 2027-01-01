<?php

namespace Mg\Select;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Dispositivos para os filtros e para liberar e mover o perfil (TASK-401)
class SelectDispositivoController extends Controller
{
    // a filial e' a mesma do Dispositivo::filialDispositivo: a do local de estoque em quem faz
    // negocio (TASK-257), a da unidade do setor nos outros (TASK-400)
    const SQL = '
        select
            d.coddispositivo, d.apelido, f.codfilial, f.filial, d.inativo,
            d.coddispositivo as value, d.apelido as label
        from tbldispositivo d
        left join tblestoquelocal el on (el.codestoquelocal = d.codestoquelocal)
        left join tblsetor st on (st.codsetor = d.codsetor)
        left join tblunidadenegocio un on (un.codunidadenegocio = st.codunidadenegocio)
        left join tblfilial f on (f.codfilial = case when d.pdv or d.quiosque then el.codfilial else un.codfilial end)
    ';

    public static function index(Request $request)
    {
        // ativo = autorizado (TASK-46)
        $sql = static::SQL . ' where true';
        $inativos = filter_var($request->input('inativos', false), FILTER_VALIDATE_BOOLEAN);
        if (!$inativos) {
            $sql .= ' and d.inativo is null';
        }
        $sql .= ' order by f.filial, d.apelido, d.coddispositivo limit 500';
        return response()->json(DB::select($sql), 200);
    }

    public static function show($id)
    {
        $rows = DB::select(static::SQL . ' where d.coddispositivo = :id limit 1', ['id' => $id]);
        if (empty($rows)) {
            abort(404);
        }
        return $rows[0];
    }
}
