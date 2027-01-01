<?php

namespace Mg\Dispositivo;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Pdv\PdvService;
use Mg\Usuario\Autorizador;

/**
 * Quem mexe nos dispositivos (TASK-46): Administrador em todas as filiais;
 * Gerente na filial dele. A configuracao (impressora, maquineta...) o
 * proprio dispositivo tambem altera, por qualquer perfil ativo dele. Liberar,
 * mover, ativar e inativar, o dispositivo ou o perfil, so' Administrador
 * (TASK-401).
 */
class DispositivoAutorizador
{
    public static function administrador(): bool
    {
        return Autorizador::pode([]);
    }

    public static function autorizarAdministrador(string $mensagem): void
    {
        abort_unless(static::administrador(), 403, $mensagem);
    }

    public static function pode(?int $codfilial): bool
    {
        if (Autorizador::pode([])) {
            return true;
        }
        return !empty($codfilial) && Autorizador::pode(['Gerente'], $codfilial);
    }

    public static function autorizar(?int $codfilial): void
    {
        if (!static::pode($codfilial)) {
            abort(403, 'Só Administrador ou Gerente da filial do dispositivo!');
        }
    }

    // a requisicao vem de um perfil do proprio dispositivo, e os dois estao ativos
    public static function proprio(Dispositivo $dispositivo, ?string $uuid): bool
    {
        $perfil = PdvService::podeAcessar($uuid);
        return $perfil && $perfil->coddispositivo === $dispositivo->coddispositivo;
    }

    // Ver a pagina: o proprio dispositivo se ve mesmo inativo (para pedir a ativacao), por um perfil
    // ativo dele; o perfil inativo foi cortado e nao ve
    public static function autorizarVer(Dispositivo $dispositivo, ?string $uuid): void
    {
        $perfil = DispositivoService::perfil($uuid);
        if ($perfil && !$perfil->inativo && $perfil->coddispositivo === $dispositivo->coddispositivo) {
            return;
        }
        static::autorizar(DispositivoService::filialGerencial($dispositivo));
    }

    // filiais cujos dispositivos o usuario ve; null = todas
    public static function filiais(): ?array
    {
        if (Autorizador::pode([])) {
            return null;
        }
        $regs = DB::select("
            select distinct guu.codfilial
            from tblgrupousuariousuario guu
            inner join tblgrupousuario gu on (gu.codgrupousuario = guu.codgrupousuario)
            where guu.codusuario = :codusuario
            and gu.grupousuario = 'Gerente'
            and guu.codfilial is not null
        ", ['codusuario' => Auth::user()->codusuario]);
        return array_map(fn ($r) => (int) $r->codfilial, $regs);
    }
}
