<?php

namespace Mg\Ponto;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Rh\MeuPainelService;

/**
 * Ponto (TASK-312, doc-10 seção Ponto). Controller só valida e chama os
 * services; a transação fica aqui.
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

    /** O mês de todos, para o gerente (a filial dele) e o RH. */
    public function mes(int $ano, int $mes)
    {
        PontoService::autorizaVer();
        return response()->json(['data' => PontoVisaoService::mes($ano, $mes)]);
    }

    /** Fecha o mês do ponto: só o RH, sem pendência. */
    public function fechar(int $ano, int $mes)
    {
        return $this->transacao(fn() => response()->json(['data' => PontoFechamentoService::fechar($ano, $mes)]));
    }

    public function reabrir(int $ano, int $mes)
    {
        return $this->transacao(fn() => response()->json(['data' => PontoFechamentoService::reabrir($ano, $mes)]));
    }

    // ------------------------------------------------------------------
    // Relatórios para o contador
    // ------------------------------------------------------------------

    public function relatorioFiliais(int $ano, int $mes)
    {
        return response()->json(['data' => PontoRelatorioService::filiais($ano, $mes)]);
    }

    public function relatorioContador(int $ano, int $mes, int $codfilial)
    {
        return static::pdf(PontoRelatorioService::contador($ano, $mes, $codfilial), "ponto-{$ano}-{$mes}-{$codfilial}.pdf");
    }

    public function relatorioRescisao(int $ano, int $mes, int $codcolaborador)
    {
        return static::pdf(PontoRelatorioService::rescisao($ano, $mes, $codcolaborador), "ponto-rescisao-{$codcolaborador}.pdf");
    }

    /** O AEJ da filial no mês, num zip com a assinatura .p7s. */
    public function aej(int $ano, int $mes, int $codfilial)
    {
        [$nome, $zip] = PontoAejService::gerar($ano, $mes, $codfilial);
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

    /** O ponto do colaborador no mês, para o gerente e o RH. */
    public function colaborador(int $ano, int $mes, int $codcolaborador)
    {
        PontoService::autorizaVer();
        [$ini, $fim] = PontoService::periodo($ano, $mes);
        abort_unless(PontoService::podeAjustar($codcolaborador, $fim->toDateString()), 403,
            'Você só vê o ponto de quem é das unidades da sua filial.');
        return response()->json(['data' => PontoVisaoService::colaborador($ano, $mes, $codcolaborador, true)]);
    }

    /** O ponto do próprio colaborador, só leitura (Minha escala), com os cientes que faltam. */
    public function meu(int $ano, int $mes)
    {
        $col = MeuPainelService::resolverColaborador();
        abort_unless($col, 404, 'Você não tem cadastro de colaborador.');
        $dados = PontoVisaoService::colaborador($ano, $mes, (int) $col->codcolaborador, false);
        $dados['cientespendentes'] = PontoCienteService::pendentes((int) $col->codcolaborador);
        return response()->json(['data' => $dados]);
    }

    // ------------------------------------------------------------------
    // Espelho e ciente
    // ------------------------------------------------------------------

    public function espelho(int $ano, int $mes, int $codcolaborador)
    {
        PontoService::autorizaVer();
        [, $fim] = PontoService::periodo($ano, $mes);
        abort_unless(PontoService::podeAjustar($codcolaborador, $fim->toDateString()), 403,
            'Você só vê o ponto de quem é das unidades da sua filial.');
        $ponto = PontoVisaoService::colaborador($ano, $mes, $codcolaborador, false);
        return static::pdf(PontoEspelhoService::pdf($ponto), "espelho-{$ano}-{$mes}-{$codcolaborador}.pdf");
    }

    public function meuEspelho(int $ano, int $mes)
    {
        $col = MeuPainelService::resolverColaborador();
        abort_unless($col, 404, 'Você não tem cadastro de colaborador.');
        $ponto = PontoVisaoService::colaborador($ano, $mes, (int) $col->codcolaborador, false);
        return static::pdf(PontoEspelhoService::pdf($ponto), "espelho-{$ano}-{$mes}.pdf");
    }

    public function ciente(int $codpontociente)
    {
        $ciente = PontoCiente::findOrFail($codpontociente);
        return response()->json(['data' => PontoCienteService::detalhe($ciente)]);
    }

    public function assinarCiente(int $codpontociente, \Mg\Escala\EscalaAssinaturaRequest $request)
    {
        $ciente = PontoCiente::findOrFail($codpontociente);
        return $this->transacao(fn() => response()->json(['data' => PontoCienteService::detalhe(
            PontoCienteService::assinar($ciente, $request->validated()['assinatura'], $request->userAgent(), $request->ip())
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

    public function compensacao(int $codescaladia, PontoCompensacaoRequest $request)
    {
        $c = $request->validated()['compensacao'];
        return $this->transacao(fn() => response()->json(['data' => PontoDecisaoService::compensacao($codescaladia, $c)]));
    }

    public function compensada(int $codescaladia, PontoCompensadaRequest $request)
    {
        $c = $request->validated()['codescaladiacompensada'];
        return $this->transacao(fn() => response()->json(['data' => PontoDecisaoService::compensada(
            $codescaladia, $c ? (int) $c : null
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
            (int) $d['codcolaborador'], $d['semana'], (bool) $d['desconta'], $d['motivo'] ?? null
        )]));
    }

    public function desfazerDsr(int $codcolaborador, string $semana)
    {
        return $this->transacao(function () use ($codcolaborador, $semana) {
            PontoDecisaoService::desfazerDsr($codcolaborador, $semana);
            return response()->json(['data' => null]);
        });
    }

    // ------------------------------------------------------------------
    // Banco de horas
    // ------------------------------------------------------------------

    /** O banco do semestre de hoje, com os lançamentos (card da pessoa, RH). */
    public function banco(int $codcolaborador)
    {
        PontoService::autorizaRh();
        $hoje = date('Y-m-d');
        return response()->json(['data' => PontoBancoService::semestre([$codcolaborador], $hoje)[$codcolaborador] ?? null]);
    }

    public function lancarBanco(PontoBancoRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => PontoBancoService::lancarInicial(
            (int) $d['codcolaborador'], $d['data'], (int) $d['minutos'], $d['motivo']
        )]));
    }

    public function excluirBanco(int $codbancohoras)
    {
        return $this->transacao(function () use ($codbancohoras) {
            PontoBancoService::excluirInicial($codbancohoras);
            return response()->json(['data' => null]);
        });
    }

    public function decidirBanco(PontoBancoDecisaoRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => PontoBancoService::decidirNegativo(
            (int) $d['codcolaborador'], $d['fim'], $d['decisao']
        )]));
    }

    public function desfazerBanco(int $codcolaborador, string $fim)
    {
        return $this->transacao(function () use ($codcolaborador, $fim) {
            PontoBancoService::desfazerNegativo($codcolaborador, $fim);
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
