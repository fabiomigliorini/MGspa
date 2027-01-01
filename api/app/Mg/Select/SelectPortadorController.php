<?php

namespace Mg\Select;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Portador\PortadorAutorizador;
use Mg\Portador\PortadorUsuario;

class SelectPortadorController extends Controller
{
    public static function index(Request $request)
    {
        $sql = '
            select
                p.codportador, p.portador, p.tipo, p.codfilial,
                f.filial, f.codempresa,
                p.codbanco, b.banco,
                p.agencia, p.agenciadigito,
                p.conta, p.contadigito,
                p.pixdict, p.inativo,
                exists (select 1 from tbldispositivo d where d.codportador = p.codportador) as gaveta,
                (select pu.papel from tblportadorusuario pu
                 where pu.codportador = p.codportador and pu.codusuario = ' . (int) (Auth::user()->codusuario ?? 0) . ') as papel,
                p.codportador as value, p.portador as label
            from tblportador p
            left join tblfilial f on (f.codfilial = p.codfilial)
            left join tblbanco b on (b.codbanco = p.codbanco)
        ';

        $somentePix = filter_var($request->somentePix, FILTER_VALIDATE_BOOL);
        $codfilial = $request->codfilial;

        if ($somentePix) {
            $sql .= ' where p.pixdict is not null and p.inativo is null';
            if (!empty($codfilial)) {
                $sql .= ' and f.codempresa = (select codempresa from tblfilial where codfilial = :codfilial)';
            }
            $sql .= ' ORDER BY p.portador collate "pt-BR-x-icu", p.codportador LIMIT 250';
            $bindings = !empty($codfilial) ? ['codfilial' => $codfilial] : [];
            return response()->json(DB::select($sql, $bindings), 200);
        }

        $inativos = filter_var($request->input('inativos', false), FILTER_VALIDATE_BOOLEAN);
        if ($request->has('somenteAtivos')) {
            $inativos = !filter_var($request->somenteAtivos, FILTER_VALIDATE_BOOLEAN);
        }

        $sql .= ' where (p.portador ilike :busca)';
        if (!$inativos) {
            $sql .= ' and p.inativo is null ';
        }
        // com page (campo de busca remota): 20 por pagina; sem, a lista toda (ate 250). Ordem
        // alfabetica sem ligar para maiuscula (pt-BR-x-icu): o en_US do banco punha "BB PCA"
        // antes de "Barter" e de "Bb Andre Maggi"
        if ((int) $request->page > 0) {
            $sql .= ' ORDER BY p.portador collate "pt-BR-x-icu", p.codportador LIMIT 20 OFFSET ' . (((int) $request->page - 1) * 20);
        } else {
            $sql .= ' ORDER BY p.portador collate "pt-BR-x-icu", p.codportador LIMIT 250';
        }
        $busca = preg_replace('/\s+/', '%', trim($request->busca));
        $rows = DB::select($sql, ['busca' => "%{$busca}%"]);
        // papel do usuario em cada um (doc-4): o Administrador e' gestor em todos
        if (PortadorAutorizador::admin()) {
            foreach ($rows as $r) {
                $r->papel = PortadorUsuario::PAPEL_GESTOR;
            }
        }
        return response()->json($rows, 200);
    }

    public static function show($id)
    {
        $sql = '
            select
                p.codportador, p.portador, p.tipo, p.codfilial,
                f.filial, f.codempresa,
                p.codbanco, b.banco,
                p.agencia, p.agenciadigito,
                p.conta, p.contadigito,
                p.pixdict, p.inativo,
                exists (select 1 from tbldispositivo d where d.codportador = p.codportador) as gaveta,
                p.codportador as value, p.portador as label
            from tblportador p
            left join tblfilial f on (f.codfilial = p.codfilial)
            left join tblbanco b on (b.codbanco = p.codbanco)
            where p.codportador = :id
            limit 1
        ';
        $rows = DB::select($sql, ['id' => $id]);
        if (empty($rows)) {
            abort(404);
        }
        return $rows[0];
    }
}
