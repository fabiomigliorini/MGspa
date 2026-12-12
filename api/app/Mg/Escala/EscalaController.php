<?php

namespace Mg\Escala;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Mg\Colaborador\Afastamento;
use Mg\Escala\EscalaService as E;

/**
 * Escala de folgas 5x2, ciente e diárias (doc-10). Controller só valida e
 * chama os services; a transação fica aqui.
 */
class EscalaController extends Controller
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
    // Os três degraus
    // ------------------------------------------------------------------

    public function mes(int $ano, int $mes)
    {
        E::autorizaVer();
        abort_unless($mes >= 1 && $mes <= 12, 422, 'Mês inválido.');
        return response()->json(['data' => EscalaVisaoService::mes($ano, $mes)]);
    }

    public function semana(string $inicio)
    {
        E::autorizaVer();
        return response()->json(['data' => EscalaVisaoService::semana(E::dataDoEndereco($inicio))]);
    }

    public function dia(string $data)
    {
        E::autorizaVer();
        return response()->json(['data' => EscalaVisaoService::dia(E::dataDoEndereco($data))]);
    }

    // ------------------------------------------------------------------
    // Montar e publicar
    // ------------------------------------------------------------------

    public function montarSemana(EscalaMontarRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => new EscalaSemanaResource(
            EscalaMontagemService::montarSemana((int) $d['codunidadenegocio'], $d['inicio'], !empty($d['refazer']))
        ));
    }

    public function montarMes(int $ano, int $mes, int $codunidadenegocio, EscalaMontarMesRequest $request)
    {
        abort_unless($mes >= 1 && $mes <= 12, 422, 'Mês inválido.');
        $inicio = $request->validated()['inicio'];
        return $this->transacao(fn() => response()->json(['data' => [
            'montadas' => EscalaMontagemService::montarMes($codunidadenegocio, $ano, $mes, $inicio),
        ]]));
    }

    public function excluirSemana(int $codescalasemana)
    {
        $semana = EscalaSemana::findOrFail($codescalasemana);
        return $this->transacao(function () use ($semana) {
            EscalaMontagemService::excluirSemana($semana);
            return response()->json(['data' => ['codescalasemana' => (int) $semana->codescalasemana]]);
        });
    }

    public function excluirMes(int $ano, int $mes, int $codunidadenegocio, EscalaExcluirMesRequest $request)
    {
        abort_unless($mes >= 1 && $mes <= 12, 422, 'Mês inválido.');
        $ate = $request->validated()['ate'];
        return $this->transacao(fn() => response()->json(['data' => [
            'excluidas' => EscalaMontagemService::excluirMes($codunidadenegocio, $ano, $mes, $ate),
        ]]));
    }

    public function publicarSemana(int $codescalasemana)
    {
        $semana = EscalaSemana::findOrFail($codescalasemana);
        return $this->transacao(fn() => new EscalaSemanaResource(EscalaPublicacaoService::publicar($semana)));
    }

    public function publicarMes(int $ano, int $mes, int $codunidadenegocio)
    {
        abort_unless($mes >= 1 && $mes <= 12, 422, 'Mês inválido.');
        return $this->transacao(fn() => response()->json(['data' => [
            'publicadas' => EscalaPublicacaoService::publicarMes($codunidadenegocio, $ano, $mes),
        ]]));
    }

    // ------------------------------------------------------------------
    // O dia
    // ------------------------------------------------------------------

    public function detalheDia(int $codcolaborador, string $data)
    {
        return response()->json(['data' => EscalaDiaService::detalhe($codcolaborador, E::dataDoEndereco($data))]);
    }

    public function salvarDia(EscalaDiaRequest $request)
    {
        return $this->transacao(fn() => new EscalaDiaResource(EscalaDiaService::salvar($request->validated())));
    }

    public function trocar(EscalaTrocaRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => new EscalaDiaResource(
            EscalaDiaService::trocar((int) $d['codcolaborador'], $d['data'], (int) $d['codcolaboradortroca'], $d['motivo'])
        ));
    }

    public function confirmar(int $codescaladia, EscalaConfirmacaoRequest $request)
    {
        $dia = EscalaDia::findOrFail($codescaladia);
        return $this->transacao(fn() => new EscalaDiaResource(
            EscalaDiaService::confirmar($dia, (bool) $request->validated()['confirmada'])
        ));
    }

    public function desconfirmar(int $codescaladia)
    {
        $dia = EscalaDia::findOrFail($codescaladia);
        return $this->transacao(fn() => new EscalaDiaResource(EscalaDiaService::confirmar($dia, null)));
    }

    // ------------------------------------------------------------------
    // Rodízio
    // ------------------------------------------------------------------

    public function grupos(Request $request)
    {
        $codsetor = $request->input('codsetor');
        return EscalaGrupoResource::collection(EscalaGrupoService::listar($codsetor ? (int) $codsetor : null));
    }

    public function grupo(int $codescalagrupo)
    {
        $grupo = EscalaGrupo::findOrFail($codescalagrupo);
        return response()->json(['data' => EscalaGrupoService::painel($grupo)]);
    }

    public function rodizio(int $codcolaborador)
    {
        return response()->json(['data' => EscalaGrupoService::rodizio($codcolaborador)]);
    }

    public function criarGrupo(EscalaGrupoRequest $request)
    {
        return $this->transacao(fn() => new EscalaGrupoResource(EscalaGrupoService::salvar(null, $request->validated())));
    }

    public function alterarGrupo(int $codescalagrupo, EscalaGrupoRequest $request)
    {
        $grupo = EscalaGrupo::findOrFail($codescalagrupo);
        return $this->transacao(fn() => new EscalaGrupoResource(EscalaGrupoService::salvar($grupo, $request->validated())));
    }

    public function inativarGrupo(int $codescalagrupo)
    {
        $grupo = EscalaGrupo::findOrFail($codescalagrupo);
        return $this->transacao(fn() => new EscalaGrupoResource(EscalaGrupoService::inativar($grupo)));
    }

    // ------------------------------------------------------------------
    // Ciente
    // ------------------------------------------------------------------

    public function cientesPendentes()
    {
        return response()->json(['data' => EscalaCienteService::pendentes()]);
    }

    public function ciente(int $codescalaciente)
    {
        $ciente = EscalaCiente::findOrFail($codescalaciente);
        return response()->json(['data' => EscalaCienteService::detalhe($ciente)]);
    }

    /** O que falta o colaborador assinar, para conferir e assinar de uma vez. */
    public function cientesDoColaborador(int $codcolaborador)
    {
        return response()->json(['data' => EscalaCienteService::pendentesDoColaborador($codcolaborador)]);
    }

    public function assinar(EscalaAssinaturaRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => EscalaCienteResource::collection(EscalaCienteService::assinar(
            $d['cientes'],
            $d['assinatura'],
            $request->userAgent(),
            $request->ip()
        )));
    }

    public function meuPainel()
    {
        return response()->json(['data' => MeuPainelEscalaService::painel()]);
    }

    // ------------------------------------------------------------------
    // Horário da loja: o padrão e o de uma data
    // ------------------------------------------------------------------

    public function salvarHorarioLoja(int $codunidadenegocio, HorarioLojaRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => EscalaLojaService::salvarPadrao(
            $codunidadenegocio,
            $d['dias'] ?? [],
            (bool) $d['abresabado']
        )]));
    }

    public function abrir(EscalaAberturaRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => new EscalaAberturaResource(EscalaCadastroService::abrir(
            (int) $d['codunidadenegocio'],
            $d['data'],
            $d['horario'],
            $d['observacao'] ?? null
        )));
    }

    public function fechar(int $codunidadenegocio, string $data)
    {
        $abertura = EscalaAbertura::where('codunidadenegocio', $codunidadenegocio)
            ->where('data', E::dataDoEndereco($data))
            ->firstOrFail();
        return $this->transacao(function () use ($abertura) {
            EscalaCadastroService::fechar($abertura);
            return response()->json(['data' => ['codunidadenegocio' => (int) $abertura->codunidadenegocio, 'data' => $abertura->data->toDateString()]]);
        });
    }

    // ------------------------------------------------------------------
    // Horário padrão e afastamentos do colaborador
    // ------------------------------------------------------------------

    public function horario(int $codcolaborador)
    {
        return response()->json(['data' => EscalaCadastroService::horario($codcolaborador)]);
    }

    public function salvarHorario(int $codcolaborador, ColaboradorHorarioRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => EscalaCadastroService::salvarHorario(
            $codcolaborador,
            $d['dias'] ?? []
        )]));
    }

    public function horarios()
    {
        return response()->json(['data' => EscalaCadastroService::horarios()]);
    }

    public function colegasHorario(int $codcolaborador)
    {
        return response()->json(['data' => EscalaCadastroService::colegasHorario($codcolaborador)]);
    }

    public function copiarHorario(int $codcolaborador, CopiarHorarioRequest $request)
    {
        $d = $request->validated();
        return $this->transacao(fn() => response()->json(['data' => [
            'copiados' => EscalaCadastroService::copiarHorario($codcolaborador, $d['codcolaboradores']),
        ]]));
    }

    public function afastamentos(int $codcolaborador)
    {
        return AfastamentoResource::collection(EscalaCadastroService::afastamentos($codcolaborador));
    }

    public function criarAfastamento(AfastamentoRequest $request)
    {
        return $this->transacao(fn() => new AfastamentoResource(EscalaCadastroService::salvarAfastamento(null, $request->validated())));
    }

    public function alterarAfastamento(int $codafastamento, AfastamentoRequest $request)
    {
        $af = Afastamento::findOrFail($codafastamento);
        return $this->transacao(fn() => new AfastamentoResource(EscalaCadastroService::salvarAfastamento($af, $request->validated())));
    }

    public function excluirAfastamento(int $codafastamento)
    {
        $af = Afastamento::findOrFail($codafastamento);
        return $this->transacao(function () use ($af) {
            EscalaCadastroService::excluirAfastamento($af);
            return response()->json(['data' => ['codafastamento' => (int) $af->codafastamento]]);
        });
    }

    // ------------------------------------------------------------------
    // Diárias
    // ------------------------------------------------------------------

    public function criarDiaria(DiariaRequest $request)
    {
        return $this->transacao(fn() => new DiariaResource(DiariaService::criar($request->validated())));
    }

    public function alterarDiaria(int $coddiaria, DiariaRequest $request)
    {
        $diaria = Diaria::findOrFail($coddiaria);
        return $this->transacao(fn() => new DiariaResource(DiariaService::atualizar($diaria, $request->validated())));
    }

    public function excluirDiaria(int $coddiaria)
    {
        $diaria = Diaria::findOrFail($coddiaria);
        return $this->transacao(function () use ($diaria) {
            DiariaService::excluir($diaria);
            return response()->json(['data' => ['coddiaria' => (int) $diaria->coddiaria]]);
        });
    }

    public function executarDiaria(int $coddiaria, DiariaExecucaoRequest $request)
    {
        $diaria = Diaria::findOrFail($coddiaria);
        return $this->transacao(fn() => new DiariaResource(
            DiariaService::executar($diaria, (float) $request->validated()['percentual'])
        ));
    }

    public function desfazerDiaria(int $coddiaria)
    {
        $diaria = Diaria::findOrFail($coddiaria);
        return $this->transacao(fn() => new DiariaResource(DiariaService::desfazerExecucao($diaria)));
    }

    public function reciboDiaria(int $coddiaria)
    {
        $diaria = Diaria::findOrFail($coddiaria);
        $pdf = DiariaService::reciboPdf($diaria);
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="recibo-diaria-' . $coddiaria . '.pdf"',
        ]);
    }
}
