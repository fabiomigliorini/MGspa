<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Colaborador;
use Mg\Escala\EscalaService as E;
use Mg\Pessoa\Pessoa;
use Mg\Titulo\Titulo;
use Mg\Titulo\TituloService;
use Mpdf\Mpdf;

/**
 * Diárias (doc-10, fase 5).
 *
 * Lançada no dia: pessoa, unidade, setor, horário e valor (cheio). Executar
 * grava o percentual (meia diária, faltou um período) e cria UM título a pagar
 * com o valor executado, vencendo no dia seguinte. O título fica na filial do
 * cadastro do colaborador; diarista sem vínculo, na filial da unidade onde
 * trabalhou. Alterar ou desfazer a execução: o título acompanha enquanto está
 * em aberto; com baixa, recusa até o financeiro estornar.
 */
class DiariaService
{
    const CODCONTACONTABIL = 1001;              // "Diárias" (api/database/escala.sql)
    const CODTIPOTITULO = TituloService::TIPO_DUPLICATA_PAGAR;
    // Diarista sem vínculo: acima disto no mês, a tela destaca. Valor a
    // confirmar com o RH (doc-10).
    const LIMITE_DIARIAS_MES = 8;

    /** $dados: codpessoa, data, codunidadenegocio, codsetor, horario, valor, observacao */
    public static function criar(array $dados): Diaria
    {
        E::autorizaEditar((int) $dados['codunidadenegocio']);
        $data = Carbon::parse($dados['data'])->toDateString();
        $col = static::colaboradorDaPessoa((int) $dados['codpessoa'], $data);
        $valor = $dados['valor'] ?? ($col->valordiaria ?? null);
        if (!$valor || $valor <= 0) {
            throw new \Exception('Informe o valor da diária.');
        }
        $diaria = new Diaria([
            'codpessoa' => (int) $dados['codpessoa'],
            'codcolaborador' => $col->codcolaborador ?? null,
            'data' => $data,
            'codunidadenegocio' => (int) $dados['codunidadenegocio'],
            'codsetor' => $dados['codsetor'] ?? null,
            'horario' => EscalaDiaService::normalizaHorario($dados['horario'] ?? []) ?: null,
            'valor' => round((float) $valor, 2),
            'observacao' => $dados['observacao'] ?? null,
        ]);
        $diaria->save();
        return $diaria->fresh();
    }

    public static function atualizar(Diaria $diaria, array $dados): Diaria
    {
        E::autorizaEditar((int) $diaria->codunidadenegocio);
        if (!empty($dados['codunidadenegocio']) && $dados['codunidadenegocio'] != $diaria->codunidadenegocio) {
            E::autorizaEditar((int) $dados['codunidadenegocio']);
        }
        $valor = round((float) ($dados['valor'] ?? $diaria->valor), 2);
        if ($valor <= 0) {
            throw new \Exception('Informe o valor da diária.');
        }
        if ($diaria->codtitulo) {
            if ($dados['codpessoa'] != $diaria->codpessoa || $dados['data'] != $diaria->data->toDateString()) {
                throw new \Exception('Diária executada não muda de pessoa nem de data: desfaça a execução antes.');
            }
        }
        $diaria->fill([
            'codpessoa' => (int) $dados['codpessoa'],
            'data' => Carbon::parse($dados['data'])->toDateString(),
            'codunidadenegocio' => (int) $dados['codunidadenegocio'],
            'codsetor' => $dados['codsetor'] ?? null,
            'horario' => EscalaDiaService::normalizaHorario($dados['horario'] ?? []) ?: null,
            'valor' => $valor,
            'observacao' => $dados['observacao'] ?? null,
        ]);
        $col = static::colaboradorDaPessoa($diaria->codpessoa, $diaria->data->toDateString());
        $diaria->codcolaborador = $col->codcolaborador ?? null;
        if ($diaria->codtitulo) {
            static::acompanharTitulo($diaria);
        }
        $diaria->save();
        return $diaria->fresh();
    }

    public static function excluir(Diaria $diaria): void
    {
        E::autorizaEditar((int) $diaria->codunidadenegocio);
        if ($diaria->codtitulo) {
            throw new \Exception('Diária executada não se exclui: desfaça a execução antes.');
        }
        $diaria->delete();
    }

    /** Executa (ou muda o percentual da executada). */
    public static function executar(Diaria $diaria, float $percentual): Diaria
    {
        E::autorizaEditar((int) $diaria->codunidadenegocio);
        if ($percentual <= 0 || $percentual > 100) {
            throw new \Exception('O percentual executado vai de 1 a 100.');
        }
        if ($diaria->data->toDateString() > Carbon::today()->toDateString()) {
            throw new \Exception('A diária só se executa no dia ou depois.');
        }
        $diaria->percentual = round($percentual, 2);
        $diaria->execucao = Carbon::now();
        $diaria->codusuarioexecucao = Auth::user()->codusuario ?? null;
        if ($diaria->codtitulo) {
            static::acompanharTitulo($diaria);
        } else {
            $titulo = TituloService::criar([
                'codtipotitulo' => static::CODTIPOTITULO,
                'codfilial' => static::codfilial($diaria),
                'codportador' => null,
                'codpessoa' => $diaria->codpessoa,
                'codcontacontabil' => static::CODCONTACONTABIL,
                'valor' => static::valorPagar($diaria),
                'numero' => static::numeroTitulo($diaria->coddiaria),
                'transacao' => $diaria->data->toDateString(),
                'emissao' => Carbon::today()->toDateString(),
                'vencimento' => Carbon::tomorrow()->toDateString(),
                'observacao' => static::observacaoTitulo($diaria),
            ]);
            $diaria->codtitulo = $titulo->codtitulo;
        }
        $diaria->save();
        return $diaria->fresh();
    }

    /** Volta para prevista e estorna o título (só sem baixa). */
    public static function desfazerExecucao(Diaria $diaria): Diaria
    {
        E::autorizaEditar((int) $diaria->codunidadenegocio);
        if (!$diaria->codtitulo) {
            throw new \Exception('A diária não está executada.');
        }
        $titulo = Titulo::findOrFail($diaria->codtitulo);
        static::verificaTituloAberto($titulo);
        TituloService::estornar($titulo, 'Execução da diária desfeita');
        $diaria->percentual = null;
        $diaria->execucao = null;
        $diaria->codusuarioexecucao = null;
        $diaria->codtitulo = null;
        $diaria->save();
        return $diaria->fresh();
    }

    public static function valorPagar(Diaria $diaria): float
    {
        return round((float) $diaria->valor * ((float) ($diaria->percentual ?? 100)) / 100, 2);
    }

    public static function numeroTitulo(int $coddiaria): string
    {
        return 'DIARIA ' . str_pad((string) $coddiaria, 8, '0', STR_PAD_LEFT);
    }

    /** Diárias do diarista sem vínculo no mês da data. */
    public static function diariasNoMes(int $codpessoa, string $data): int
    {
        $c = Carbon::parse($data);
        return (int) DB::table('tbldiaria')
            ->where('codpessoa', $codpessoa)
            ->whereNull('codcolaborador')
            ->whereBetween('data', [$c->copy()->startOfMonth()->toDateString(), $c->copy()->endOfMonth()->toDateString()])
            ->count();
    }

    private static function acompanharTitulo(Diaria $diaria): void
    {
        $titulo = Titulo::findOrFail($diaria->codtitulo);
        static::verificaTituloAberto($titulo);
        if (round(abs((float) $titulo->valor), 2) != static::valorPagar($diaria)) {
            TituloService::ajustarValor($titulo, static::valorPagar($diaria));
        }
        $titulo = Titulo::findOrFail($diaria->codtitulo);
        $titulo->observacao = static::observacaoTitulo($diaria);
        $titulo->save();
    }

    private static function verificaTituloAberto(Titulo $titulo): void
    {
        if (!empty($titulo->estornado)) {
            throw new \Exception('O título desta diária está estornado.');
        }
        if (round((float) $titulo->valor, 2) != round((float) $titulo->saldo, 2)) {
            throw new \Exception('O título desta diária já teve baixa no contas: o financeiro precisa estornar o pagamento antes.');
        }
    }

    private static function codfilial(Diaria $diaria): int
    {
        if ($diaria->codcolaborador) {
            return (int) Colaborador::findOrFail($diaria->codcolaborador)->codfilial;
        }
        return (int) DB::table('tblunidadenegocio')->where('codunidadenegocio', $diaria->codunidadenegocio)->value('codfilial');
    }

    private static function observacaoTitulo(Diaria $diaria): string
    {
        $unidade = DB::table('tblunidadenegocio')->where('codunidadenegocio', $diaria->codunidadenegocio)->value('descricao');
        $pct = (float) $diaria->percentual;
        return 'Diária de ' . $diaria->data->format('d/m/Y') . ' em ' . $unidade
            . ($pct && $pct < 100 ? ' (' . rtrim(rtrim(number_format($pct, 2, ',', ''), '0'), ',') . '%)' : '');
    }

    /** Colaborador ativo da pessoa na data, se houver. */
    public static function colaboradorDaPessoa(int $codpessoa, string $data): ?Colaborador
    {
        if (!Pessoa::find($codpessoa)) {
            throw new \Exception('Pessoa não encontrada.');
        }
        return Colaborador::where('codpessoa', $codpessoa)
            ->where('contratacao', '<=', $data)
            ->where(fn($q) => $q->whereNull('rescisao')->orWhere('rescisao', '>=', $data))
            ->orderByDesc('codcolaborador')
            ->first();
    }

    // ------------------------------------------------------------------
    // Recibo
    // ------------------------------------------------------------------

    public static function reciboPdf(Diaria $diaria): string
    {
        E::autorizaVer();
        $diaria->load(['Pessoa', 'UnidadeNegocio', 'Setor']);
        $codfilial = static::codfilial($diaria);
        $filial = DB::selectOne("
            SELECT f.filial, p.pessoa AS razao, p.cnpj, c.cidade, e.sigla AS uf
            FROM tblfilial f
            LEFT JOIN tblpessoa p ON p.codpessoa = f.codpessoa
            LEFT JOIN tblcidade c ON c.codcidade = p.codcidade
            LEFT JOIN tblestado e ON e.codestado = c.codestado
            WHERE f.codfilial = :cod
        ", ['cod' => $codfilial]);

        $tempDir = storage_path('app/mpdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 15,
            'margin_bottom' => 15,
            'default_font' => 'helvetica',
            'tempDir' => $tempDir,
        ]);
        $mpdf->SetTitle('Recibo de diária ' . $diaria->coddiaria);
        $mpdf->WriteHTML(view('escala.recibo-diaria', [
            'diaria' => $diaria,
            'filial' => $filial,
            'valor' => static::valorPagar($diaria),
            'horario' => implode(' e ', array_map(fn($t) => $t[0] . ' às ' . $t[1], $diaria->horario ?? [])),
        ])->render());
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }
}
