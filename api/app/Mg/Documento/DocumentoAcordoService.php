<?php

namespace Mg\Documento;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Colaborador;

/**
 * O acordo 5x2 e banco de horas (TASK-337, doc-11, fase 3): um documento do módulo, de um
 * contrato (tbldocumento.codcolaborador), pela filial do colaborador (o empregador).
 *  - só para o CLT que bate ponto e não foi desligado;
 *  - um por colaborador: o pendente ou o assinado; para refazer, cancela e emite de novo;
 *  - assinado (concluído), liga o "Tem acordo de banco de horas" do colaborador (a pedido do
 *    Fábio); cancelado, não mexe: a tela só avisa quando a marcação e o acordo não batem.
 */
class DocumentoAcordoService
{
    const SITUACAO_FALTA = 'falta';
    const SITUACAO_PENDENTE = 'pendente';
    const SITUACAO_ASSINADO = 'assinado';

    /** Por que o colaborador não recebe o acordo; nulo quando recebe. */
    public static function motivo(Colaborador $colaborador): ?string
    {
        if ($colaborador->rescisao) {
            return 'O colaborador foi desligado.';
        }
        if ((int) $colaborador->vinculo !== 1) {
            return 'O acordo 5x2 é só para o CLT.';
        }
        if (!$colaborador->bateponto) {
            return 'O acordo 5x2 é só para quem bate ponto.';
        }
        return null;
    }

    /** O acordo do colaborador que vale: o assinado ou, sem ele, o pendente. */
    public static function acordo(int $codcolaborador): ?Documento
    {
        return Documento::where('codcolaborador', $codcolaborador)
            ->where('integracao', DocumentoIntegracaoService::ACORDO_5X2)
            ->whereNull('cancelado')
            ->orderByRaw('concluido IS NULL, criacao DESC')
            ->first();
    }

    /** Antes de emitir: o colaborador recebe o acordo e ainda não tem um. */
    public static function recusa(?int $codcolaborador): void
    {
        abort_unless($codcolaborador, 422, 'O acordo 5x2 é de um colaborador: a pessoa não trabalha nesta filial.');
        $colaborador = Colaborador::with('Pessoa:codpessoa,pessoa')->findOrFail($codcolaborador);
        $motivo = static::motivo($colaborador);
        abort_if((bool) $motivo, 422, $motivo);
        $acordo = static::acordo($codcolaborador);
        if ($acordo) {
            $pessoa = $colaborador->Pessoa?->pessoa;
            abort(
                409,
                $acordo->concluido
                    ? "{$pessoa} já assinou o acordo 5x2."
                    : "{$pessoa} já tem o acordo 5x2 emitido, esperando a assinatura."
            );
        }
    }

    /** O card do colaborador e a tela emitem o acordo pela filial do colaborador. */
    public static function emitir(int $codcolaborador): Documento
    {
        $coddocumentomodelo = DocumentoIntegracaoService::modelo(DocumentoIntegracaoService::ACORDO_5X2);
        abort_unless(
            $coddocumentomodelo,
            422,
            'Falta escolher o modelo do acordo 5x2 em Integrações dos documentos.'
        );
        $colaborador = Colaborador::findOrFail($codcolaborador);
        return DocumentoService::emitir(
            (int) $colaborador->codfilial,
            $coddocumentomodelo,
            (int) $colaborador->codpessoa,
            $codcolaborador
        );
    }

    /** O acordo concluiu: liga o "Tem acordo de banco de horas" do colaborador. */
    public static function concluiu(Documento $documento): void
    {
        if ($documento->integracao !== DocumentoIntegracaoService::ACORDO_5X2 || !$documento->codcolaborador) {
            return;
        }
        $colaborador = Colaborador::findOrFail($documento->codcolaborador);
        if (!$colaborador->bancohoras) {
            $colaborador->update(['bancohoras' => true]);
        }
    }

    /**
     * A tela "Acordo 5x2": os CLT que batem ponto, com o acordo de cada um, o termo de adesão e
     * a marcação do banco de horas. Filtros: codfilial e situacao (falta, pendente, assinado).
     */
    public static function listar(array $filtro): array
    {
        $where = ['c.rescisao IS NULL', 'c.vinculo = 1', 'c.bateponto'];
        $params = [
            'acordo' => DocumentoIntegracaoService::ACORDO_5X2,
            'termo' => DocumentoIntegracaoService::TERMO_ADESAO,
            'hoje' => Carbon::today()->toDateString(),
        ];
        if (!empty($filtro['codfilial'])) {
            $where[] = 'c.codfilial = :codfilial';
            $params['codfilial'] = (int) $filtro['codfilial'];
        }
        switch ($filtro['situacao'] ?? null) {
            case static::SITUACAO_FALTA:
                $where[] = 'd.coddocumento IS NULL';
                break;
            case static::SITUACAO_PENDENTE:
                $where[] = 'd.coddocumento IS NOT NULL AND d.concluido IS NULL';
                break;
            case static::SITUACAO_ASSINADO:
                $where[] = 'd.concluido IS NOT NULL';
                break;
        }
        return array_map(
            fn ($r) => static::linha($r),
            DB::select(static::sql() . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY p.pessoa, c.codcolaborador', $params)
        );
    }

    /** O card do colaborador: o acordo dele, por que não recebe e a marcação do banco de horas. */
    public static function doColaborador(int $codcolaborador): array
    {
        $r = DB::selectOne(static::sql() . ' WHERE c.codcolaborador = :codcolaborador', [
            'acordo' => DocumentoIntegracaoService::ACORDO_5X2,
            'termo' => DocumentoIntegracaoService::TERMO_ADESAO,
            'hoje' => Carbon::today()->toDateString(),
            'codcolaborador' => $codcolaborador,
        ]);
        abort_unless($r, 404, 'Colaborador não encontrado.');
        $colaborador = Colaborador::findOrFail($codcolaborador);
        $ret = static::linha($r);
        $ret['motivo'] = static::motivo($colaborador);
        $ret['desligado'] = (bool) $colaborador->rescisao;
        return $ret;
    }

    private static function sql(): string
    {
        return '
            SELECT c.codcolaborador, c.codpessoa, p.pessoa, c.contratacao, c.codfilial, f.filial,
                c.bancohoras,
                (SELECT ca.cargo
                   FROM tblcolaboradorcargo cc
                   JOIN tblcargo ca ON ca.codcargo = cc.codcargo
                  WHERE cc.codcolaborador = c.codcolaborador
                    AND cc.inicio <= :hoje
                    AND (cc.fim IS NULL OR cc.fim >= :hoje)
                  ORDER BY cc.inicio DESC
                  LIMIT 1) AS cargo,
                d.coddocumento, d.titulo, d.criacao AS emitido, d.concluido,
                (SELECT a.token
                   FROM tbldocumentoassinatura a
                  WHERE a.coddocumento = d.coddocumento AND a.codpessoa = c.codpessoa
                    AND a.assinado IS NULL AND NOT a.papel
                  LIMIT 1) AS token,
                EXISTS (
                    SELECT 1 FROM tbldocumento t
                    JOIN tbldocumentoassinatura ta ON ta.coddocumento = t.coddocumento
                    WHERE t.integracao = :termo AND t.cancelado IS NULL AND t.concluido IS NOT NULL
                      AND ta.codpessoa = c.codpessoa
                ) AS termo
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            JOIN tblfilial f ON f.codfilial = c.codfilial
            LEFT JOIN LATERAL (
                SELECT d.coddocumento, d.titulo, d.criacao, d.concluido
                FROM tbldocumento d
                WHERE d.codcolaborador = c.codcolaborador AND d.integracao = :acordo
                  AND d.cancelado IS NULL
                ORDER BY d.concluido IS NULL, d.criacao DESC
                LIMIT 1
            ) d ON true
        ';
    }

    /** A linha da tela: a situação, o link de quem falta assinar e o aviso da marcação. */
    private static function linha(object $r): array
    {
        $situacao = !$r->coddocumento
            ? static::SITUACAO_FALTA
            : ($r->concluido ? static::SITUACAO_ASSINADO : static::SITUACAO_PENDENTE);
        $aviso = null;
        if ($r->bancohoras && $situacao !== static::SITUACAO_ASSINADO) {
            $aviso = 'marcado';
        } elseif (!$r->bancohoras && $situacao === static::SITUACAO_ASSINADO) {
            $aviso = 'desligado';
        }
        return [
            'codcolaborador' => (int) $r->codcolaborador,
            'codpessoa' => (int) $r->codpessoa,
            'pessoa' => $r->pessoa,
            'cargo' => $r->cargo,
            'contratacao' => $r->contratacao,
            'codfilial' => (int) $r->codfilial,
            'filial' => $r->filial,
            'bancohoras' => (bool) $r->bancohoras,
            'termo' => (bool) $r->termo,
            'situacao' => $situacao,
            'coddocumento' => $r->coddocumento ? (int) $r->coddocumento : null,
            'titulo' => $r->titulo,
            'emitido' => $r->emitido,
            'concluido' => $r->concluido,
            'link' => $r->token ? DocumentoService::linkDoToken($r->token) : null,
            'aviso' => $aviso,
        ];
    }
}
