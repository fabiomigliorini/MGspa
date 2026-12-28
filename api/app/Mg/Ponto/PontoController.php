<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Rh\MeuPainelService;

/**
 * Ponto (TASK-312, TASK-316, doc-10 seção Ponto). Controller só valida e chama os
 * services; a transação fica aqui. Os endereços usam o período do RH (codperiodo).
 */
class PontoController extends Controller
{
    /** Roda na transação e devolve 422 com a mensagem quando o service recusa. */
    private function transacao(callable $fn)
    {
        DB::beginTransaction();
        try {
            $ret = $fn();
            DB::commit();
            return $ret;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // ------------------------------------------------------------------
    // Leitura
    // ------------------------------------------------------------------

    /** Os períodos do RH, para a escolha na tela (TASK-316). */
    public function periodos()
    {
        $col = MeuPainelService::resolverColaborador();
        if (!$col) {
            PontoService::autorizaVer();
        }
        return response()->json(['data' => PontoService::periodos()]);
    }

    /** O período de hoje (ou o último que existe). */
    public function periodoAtual()
    {
        $p = PontoService::periodoDaData(Carbon::today()->toDateString())
            ?? \Illuminate\Support\Facades\DB::selectOne('SELECT codperiodo FROM tblperiodo ORDER BY periodofinal DESC LIMIT 1');
        abort_unless($p, 404, 'Não há período do RH cadastrado.');
        return response()->json(['data' => ['codperiodo' => (int) $p->codperiodo]]);
    }

    /** O ponto do período de todos, para o gerente (a filial dele) e o RH. */
    public function periodo(int $codperiodo)
    {
        PontoService::autorizaVer();
        return response()->json(['data' => PontoVisaoService::periodoTodos($codperiodo)]);
    }

    /** Fecha o ponto do período: só o RH, com todos os colaboradores fechados, em ordem. */
    public function fechar(int $codperiodo)
    {
        return $this->transacao(fn() => response()->json(['data' => PontoService::periodoJson(
            PontoFechamentoService::fechar($codperiodo)
        )]));
    }

    public function reabrir(int $codperiodo)
    {
        return $this->transacao(fn() => response()->json(['data' => PontoService::periodoJson(
            PontoFechamentoService::reabrir($codperiodo)
        )]));
    }

    /** Fecha o ponto de um colaborador no período (TASK-379). */
    public function fecharColaborador(int $codperiodo, int $codcolaborador)
    {
        return $this->transacao(function () use ($codperiodo, $codcolaborador) {
            PontoFechamentoService::fecharColaborador($codperiodo, $codcolaborador);
            return response()->json(['data' => true]);
        });
    }

    public function reabrirColaborador(int $codperiodo, int $codcolaborador)
    {
        return $this->transacao(function () use ($codperiodo, $codcolaborador) {
            PontoFechamentoService::reabrirColaborador($codperiodo, $codcolaborador);
            return response()->json(['data' => true]);
        });
    }

    /** Envia o espelho do ponto fechado para o colaborador assinar. */
    public function enviarCiente(int $codperiodo, int $codcolaborador)
    {
        return $this->transacao(function () use ($codperiodo, $codcolaborador) {
            PontoCienteService::enviar($codperiodo, $codcolaborador);
            return response()->json(['data' => true]);
        });
    }

    /** O RH conferiu o ponto da unidade no dia: só a marca, não trava nada. */
    public function conferirDia(int $codunidadenegocio, string $data)
    {
        return $this->transacao(function () use ($codunidadenegocio, $data) {
            PontoConferenciaService::conferir($codunidadenegocio, $data);
            return response()->json(['data' => true]);
        });
    }

    public function desmarcarDia(int $codunidadenegocio, string $data)
    {
        return $this->transacao(function () use ($codunidadenegocio, $data) {
            PontoConferenciaService::desmarcar($codunidadenegocio, $data);
            return response()->json(['data' => true]);
        });
    }

    // ------------------------------------------------------------------
    // Relatórios para o contador
    // ------------------------------------------------------------------

    public function relatorioFiliais(int $codperiodo)
    {
        return response()->json(['data' => PontoRelatorioService::filiais($codperiodo)]);
    }

    public function relatorioContador(int $codperiodo, int $codfilial)
    {
        return static::pdf(PontoRelatorioService::contador($codperiodo, $codfilial), "ponto-{$codperiodo}-{$codfilial}.pdf");
    }

    public function relatorioRescisao(int $codcolaborador)
    {
        return static::pdf(PontoRelatorioService::rescisao($codcolaborador), "ponto-rescisao-{$codcolaborador}.pdf");
    }

    /** O AEJ da filial no período, num zip com a assinatura .p7s. */
    public function aej(int $codperiodo, int $codfilial)
    {
        [$nome, $zip] = PontoAejService::gerar($codperiodo, $codfilial);
        return response($zip, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="' . $nome . '"',
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }

    private static function pdf(string $pdf, string $nome)
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $nome . '"',
        ]);
    }

    /**
     * O ponto do colaborador no período: a mesma tela para o colaborador e para o
     * RH (TASK-316). O próprio colaborador vê sem as decisões; o gerente e o RH, com.
     */
    public function colaborador(int $codperiodo, int $codcolaborador)
    {
        $meu = MeuPainelService::resolverColaborador();
        $proprio = $meu && (int) $meu->codcolaborador === $codcolaborador;
        $ajusta = false;
        if (!$proprio || PontoService::ehRh()) {
            PontoService::autorizaVer();
            $p = PontoService::periodo($codperiodo);
            abort_unless(PontoService::podeAjustar($codcolaborador, min($p->fim, Carbon::today()->toDateString())), 403,
                'Você só vê o ponto de quem é das unidades da sua filial.');
            $ajusta = true;
        }
        $dados = PontoVisaoService::colaborador($codperiodo, $codcolaborador, $ajusta);
        $dados['proprio'] = $proprio;
        if ($proprio) {
            $dados['cientespendentes'] = PontoCienteService::pendentes($codcolaborador);
        }
        return response()->json(['data' => $dados]);
    }

    /** O colaborador do usuário (Minha escala e ponto). */
    public function meu()
    {
        $col = MeuPainelService::resolverColaborador();
        abort_unless($col, 404, 'Você não tem cadastro de colaborador.');
        return response()->json(['data' => ['codcolaborador' => (int) $col->codcolaborador]]);
    }

    // ------------------------------------------------------------------
    // Espelho e ciente
    // ------------------------------------------------------------------

    public function espelho(int $codperiodo, int $codcolaborador)
    {
        $meu = MeuPainelService::resolverColaborador();
        if (!($meu && (int) $meu->codcolaborador === $codcolaborador)) {
            PontoService::autorizaVer();
            $p = PontoService::periodoDoPonto($codperiodo);
            abort_unless(PontoService::podeAjustar($codcolaborador, min($p->fim, Carbon::today()->toDateString())), 403,
                'Você só vê o ponto de quem é das unidades da sua filial.');
        }
        $ponto = PontoVisaoService::colaborador($codperiodo, $codcolaborador, false);
        return static::pdf(PontoEspelhoService::pdf([$ponto]), "espelho-{$codperiodo}-{$codcolaborador}.pdf");
    }

    /** Os espelhos de todos os que batem ponto na unidade, num PDF só. */
    public function espelhos(int $codperiodo, int $codunidadenegocio)
    {
        PontoService::autorizaVer();
        \Mg\Escala\EscalaService::autorizaEditar($codunidadenegocio);
        $todos = PontoVisaoService::periodoTodos($codperiodo)['colaboradores'];
        $pontos = [];
        foreach ($todos as $c) {
            if ($c['codunidadenegocio'] === $codunidadenegocio && $c['bateponto'] && !$c['sempis']) {
                $pontos[] = PontoVisaoService::colaborador($codperiodo, $c['codcolaborador'], false);
            }
        }
        abort_unless($pontos, 422, 'Ninguém da unidade bate ponto no período.');
        usort($pontos, fn($a, $b) => strcmp($a['colaborador']['pessoa'], $b['colaborador']['pessoa']));
        return static::pdf(PontoEspelhoService::pdf($pontos), "espelhos-{$codperiodo}-{$codunidadenegocio}.pdf");
    }

    public function ciente(int $codpontociente)
    {
        $ciente = PontoCiente::findOrFail($codpontociente);
        return response()->json(['data' => PontoCienteService::detalhe($ciente)]);
    }

    public function assinarCiente(int $codpontociente, Request $request)
    {
        // um ciente por vez: o da escala (EscalaAssinaturaRequest) exige a lista de cientes
        $d = $request->validate(['assinatura' => 'required|string|max:200000']);
        $ciente = PontoCiente::findOrFail($codpontociente);
        return $this->transacao(fn() => response()->json(['data' => PontoCienteService::detalhe(
            PontoCienteService::assinar($ciente, $d['assinatura'], $request->userAgent(), $request->ip())
        )]));
    }

    // ------------------------------------------------------------------
    // Batidas: incluir, excluir a incluída, desconsiderar ou fazer valer
    // ------------------------------------------------------------------

    public function incluirBatida(PontoBatidaRequest $request)
    {
        PontoService::autorizaVer();
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => PontoBatidaService::incluir(
            (int) $d['codcolaborador'], $d['batida'], $d['motivo']
        )]));
    }

    public function excluirBatida(int $codbatida)
    {
        PontoService::autorizaVer();
        return $this->transacao(function () use ($codbatida) {
            PontoBatidaService::excluir($codbatida);
            return response()->json(['data' => null]);
        });
    }

    public function alterarBatida(int $codbatida, PontoBatidaAlterarRequest $request)
    {
        PontoService::autorizaVer();
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => PontoBatidaService::alterar(
            $codbatida, $d['batida'], $d['motivo']
        )]));
    }

    public function mudarDiaBatida(int $codbatida, PontoBatidaDiaRequest $request)
    {
        PontoService::autorizaVer();
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => PontoBatidaService::mudarDia($codbatida, $d['data'])]));
    }

    public function tratarBatida(int $codbatida, PontoTratamentoRequest $request)
    {
        PontoService::autorizaVer();
        $d = $request->validated();
        $desconsiderada = $d['desconsiderada'] === null ? null : (bool) $d['desconsiderada'];
        return $this->transacao(fn() => response()->json(['data' => PontoBatidaService::tratar(
            $codbatida, $desconsiderada, $d['motivo'] ?? null
        )]));
    }

    // ------------------------------------------------------------------
    // Decisões do dia: Paga ou Folga, folga a mais, diária e DSR
    // ------------------------------------------------------------------

    public function compensacao(int $codpontodia, PontoCompensacaoRequest $request)
    {
        $c = $request->validated()['compensacao'];
        return $this->transacao(fn() => response()->json(['data' => PontoDecisaoService::compensacao($codpontodia, $c)]));
    }

    public function compensada(int $codpontodia, PontoCompensadaRequest $request)
    {
        $c = $request->validated()['codpontodiacompensada'];
        return $this->transacao(fn() => response()->json(['data' => PontoDecisaoService::compensada(
            $codpontodia, $c ? (int) $c : null
        )]));
    }

    public function diaria(int $coddiaria, PontoDiariaRequest $request)
    {
        $p = $request->validated()['ponto'];
        return $this->transacao(fn() => response()->json(['data' => PontoDecisaoService::diaria($coddiaria, $p)]));
    }

    public function dsr(PontoDsrRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => PontoDecisaoService::dsr(
            (int) $d['codcolaborador'], $d['data'], (bool) $d['desconta']
        )]));
    }

    public function desfazerDsr(int $codcolaborador, string $data)
    {
        return $this->transacao(function () use ($codcolaborador, $data) {
            PontoDecisaoService::desfazerDsr($codcolaborador, $data);
            return response()->json(['data' => null]);
        });
    }

    // a ocorrência do dia que o RH ignora ou volta a valer (TASK-375)
    public function ignorarOcorrencia(int $codcolaborador, string $data, string $ocorrencia)
    {
        return $this->transacao(function () use ($codcolaborador, $data, $ocorrencia) {
            PontoDecisaoService::ignorarOcorrencia($codcolaborador, $data, $ocorrencia);
            return response()->json(['data' => null]);
        });
    }

    public function considerarOcorrencia(int $codcolaborador, string $data, string $ocorrencia)
    {
        return $this->transacao(function () use ($codcolaborador, $data, $ocorrencia) {
            PontoDecisaoService::considerarOcorrencia($codcolaborador, $data, $ocorrencia);
            return response()->json(['data' => null]);
        });
    }

    // a correção das contas do dia pelo RH: a carga e os totalizadores (TASK-336, TASK-339)
    public function correcao(PontoCorrecaoRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(function () use ($d) {
            PontoDecisaoService::correcao((int) $d['codcolaborador'], $d['data'],
                isset($d['carga']) ? (int) $d['carga'] : null, $d['totalizadores']);
            return response()->json(['data' => null]);
        });
    }

    public function desfazerCorrecao(int $codcolaborador, string $data)
    {
        return $this->transacao(function () use ($codcolaborador, $data) {
            PontoDecisaoService::desfazerCorrecao($codcolaborador, $data);
            return response()->json(['data' => null]);
        });
    }

    // ------------------------------------------------------------------
    // Banco de horas: saldo inicial, ajuste e fechamento (RH)
    // ------------------------------------------------------------------

    /** O saldo do banco hoje, para o card da tela da pessoa. */
    public function banco(int $codcolaborador)
    {
        PontoService::autorizaVer();
        abort_unless(PontoService::podeAjustar($codcolaborador), 403,
            'Você só vê o ponto de quem é das unidades da sua filial.');
        $hoje = Carbon::today()->toDateString();
        $banco = $hoje >= PontoService::inicio()
            ? PontoBancoService::bancos([$codcolaborador], $hoje)[$codcolaborador] ?? null
            : null;
        $p = PontoService::periodoDaData($hoje);
        return response()->json(['data' => [
            'banco' => $banco,
            'codperiodo' => $p ? (int) $p->codperiodo : null,
            'inicioponto' => PontoService::inicio(),
        ]]);
    }

    public function lancarBanco(PontoBancoRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => PontoBancoService::lancar(
            (int) $d['codcolaborador'], $d['data'], $d['tipo'], (int) $d['minutos'], $d['motivo']
        )]));
    }

    public function excluirBanco(int $codbancohoras)
    {
        return $this->transacao(function () use ($codbancohoras) {
            PontoBancoService::excluir($codbancohoras);
            return response()->json(['data' => null]);
        });
    }

    public function fecharBanco(PontoBancoDecisaoRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => PontoBancoService::fechar(
            (int) $d['codcolaborador'], $d['data'], $d['negativo'] ?? null
        )]));
    }

    public function desfazerBanco(int $codbancohoras)
    {
        return $this->transacao(function () use ($codbancohoras) {
            PontoBancoService::desfazer($codbancohoras);
            return response()->json(['data' => null]);
        });
    }

    // ------------------------------------------------------------------
    // Convenção coletiva (RH)
    // ------------------------------------------------------------------

    public function convencoes()
    {
        return response()->json(['data' => PontoConvencaoService::listar()]);
    }

    public function criarConvencao(ConvencaoRequest $request)
    {
        return $this->transacao(fn() => response()->json(['data' => PontoConvencaoService::criar($request->validated())]));
    }

    public function alterarConvencao(int $codconvencao, ConvencaoRequest $request)
    {
        return $this->transacao(fn() => response()->json(['data' => PontoConvencaoService::alterar(
            $codconvencao, $request->validated()
        )]));
    }

    public function excluirConvencao(int $codconvencao)
    {
        return $this->transacao(function () use ($codconvencao) {
            PontoConvencaoService::excluir($codconvencao);
            return response()->json(['data' => null]);
        });
    }

    // ------------------------------------------------------------------
    // Atestados e abonos
    // ------------------------------------------------------------------

    public function atestados(int $codcolaborador)
    {
        return AtestadoResource::collection(PontoCadastroService::atestados($codcolaborador));
    }

    public function criarAtestado(AtestadoRequest $request)
    {
        return $this->transacao(fn() => new AtestadoResource(
            PontoCadastroService::salvarAtestado(null, $request->validated(), $request->file('arquivo'))
        ));
    }

    public function alterarAtestado(int $codatestado, AtestadoRequest $request)
    {
        $atestado = Atestado::findOrFail($codatestado);
        return $this->transacao(fn() => new AtestadoResource(
            PontoCadastroService::salvarAtestado($atestado, $request->validated(), $request->file('arquivo'))
        ));
    }

    public function excluirAtestado(int $codatestado)
    {
        $atestado = Atestado::findOrFail($codatestado);
        return $this->transacao(function () use ($atestado) {
            PontoCadastroService::excluirAtestado($atestado);
            return response()->json(['data' => null]);
        });
    }

    /** A foto do documento, a qualquer hora, mesmo com o período fechado (TASK-316). */
    public function anexarAtestado(int $codatestado, Request $request)
    {
        $request->validate(['arquivo' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240']);
        $atestado = Atestado::findOrFail($codatestado);
        return $this->transacao(fn() => new AtestadoResource(
            PontoCadastroService::anexarArquivo($atestado, $request->file('arquivo'))
        ));
    }

    public function arquivoAtestado(int $codatestado)
    {
        return PontoCadastroService::arquivoAtestado(Atestado::findOrFail($codatestado));
    }

    // ------------------------------------------------------------------
    // Gestações
    // ------------------------------------------------------------------

    public function gestacoes(int $codcolaborador)
    {
        return GestacaoResource::collection(PontoCadastroService::gestacoes($codcolaborador));
    }

    public function criarGestacao(GestacaoRequest $request)
    {
        return $this->transacao(fn() => new GestacaoResource(
            PontoCadastroService::salvarGestacao(null, $request->validated())
        ));
    }

    public function alterarGestacao(int $codgestacao, GestacaoRequest $request)
    {
        $gestacao = Gestacao::findOrFail($codgestacao);
        return $this->transacao(fn() => new GestacaoResource(
            PontoCadastroService::salvarGestacao($gestacao, $request->validated())
        ));
    }

    public function excluirGestacao(int $codgestacao)
    {
        $gestacao = Gestacao::findOrFail($codgestacao);
        return $this->transacao(function () use ($gestacao) {
            PontoCadastroService::excluirGestacao($gestacao);
            return response()->json(['data' => null]);
        });
    }
}
