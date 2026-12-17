<?php

namespace Mg\Atendimento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pedido de cópias pelo celular (TASK-324): o passo a passo público do cliente (sem login, pelo
 * link do setor e pelo token do pedido), o QR do totem, o que o atendente faz na tela da fila e o
 * arquivo para baixar (rota assinada). A transação fica aqui; a regra, no
 * AtendimentoPedidoService.
 */
class AtendimentoPedidoController extends Controller
{
    // ------------------------------------------------------------------
    // O cliente (sem login)
    // ------------------------------------------------------------------

    /** Os setores com fila, para a página inicial. */
    public function setores(Request $request)
    {
        return ['data' => AtendimentoPedidoService::setores()];
    }

    public function setor(Request $request, $codsetor)
    {
        $presenca = $request->query('presenca');
        return ['data' => AtendimentoPedidoService::setor((int) $codsetor, is_string($presenca) ? $presenca : null)];
    }

    public function arquivo(Request $request, $codsetor)
    {
        $request->validate([
            'arquivo' => 'required|file|max:' . AtendimentoPedidoService::TAMANHO_MAXIMO_KB,
        ], [
            'arquivo.required' => 'Escolha o arquivo.',
            'arquivo.uploaded' => 'O arquivo não subiu: ele passa de 16 MB ou a conexão caiu.',
            'arquivo.max' => 'O arquivo passa de 16 MB. Divida em partes menores.',
        ]);
        $arquivo = DB::transaction(
            fn() => AtendimentoPedidoService::subirArquivo((int) $codsetor, $request->file('arquivo'))
        );
        return response()->json(['data' => [
            'token' => $arquivo->token,
            'nome' => $arquivo->nome,
            'tipo' => $arquivo->tipo,
            'paginas' => $arquivo->paginas,
            'tamanho' => $arquivo->tamanho,
        ]], 201);
    }

    /** Os arquivos do passo a passo, cada um com as suas opções. */
    protected static function regrasOpcoes(): array
    {
        return [
            'preferencial' => 'boolean',
            'arquivos' => 'required|array|min:1|max:20',
            'arquivos.*' => 'required|array',
            'arquivos.*.token' => 'required|uuid',
            'arquivos.*.papel' => 'required|string|in:' . implode(',', array_keys(config('mg.atendimento.papeis'))),
            'arquivos.*.cor' => 'boolean',
            // com cor, só estas saem coloridas: "2-4, 9"
            'arquivos.*.paginascor' => 'nullable|string|max:5000',
            'arquivos.*.frenteverso' => 'boolean',
            'arquivos.*.copias' => 'required|integer|min:1|max:100',
            'arquivos.*.encadernacao' => 'boolean',
            // na mesma encadernação do arquivo anterior
            'arquivos.*.encadernacaoanterior' => 'boolean',
            'arquivos.*.plastificacao' => 'boolean',
            // a montagem das fotos: quantas fotos tem
            'arquivos.*.fotos' => 'nullable|integer|min:1|max:1000',
        ];
    }

    protected static function mensagens(): array
    {
        return [
            'arquivos.required' => 'Mande pelo menos um arquivo.',
            'arquivos.max' => 'Até 20 arquivos por pedido.',
            'arquivos.*.papel.required' => 'Escolha o papel de cada arquivo.',
            'arquivos.*.copias.max' => 'Até 100 cópias pelo celular. Para mais, fale no balcão.',
            'nome.required' => 'Informe o seu nome.',
            'celular.required' => 'Informe o seu celular.',
            'celular.regex' => 'Celular com DDD: (66) 99999-9999.',
        ];
    }

    public function orcamento(Request $request, $codsetor)
    {
        $dados = $request->validate(static::regrasOpcoes(), static::mensagens());
        return ['data' => AtendimentoPedidoService::orcamentoArquivos(
            (int) $codsetor,
            $dados['arquivos'],
            !empty($dados['preferencial'])
        )];
    }

    public function criar(Request $request, $codsetor)
    {
        $dados = $request->validate(static::regrasOpcoes() + [
            'nome' => 'required|string|min:2|max:100',
            'celular' => ['required', 'string', 'regex:/^\D*(\d\D*){10,11}$/'],
            'cnpj' => 'nullable|string|max:20',
            // a prova do QR do totem: com ela o pedido entra direto na fila
            'presenca' => 'nullable|string|max:100',
            // o cliente disse que esta' na loja: o pedido entra na fila ao enviar
            'naloja' => 'nullable|boolean',
            // o pedido mandado pela pagina da senha do papel fica naquela senha
            'senha' => 'nullable|uuid',
        ], static::mensagens());
        $pedido = DB::transaction(fn() => AtendimentoPedidoService::criar((int) $codsetor, $dados));
        return response()->json(['data' => [
            'token' => $pedido->token,
            'pedido' => AtendimentoPedidoService::publico($pedido),
        ]], 201);
    }

    protected static function pedidoPeloToken(string $token): AtendimentoPedido
    {
        return AtendimentoPedido::where('token', $token)->firstOrFail();
    }

    public function pedido(Request $request, $token)
    {
        return ['data' => AtendimentoPedidoService::publico(static::pedidoPeloToken($token))];
    }

    /** O arquivo do pedido, para a previa na pagina do cliente: so' com o token do pedido. */
    public function arquivoPublico($token, $codatendimentopedidoarquivo)
    {
        $arquivo = static::pedidoPeloToken($token)
            ->AtendimentoPedidoArquivoS()
            ->findOrFail($codatendimentopedidoarquivo);
        abort_if($arquivo->apagado, 410, 'O arquivo deste pedido já foi apagado.');
        $disco = Storage::disk(AtendimentoPedidoService::DISK);
        abort_unless($disco->exists($arquivo->arquivo), 404, 'Arquivo não encontrado.');
        return $disco->response($arquivo->arquivo, $arquivo->nome, [], 'inline');
    }

    public function chegada($token)
    {
        $pedido = static::pedidoPeloToken($token);
        $pedido = DB::transaction(fn() => AtendimentoPedidoService::chegar($pedido));
        return ['data' => AtendimentoPedidoService::publico($pedido)];
    }

    public function cancelarCliente(Request $request, $token)
    {
        $pedido = static::pedidoPeloToken($token);
        $pedido = DB::transaction(fn() => AtendimentoPedidoService::cancelar($pedido, null));
        return ['data' => AtendimentoPedidoService::publico($pedido)];
    }

    // ------------------------------------------------------------------
    // O totem (middleware pdv, sem login)
    // ------------------------------------------------------------------

    /** O QR da tela do totem: o link do setor com o código do minuto. */
    public function qrTotem(Request $request)
    {
        $pdv = $request->attributes->get('pdv');
        AtendimentoSenhaService::exigirTotem($pdv);
        return ['data' => ['url' => AtendimentoPedidoService::urlTotem($pdv->codsetor)]];
    }

    // ------------------------------------------------------------------
    // O atendente, no PDV do xerox (middleware pdv, logado)
    // ------------------------------------------------------------------

    protected static function pedidoDoSetor(Request $request, $codatendimentopedido): AtendimentoPedido
    {
        $pdv = $request->attributes->get('pdv');
        $pedido = AtendimentoPedido::findOrFail($codatendimentopedido);
        abort_unless($pedido->codsetor == $pdv->codsetor, 403, 'Este pedido é de outro setor.');
        return $pedido;
    }

    protected static function usuario()
    {
        return Auth::user() ?? Auth::guard('api')->user();
    }

    public function cancelarAtendente(Request $request, $codatendimentopedido)
    {
        $pdv = $request->attributes->get('pdv');
        $pedido = static::pedidoDoSetor($request, $codatendimentopedido);
        DB::transaction(fn() => AtendimentoPedidoService::cancelar($pedido, static::usuario()));
        return ['data' => AtendimentoSenhaService::fila($pdv, static::usuario())];
    }

    /** O "Desfazer cancelamento" do pedido (o da listagem, que nunca chegou). */
    public function descancelar(Request $request, $codatendimentopedido)
    {
        $pdv = $request->attributes->get('pdv');
        $pedido = AtendimentoPedido::findOrFail($codatendimentopedido);
        DB::transaction(fn() => AtendimentoPedidoService::descancelar($pedido, $pdv));
        return ['data' => AtendimentoListagemService::detalhe(null, $pedido->refresh())];
    }

    /** O atendente pega o pedido de quem ainda não chegou. */
    public function adiantar(Request $request, $codatendimentopedido)
    {
        $pdv = $request->attributes->get('pdv');
        $pedido = static::pedidoDoSetor($request, $codatendimentopedido);
        DB::transaction(fn() => AtendimentoPedidoService::adiantar($pedido, $pdv, static::usuario()));
        return ['data' => AtendimentoSenhaService::fila($pdv, static::usuario())];
    }

    /** A senha pelo WhatsApp: guarda o lugar na fila só com o nome e o celular. */
    public function whatsapp(Request $request)
    {
        $dados = $request->validate([
            'nome' => 'required|string|min:2|max:100',
            'celular' => ['required', 'string', 'regex:/^\D*(\d\D*){10,11}$/'],
        ], static::mensagens());
        $pdv = $request->attributes->get('pdv');
        abort_unless($pdv->codsetor, 422, 'O PDV não tem setor no cadastro do dispositivo.');
        $pedido = DB::transaction(
            fn() => AtendimentoPedidoService::whatsapp($pdv->codsetor, $dados['nome'], $dados['celular'])
        );
        return response()->json([
            'data' => [
                'senha' => $pedido->AtendimentoSenha->senha,
                'nome' => $pedido->nome,
                'celular' => $pedido->celular,
                'url' => AtendimentoPedidoService::urlPublica($pedido),
            ],
            'fila' => AtendimentoSenhaService::fila($pdv, static::usuario()),
        ], 201);
    }

    /** O detalhe do pedido que nunca ganhou senha (a listagem). */
    public function detalhe(Request $request, $codatendimentopedido)
    {
        $pedido = AtendimentoPedido::findOrFail($codatendimentopedido);
        return ['data' => AtendimentoListagemService::detalhe(null, $pedido)];
    }

    public function negocio(Request $request, $codatendimentopedido)
    {
        $pedido = static::pedidoDoSetor($request, $codatendimentopedido);
        return ['data' => AtendimentoPedidoService::negocio($pedido)];
    }

    // rota assinada: o navegador do PDV baixa sem mandar o token
    public function baixarArquivo(Request $request, $codatendimentopedidoarquivo)
    {
        $arquivo = AtendimentoPedidoArquivo::findOrFail($codatendimentopedidoarquivo);
        abort_if($arquivo->apagado, 410, 'O arquivo deste pedido já foi apagado.');
        $disco = Storage::disk(AtendimentoPedidoService::DISK);
        abort_unless($disco->exists($arquivo->arquivo), 404, 'Arquivo não encontrado.');
        // inline: o PDF e a foto abrem no navegador, e o atendente imprime de la'
        return $disco->response($arquivo->arquivo, $arquivo->nome, [], 'inline');
    }
}
