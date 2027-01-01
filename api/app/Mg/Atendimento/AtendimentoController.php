<?php

namespace Mg\Atendimento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fila de senhas do xerox (TASK-323): o totem (só o dispositivo, sem ninguém logado), a tela
 * da fila no PDV, a listagem e o papel da senha para o MGprint. A transação fica aqui; a regra,
 * no AtendimentoSenhaService.
 */
class AtendimentoController extends Controller
{
    // ------------------------------------------------------------------
    // O totem (middleware pdv, sem login)
    // ------------------------------------------------------------------

    public function totem(Request $request)
    {
        return ['data' => AtendimentoSenhaService::totem($request->attributes->get('pdv'))];
    }

    public function emitir(Request $request)
    {
        $dados = $request->validate([
            'fila' => 'required|string|in:' . implode(',', Atendimento::FILAS_TOTEM),
            // o "Vim buscar" que achou o servico pelo final do celular (TASK-331)
            'codatendimentoorigem' => 'nullable|integer',
        ]);
        $pdv = $request->attributes->get('pdv');
        $senha = DB::transaction(fn() => AtendimentoSenhaService::emitir(
            $pdv,
            $dados['fila'],
            isset($dados['codatendimentoorigem']) ? (int) $dados['codatendimentoorigem'] : null
        ));
        // depois do commit: o MGprint baixa o papel pela rota assinada
        $erro = AtendimentoSenhaService::imprimir($senha, $pdv);
        return response()->json(['data' => AtendimentoSenhaService::emitida($senha, $erro)], 201);
    }

    /** O "Vim buscar": os serviços prontos do setor pelos 4 últimos números do celular. */
    public function prontos(Request $request)
    {
        $dados = $request->validate([
            'celular' => 'required|string|max:20',
        ]);
        return ['data' => AtendimentoSenhaService::prontosPeloCelular($request->attributes->get('pdv'), $dados['celular'])];
    }

    // ------------------------------------------------------------------
    // O atendente, no PDV do xerox (middleware pdv, logado)
    // ------------------------------------------------------------------

    protected static function usuario()
    {
        return Auth::user() ?? Auth::guard('api')->user();
    }

    public function fila(Request $request)
    {
        return ['data' => AtendimentoSenhaService::fila($request->attributes->get('pdv'), static::usuario())];
    }

    /** Os contadores das filas do setor, para o "Zerar contador" (TASK-343). */
    public function contadores(Request $request)
    {
        return ['data' => AtendimentoSenhaService::contadores($request->attributes->get('pdv'))];
    }

    /** O "Zerar contador" de uma fila do setor: a próxima senha dela volta para 001. */
    public function zerarContador(Request $request, $fila)
    {
        $pdv = $request->attributes->get('pdv');
        DB::transaction(fn() => AtendimentoSenhaService::zerar($pdv, $fila));
        return ['data' => AtendimentoSenhaService::contadores($pdv)];
    }

    /**
     * Um botão do atendente no atendimento do setor: a regra no service, dentro da transação, e
     * a tela da fila de volta (a mesma resposta do GET fila).
     */
    protected static function acao(Request $request, $codatendimento, callable $fazer)
    {
        $pdv = $request->attributes->get('pdv');
        $usuario = static::usuario();
        $atendimento = Atendimento::findOrFail($codatendimento);
        abort_unless($atendimento->codsetor == $pdv->Dispositivo->codsetor, 403, 'Este atendimento é de outro setor.');
        DB::transaction(fn() => $fazer($atendimento, $pdv, $usuario));
        return ['data' => AtendimentoSenhaService::fila($pdv, $usuario)];
    }

    /** O atendente tocou na senha da Fila. */
    public function chamar(Request $request, $codatendimento)
    {
        return static::acao($request, $codatendimento, fn($a, $p, $u) => AtendimentoSenhaService::chamar($a, $p, $u));
    }

    /** O "Não veio". */
    public function devolver(Request $request, $codatendimento)
    {
        return static::acao($request, $codatendimento, fn($a, $p) => AtendimentoSenhaService::devolver($a, $p));
    }

    /** O "Devolver à fila": desfaz a chamada, no mesmo lugar da fila. */
    public function desfazerChamada(Request $request, $codatendimento)
    {
        return static::acao($request, $codatendimento, fn($a, $p) => AtendimentoSenhaService::desfazerChamada($a, $p));
    }

    public function assumir(Request $request, $codatendimento)
    {
        return static::acao($request, $codatendimento, fn($a, $p, $u) => AtendimentoSenhaService::assumir($a, $p, $u));
    }

    /** O "Desfazer pronto": volta para o Eu atendo de quem desfez. */
    public function desfazerPronto(Request $request, $codatendimento)
    {
        return static::acao($request, $codatendimento, fn($a, $p, $u) => AtendimentoSenhaService::desfazerPronto($a, $p, $u));
    }

    public function aprontar(Request $request, $codatendimento)
    {
        return static::acao($request, $codatendimento, fn($a, $p, $u) => AtendimentoSenhaService::aprontar($a, $p, $u));
    }

    public function atender(Request $request, $codatendimento)
    {
        return static::acao($request, $codatendimento, fn($a, $p, $u) => AtendimentoSenhaService::atender($a, $p, $u));
    }

    public function cancelar(Request $request, $codatendimento)
    {
        return static::acao($request, $codatendimento, fn($a, $p, $u) => AtendimentoSenhaService::cancelar($a, $u, $p->coddispositivoperfil));
    }

    /**
     * O "Gerar negócio". Com o codnegocioorigem, é a cópia do Duplicar de um negócio que já é do
     * atendimento: entra junto (TASK-331).
     */
    public function ligarNegocio(Request $request, $codatendimento)
    {
        $dados = $request->validate([
            'codnegocio' => 'required|integer',
            'codnegocioorigem' => 'nullable|integer',
        ]);
        $ret = static::acao(
            $request,
            $codatendimento,
            fn($a, $p) => AtendimentoSenhaService::ligarNegocio(
                $a,
                $p,
                (int) $dados['codnegocio'],
                isset($dados['codnegocioorigem']) ? (int) $dados['codnegocioorigem'] : null
            )
        );
        // o card do negocio no PDV ja' abre com o atendimento, sem esperar o negocio voltar do servidor
        $ret['negocio'] = AtendimentoSenhaService::doNegocio((int) $dados['codnegocio']);
        return $ret;
    }

    /** O "Veio buscar" da senha de retirada: o serviço pronto que o cliente veio buscar. */
    public function ligarOrigem(Request $request, $codatendimento)
    {
        $dados = $request->validate([
            'codatendimentoorigem' => 'required|integer',
        ]);
        return static::acao(
            $request,
            $codatendimento,
            fn($a, $p) => AtendimentoSenhaService::ligarOrigem($a, $p, (int) $dados['codatendimentoorigem'])
        );
    }

    // ------------------------------------------------------------------
    // A listagem e o detalhe (logado; reabrir e desfazer, no PDV do setor)
    // ------------------------------------------------------------------

    public function listagem(Request $request)
    {
        $filtros = $request->validate([
            'codsetor' => 'nullable|integer',
            'codatendimento' => 'nullable|integer',
            'senha' => 'nullable|string|max:10',
            'fila' => 'nullable|in:' . implode(',', array_keys(Atendimento::FILAS)),
            'situacao' => 'nullable|in:' . implode(',', array_keys(AtendimentoListagemService::SITUACOES)),
            'codusuario' => 'nullable|integer',
            'cliente' => 'nullable|string|max:100',
            'de' => 'nullable|date',
            'ate' => 'nullable|date',
            'page' => 'nullable|integer|min:1',
        ]);
        return response()->json(AtendimentoListagemService::pesquisar($filtros, (int) ($filtros['page'] ?? 1)));
    }

    public function detalhe(Request $request, $codatendimento)
    {
        return ['data' => AtendimentoListagemService::detalhe(Atendimento::findOrFail($codatendimento))];
    }

    /** O "Reabrir": a entregue volta para "Eu atendo" de quem reabriu. */
    public function reabrir(Request $request, $codatendimento)
    {
        $pdv = $request->attributes->get('pdv');
        $atendimento = Atendimento::findOrFail($codatendimento);
        DB::transaction(fn() => AtendimentoSenhaService::reabrir($atendimento, $pdv, static::usuario()));
        return ['data' => AtendimentoListagemService::detalhe($atendimento->refresh())];
    }

    /** O "Desfazer cancelamento". */
    public function descancelar(Request $request, $codatendimento)
    {
        $pdv = $request->attributes->get('pdv');
        $atendimento = Atendimento::findOrFail($codatendimento);
        DB::transaction(fn() => AtendimentoSenhaService::descancelar($atendimento, $pdv));
        return ['data' => AtendimentoListagemService::detalhe($atendimento->refresh())];
    }

    // ------------------------------------------------------------------
    // O papel e a página pública
    // ------------------------------------------------------------------

    // rota assinada: o MGprint baixa sem login
    public function termica(Request $request, $codatendimento)
    {
        $senha = Atendimento::findOrFail($codatendimento);
        return response(AtendimentoSenhaService::pdf($senha))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="senha-' . $senha->senha . '.pdf"');
    }
}
