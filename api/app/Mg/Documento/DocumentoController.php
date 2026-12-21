<?php

namespace Mg\Documento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Midia\MidiaService;
use Mg\Midia\MidiaTamanho;
use Mg\Pessoa\PessoaMidiaService;
use Mg\Usuario\Autorizador;

/** Os documentos emitidos (TASK-337, doc-11), no app Pessoas. */
class DocumentoController extends Controller
{
    // No MVP, cadastrar modelos e emitir e cancelar documentos (o Administrador sempre passa)
    const GRUPOS = ['Recursos Humanos', 'Gerente', 'Financeiro'];

    public function index(Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $filtro = $request->only(['situacao', 'codfilial', 'coddocumentomodelo', 'codpessoa', 'de', 'ate']);
        $ret = ['data' => DocumentoService::listar($filtro)];
        // no card Documentos da pessoa: a idade, para o alerta do menor de 18 anos, e a foto
        // principal, que o termo de adesão imprime e a tela confere se tem rosto antes de emitir
        if (!empty($filtro['codpessoa'])) {
            $ret['idade'] = DocumentoIntegracaoService::idade((int) $filtro['codpessoa']);
            $foto = PessoaMidiaService::fotoPrincipal((int) $filtro['codpessoa']);
            $ret['foto'] = $foto ? [
                'codpessoamidia' => $foto->codpessoamidia,
                'url' => MidiaService::url($foto->Midia, MidiaTamanho::DETALHE),
                // o termo só sai com a foto em 3:4
                'retrato' => PessoaMidiaService::retrato($foto->Midia),
            ] : null;
        }
        return response()->json($ret);
    }

    // Os campos do cadastro que o editor do modelo insere no texto
    public function campos()
    {
        Autorizador::autoriza(static::GRUPOS);
        return response()->json(['data' => DocumentoCampoService::lista()]);
    }

    public function previa(DocumentoEmitirRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        return response()->json(['data' => DocumentoService::previa(
            (int) $request->codfilial,
            (int) $request->coddocumentomodelo,
            (int) $request->codpessoa
        )]);
    }

    public function store(DocumentoEmitirRequest $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $documento = DB::transaction(fn () => DocumentoService::emitir(
            (int) $request->codfilial,
            (int) $request->coddocumentomodelo,
            (int) $request->codpessoa
        ));
        return new DocumentoResource(static::carregar($documento->coddocumento));
    }

    public function show(int $coddocumento)
    {
        Autorizador::autoriza(static::GRUPOS);
        return new DocumentoResource(static::carregar($coddocumento));
    }

    public function cancelar(int $coddocumento, Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $request->validate(
            ['motivo' => 'required|string|min:5|max:500'],
            ['motivo.required' => 'Informe o motivo.', 'motivo.min' => 'Escreva o motivo.']
        );
        DB::transaction(fn () => DocumentoService::cancelar(
            Documento::lockForUpdate()->findOrFail($coddocumento),
            $request->motivo
        ));
        return new DocumentoResource(static::carregar($coddocumento));
    }

    // A filial assina, quando todos já assinaram e a assinatura dela não saiu na hora
    // (o certificado deu erro): o mesmo que roda sozinho depois da última pessoa
    public function concluir(int $coddocumento)
    {
        Autorizador::autoriza(static::GRUPOS);
        DB::transaction(fn () => DocumentoService::concluir(Documento::findOrFail($coddocumento)));
        return new DocumentoResource(static::carregar($coddocumento));
    }

    // O RH anexa o papel assinado à mão e digitalizado: conclui o documento. No termo de adesão,
    // vem junto a assinatura do rosto que a tela leu da foto impressa (rosto, em JSON)
    public function anexarPapel(int $coddocumento, Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $request->validate(
            ['arquivo' => 'required|file|mimetypes:application/pdf,image/jpeg,image/png|max:20480'],
            [
                'arquivo.required' => 'Anexe o papel assinado.',
                'arquivo.file' => 'Anexe o papel assinado.',
                'arquivo.uploaded' => 'O arquivo não chegou inteiro. Tente de novo.',
                'arquivo.mimetypes' => 'Anexe uma foto (JPG ou PNG) ou um PDF.',
                'arquivo.max' => 'O arquivo tem no máximo 20 MB.',
            ]
        );
        $rosto = $request->rosto ? json_decode($request->rosto, true) : null;
        DB::transaction(fn () => DocumentoService::anexarPapel(
            Documento::findOrFail($coddocumento),
            $request->file('arquivo'),
            is_array($rosto) ? $rosto : null
        ));
        return new DocumentoResource(static::carregar($coddocumento));
    }

    // A tela da pessoa emite o termo de adesão, com o modelo das integrações
    public function termoAdesao(Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $request->validate(
            ['codpessoa' => 'required|integer', 'codpessoamidia' => 'nullable|integer'],
            ['codpessoa.required' => 'Informe a pessoa.']
        );
        $documento = DB::transaction(fn () => DocumentoIntegracaoService::emitirTermo(
            (int) $request->codpessoa,
            $request->codpessoamidia ? (int) $request->codpessoamidia : null
        ));
        return new DocumentoResource(static::carregar($documento->coddocumento));
    }

    // A tela da pessoa menor de idade emite a autorização do responsável legal
    public function autorizacaoResponsavel(Request $request)
    {
        Autorizador::autoriza(static::GRUPOS);
        $request->validate(['codpessoa' => 'required|integer'], ['codpessoa.required' => 'Informe a pessoa.']);
        $documento = DB::transaction(fn () => DocumentoIntegracaoService::emitirAutorizacao((int) $request->codpessoa));
        return new DocumentoResource(static::carregar($documento->coddocumento));
    }

    public function pdf(int $coddocumento)
    {
        Autorizador::autoriza(static::GRUPOS);
        $documento = Documento::findOrFail($coddocumento);
        return response(DocumentoService::pdf($documento), 200, [
            'Content-Type' => DocumentoService::mime($documento),
            'Content-Disposition' => 'inline; filename="' . DocumentoService::nomeArquivo($documento) . '"',
        ]);
    }

    // Meus documentos: qualquer usuário, os documentos em que a pessoa dele assina
    public function meus()
    {
        $codpessoa = Auth::user()->codpessoa ?? null;
        abort_unless($codpessoa, 422, 'Seu usuário não está ligado a uma pessoa no cadastro. Fale com o RH.');
        return response()->json(['data' => DocumentoService::meus((int) $codpessoa)]);
    }

    public function meuPdf(int $coddocumento)
    {
        $documento = Documento::findOrFail($coddocumento);
        $codpessoa = Auth::user()->codpessoa ?? null;
        abort_unless(
            $codpessoa && !$documento->cancelado && DocumentoService::assina($documento, (int) $codpessoa),
            403,
            'Este documento não é seu.'
        );
        return response(DocumentoService::pdf($documento), 200, [
            'Content-Type' => DocumentoService::mime($documento),
            'Content-Disposition' => 'inline; filename="' . DocumentoService::nomeArquivo($documento) . '"',
        ]);
    }

    private static function carregar(int $coddocumento): Documento
    {
        return Documento::with([
            'Filial.Pessoa',
            'DocumentoModelo',
            'UsuarioCancelamento',
            'DocumentoAssinaturaS.Pessoa',
            'DocumentoAssinaturaS.Filial.Pessoa',
            'DocumentoAssinaturaS.RostoConfirmacao',
            'DocumentoAssinaturaS.UsuarioPapel',
        ])->findOrFail($coddocumento);
    }
}
