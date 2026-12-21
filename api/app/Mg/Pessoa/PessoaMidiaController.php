<?php

namespace Mg\Pessoa;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\Documento\DocumentoIntegracaoService;
use Mg\MgController;

/**
 * Galeria de fotos da pessoa (TASK-82). Ver: qualquer usuario logado. Mexer:
 * RH ou Financeiro, pela regra do PessoaMidiaService.
 */
class PessoaMidiaController extends MgController
{
    /**
     * A galeria inteira, ja na ordem, com "pode" (se o usuario pode mexer).
     */
    private static function galeria(Pessoa $pessoa)
    {
        $pessoa->refresh();
        PessoaMidiaResource::$codpessoamidiaPrincipal = $pessoa->codpessoamidia;
        PessoaMidiaResource::$codpessoamidiaTermo = DocumentoIntegracaoService::fotoDoTermo($pessoa->codpessoa);
        return PessoaMidiaResource::collection(PessoaMidiaService::galeria($pessoa))
            ->additional([
                'pode' => PessoaMidiaService::pode($pessoa),
                // rosto: so pessoa fisica
                'fisica' => (bool) $pessoa->fisica,
            ]);
    }

    private static function pessoaMidia(Pessoa $pessoa, $codpessoamidia): PessoaMidia
    {
        return PessoaMidia::where('codpessoa', $pessoa->codpessoa)
            ->whereHas('Midia', fn ($q) => $q->whereNull('inativo'))
            ->findOrFail($codpessoamidia);
    }

    public function index(Request $request, $codpessoa)
    {
        return static::galeria(Pessoa::findOrFail($codpessoa));
    }

    public function store(PessoaMidiaStoreRequest $request, $codpessoa)
    {
        $pessoa = Pessoa::findOrFail($codpessoa);
        PessoaMidiaService::autoriza($pessoa);
        DB::transaction(function () use ($pessoa, $request) {
            PessoaMidiaService::incluir($pessoa, $request->file('imagem')->getRealPath());
        });
        return static::galeria($pessoa);
    }

    public function substituir(PessoaMidiaStoreRequest $request, $codpessoa, $codpessoamidia)
    {
        $pessoa = Pessoa::findOrFail($codpessoa);
        PessoaMidiaService::autoriza($pessoa);
        $pm = static::pessoaMidia($pessoa, $codpessoamidia);
        DB::transaction(function () use ($pm, $request) {
            PessoaMidiaService::substituir($pm, $request->file('imagem')->getRealPath());
        });
        return static::galeria($pessoa);
    }

    public function principal(Request $request, $codpessoa, $codpessoamidia)
    {
        $pessoa = Pessoa::findOrFail($codpessoa);
        PessoaMidiaService::autoriza($pessoa);
        $pm = static::pessoaMidia($pessoa, $codpessoamidia);
        PessoaMidiaService::principal($pessoa, $pm);
        return static::galeria($pessoa);
    }

    public function ordem(Request $request, $codpessoa)
    {
        $request->validate([
            'codpessoamidia' => 'required|array',
            'codpessoamidia.*' => 'integer',
        ]);
        $pessoa = Pessoa::findOrFail($codpessoa);
        PessoaMidiaService::autoriza($pessoa);
        DB::transaction(function () use ($pessoa, $request) {
            PessoaMidiaService::ordenar($pessoa, $request->codpessoamidia);
        });
        return static::galeria($pessoa);
    }

    /**
     * Excluir = mandar para a lixeira (POST .../inativo, o padrao de inativar).
     */
    public function inativar(Request $request, $codpessoa, $codpessoamidia)
    {
        $pessoa = Pessoa::findOrFail($codpessoa);
        PessoaMidiaService::autoriza($pessoa);
        $pm = static::pessoaMidia($pessoa, $codpessoamidia);
        DB::transaction(function () use ($pm) {
            PessoaMidiaService::excluir($pm);
        });
        return static::galeria($pessoa);
    }

    public function avatar(Request $request, $codpessoa)
    {
        return response()->json(PessoaMidiaService::avatar(Pessoa::findOrFail($codpessoa)));
    }
}
