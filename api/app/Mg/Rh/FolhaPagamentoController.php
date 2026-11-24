<?php

namespace Mg\Rh;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Usuario\Autorizador;

/**
 * Lote da folha de pagamento (TASK-291). Só o RH: o valor de cada colaborador
 * é o salário dele. O contas vê só o título anônimo.
 */
class FolhaPagamentoController extends Controller
{
    const GRUPOS = ['Recursos Humanos'];

    public function index(Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);

        $lotes = FolhaPagamentoService::listar($request->only(['codfilial', 'tipo', 'ano', 'inativo']));

        return FolhaPagamentoResource::collection($lotes);
    }

    public function show(int $codfolhapagamento)
    {
        Autorizador::autoriza(static::GRUPOS);

        return new FolhaPagamentoResource(static::carregar($codfolhapagamento));
    }

    // Colaboradores da filial para o formulário (todos os vínculos, com `ativo`).
    public function colaboradores(Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);

        $codfilial = (int) $request->input('codfilial');
        abort_unless($codfilial > 0, 422, 'Filial inválida');

        return response()->json(['data' => FolhaPagamentoService::colaboradores($codfilial)]);
    }

    public function store(FolhaPagamentoRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);

        DB::beginTransaction();
        try {
            $folha = FolhaPagamentoService::finalizar($request->validated());
            DB::commit();
            return new FolhaPagamentoResource(static::carregar($folha->codfolhapagamento));
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['erro' => $e->getMessage()], 422);
        }
    }

    public function update(int $codfolhapagamento, FolhaPagamentoRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);

        DB::beginTransaction();
        try {
            FolhaPagamentoService::alterar($codfolhapagamento, $request->validated());
            DB::commit();
            return new FolhaPagamentoResource(static::carregar($codfolhapagamento));
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['erro' => $e->getMessage()], 422);
        }
    }

    // Inativar estorna o título. Não há reativar: o título já foi estornado.
    public function inativar(int $codfolhapagamento)
    {
        Autorizador::autoriza(static::GRUPOS);

        DB::beginTransaction();
        try {
            FolhaPagamentoService::inativar($codfolhapagamento);
            DB::commit();
            return new FolhaPagamentoResource(static::carregar($codfolhapagamento));
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['erro' => $e->getMessage()], 422);
        }
    }

    // Arquivo de importação da folha no BB (CPF;Valor).
    public function arquivoBb(int $codfolhapagamento)
    {
        Autorizador::autoriza(static::GRUPOS);

        try {
            [$nome, $conteudo] = FolhaPagamentoService::arquivoBb($codfolhapagamento);
        } catch (\Exception $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response($conteudo, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$nome}\"",
        ]);
    }

    // Lê o PDF do escritório e devolve as linhas para a tela preencher; não grava.
    public function importarPdf(FolhaPagamentoImportarPdfRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);

        $arquivo = $request->file('arquivo');
        try {
            $ret = FolhaPagamentoService::importarPdf((int) $request->input('codfilial'), $arquivo->getRealPath());
        } catch (\Exception $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        // Cópia temporária: o lote guarda o PDF quando for gravado.
        $ret['arquivo'] = [
            'temporario' => FolhaPagamentoArquivoService::guardarTemporario($arquivo->getRealPath()),
            'nome' => $arquivo->getClientOriginalName(),
            'tamanho' => $arquivo->getSize(),
        ];

        return response()->json(['data' => $ret]);
    }

    // "Corrigir código": grava o código do escritório no cadastro do colaborador.
    public function corrigirCodigo(int $codcolaborador, FolhaPagamentoCodigoRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);

        DB::beginTransaction();
        try {
            $colaborador = FolhaPagamentoService::corrigirCodigo(
                $codcolaborador,
                $request->input('numerocontabilidade')
            );
            DB::commit();
            return response()->json(['data' => $colaborador]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['erro' => $e->getMessage()], 422);
        }
    }

    // Folhas pagas a um colaborador (card na tela da pessoa).
    public function doColaborador(int $codcolaborador)
    {
        Autorizador::autoriza(static::GRUPOS);

        return response()->json(['data' => FolhaPagamentoService::doColaborador($codcolaborador)]);
    }

    // --- PDFs guardados no lote ---

    public function pdfs(int $codfolhapagamento)
    {
        Autorizador::autoriza(static::GRUPOS);
        FolhaPagamento::findOrFail($codfolhapagamento);

        return response()->json(['data' => FolhaPagamentoArquivoService::listagem($codfolhapagamento)]);
    }

    public function adicionarPdf(int $codfolhapagamento, FolhaPagamentoPdfRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        FolhaPagamento::findOrFail($codfolhapagamento);
        FolhaPagamentoArquivoService::adicionar($codfolhapagamento, $request->file('arquivo'));

        return response()->json(['data' => FolhaPagamentoArquivoService::listagem($codfolhapagamento)]);
    }

    public function abrirPdf(int $codfolhapagamento, string $status, string $nome)
    {
        Autorizador::autoriza(static::GRUPOS);
        FolhaPagamento::findOrFail($codfolhapagamento);

        return FolhaPagamentoArquivoService::response($codfolhapagamento, $status, $nome);
    }

    // Manda para a lixeira.
    public function inativarPdf(int $codfolhapagamento, string $nome)
    {
        return static::acaoPdf($codfolhapagamento, fn () => FolhaPagamentoArquivoService::inativar($codfolhapagamento, $nome));
    }

    // Tira da lixeira.
    public function ativarPdf(int $codfolhapagamento, string $nome)
    {
        return static::acaoPdf($codfolhapagamento, fn () => FolhaPagamentoArquivoService::ativar($codfolhapagamento, $nome));
    }

    // Exclui de vez (só da lixeira).
    public function excluirPdf(int $codfolhapagamento, string $nome)
    {
        return static::acaoPdf($codfolhapagamento, fn () => FolhaPagamentoArquivoService::excluir($codfolhapagamento, $nome));
    }

    protected static function acaoPdf(int $codfolhapagamento, callable $acao)
    {
        Autorizador::autoriza(static::GRUPOS);
        FolhaPagamento::findOrFail($codfolhapagamento);
        try {
            $acao();
        } catch (\Exception $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['data' => FolhaPagamentoArquivoService::listagem($codfolhapagamento)]);
    }

    protected static function carregar(int $codfolhapagamento): FolhaPagamento
    {
        $folha = FolhaPagamento::with(['Filial', 'Titulo'])->findOrFail($codfolhapagamento);
        $folha->colaboradores = FolhaPagamentoService::linhas($codfolhapagamento);

        return $folha;
    }
}
