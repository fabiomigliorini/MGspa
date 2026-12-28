<?php

namespace Mg\Portador;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * O fluxo do dinheiro entre os portadores (TASK-276, PortadorFluxoService).
 *   v1/portador/{cod}/destino: a lista dos destinos do portador em especie,
 *   ve e salva o Financeiro (o botao no cabecalho do detalhe)
 *   v1/portador/{cod}/transferencia: de onde pode vir e para onde pode ir o
 *   dinheiro deste portador, para quem esta' lancando (a janela Transferir)
 */
class PortadorFluxoController extends Controller
{
    public function index(int $codportador)
    {
        return ['data' => PortadorFluxoService::destinos(Portador::findOrFail($codportador))];
    }

    // a lista inteira de uma vez (o Salvar da janela)
    public function update(Request $request, int $codportador)
    {
        $dados = $request->validate([
            'destinos' => 'present|array',
            'destinos.*' => 'required|integer|distinct|exists:tblportador,codportador',
        ]);
        $portador = Portador::findOrFail($codportador);
        $lista = DB::transaction(fn () => PortadorFluxoService::salvar($portador, $dados['destinos']));
        return ['data' => $lista];
    }

    public function transferencia(int $codportador)
    {
        $portador = Portador::findOrFail($codportador);
        return ['data' => PortadorFluxoService::opcoes($portador, PortadorAutorizador::livre())];
    }
}
