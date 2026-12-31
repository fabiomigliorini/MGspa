<?php

namespace Mg\Pdv;

use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Cidade\Cidade;
use Mg\Negocio\NegocioResource;
use Mg\Negocio\NegocioListagemResource;
use Mg\Negocio\NegocioComandaService;
use Mg\Negocio\Negocio;
use Mg\NotaFiscal\NotaFiscalService;
use Mg\NotaFiscal\NotaFiscalNegocioService;
use Mg\NotaFiscalServico\NotaFiscalServicoNegocioService;
use Mg\Filial\SetorService;
use Mg\Pagamento\CobrancaService;
use Mg\PagarMe\PagarMePedidoResource;
use Mg\Pix\PixCobResource;
use Mg\PagarMe\PagarMeService;
use Mg\PagarMe\PagarMePedido;
use Mg\Titulo\Titulo;
use Mg\Titulo\TituloResource;
use App\Rules\InscricaoEstadual;
use Mg\Estoque\EstoqueLocal;
use Mg\Produto\ProdutoService;
use Mg\Saurus\SaurusPdv;
use Mg\Saurus\SaurusPedido;
use Mg\Saurus\SaurusPedidoResource;
use Mg\Saurus\SaurusService;
use Mg\Rh\ProcessarVendaJob;
use Mg\Usuario\Autorizador;

class PdvController
{

    public function getDispositivo(Request $request)
    {
        // Administrador ve todos; Gerente, os da filial dele: a da unidade de negocio do setor
        // (TASK-292), nao a fiscal do local de estoque. O xerox da Centro na FDF e' da Centro
        $filiais = PdvAutorizador::filiais();
        if ($filiais === []) {
            abort(403, 'Só Administrador ou Gerente!');
        }
        $query = Pdv::with(['EstoqueLocal.Filial', 'Setor.UnidadeNegocio.Filial', 'Portador', 'UltimaLocalizacao'])
            ->orderBy('criacao', 'desc');
        if ($filiais !== null) {
            $query->whereHas('Setor.UnidadeNegocio', fn ($q) => $q->whereIn('codfilial', $filiais));
        }
        if ($request->apelido) {
            $query->where('apelido', 'ilike', "%{$request->apelido}%");
        }
        if ($request->codfilial) {
            // a mesma do Pdv::filialDispositivo: a do local em quem faz negocio, a do setor nos outros (TASK-400)
            $daFilial = fn ($q) => $q->where('codfilial', $request->codfilial);
            $query->where(fn ($q) => $q
                ->where(fn ($p) => $p->whereRaw('(pdv or quiosque)')->whereHas('EstoqueLocal', $daFilial))
                ->orWhere(fn ($p) => $p->whereRaw('not (pdv or quiosque)')
                    ->whereHas('Setor.UnidadeNegocio', $daFilial)));
        }
        // sem status, so' os ativos
        match ($request->status) {
            'inativo' => $query->whereNotNull('inativo'),
            'todos' => null,
            default => $query->whereNull('inativo'),
        };
        // no historico: acha tambem quem ja usou o IP
        if ($request->ip) {
            $query->whereHas('PdvLocalizacaoS', fn ($q) => $q->whereRaw('host(ip) ilike ?', ["%{$request->ip}%"]));
        }
        // o uuid nao sai na lista nem filtra: e' a senha do dispositivo (TASK-197)
        if ($request->codpdv) {
            $query->where('codpdv', (int) $request->codpdv);
        }
        if ($request->codsetor) {
            $query->where('codsetor', $request->codsetor);
        }
        return PdvResource::collection($query->get());
    }

    public function showDispositivo(Request $request, $codpdv)
    {
        $pdv = Pdv::findOrFail($codpdv);
        // o proprio dispositivo se ve mesmo inativo (mostra o codigo para pedir a ativacao)
        $uuid = PdvService::uuid($request);
        if (empty($uuid) || $uuid !== $pdv->uuid) {
            PdvAutorizador::autorizar(PdvService::filialGerencial($pdv));
        }
        // a tela so' mostra os botoes; quem garante e' cada rota. Sem login (quiosque) a
        // pagina so' mostra: toda acao exige usuario
        $logado = !empty(Auth::user() ?? Auth::guard('api')->user());
        $gestor = $logado && PdvAutorizador::pode(PdvService::filialGerencial($pdv));
        return (new PdvResource($pdv))->additional(['pode' => [
            'editar' => $gestor || ($logado && PdvAutorizador::proprio($pdv, $uuid)),
            'cadastro' => $gestor,
            'ativar' => $logado && Autorizador::pode([]),
        ]]);
    }

    public function registrosDispositivo(Request $request, $codpdv)
    {
        $pdv = Pdv::findOrFail($codpdv);
        $uuid = PdvService::uuid($request);
        if (empty($uuid) || $uuid !== $pdv->uuid) {
            PdvAutorizador::autorizar(PdvService::filialGerencial($pdv));
        }
        return response()->json(PdvService::registros($pdv->codpdv));
    }

    private function validarNavegador(Request $request)
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'desktop' => 'required|boolean',
            'navegador' => 'required',
            'versaonavegador' => 'required',
            'plataforma' => 'required',
        ]);
    }

    public function postDispositivo(Request $request)
    {
        $this->validarNavegador($request);
        // o dispositivo e a 1a linha do historico de localizacao juntos
        $pdv = DB::transaction(fn () => PdvService::cadastrar(
            $request->uuid,
            $request->ip(),
            $request->latitude,
            $request->longitude,
            $request->precisao,
            $request->desktop,
            $request->navegador,
            $request->versaonavegador,
            $request->plataforma
        ));
        return new PdvResource($pdv);
    }

    public function putDispositivo(Request $request)
    {
        $this->validarNavegador($request);
        $pdv = DB::transaction(fn () => PdvService::dispositivo(
            $request->uuid,
            $request->ip(),
            $request->latitude,
            $request->longitude,
            $request->precisao,
            $request->desktop,
            $request->navegador,
            $request->versaonavegador,
            $request->plataforma,
            is_array($request->legado) ? $request->legado : null
        ));
        return new PdvResource($pdv);
    }

    // fim da sincronizacao: sem usuario (quiosque), autoriza pelo dispositivo (middleware `pdv`)
    public function putSincronizacaoCompleta(Request $request)
    {
        $request->validate(['completa' => 'required|date']);
        $pdv = $request->attributes->get('pdv');
        $pdv = PdvService::sincronizacaoCompleta($pdv, $request->completa);
        return new PdvResource($pdv);
    }

    private static function somenteAdministrador()
    {
        if (!Autorizador::pode([])) {
            abort(403, 'Só Administrador ativa ou inativa o dispositivo!');
        }
    }

    public static function inativar($codpdv)
    {
        static::somenteAdministrador();
        $pdv = Pdv::findOrFail($codpdv);
        $pdv = PdvService::inativar($pdv);
        return new PdvResource($pdv);
    }

    // ativar e' autorizar: so' Administrador
    public static function ativar($codpdv)
    {
        static::somenteAdministrador();
        $pdv = Pdv::findOrFail($codpdv);
        $pdv = PdvService::ativar($pdv);
        return new PdvResource($pdv);
    }

    public function produtoDetalhe(Request $request, $barras)
    {
        return ProdutoService::detalheQuiosque($barras);
    }

    public function postPessoa(Request $request)
    {
        // caso tenha IE
        if (!empty($request->ie)) {

            // busca a cidade do cadastro
            $cidade = Cidade::find($request['enderecos'][0]['codcidade']);
            if (!$cidade) {
                throw new Exception("Cidade não informada!", 1);
            }

            // descobre a UF
            $uf = $cidade->Estado->sigla;

            // completa com zero a esquerda de acordo com a UF
            $request['ie'] = InscricaoEstadual::padPelaUf($uf, $request['ie']);

            // valida a IE na UF
            $request->validate([
                'ie' => new InscricaoEstadual($uf),
            ]);
        }

        // valida restante dos campos
        $request->validate([
            'cnpj' => 'required|cpf_cnpj',
            'fisica' => 'required|boolean',
            'fantasia' => 'required|min:3',
            'pessoa' => 'required|min:3',
        ]);

        //salva dados no banco
        $data = (object) $request->all();
        DB::beginTransaction();
        $pessoa = PdvPessoaService::novaPessoa($data);
        DB::commit();

        // retorna pessoa salva
        return PdvCatalogoService::pessoa($pessoa->codpessoa, null, 1);
    }

    public function naturezaOperacao(Request $request)
    {
        return PdvService::naturezaOperacao();
    }

    public function estoqueLocal(Request $request)
    {
        return PdvService::estoqueLocal();
    }

    public function setor(Request $request)
    {
        return PdvService::setor();
    }

    public function formaPagamento(Request $request)
    {
        return PdvService::formaPagamento();
    }

    public function valeModelo(Request $request)
    {
        return PdvService::valeModelo();
    }

    public function getPrancheta(Request $request)
    {
        return PdvPranchetaService::getPrancheta();
    }

    public function putPrancheta(Request $request)
    {
        DB::beginTransaction();
        PdvPranchetaService::updatePrancheta($request->prancheta);
        DB::commit();
        return true;
    }

    public function putNegocio(Request $request)
    {
        $request->validate([
            'negocio' => 'required|array',
            'negocio.uuid' => 'required|uuid',
        ]);
        $pdv = $request->attributes->get('pdv');
        PdvService::exigirSoOrcamento($pdv, $request->negocio);
        DB::beginTransaction();
        $negocio = PdvNegocioService::negocio($request->negocio, $pdv);
        DB::commit();
        return new NegocioResource($negocio);
    }

    public function deleteNegocio(Request $request, $codnegocio)
    {
        $request->validate([
            'justificativa' => [
                'required',
                'string',
                'min:15',
            ]
        ]);
        $pdv = $request->attributes->get('pdv');
        $negocio = Negocio::findOrFail($codnegocio);
        PdvService::exigirOrcamentoProprio($pdv, $negocio);
        DB::beginTransaction();
        $negocio = PdvNegocioService::cancelar($negocio, $pdv, $request->justificativa);
        DB::commit();
        ProcessarVendaJob::dispatch($negocio->codnegocio);
        return new NegocioResource($negocio);
    }

    public function getNegocio(Request $request, $codnegocio)
    {
        if (preg_match('/^[a-f\d]{8}(-[a-f\d]{4}){4}[a-f\d]{8}$/i', $codnegocio)) {
            $negocio = Negocio::where(['uuid' => $codnegocio])->firstOrFail();
        } else {
            $negocio = Negocio::findOrFail($codnegocio);
        }
        return new NegocioResource($negocio);
    }

    public function getNegocios(Request $request)
    {
        $qry = Negocio::query()->with(NegocioListagemResource::RELACOES);
        PdvNegocioListagemService::filtrar($qry, $request->all());
        PdvNegocioListagemService::continuar($qry, $request->all());
        $qry->orderBy('lancamento', 'desc')->orderBy('codnegocio', 'desc');
        return NegocioListagemResource::collection($qry->simplePaginate(100));
    }

    // Relatorio de negocios do MGsis, com os filtros da listagem (TASK-189)
    public function relatorioNegocios(Request $request)
    {
        $filtros = $request->all();
        if ($request->boolean('html')) {
            return response(PdvNegocioRelatorioService::html($filtros), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }
        return response(PdvNegocioRelatorioService::pdf($filtros), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="negocios.pdf"',
        ]);
    }

    public function getOrcamentos(Request $request)
    {
        $qry = Negocio::with(NegocioListagemResource::RELACOES)
            ->where('codnegociostatus', 1)->where('uuid', 'ilike', "{$request->uuid}%");
        $qry->orderBy('lancamento', 'desc')->orderBy('codnegocio', 'desc');
        return NegocioListagemResource::collection($qry->limit(50)->get());
    }

    public function fecharNegocio(Request $request, $codnegocio)
    {
        $pdv = $request->attributes->get('pdv');
        $negocio = Negocio::findOrFail($codnegocio);
        $negocio = PdvNegocioService::fechar($negocio, $pdv);
        // vales e contra vales com saldo saem sozinhos na termica do caixa
        if (!empty($request->impressora)) {
            ImprimirValesNegocioJob::dispatch($negocio->codnegocio, $request->impressora)->onQueue('high');
        }
        return new NegocioResource($negocio);
    }

    // venda fechada ou cancelada reaberta pelo gerente (TASK-30): so' reabre; quem
    // reconcilia o resto e' o F3. O motivo vai para a auditoria (TASK-209)
    public function reabrirNegocio(Request $request, $codnegocio)
    {
        $request->validate([
            'justificativa' => [
                'required',
                'string',
                'min:15',
            ]
        ]);
        $negocio = Negocio::findOrFail($codnegocio);
        $negocio = DB::transaction(fn () => PdvNegocioReaberturaService::reabrir($negocio, $request->justificativa));
        return new NegocioResource($negocio->fresh());
    }

    public function apropriar(Request $request, $codnegocio)
    {
        $pdv = $request->attributes->get('pdv');
        $negocio = Negocio::findOrFail($codnegocio);
        $negocio = PdvNegocioService::apropriar($negocio, $pdv);
        return new NegocioResource($negocio);
    }

    public function romaneio($codnegocio)
    {
        $negocio = Negocio::findOrFail($codnegocio);
        $pdf = RomaneioService::pdf($negocio);
        return response()->make($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Romaneio' . $codnegocio . '.pdf"'
        ]);
    }

    // ?uuid= imprime so' aquele vale do negocio; sem ele, todos
    public function imprimirVale(Request $request, $codnegocio, $impressora)
    {
        ValeService::imprimir($codnegocio, $impressora, $request->uuid, $request->codtitulo);
    }

    // o vale de credito de um titulo na termica, fora da venda (TituloValeService)
    public function imprimirValeTitulo(int $codtitulo, string $impressora)
    {
        \Mg\Titulo\TituloValeService::imprimir($codtitulo, $impressora);
    }

    public function vale(Request $request, $codnegocio)
    {
        $negocio = Negocio::findOrFail($codnegocio);
        $pdf = ValeService::pdf($negocio, $request->uuid, $request->codtitulo);
        return response()->make($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="ValeCompras' . $codnegocio . '.pdf"'
        ]);
    }

    public function imprimirRomaneio($codnegocio, $impressora)
    {
        RomaneioService::imprimir($codnegocio, $impressora);
    }

    public function comanda($codnegocio)
    {
        $negocio = Negocio::findOrFail($codnegocio);
        $pdf = NegocioComandaService::pdf($negocio);
        return response()->make($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Comanda' . $codnegocio . '.pdf"'
        ]);
    }

    public function imprimirComanda($codnegocio, $impressora)
    {
        $negocio = Negocio::findOrFail($codnegocio);
        NegocioComandaService::imprimir($negocio, $impressora);
    }

    public function unificarComanda(PdvUnificarComandaRequest $request, $codnegocio, $codnegociocomanda)
    {
        $pdv = $request->attributes->get('pdv');
        $negocio = Negocio::findOrFail($codnegocio);
        $negocioComanda = Negocio::findOrFail($codnegociocomanda);
        // só manda o que o usuario escolheu na tela de conflito
        $escolhas = [];
        foreach (['codpessoa', 'codpessoavendedor'] as $campo) {
            if ($request->has($campo)) {
                $escolhas[$campo] = $request->input($campo);
            }
        }
        // falha no meio da copia dos itens nao pode deixar metade no negocio e a comanda aberta
        $negocio = DB::transaction(fn () => NegocioComandaService::unificar($negocio, $negocioComanda, $pdv, $escolhas));
        return [
            'negocio' => new NegocioResource($negocio),
            'comanda' => new NegocioResource($negocioComanda->fresh())
        ];
    }

    // Cobrancas integradas do wizard (M5 doc-3): para um documento, que pode
    // nao ser negocio (codnegocio nulo, com a pessoa que paga). Devolve a
    // cobranca criada.
    // cobranca integrada do wizard (M5/M6.1 doc-3): o negocio ou nenhum
    public function criarPixCob(Request $request)
    {
        $pdv = $request->attributes->get('pdv');
        $cob = CobrancaService::pix($request->all(), $pdv);
        return new PixCobResource($cob->fresh());
    }

    public function criarPagarMePedido(Request $request)
    {
        $pdv = $request->attributes->get('pdv');
        $ped = CobrancaService::pagarMe($request->all(), $pdv);
        return new PagarMePedidoResource($ped->fresh());
    }

    public function criarSaurusPedido(Request $request)
    {
        $ped = CobrancaService::saurus($request->all());
        return new SaurusPedidoResource($ped->fresh());
    }

    public function reenviarSaurusPedido($codsauruspedido)
    {
        $pedido = SaurusPedido::findOrFail($codsauruspedido);

        $pdv = SaurusPdv::where('codsauruspdv', $pedido->codsauruspdv)->firstOrFail();
        $pos = SaurusService::pinpadAtivo($pdv);
        if (!$pos) {
            abort(422, SaurusService::SEM_APARELHO);
        }

        SaurusService::enviarPedido($pedido, $pdv, $pos);

        return new SaurusPedidoResource($pedido->fresh());
    }

    public function consultarPagarMePedido($codpagarmepedido)
    {
        $pedido = PagarMePedido::findOrFail($codpagarmepedido);
        $pedido = PagarMeService::consultarPedido($pedido);
        return new PagarMePedidoResource($pedido);
    }

    // sempre pergunta 'a Saurus, qualquer que seja o status local: a maquininha
    // aceita pagar depois do cancelamento (TASK-233)
    public function consultarSaurusPedido($codsauruspedido)
    {
        $pedido = SaurusPedido::findOrFail($codsauruspedido);
        $pedido = SaurusService::consultarPedido($pedido);
        return new SaurusPedidoResource($pedido);
    }

    public function cancelarPagarMePedido($codpagarmepedido)
    {
        $pedido = PagarMePedido::findOrFail($codpagarmepedido);
        $pedido = PagarMeService::cancelarPedido($pedido);
        return new PagarMePedidoResource($pedido);
    }


    public function cancelarSaurusPedido($codsauruspedido)
    {
        $pedido = SaurusPedido::findOrFail($codsauruspedido);
        $pedido = SaurusService::cancelarPedido($pedido);
        return new SaurusPedidoResource($pedido);
    }

    public function importarPagarMePedidosPendentes(request $request)
    {
        $peds = PagarMeService::importarPendentes();
        $peds = PagarMePedido::where('status', PagarMeService::STATUS_NUMBER['pending'])
            ->orderBy('criacao', 'desc')
            ->orderBy('codpagarmepedido', 'desc')
            ->get();
        return PagarMePedidoResource::collection($peds);
    }

    public function pagarMePedidosPendentes(request $request)
    {
        $peds = PagarMePedido::where('status', PagarMeService::STATUS_NUMBER['pending'])
            ->orderBy('criacao', 'desc')
            ->orderBy('codpagarmepedido', 'desc')
            ->get();
        return PagarMePedidoResource::collection($peds);
    }

    public function  notaFiscal(Request $request, $codnegocio)
    {
        // sem modelo (fechamento automatico), o backend escolhe pelo cliente
        $modelo = empty($request->modelo) ? null : intval($request->modelo);
        $negocio = Negocio::findOrFail($request->codnegocio);
        NotaFiscalNegocioService::gerarNotaFiscalDoNegocio($negocio, $modelo);
        return new NegocioResource($negocio);
    }

    // Nota de servico do negocio (TASK-292): uma por NBS + codigo dos itens de servico
    public function notaServico(Request $request, $codnegocio)
    {
        $negocio = Negocio::findOrFail($codnegocio);
        DB::transaction(fn () => NotaFiscalServicoNegocioService::gerar($negocio));
        return new NegocioResource($negocio->fresh());
    }

    // Editar o dispositivo (TASK-46): Administrador ou Gerente da filial alteram tudo; o
    // proprio PDV, so' a configuracao (os padroes dos negocios dele)
    public function update(PdvUpdateRequest $request, $codpdv)
    {
        $pdv = Pdv::findOrFail($codpdv);
        $dados = $request->validated();
        // a filial fiscal do dispositivo e' a do local de estoque (TASK-257): trocar o local pode
        // trocar a filial. Sem carregar a relacao, que ficaria com o local antigo na resposta
        $atual = EstoqueLocal::find($pdv->codestoquelocal)?->codfilial;
        // o que nao faz negocio pode nao ter local (TASK-400)
        $codfilial = EstoqueLocal::find($dados['codestoquelocal'] ?? null)?->codfilial;
        // quem manda e' o gerente da filial da unidade do setor (TASK-292): o xerox da Centro vai
        // para a FDF (local) e continua com o gerente da Centro
        $gerencialAtual = PdvService::filialGerencial($pdv);
        $gerencialNova = SetorService::filial($dados['codsetor'] ?? $pdv->codsetor) ?? $codfilial;
        if (PdvAutorizador::pode($gerencialAtual)) {
            // Gerente nao manda o dispositivo para filial onde nao e' gerente
            if ($gerencialNova != $gerencialAtual) {
                PdvAutorizador::autorizar($gerencialNova);
            }
        } elseif (PdvAutorizador::proprio($pdv, PdvService::uuid($request))) {
            if ($request->hasAny(PdvService::CAMPOS_CADASTRO)) {
                abort(403, 'Só Administrador ou Gerente da filial altera o cadastro do dispositivo!');
            }
            if ($codfilial != $atual) {
                abort(403, 'Local de estoque de outra filial muda a filial do dispositivo: só Administrador ou Gerente!');
            }
        } else {
            abort(403, 'Só Administrador, Gerente da filial ou o próprio dispositivo!');
        }
        // as funcoes (TASK-400): so' Administrador; mandar o valor que ja' tem passa
        foreach (PdvService::FUNCOES as $funcao => $nome) {
            if (
                array_key_exists($funcao, $dados)
                && (bool) $dados[$funcao] !== (bool) $pdv->$funcao
                && !Autorizador::pode([])
            ) {
                abort(403, "Só Administrador altera a função {$nome} do dispositivo!");
            }
        }

        $pdv = PdvService::update($pdv, $dados);
        return new PdvResource($pdv);
    }

    public function devolucao(Request $request, $codnegocio)
    {
        $pdv = $request->attributes->get('pdv');
        $negocioOriginal = Negocio::findOrFail($codnegocio);
        DB::beginTransaction();
        $negocioDev = PdvNegocioDevolucaoService::gerarDevolucao($pdv, $negocioOriginal, $request->devolucao);
        DB::commit();
        // o vale de credito da devolucao sai sozinho na termica, como no fechar
        if (!empty($request->impressora)) {
            ImprimirValesNegocioJob::dispatch($negocioDev->codnegocio, $request->impressora)->onQueue('high');
        }
        return new NegocioResource($negocioDev);
    }


    /**
     * Escolas com credito de vale em aberto (consumo por escopo).
     */
    public function valeEscopoFavorecidos(Request $request)
    {
        return response()->json(
            PdvValeEscopoService::favorecidos($request->input('busca')),
            200
        );
    }

    /** Turmas com credito em aberto dentro de uma escola. */
    public function valeEscopoTurmas(Request $request, $codpessoafavorecido)
    {
        return response()->json(
            PdvValeEscopoService::turmas($codpessoafavorecido),
            200
        );
    }

    /**
     * Escolhe em FIFO os vales do escopo que cobrem o valor pedido.
     *
     * A escolha nao reserva nada: quem garante que o saldo ainda existe no
     * fechamento e' o PdvValeEscopoService::reconferirSaldos(), com lock.
     */
    public function valeEscopoSelecionar(Request $request)
    {
        $request->validate([
            'codpessoafavorecido' => 'required|integer',
            'valor' => 'required|numeric',
        ]);
        return response()->json(
            PdvValeEscopoService::selecionar(
                $request->input('codpessoafavorecido'),
                $request->input('turma'),
                $request->input('valor'),
                array_filter(explode(',', (string) $request->input('usados')))
            ),
            200
        );
    }

    public function buscarVale($codtitulo)
    {
        $titulo = Titulo::find($codtitulo);
        if (!$titulo) {
            throw new Exception("Nenhum título localizado com este código!");
        }
        // todo titulo com saldo de credito paga compra no PDV (vale compras,
        // credito e adiantamento do cliente, duplicata a pagar...)
        if ((float) $titulo->saldo >= 0) {
            throw new Exception("Este título não tem saldo de crédito!");
        }
        return new TituloResource($titulo);
    }
}
