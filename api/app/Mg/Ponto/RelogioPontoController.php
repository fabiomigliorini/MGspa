<?php

namespace Mg\Ponto;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Colaborador;

/**
 * Relógios de ponto e batidas importadas (TASK-307). Só o RH.
 */
class RelogioPontoController extends Controller
{
    public function dia(string $data)
    {
        RelogioPontoService::autoriza();
        return response()->json(['data' => RelogioPontoService::dia(\Mg\Escala\EscalaService::dataDoEndereco($data))]);
    }

    public function criar(RelogioPontoRequest $request)
    {
        RelogioPontoService::autoriza();
        $dados = $request->validated();
        $relogio = DB::transaction(function () use ($dados) {
            $relogio = RelogioPonto::create($dados);
            static::unidades($relogio, $dados);
            return $relogio;
        });
        return new RelogioPontoResource($relogio->fresh());
    }

    public function alterar(RelogioPontoRequest $request, int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        $dados = $request->validated();
        $porArquivo = RelogioPontoService::porArquivo($dados['modelo']);
        // a senha gravada não vai para outro endereço sem quem altera digitá-la de novo
        if (!$porArquivo && $dados['endereco'] !== $relogio->endereco && empty($dados['senha'])) {
            return response()->json(['message' => 'Trocou o endereço do relógio: digite a senha de novo.',
                'errors' => ['senha' => ['Digite a senha de novo para o endereço novo.']]], 422);
        }
        // o lido por arquivo (TASK-86) fica sem senha; nos outros, em branco fica a gravada
        if (!$porArquivo && empty($dados['senha'])) {
            unset($dados['senha']);
        }
        DB::transaction(function () use ($relogio, $dados) {
            $relogio->fill($dados)->save();
            static::unidades($relogio, $dados);
        });
        return new RelogioPontoResource($relogio->fresh());
    }

    /** As unidades que batem no relógio (TASK-359); o lido por arquivo fica sem nenhuma. */
    private static function unidades(RelogioPonto $relogio, array $dados): void
    {
        if (RelogioPontoService::porArquivo($relogio->modelo)) {
            RelogioPontoAmarracaoService::definirUnidades($relogio, []);
            return;
        }
        if (array_key_exists('unidades', $dados)) {
            RelogioPontoAmarracaoService::definirUnidades($relogio, $dados['unidades'] ?? []);
        }
    }

    /** Os colaboradores ativos e se cada um bate no relógio, por unidade (TASK-359). */
    public function colaboradores(int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        return response()->json(['data' => RelogioPontoAmarracaoService::colaboradoresDoRelogio($relogio)]);
    }

    /** Grava quem bate no relógio: os marcados na janela (TASK-359). */
    public function gravarColaboradores(Request $request, int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $dados = $request->validate([
            'colaboradores' => 'present|array',
            'colaboradores.*' => 'integer|exists:tblcolaborador,codcolaborador',
        ]);
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        if (RelogioPontoService::porArquivo($relogio->modelo)) {
            return response()->json(['message' => 'O relógio lido por arquivo não recebe colaborador.'], 422);
        }
        DB::transaction(fn() => RelogioPontoAmarracaoService::definirColaboradores($relogio, $dados['colaboradores']));
        return response()->json(['data' => RelogioPontoAmarracaoService::colaboradoresDoRelogio($relogio)]);
    }

    public function inativar(int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        return new RelogioPontoResource(RelogioPontoService::inativar(RelogioPonto::findOrFail($codrelogioponto)));
    }

    public function ativar(int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        try {
            $relogio = RelogioPontoService::ativar(RelogioPonto::findOrFail($codrelogioponto));
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return new RelogioPontoResource($relogio);
    }

    public function importar(Request $request, int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $request->validate(['desde' => 'required|date']);
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        set_time_limit(300);

        try {
            $numero = RelogioPontoService::driver($relogio)->numeroFabricacao();
            $relogio = DB::transaction(fn() => RelogioPontoService::aparelho($relogio, $numero));
            $batidas = RelogioPontoService::baixar($relogio, $request->input('desde'));
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        DB::beginTransaction();
        try {
            $ret = RelogioPontoService::gravar($relogio, $batidas);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
        return response()->json(['data' => $ret]);
    }

    /** As batidas sem colaborador que agora casam com alguém vão para o ponto (TASK-357). */
    public function religar()
    {
        RelogioPontoService::autoriza();
        set_time_limit(300);
        return response()->json(['data' => DB::transaction(fn() => RelogioPontoService::religar())]);
    }

    /**
     * A divergência entre um relógio e quem bate nele (TASK-359): lê a lista do relógio.
     * O relógio que não responde volta 422 com o motivo, para a janela mostrar no card.
     */
    public function sincronizacao(int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        if (RelogioPontoService::porArquivo($relogio->modelo)) {
            return response()->json(['message' => 'O relógio lido por arquivo não tem a lista de colaboradores.'], 422);
        }
        set_time_limit(120);
        try {
            $dados = RelogioPontoCadastroService::divergencia($relogio);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['data' => $dados]);
    }

    /** O PIS e o Número Ponto que a sincronização traz do relógio, ou o padrão (TASK-358). */
    public function gravarCadastro(Request $request, int $codcolaborador)
    {
        RelogioPontoService::autoriza();
        $dados = $request->validate([
            'pispasep' => 'nullable|string|max:20',
            'numeroponto' => 'nullable|string|max:20',
        ]);
        $colaborador = Colaborador::findOrFail($codcolaborador);
        DB::transaction(fn() => RelogioPontoCadastroService::gravarCadastro(
            $colaborador,
            $dados['pispasep'] ?? null,
            $dados['numeroponto'] ?? null
        ));
        return response()->json(['data' => ['codcolaborador' => $codcolaborador]]);
    }

    /** Um colaborador para o relógio: o "um por um" da sincronização (TASK-358). */
    public function incluirColaborador(int $codrelogioponto, int $codcolaborador)
    {
        RelogioPontoService::autoriza();
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        $colaborador = Colaborador::findOrFail($codcolaborador);
        set_time_limit(120);
        return response()->json(['data' => RelogioPontoCadastroService::incluir($relogio, $colaborador)]);
    }

    /**
     * Atualiza no relógio a ficha com o PIS que a sincronização mostrou com o nome, o
     * PIS e o Número Ponto do cadastro (TASK-358 e TASK-359).
     */
    public function atualizarColaborador(Request $request, int $codrelogioponto, int $codcolaborador)
    {
        RelogioPontoService::autoriza();
        $dados = $request->validate(['pis' => 'required|string|max:20']);
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        $colaborador = Colaborador::findOrFail($codcolaborador);
        set_time_limit(120);
        return response()->json([
            'data' => RelogioPontoCadastroService::atualizar($relogio, $colaborador, $dados['pis']),
        ]);
    }

    /** Exclui do relógio a ficha com o PIS (TASK-359). */
    public function excluirFicha(Request $request, int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $dados = $request->validate(['pis' => 'required|string|max:20']);
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        set_time_limit(120);
        return response()->json(['data' => RelogioPontoCadastroService::excluir($relogio, $dados['pis'])]);
    }

    /** Amarra um colaborador ao relógio: a partir daqui ele bate nele (TASK-359). */
    public function amarrar(int $codrelogioponto, int $codcolaborador)
    {
        RelogioPontoService::autoriza();
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        $colaborador = Colaborador::findOrFail($codcolaborador);
        DB::transaction(fn() => RelogioPontoAmarracaoService::amarrar($relogio, $colaborador));
        return response()->json(['data' => ['codcolaborador' => $codcolaborador]]);
    }

    /** Tira a amarração de um colaborador com o relógio (TASK-359). */
    public function desamarrar(int $codrelogioponto, int $codcolaborador)
    {
        RelogioPontoService::autoriza();
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        $colaborador = Colaborador::findOrFail($codcolaborador);
        DB::transaction(fn() => RelogioPontoAmarracaoService::desamarrar($relogio, $colaborador));
        return response()->json(['data' => ['codcolaborador' => $codcolaborador]]);
    }

    /** Os arquivos gerados no Secullum (TASK-86): só no relógio lido por arquivo. */
    public function importarArquivo(Request $request, int $codrelogioponto)
    {
        RelogioPontoService::autoriza();
        $request->validate([
            'arquivos' => 'required|array',
            'arquivos.*' => 'required|file|max:20480',
        ]);
        $relogio = RelogioPonto::findOrFail($codrelogioponto);
        $arquivos = array_map(fn($f) => [
            'nome' => $f->getClientOriginalName(),
            'conteudo' => $f->get(),
        ], $request->file('arquivos'));

        try {
            $batidas = RelogioPontoService::lerArquivos($relogio, $arquivos);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        DB::beginTransaction();
        try {
            $ret = RelogioPontoService::gravar($relogio, $batidas);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
        // ficaram de fora as incluídas à mão no Secullum e as que já tinham vindo por um AFD
        $ret['manuais'] = $batidas['manuais'];
        $ret['repetidas'] = $batidas['repetidas'];
        return response()->json(['data' => $ret]);
    }
}
