<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Rh\MeuPainelService;

/**
 * Ciente da escala com assinatura desenhada (doc-10, fase 1 do ciente).
 * Assina o próprio colaborador (Meu Painel) ou ele no celular do gerente.
 */
class EscalaCienteService
{
    /** Cientes pendentes das unidades que o usuário vê. */
    public static function pendentes(): array
    {
        E::autorizaVer();
        $linhas = DB::select("
            SELECT c.codescalaciente, c.codcolaborador, c.descricao, c.criacao,
                p.pessoa, s.inicio, s.codunidadenegocio, u.descricao AS unidade
            FROM tblescalaciente c
            JOIN tblescalasemana s ON s.codescalasemana = c.codescalasemana
            JOIN tblunidadenegocio u ON u.codunidadenegocio = s.codunidadenegocio
            JOIN tblcolaborador col ON col.codcolaborador = c.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = col.codpessoa
            WHERE c.assinado IS NULL
            ORDER BY s.inicio, u.descricao, p.pessoa
        ");
        return array_map(fn($l) => [
            'codescalaciente' => (int) $l->codescalaciente,
            'codcolaborador' => (int) $l->codcolaborador,
            'nome' => $l->pessoa,
            'unidade' => $l->unidade,
            'codunidadenegocio' => (int) $l->codunidadenegocio,
            'inicio' => $l->inicio,
            'descricao' => $l->descricao,
            'criacao' => $l->criacao,
            'podeassinar' => E::podeEditar((int) $l->codunidadenegocio),
        ], $linhas);
    }

    /** O ciente com o que mudou, para a janela de assinatura. */
    public static function detalhe(EscalaCiente $ciente): array
    {
        static::autorizaAcesso($ciente);
        $semana = $ciente->EscalaSemana;
        $col = $ciente->Colaborador()->with('Pessoa:codpessoa,pessoa')->first();
        $alteracoes = DB::select("
            SELECT a.criacao, a.motivo, a.antes, a.depois, d.data, u.usuario, pt.pessoa AS troca
            FROM tblescalaalteracao a
            JOIN tblescaladia d ON d.codescaladia = a.codescaladia
            LEFT JOIN tblusuario u ON u.codusuario = a.codusuariocriacao
            LEFT JOIN tblcolaborador ct ON ct.codcolaborador = a.codcolaboradortroca
            LEFT JOIN tblpessoa pt ON pt.codpessoa = ct.codpessoa
            WHERE d.codescalasemana = :semana AND d.codcolaborador = :col
              AND a.criacao >= :desde
            ORDER BY d.data, a.criacao
        ", [
            'semana' => $ciente->codescalasemana,
            'col' => $ciente->codcolaborador,
            'desde' => $semana->publicacao ? $semana->publicacao->format('Y-m-d H:i:s') : '1900-01-01',
        ]);
        foreach ($alteracoes as $a) {
            $a->antes = $a->antes ? json_decode($a->antes, true) : null;
            $a->depois = $a->depois ? json_decode($a->depois, true) : null;
            $a->texto = EscalaPublicacaoService::descreve($a->data, null, $a->depois ?? []);
            $a->antestexto = $a->antes ? EscalaPublicacaoService::situacao($a->antes) : null;
        }
        return [
            'codescalaciente' => (int) $ciente->codescalaciente,
            'codcolaborador' => (int) $ciente->codcolaborador,
            'nome' => $col->Pessoa->pessoa ?? null,
            'inicio' => $semana->inicio->toDateString(),
            'periodo' => EscalaPublicacaoService::periodo($semana),
            'descricao' => $ciente->descricao,
            'assinado' => $ciente->assinado ? $ciente->assinado->format('Y-m-d H:i:s') : null,
            'assinatura' => $ciente->assinatura,
            'alteracoes' => $alteracoes,
        ];
    }

    public static function assinar(EscalaCiente $ciente, string $assinatura, ?string $aparelho, ?string $ip): EscalaCiente
    {
        static::autorizaAcesso($ciente);
        if ($ciente->assinado) {
            throw new \Exception('Este ciente já foi assinado.');
        }
        if (!str_starts_with(trim($assinatura), '<svg') || strlen($assinatura) < 80) {
            throw new \Exception('Assine no quadro antes de confirmar.');
        }
        $ciente->assinatura = $assinatura;
        $ciente->assinado = Carbon::now();
        $ciente->aparelho = $aparelho ? mb_substr($aparelho, 0, 500) : null;
        $ciente->ip = $ip;
        $ciente->codusuarioassinatura = Auth::user()->codusuario ?? null;
        $ciente->save();
        return $ciente->fresh();
    }

    /** O próprio colaborador, ou quem altera a escala da unidade da semana. */
    public static function autorizaAcesso(EscalaCiente $ciente): void
    {
        $meu = MeuPainelService::resolverColaborador();
        if ($meu && (int) $meu->codcolaborador === (int) $ciente->codcolaborador) {
            return;
        }
        E::autorizaEditar((int) $ciente->EscalaSemana->codunidadenegocio);
    }
}
