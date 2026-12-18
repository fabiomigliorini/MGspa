<?php

namespace Mg\Atendimento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fila de senhas do xerox (TASK-323): o totem (só o dispositivo, sem ninguém logado), a tela
 * da fila no PDV, o papel da senha para o MGprint e a página pública da senha (o QR). A
 * transação fica aqui; a regra, no AtendimentoSenhaService.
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
            'fila' => 'required|string|in:' . implode(',', AtendimentoSenha::FILAS_TOTEM),
            // o "Vim buscar" que achou o servico pelo final do celular (TASK-331)
            'codatendimentosenhaorigem' => 'nullable|integer',
        ]);
        $pdv = $request->attributes->get('pdv');
        $senha = DB::transaction(fn() => AtendimentoSenhaService::emitir(
            $pdv,
            $dados['fila'],
            isset($dados['codatendimentosenhaorigem']) ? (int) $dados['codatendimentosenhaorigem'] : null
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

    /**
     * Um botão do atendente na senha: a regra no service, dentro da transação, e a tela da
     * fila de volta (a mesma resposta do GET fila).
     */
    protected static function acao(Request $request, $codatendimentosenha, callable $fazer)
    {
        $pdv = $request->attributes->get('pdv');
        $usuario = static::usuario();
        $senha = AtendimentoSenha::findOrFail($codatendimentosenha);
        DB::transaction(fn() => $fazer($senha, $pdv, $usuario));
        return ['data' => AtendimentoSenhaService::fila($pdv, $usuario)];
    }

    /** O atendente tocou na senha da Fila. */
    public function chamar(Request $request, $codatendimentosenha)
    {
        return static::acao($request, $codatendimentosenha, fn($s, $p, $u) => AtendimentoSenhaService::chamar($s, $p, $u));
    }

    /** O "Não veio". */
    public function devolver(Request $request, $codatendimentosenha)
    {
        return static::acao($request, $codatendimentosenha, fn($s, $p) => AtendimentoSenhaService::devolver($s, $p));
    }

    /** O "Devolver à fila": desfaz a chamada, no mesmo lugar da fila. */
    public function desfazerChamada(Request $request, $codatendimentosenha)
    {
        return static::acao($request, $codatendimentosenha, fn($s, $p) => AtendimentoSenhaService::desfazerChamada($s, $p));
    }

    public function assumir(Request $request, $codatendimentosenha)
    {
        return static::acao($request, $codatendimentosenha, fn($s, $p, $u) => AtendimentoSenhaService::assumir($s, $p, $u));
    }

    /** O "Desfazer pronto": volta para o Eu atendo de quem desfez. */
    public function desfazerPronto(Request $request, $codatendimentosenha)
    {
        return static::acao($request, $codatendimentosenha, fn($s, $p, $u) => AtendimentoSenhaService::desfazerPronto($s, $p, $u));
    }

    public function aprontar(Request $request, $codatendimentosenha)
    {
        return static::acao($request, $codatendimentosenha, fn($s, $p, $u) => AtendimentoSenhaService::aprontar($s, $p, $u));
    }

    public function atender(Request $request, $codatendimentosenha)
    {
        return static::acao($request, $codatendimentosenha, fn($s, $p, $u) => AtendimentoSenhaService::atender($s, $p, $u));
    }

    public function cancelar(Request $request, $codatendimentosenha)
    {
        return static::acao($request, $codatendimentosenha, fn($s, $p, $u) => AtendimentoSenhaService::cancelar($s, $p, $u));
    }

    /**
     * O "Gerar negócio". Com o codnegocioorigem, é a cópia do Duplicar de um negócio que já é da
     * senha: entra junto (TASK-331).
     */
    public function ligarNegocio(Request $request, $codatendimentosenha)
    {
        $dados = $request->validate([
            'codnegocio' => 'required|integer',
            'codnegocioorigem' => 'nullable|integer',
        ]);
        $ret = static::acao(
            $request,
            $codatendimentosenha,
            fn($s, $p) => AtendimentoSenhaService::ligarNegocio(
                $s,
                $p,
                (int) $dados['codnegocio'],
                isset($dados['codnegocioorigem']) ? (int) $dados['codnegocioorigem'] : null
            )
        );
        // o card do negocio no PDV ja' abre com a senha, sem esperar o negocio voltar do servidor
        $ret['negocio'] = AtendimentoSenhaService::doNegocio((int) $dados['codnegocio']);
        return $ret;
    }

    /** O "Veio buscar" da senha de retirada: o serviço pronto que o cliente veio buscar. */
    public function ligarOrigem(Request $request, $codatendimentosenha)
    {
        $dados = $request->validate([
            'codatendimentosenhaorigem' => 'required|integer',
        ]);
        return static::acao(
            $request,
            $codatendimentosenha,
            fn($s, $p) => AtendimentoSenhaService::ligarOrigem($s, $p, (int) $dados['codatendimentosenhaorigem'])
        );
    }

    // ------------------------------------------------------------------
    // A listagem e o detalhe (logado; reabrir e desfazer, no PDV do setor)
    // ------------------------------------------------------------------

    public function listagem(Request $request)
    {
        $filtros = $request->validate([
            'codsetor' => 'nullable|integer',
            'codatendimentopedido' => 'nullable|integer',
            'senha' => 'nullable|string|max:10',
            'fila' => 'nullable|in:' . implode(',', array_keys(AtendimentoSenha::FILAS)),
            'situacao' => 'nullable|in:' . implode(',', array_keys(AtendimentoListagemService::SITUACOES)),
            'codusuario' => 'nullable|integer',
            'cliente' => 'nullable|string|max:100',
            'de' => 'nullable|date',
            'ate' => 'nullable|date',
            'page' => 'nullable|integer|min:1',
        ]);
        return response()->json(AtendimentoListagemService::pesquisar($filtros, (int) ($filtros['page'] ?? 1)));
    }

    public function detalhe(Request $request, $codatendimentosenha)
    {
        $senha = AtendimentoSenha::findOrFail($codatendimentosenha);
        return ['data' => AtendimentoListagemService::detalhe($senha, null)];
    }

    /** O "Reabrir": a entregue volta para "Eu atendo" de quem reabriu. */
    public function reabrir(Request $request, $codatendimentosenha)
    {
        $pdv = $request->attributes->get('pdv');
        $senha = AtendimentoSenha::findOrFail($codatendimentosenha);
        DB::transaction(fn() => AtendimentoSenhaService::reabrir($senha, $pdv, static::usuario()));
        return ['data' => AtendimentoListagemService::detalhe($senha->refresh(), null)];
    }

    /** O "Desfazer cancelamento". */
    public function descancelar(Request $request, $codatendimentosenha)
    {
        $pdv = $request->attributes->get('pdv');
        $senha = AtendimentoSenha::findOrFail($codatendimentosenha);
        DB::transaction(fn() => AtendimentoSenhaService::descancelar($senha, $pdv));
        return ['data' => AtendimentoListagemService::detalhe($senha->refresh(), null)];
    }

    // ------------------------------------------------------------------
    // O papel e a página pública
    // ------------------------------------------------------------------

    // rota assinada: o MGprint baixa sem login
    public function termica(Request $request, $codatendimentosenha)
    {
        $senha = AtendimentoSenha::findOrFail($codatendimentosenha);
        return response(AtendimentoSenhaService::pdf($senha))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="senha-' . $senha->senha . '.pdf"');
    }

    // o QR da senha: sem login nem dispositivo, so' com o token
    public function publico(Request $request, $token)
    {
        return ['data' => AtendimentoSenhaService::publico($token)];
    }
}
