<?php

namespace Mg\Pessoa;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\MgController;

/**
 * Termo da LGPD do rosto (TASK-82). Ver: qualquer usuario logado. Assinar e
 * retirar: a regra da galeria (RH se a pessoa tem colaborador, senao Financeiro).
 */
class PessoaConsentimentoController extends MgController
{
    private static function dados(PessoaConsentimento $c): array
    {
        return [
            'codpessoaconsentimento' => $c->codpessoaconsentimento,
            'codpessoa' => $c->codpessoa,
            'versao' => $c->versao,
            'codfilial' => $c->codfilial,
            'texto' => $c->texto,
            'assinatura' => $c->assinatura,
            'criacao' => $c->criacao,
            'usuariocriacao' => $c->usuariocriacao,
        ];
    }

    /**
     * O termo que vale agora; sem termo, o texto para assinar (ou o motivo de
     * nao poder).
     */
    public function show(Request $request, $codpessoa)
    {
        $pessoa = Pessoa::findOrFail($codpessoa);
        $ativo = PessoaConsentimentoService::ativo($pessoa);
        $anterior = $ativo ? null : PessoaConsentimentoService::anterior($pessoa);
        $ret = [
            'ativo' => $ativo ? static::dados($ativo) : null,
            // o de versao antiga que nao vale mais (TASK-320): a tela avisa que o termo mudou
            'anterior' => $anterior ? ['versao' => $anterior->versao, 'criacao' => $anterior->criacao] : null,
            'previa' => null,
            'motivo' => null,
            'pode' => PessoaMidiaService::pode($pessoa),
        ];
        if (!$ativo) {
            try {
                $ret['previa'] = PessoaConsentimentoService::previa($pessoa);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $ret['motivo'] = $e->getMessage();
            }
        }
        return response()->json($ret);
    }

    public function store(Request $request, $codpessoa)
    {
        $request->validate(['assinatura' => 'required|string|max:500000']);
        $pessoa = Pessoa::findOrFail($codpessoa);
        PessoaMidiaService::autoriza($pessoa);
        $c = DB::transaction(fn () => PessoaConsentimentoService::assinar($pessoa, $request->assinatura));
        return response()->json(['ativo' => static::dados($c->fresh())]);
    }

    public function retirada(Request $request, $codpessoa, $codpessoaconsentimento)
    {
        $pessoa = Pessoa::findOrFail($codpessoa);
        PessoaMidiaService::autoriza($pessoa);
        $c = PessoaConsentimento::where('codpessoa', $pessoa->codpessoa)->findOrFail($codpessoaconsentimento);
        DB::transaction(fn () => PessoaConsentimentoService::retirar($c));
        return response()->json(['ativo' => null]);
    }

    public function pdf(Request $request, $codpessoa, $codpessoaconsentimento)
    {
        $c = PessoaConsentimento::where('codpessoa', $codpessoa)->findOrFail($codpessoaconsentimento);
        return response(PessoaConsentimentoService::pdf($c), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"termo-rosto-{$c->codpessoa}.pdf\"",
        ]);
    }
}
