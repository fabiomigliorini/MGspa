<?php

namespace Mg\Ponto;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Cadastros que o ponto lê (TASK-312): atestados e abonos, com a foto do
 * documento, e as gestações. Os cadastros são do RH; o abono, que se lança na
 * janela do dia, também é do gerente da filial.
 */
class PontoCadastroService
{
    const DISCO = 'atestado';

    // ------------------------------------------------------------------
    // Atestados e abonos
    // ------------------------------------------------------------------

    /** O abono é do gerente ou do RH; os outros tipos, só do RH. */
    public static function autorizaAtestado(int $codcolaborador, string $tipo, string $data): void
    {
        if ($tipo === 'abono') {
            PontoService::autorizaAjustar($codcolaborador, $data);
            return;
        }
        PontoService::autorizaRh();
    }

    public static function atestados(int $codcolaborador): array
    {
        PontoService::autorizaVer();
        PontoService::autorizaAjustar($codcolaborador);
        // CID, médico e CRM são dado de saúde: o AtestadoResource só mostra ao RH
        return Atestado::where('codcolaborador', $codcolaborador)
            ->orderByDesc('inicio')
            ->orderByDesc('codatestado')
            ->get()
            ->all();
    }

    public static function salvarAtestado(?Atestado $atestado, array $dados, ?UploadedFile $arquivo): Atestado
    {
        $cod = (int) $dados['codcolaborador'];
        // os dias do atestado de antes e os de agora têm a conta regravada (TASK-375)
        $dias = [[$cod, $dados['inicio']], [$cod, $dados['fim']]];
        if ($atestado) {
            $dias[] = [(int) $atestado->codcolaborador, $atestado->inicio->toDateString()];
            $dias[] = [(int) $atestado->codcolaborador, $atestado->fim->toDateString()];
            // quem altera precisa poder mexer no que era e no que fica
            static::autorizaAtestado((int) $atestado->codcolaborador, $atestado->tipo, $atestado->inicio->toDateString());
            PontoService::recusaPeriodoFechado((int) $atestado->codcolaborador, $atestado->inicio->toDateString(),
                $atestado->fim->toDateString());
        }
        static::autorizaAtestado($cod, $dados['tipo'], $dados['inicio']);
        PontoService::recusaPeriodoFechado($cod, $dados['inicio'], $dados['fim']);
        // CID, médico e CRM só o RH grava; o gerente não vê nem apaga (TASK-316)
        $rh = PontoService::ehRh();
        if ($dados['tipo'] === 'amamentacao' && !empty($dados['horainicio'])) {
            throw new \Exception('A amamentação é por dia, sem horário: conta até 1 h no dia.');
        }

        $atestado = $atestado ?: new Atestado();
        $atestado->fill([
            'codcolaborador' => $cod,
            'tipo' => $dados['tipo'],
            'inicio' => $dados['inicio'],
            'fim' => $dados['fim'],
            'horainicio' => $dados['horainicio'] ?? null,
            'horafim' => $dados['horafim'] ?? null,
            'emissao' => $dados['emissao'] ?? null,
            'medico' => $rh ? static::texto($dados['medico'] ?? null) : $atestado->medico,
            'crm' => $rh ? static::texto($dados['crm'] ?? null) : $atestado->crm,
            'cid' => $rh ? static::texto($dados['cid'] ?? null) : $atestado->cid,
            'motivo' => static::texto($dados['motivo'] ?? null),
            'observacoes' => static::texto($dados['observacoes'] ?? null),
        ]);
        $atestado->save();
        PontoDiaService::recalcular($dias);

        if ($arquivo) {
            static::gravarArquivo($atestado, $arquivo);
        }
        return $atestado->fresh();
    }

    /**
     * Anexa a foto ou o PDF do documento a qualquer hora, mesmo com o período
     * fechado: o documento não muda a apuração (TASK-316).
     */
    public static function anexarArquivo(Atestado $atestado, UploadedFile $arquivo): Atestado
    {
        static::autorizaAtestado((int) $atestado->codcolaborador, $atestado->tipo, $atestado->inicio->toDateString());
        static::gravarArquivo($atestado, $arquivo);
        return $atestado->fresh();
    }

    private static function gravarArquivo(Atestado $atestado, UploadedFile $arquivo): void
    {
        $nome = $atestado->codatestado . '.' . strtolower($arquivo->getClientOriginalExtension() ?: 'jpg');
        if ($atestado->arquivo && $atestado->arquivo !== $nome) {
            Storage::disk(static::DISCO)->delete($atestado->arquivo);
        }
        Storage::disk(static::DISCO)->putFileAs('', $arquivo, $nome);
        $atestado->arquivo = $nome;
        $atestado->save();
    }

    public static function excluirAtestado(Atestado $atestado): void
    {
        static::autorizaAtestado((int) $atestado->codcolaborador, $atestado->tipo, $atestado->inicio->toDateString());
        PontoService::recusaPeriodoFechado((int) $atestado->codcolaborador, $atestado->inicio->toDateString(),
            $atestado->fim->toDateString());
        $arquivo = $atestado->arquivo;
        $atestado->delete();
        PontoDiaService::recalcular([
            [(int) $atestado->codcolaborador, $atestado->inicio->toDateString()],
            [(int) $atestado->codcolaborador, $atestado->fim->toDateString()],
        ]);
        if ($arquivo) {
            DB::afterCommit(fn() => Storage::disk(static::DISCO)->delete($arquivo));
        }
    }

    /** A foto ou o PDF do documento: dado de saúde, só o RH abre. */
    public static function arquivoAtestado(Atestado $atestado)
    {
        PontoService::autorizaRh();
        abort_unless($atestado->arquivo && Storage::disk(static::DISCO)->exists($atestado->arquivo), 404,
            'O atestado está sem o documento.');
        return Storage::disk(static::DISCO)->response($atestado->arquivo);
    }

    // ------------------------------------------------------------------
    // Gestações
    // ------------------------------------------------------------------

    public static function gestacoes(int $codcolaborador): array
    {
        PontoService::autorizaRh();
        return Gestacao::where('codcolaborador', $codcolaborador)->orderByDesc('inicio')->get()->all();
    }

    public static function salvarGestacao(?Gestacao $gestacao, array $dados): Gestacao
    {
        PontoService::autorizaRh();
        $gestacao = $gestacao ?: new Gestacao();
        $gestacao->fill([
            'codcolaborador' => (int) $dados['codcolaborador'],
            'inicio' => $dados['inicio'],
            'previsaoparto' => $dados['previsaoparto'] ?? null,
            'parto' => $dados['parto'] ?? null,
            'perda' => $dados['perda'] ?? null,
            'semanasperda' => !empty($dados['perda']) ? (int) $dados['semanasperda'] : null,
            'observacoes' => static::texto($dados['observacoes'] ?? null),
        ]);
        $gestacao->save();
        return $gestacao->fresh();
    }

    public static function excluirGestacao(Gestacao $gestacao): void
    {
        PontoService::autorizaRh();
        $gestacao->delete();
    }

    private static function texto(?string $s): ?string
    {
        $s = trim((string) $s);
        return $s === '' ? null : $s;
    }
}
