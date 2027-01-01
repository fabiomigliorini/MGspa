<?php

namespace Mg\Atendimento;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pedido de cópias pelo celular (TASK-324): o passo a passo público do cliente (sem login, pelo
 * link do setor e pelo token do atendimento), o QR do totem, o que o atendente faz na tela da fila e o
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

    public function setor(Request $request, $setor)
    {
        $codsetor = AtendimentoPedidoService::codsetorDoLink($setor);
        $presenca = $request->query('presenca');
        return ['data' => AtendimentoPedidoService::setor((int) $codsetor, is_string($presenca) ? $presenca : null)];
    }

    public function arquivo(Request $request, $setor)
    {
        $codsetor = AtendimentoPedidoService::codsetorDoLink($setor);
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
            // o balcao reabre (TASK-330): o PDF inteiro do So' algumas e quais paginas foram
            'arquivos.*.original' => 'nullable|uuid',
            'arquivos.*.selecao' => 'nullable|string|max:5000',
            // e a montagem como ficou, com as fotos que subiram enquanto o cliente montava
            'arquivos.*.montagem' => 'nullable|array',
            'arquivos.*.montagem.versao' => 'nullable|integer',
            'arquivos.*.montagem.folha' => 'nullable|string|max:10',
            'arquivos.*.montagem.estado' => 'nullable|array',
            'arquivos.*.montagem.fotos' => 'nullable|array|max:1000',
            'arquivos.*.montagem.fotos.*.token' => 'nullable|string|max:40',
            'arquivos.*.montagem.fotos.*.chave' => 'nullable|string|max:40',
        ];
    }

    /** O nome, o celular, o CPF/CNPJ e a anotação do atendimento: tudo opcional (o balcão). */
    protected static function regrasCliente(): array
    {
        return [
            'nome' => 'nullable|string|max:100',
            'celular' => ['nullable', 'string', 'regex:/^\D*(\d\D*){10,11}$/'],
            'cnpj' => 'nullable|string|max:20',
            'observacoesatendimento' => 'nullable|string|max:500',
        ];
    }

    protected static function mensagens(): array
    {
        return [
            'arquivos.required' => 'Mande pelo menos um arquivo.',
            'arquivos.max' => 'Até 20 arquivos por pedido.',
            'arquivos.*.papel.required' => 'Escolha o papel de cada arquivo.',
            'arquivos.*.copias.max' => 'Até 100 cópias pelo celular. Para mais, fale no balcão.',
            'observacoes.max' => 'A observação vai até 500 letras.',
            'observacoesatendimento.max' => 'A observação vai até 500 letras.',
            'nome.required' => 'Informe o seu nome.',
            'celular.required' => 'Informe o seu celular.',
            'celular.regex' => 'Celular com DDD: (66) 99999-9999.',
        ];
    }

    public function orcamento(Request $request, $setor)
    {
        $codsetor = AtendimentoPedidoService::codsetorDoLink($setor);
        $dados = $request->validate(static::regrasOpcoes(), static::mensagens());
        return ['data' => AtendimentoPedidoService::orcamentoArquivos(
            (int) $codsetor,
            $dados['arquivos'],
            !empty($dados['preferencial'])
        )];
    }

    public function criar(Request $request, $setor)
    {
        $codsetor = AtendimentoPedidoService::codsetorDoLink($setor);
        $dados = $request->validate(static::regrasOpcoes() + [
            'nome' => 'required|string|min:2|max:100',
            'celular' => ['required', 'string', 'regex:/^\D*(\d\D*){10,11}$/'],
            'cnpj' => 'nullable|string|max:20',
            // a prova do QR do totem: com ela o pedido entra direto na fila
            'presenca' => 'nullable|string|max:100',
            // o cliente disse que esta' na loja: o pedido entra na fila ao enviar
            'naloja' => 'nullable|boolean',
            // o pedido mandado pela pagina da senha do papel fica naquele atendimento (o token dele)
            'senha' => 'nullable|uuid',
            // o que ele escreve no Confira o pedido (TASK-330)
            'observacoes' => 'nullable|string|max:500',
        ], static::mensagens());
        $atendimento = DB::transaction(fn() => AtendimentoPedidoService::criar((int) $codsetor, $dados));
        return response()->json(['data' => [
            'token' => $atendimento->token,
            'atendimento' => AtendimentoPedidoService::publico($atendimento),
        ]], 201);
    }

    /** A foto da montagem: sobe enquanto o cliente monta as folhas (TASK-330). */
    public function foto(Request $request, $setor)
    {
        $codsetor = AtendimentoPedidoService::codsetorDoLink($setor);
        $request->validate([
            'foto' => 'required|file|max:' . AtendimentoPedidoService::TAMANHO_MAXIMO_KB,
        ], [
            'foto.required' => 'Escolha a foto.',
            'foto.uploaded' => 'A foto não subiu: ela passa de 16 MB ou a conexão caiu.',
            'foto.max' => 'A foto passa de 16 MB.',
        ]);
        $foto = DB::transaction(
            fn() => AtendimentoPedidoService::subirFoto((int) $codsetor, $request->file('foto'))
        );
        return response()->json(['data' => ['token' => $foto->token]], 201);
    }

    protected static function peloToken(string $token): Atendimento
    {
        return Atendimento::where('token', $token)->firstOrFail();
    }

    /**
     * A página do atendimento no celular do cliente: o QR do papel, o link do pedido e o do
     * WhatsApp abrem a mesma (TASK-343).
     */
    public function publico(Request $request, $token)
    {
        return ['data' => AtendimentoPedidoService::publico(static::peloToken($token))];
    }

    /** O arquivo do pedido, para a prévia na página do cliente: só com o token do atendimento. */
    public function arquivoPublico($token, $codatendimentoarquivo)
    {
        $arquivo = static::peloToken($token)
            ->AtendimentoArquivoS()
            ->findOrFail($codatendimentoarquivo);
        abort_if($arquivo->apagado, 410, 'O arquivo deste pedido já foi apagado.');
        $disco = Storage::disk(AtendimentoPedidoService::DISK);
        abort_unless($disco->exists($arquivo->arquivo), 404, 'Arquivo não encontrado.');
        return $disco->response($arquivo->arquivo, $arquivo->nome, [], 'inline');
    }

    public function chegada($token)
    {
        $atendimento = static::peloToken($token);
        $atendimento = DB::transaction(fn() => AtendimentoPedidoService::chegar($atendimento));
        return ['data' => AtendimentoPedidoService::publico($atendimento)];
    }

    public function cancelarCliente(Request $request, $token)
    {
        $atendimento = static::peloToken($token);
        DB::transaction(fn() => AtendimentoSenhaService::cancelar($atendimento, null));
        return ['data' => AtendimentoPedidoService::publico($atendimento->refresh())];
    }

    // ------------------------------------------------------------------
    // O totem (middleware pdv, sem login)
    // ------------------------------------------------------------------

    /** O QR da tela do totem: o link do setor com o código do minuto. */
    public function qrTotem(Request $request)
    {
        $pdv = $request->attributes->get('pdv');
        AtendimentoSenhaService::exigirTotem($pdv);
        return ['data' => ['url' => AtendimentoPedidoService::urlTotem($pdv->Dispositivo->codsetor)]];
    }

    // ------------------------------------------------------------------
    // O atendente, no PDV do xerox (middleware pdv, logado)
    // ------------------------------------------------------------------

    protected static function doSetor(Request $request, $codatendimento): Atendimento
    {
        $pdv = $request->attributes->get('pdv');
        $atendimento = Atendimento::findOrFail($codatendimento);
        abort_unless($atendimento->codsetor == $pdv->Dispositivo->codsetor, 403, 'Este atendimento é de outro setor.');
        return $atendimento;
    }

    protected static function usuario()
    {
        return Auth::user() ?? Auth::guard('api')->user();
    }

    /** O atendente pega o pedido de quem ainda não chegou. */
    public function adiantar(Request $request, $codatendimento)
    {
        $pdv = $request->attributes->get('pdv');
        $atendimento = static::doSetor($request, $codatendimento);
        DB::transaction(fn() => AtendimentoPedidoService::adiantar($atendimento, $pdv, static::usuario()));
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
        abort_unless($pdv->Dispositivo->codsetor, 422, 'O dispositivo não tem setor no cadastro do dispositivo.');
        $atendimento = DB::transaction(
            fn() => AtendimentoPedidoService::whatsapp($pdv->Dispositivo->codsetor, $dados['nome'], $dados['celular'])
        );
        return response()->json([
            'data' => [
                'codatendimento' => $atendimento->codatendimento,
                'senha' => $atendimento->senha,
                'nome' => $atendimento->nome,
                'celular' => $atendimento->celular,
                'url' => AtendimentoSenhaService::urlPublica($atendimento),
            ],
            'fila' => AtendimentoSenhaService::fila($pdv, static::usuario()),
        ], 201);
    }

    // ------------------------------------------------------------------
    // O pedido do atendimento no balcão (TASK-330)
    // ------------------------------------------------------------------

    /**
     * O "Alterar pedido" e o "Montar pedido" do PDV: o endereço da aba nova, com a chave do
     * atendimento (vale 4 horas). O uuid do dispositivo fica no PDV: no app loja vale o
     * login.
     */
    public function chaveBalcao(Request $request, $codatendimento)
    {
        $atendimento = static::doSetor($request, $codatendimento);
        $motivo = AtendimentoPedidoService::motivoBalcao($atendimento);
        abort_if($motivo !== null, 422, (string) $motivo);
        $chave = AtendimentoPedidoService::chaveBalcao($atendimento);
        return ['data' => ['url' => AtendimentoPedidoService::urlBalcao($atendimento, $chave)]];
    }

    /** O card do cliente no PDV: o nome, o celular, o CPF/CNPJ e a anotação do atendimento. */
    public function cliente(Request $request, $codatendimento)
    {
        $dados = $request->validate(static::regrasCliente(), static::mensagens());
        $atendimento = static::doSetor($request, $codatendimento);
        DB::transaction(fn() => AtendimentoPedidoService::alterarCliente($atendimento, $dados));
        return ['data' => AtendimentoListagemService::detalhe($atendimento->refresh())];
    }

    /** O "Atender sem senha": a senha normal já em atendimento, sem papel. */
    public function semSenha(Request $request)
    {
        $dados = $request->validate(static::regrasCliente(), static::mensagens());
        $pdv = $request->attributes->get('pdv');
        $atendimento = DB::transaction(fn() => AtendimentoPedidoService::semSenha($pdv, static::usuario(), $dados));
        return response()->json([
            'data' => [
                'codatendimento' => $atendimento->codatendimento,
                'senha' => $atendimento->senha,
            ],
            'fila' => AtendimentoSenhaService::fila($pdv, static::usuario()),
        ], 201);
    }

    /** O atendimento da chave que o PDV deu: o app loja manda junto o login. */
    protected static function daChave(Request $request, $codatendimento): Atendimento
    {
        $atendimento = Atendimento::findOrFail($codatendimento);
        AtendimentoPedidoService::conferirChave($atendimento, $request->header('X-Atendimento-Chave'));
        return $atendimento;
    }

    /** O pedido do atendimento para o passo a passo do balcão. */
    public function balcao(Request $request, $codatendimento)
    {
        return ['data' => AtendimentoPedidoService::balcao(static::daChave($request, $codatendimento))];
    }

    public function orcamentoBalcao(Request $request, $codatendimento)
    {
        $dados = $request->validate(static::regrasOpcoes(), static::mensagens());
        $atendimento = static::daChave($request, $codatendimento);
        return ['data' => AtendimentoPedidoService::orcamentoBalcao($atendimento, $dados['arquivos'])];
    }

    public function salvarBalcao(Request $request, $codatendimento)
    {
        $dados = $request->validate(static::regrasOpcoes() + [
            // a versao dos arquivos quando o balcao abriu: o que mudou depois recusa
            'versao' => 'nullable|string|max:40',
        ], static::mensagens());
        $atendimento = static::daChave($request, $codatendimento);
        $atendimento = DB::transaction(fn() => AtendimentoPedidoService::salvarBalcao($atendimento, $dados));
        return ['data' => ['codatendimento' => $atendimento->codatendimento]];
    }

    /** O que o "Gerar negócio" põe no negócio: os produtos do pedido e o cliente. */
    public function negocio(Request $request, $codatendimento)
    {
        return ['data' => AtendimentoPedidoService::negocio(static::doSetor($request, $codatendimento))];
    }

    // rota assinada: o balcao reabre a montagem com a foto (TASK-330)
    public function baixarFoto(Request $request, $codatendimentofoto)
    {
        $foto = AtendimentoFoto::findOrFail($codatendimentofoto);
        abort_if($foto->apagado, 410, 'A foto já foi apagada.');
        $disco = Storage::disk(AtendimentoPedidoService::DISK);
        abort_unless($disco->exists($foto->arquivo), 404, 'Foto não encontrada.');
        return $disco->response($foto->arquivo, $foto->nome, [], 'inline');
    }

    // rota assinada: o navegador do PDV baixa sem mandar o token
    public function baixarArquivo(Request $request, $codatendimentoarquivo)
    {
        $arquivo = AtendimentoArquivo::findOrFail($codatendimentoarquivo);
        abort_if($arquivo->apagado, 410, 'O arquivo deste pedido já foi apagado.');
        $disco = Storage::disk(AtendimentoPedidoService::DISK);
        abort_unless($disco->exists($arquivo->arquivo), 404, 'Arquivo não encontrado.');
        // inline: o PDF e a foto abrem no navegador, e o atendente imprime de la'
        return $disco->response($arquivo->arquivo, $arquivo->nome, [], 'inline');
    }
}
