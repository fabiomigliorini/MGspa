<?php

namespace Mg\Filial;

use Illuminate\Support\Facades\DB;

class SetorService
{
    // lembrado no request: a listagem de PDVs pergunta uma vez por setor
    protected static array $filiais = [];

    /**
     * Filial gerencial do setor (TASK-292): a da unidade de negocio dele. O xerox da Centro vende
     * pela FDF (filial fiscal), mas e' da unidade Centro, e quem manda nele e' o gerente da Centro.
     */
    public static function filial(?int $codsetor): ?int
    {
        if (empty($codsetor)) {
            return null;
        }
        if (!array_key_exists($codsetor, static::$filiais)) {
            $codfilial = DB::selectOne('
                select u.codfilial
                from tblsetor s
                join tblunidadenegocio u on u.codunidadenegocio = s.codunidadenegocio
                where s.codsetor = :codsetor
            ', ['codsetor' => $codsetor])?->codfilial;
            static::$filiais[$codsetor] = $codfilial ? (int) $codfilial : null;
        }
        return static::$filiais[$codsetor];
    }

    /**
     * Unidade de negocio do setor (TASK-292): a comanda do xerox (FDF) e' lida no caixa da loja
     * (Migliorini) da mesma unidade.
     */
    public static function unidade(?int $codsetor): ?object
    {
        if (empty($codsetor)) {
            return null;
        }
        return DB::selectOne('
            select u.codunidadenegocio, u.descricao
            from tblsetor s
            join tblunidadenegocio u on u.codunidadenegocio = s.codunidadenegocio
            where s.codsetor = :codsetor
        ', ['codsetor' => $codsetor]);
    }
}
