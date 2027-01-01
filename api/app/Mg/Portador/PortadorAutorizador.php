<?php

namespace Mg\Portador;

use Illuminate\Support\Facades\Auth;
use Mg\Conferencia\ConferenciaAutorizador;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Pdv\PdvService;
use Mg\Usuario\Autorizador;

/**
 * O papel do usuario em cada portador (tblportadorusuario; doc-4,
 * redefinicao do dinheiro). Administrador e' gestor em todos. Cada papel
 * inclui o de baixo: depositante < operador < gestor.
 *   movimentar (ajuste, transferir saindo, abrir, contar, fechar): operador
 *   ser destino de transferencia: depositante
 *   consultar: operador; Financeiro e Administrador, todos; Gerente, os em
 *   especie da filial dele (podeConsultar)
 *   confirmar transferencia chegando, reabrir, datas, dividir, unificar,
 *   a lista de usuarios: gestor
 * Pelo negocios, a gaveta do proprio PDV (tbldispositivo.codportador, o dispositivo
 * do cabecalho X-Pdv) nao pede papel, menos o de gestor (TASK-276). O
 * destino de uma transferencia em especie vem da lista do portador
 * (PortadorFluxoService), sem papel.
 */
class PortadorAutorizador
{
    const NIVEL = [
        PortadorUsuario::PAPEL_DEPOSITANTE => 1,
        PortadorUsuario::PAPEL_OPERADOR => 2,
        PortadorUsuario::PAPEL_GESTOR => 3,
    ];

    // {codusuario: {codportador: papel}} lembrado no request
    private static array $papeis = [];
    private static array $admin = [];

    private static function codusuario(?int $codusuario): ?int
    {
        return $codusuario ?? (Auth::user()->codusuario ?? null);
    }

    // A gaveta do PDV que esta' pedindo, livre de papel (TASK-276): o
    // dispositivo ativo do cabecalho X-Pdv, lembrado no request. Sem PDV ou
    // PDV sem gaveta, null
    public static function livre(): ?int
    {
        $request = request();
        if (!$request->attributes->has('portadorlivre')) {
            $pdv = $request->attributes->get('pdv') ?: PdvService::podeVender(PdvService::uuid($request));
            $request->attributes->set('portadorlivre', ($pdv && $pdv->Dispositivo->pdv && $pdv->Dispositivo->codportador) ? (int) $pdv->Dispositivo->codportador : null);
        }
        return $request->attributes->get('portadorlivre');
    }

    public static function admin(?int $codusuario = null): bool
    {
        $codusuario = static::codusuario($codusuario);
        if (!$codusuario) {
            return false;
        }
        return static::$admin[$codusuario] ??= Autorizador::pode([], null, $codusuario);
    }

    // {codportador: papel} do usuario (sem o admin)
    public static function papeis(?int $codusuario = null): array
    {
        $codusuario = static::codusuario($codusuario);
        if (!$codusuario) {
            return [];
        }
        return static::$papeis[$codusuario] ??= PortadorUsuario::where('codusuario', $codusuario)
            ->pluck('papel', 'codportador')
            ->mapWithKeys(fn ($p, $c) => [(int) $c => $p])
            ->all();
    }

    // depois de mexer na lista
    public static function esquecer(): void
    {
        static::$papeis = [];
    }

    public static function papel(int $codportador, ?int $codusuario = null): ?string
    {
        if (static::admin($codusuario)) {
            return PortadorUsuario::PAPEL_GESTOR;
        }
        return static::papeis($codusuario)[$codportador] ?? null;
    }

    public static function pode(int $codportador, string $papel, ?int $codusuario = null): bool
    {
        $meu = static::papel($codportador, $codusuario);
        return $meu !== null && static::NIVEL[$meu] >= static::NIVEL[$papel];
    }

    public static function autorizar(Portador $portador, string $papel, string $acao): void
    {
        if (!static::pode($portador->codportador, $papel)) {
            abort(403, "{$acao} em {$portador->portador}: só "
                . mb_strtolower(PortadorUsuario::PAPEIS[$papel])
                . ($papel == PortadorUsuario::PAPEL_GESTOR ? '' : ' ou gestor')
                . ' do portador.');
        }
    }

    // consultar o portador (painel, tela, bordero) sem mexer (TASK-276):
    // operador ou gestor do portador; Financeiro e Administrador, todos; o
    // Gerente, os em especie da filial em que e' Gerente
    public static function podeConsultar(Portador $portador): bool
    {
        if (static::pode($portador->codportador, PortadorUsuario::PAPEL_OPERADOR)) {
            return true;
        }
        $filiais = ConferenciaAutorizador::filiais();
        if ($filiais === null) {
            return true;
        }
        return $portador->ehCaixa() && in_array((int) $portador->codfilial, $filiais);
    }

    public static function autorizarConsultar(Portador $portador): void
    {
        if (!static::podeConsultar($portador)) {
            abort(403, "Ver {$portador->portador}: só operador ou gestor do portador, Financeiro ou Gerente da filial.");
        }
    }

    // os codportador que o usuario consulta; null = todos
    public static function codportadoresConsulta(): ?array
    {
        $filiais = ConferenciaAutorizador::filiais();
        if ($filiais === null) {
            return null;
        }
        $daFilial = empty($filiais) ? [] : Portador::where('tipo', Portador::TIPO_ESPECIE)
            ->whereIn('codfilial', $filiais)
            ->pluck('codportador')
            ->map(fn ($c) => (int) $c)
            ->all();
        return array_values(array_unique(array_merge(
            static::codportadores(PortadorUsuario::PAPEL_OPERADOR) ?? [],
            $daFilial
        )));
    }

    // os codportador em que o usuario tem pelo menos o papel; null = todos
    // (Administrador)
    public static function codportadores(string $papel = PortadorUsuario::PAPEL_OPERADOR): ?array
    {
        if (static::admin()) {
            return null;
        }
        return array_keys(array_filter(
            static::papeis(),
            fn ($p) => static::NIVEL[$p] >= static::NIVEL[$papel]
        ));
    }
}
