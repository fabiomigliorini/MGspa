<?php

namespace Mg\Portador;

use Illuminate\Support\Facades\DB;

/**
 * O papel de um usuário nos portadores, visto pelo usuário (TASK-99): o card Portadores no
 * detalhe do usuário. O mesmo papel se altera também pelo portador (PortadorUsuarioController);
 * nos dois lugares, altera o gestor do portador ou o Administrador.
 */
class PortadorUsuarioService
{
    public static function doUsuario(int $codusuario): array
    {
        PortadorAutorizador::esquecer();
        $linhas = DB::select("
            select pu.codportadorusuario, pu.codportador, pu.papel, p.portador, p.inativo
              from tblportadorusuario pu
              join tblportador p on p.codportador = pu.codportador
             where pu.codusuario = :codusuario
             order by position(pu.papel in 'GOD'), p.portador collate \"pt-BR-x-icu\"
        ", ['codusuario' => $codusuario]);

        return array_map(fn ($l) => [
            'codportadorusuario' => $l->codportadorusuario,
            'codportador' => $l->codportador,
            'portador' => $l->portador,
            'inativo' => $l->inativo,
            'papel' => $l->papel,
            'papeldescricao' => PortadorUsuario::PAPEIS[$l->papel],
            'podealterar' => PortadorAutorizador::pode($l->codportador, PortadorUsuario::PAPEL_GESTOR),
        ], $linhas);
    }

    public static function definirPapel(Portador $portador, int $codusuario, string $papel): void
    {
        PortadorAutorizador::autorizar($portador, PortadorUsuario::PAPEL_GESTOR, 'Usuários');
        PortadorUsuario::updateOrCreate(
            ['codportador' => $portador->codportador, 'codusuario' => $codusuario],
            ['papel' => $papel]
        );
    }

    /**
     * O destino fica com os mesmos papéis da origem, substituindo (a cópia de permissões do
     * detalhe do usuário, TASK-99). Só mexe nos portadores em que quem está logado é gestor
     * (ou Administrador); devolve os nomes dos que ficaram como estavam por isso.
     */
    public static function copiar(int $codusuarioorigem, int $codusuariodestino): array
    {
        $origem = PortadorUsuario::where('codusuario', $codusuarioorigem)->pluck('papel', 'codportador');
        $destino = PortadorUsuario::where('codusuario', $codusuariodestino)->pluck('papel', 'codportador');
        $pulados = [];
        foreach ($origem->keys()->merge($destino->keys())->unique() as $codportador) {
            $papel = $origem[$codportador] ?? null;
            if ($papel === ($destino[$codportador] ?? null)) {
                continue;
            }
            if (!PortadorAutorizador::pode($codportador, PortadorUsuario::PAPEL_GESTOR)) {
                $pulados[] = Portador::find($codportador)->portador ?? "#{$codportador}";
                continue;
            }
            if ($papel) {
                PortadorUsuario::updateOrCreate(
                    ['codportador' => $codportador, 'codusuario' => $codusuariodestino],
                    ['papel' => $papel]
                );
            } else {
                PortadorUsuario::where('codportador', $codportador)
                    ->where('codusuario', $codusuariodestino)
                    ->get()
                    ->each->delete();
            }
        }
        PortadorAutorizador::esquecer();
        return $pulados;
    }

    public static function tirar(Portador $portador, int $codusuario): void
    {
        PortadorAutorizador::autorizar($portador, PortadorUsuario::PAPEL_GESTOR, 'Usuários');
        PortadorUsuario::where('codportador', $portador->codportador)
            ->where('codusuario', $codusuario)
            ->get()
            ->each->delete();
    }
}
