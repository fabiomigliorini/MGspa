<?php

namespace Mg\Filial;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Mg\MgController;
use Mg\Usuario\Autorizador;

class EmpresaController extends MgController
{
    public function index(Request $request)
    {
        $empresa = $request->empresa ?? null;
        $codempresa = $request->codempresa ?? null;
        $empresas = EmpresaService::index($empresa, $codempresa);
        return EmpresaResource::collection($empresas);
    }

    public function store(Request $request)
    {
        $reg = EmpresaService::create($request->all());
        return new EmpresaResource($reg);
    }

    public function show($codempresa)
    {
        $reg = Empresa::findOrFail($codempresa);
        return new EmpresaResource($reg);
    }

    public function update(Request $request, $codempresa)
    {
        $reg = Empresa::findOrFail($codempresa);
        $reg = EmpresaService::update($reg, $request->all());
        return new EmpresaResource($reg);
    }

    /**
     * Forca a entrada em contingencia off-line da NFC-e.
     *
     * POST entra / DELETE sai, nunca toggle — mesmo padrao de inativar/ativar do projeto.
     */
    public function contingenciaEntrar(EmpresaContingenciaRequest $request, $codempresa)
    {
        $reg = Empresa::findOrFail($codempresa);
        $reg = \Mg\NFePHP\ContingenciaService::forcar($reg, $request->justificativa, $request->data);
        return new EmpresaResource($reg);
    }

    /**
     * Volta ao modo de emissao normal.
     */
    public function contingenciaSair($codempresa)
    {
        $reg = Empresa::findOrFail($codempresa);
        $reg = \Mg\NFePHP\ContingenciaService::normalizar($reg);
        return new EmpresaResource($reg);
    }

    /**
     * Inativa e ativa a empresa (TASK-298): POST grava a data, DELETE limpa. So o Administrador.
     */
    public function inativar($codempresa)
    {
        Autorizador::autoriza(['Administrador']);
        $reg = Empresa::findOrFail($codempresa);
        $reg->inativo = Carbon::now();
        $reg->update();
        return new EmpresaResource($reg);
    }

    public function ativar($codempresa)
    {
        Autorizador::autoriza(['Administrador']);
        $reg = Empresa::findOrFail($codempresa);
        $reg->inativo = null;
        $reg->update();
        return new EmpresaResource($reg);
    }

    public function destroy($codempresa)
    {
        $reg = Empresa::findOrFail($codempresa);
        EmpresaService::delete($reg);
        return response()->json(['result' => true], 200);
    }
}
