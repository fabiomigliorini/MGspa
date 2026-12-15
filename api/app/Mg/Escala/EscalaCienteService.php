<?php

namespace Mg\Escala;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Rh\MeuPainelService;
use Mg\Rosto\RostoConfirmacaoService;

/**
 * Ciente da escala com assinatura desenhada (doc-10) e a selfie (TASK-320).
 * Assina só o próprio colaborador, no login dele: no celular dele ou num computador
 * da loja lendo o QR code com qualquer celular. Quem tem rosto marcado não assina
 * sem a selfie; quem não tem assina só com o desenho. O gerente e o RH veem quem
 * falta, mas não colhem a assinatura no aparelho deles.
 * O que falta ao colaborador se confere numa janela só e se assina de uma vez,
 * com a mesma assinatura gravada em cada ciente.
 */
class EscalaCienteService
{
    /** Cientes pendentes das unidades que o usuário vê. */
    public static function pendentes(): array
    {
        E::autorizaVer();
        $linhas = DB::select("
            SELECT c.codescalaciente, c.codcolaborador, c.descricao, c.criacao,
                p.pessoa, s.inicio, s.codunidadenegocio, u.descricao AS unidade
            FROM tblescalaciente c
            JOIN tblescalasemana s ON s.codescalasemana = c.codescalasemana
            JOIN tblunidadenegocio u ON u.codunidadenegocio = s.codunidadenegocio
            JOIN tblcolaborador col ON col.codcolaborador = c.codcolaborador
            JOIN tblpessoa p ON p.codpessoa = col.codpessoa
            WHERE c.assinado IS NULL
            ORDER BY s.inicio, u.descricao, p.pessoa
        ");
        return array_map(fn($l) => [
            'codescalaciente' => (int) $l->codescalaciente,
            'codcolaborador' => (int) $l->codcolaborador,
            'nome' => $l->pessoa,
            'unidade' => $l->unidade,
            'codunidadenegocio' => (int) $l->codunidadenegocio,
            'inicio' => $l->inicio,
            'descricao' => $l->descricao,
            'criacao' => $l->criacao,
        ], $linhas);
    }

    /** O ciente com os dias da semana e o que mudou, para a janela de assinatura. */
    public static function detalhe(EscalaCiente $ciente): array
    {
        static::autorizaAcesso($ciente);
        return static::monta($ciente);
    }

    /**
     * Os cientes que faltam ao colaborador, na ordem das semanas, para conferir
     * e assinar de uma vez: ele mesmo vê todos; quem altera a escala, os das
     * unidades que altera.
     */
    public static function pendentesDoColaborador(int $codcolaborador): array
    {
        $meu = MeuPainelService::resolverColaborador();
        $proprio = $meu && (int) $meu->codcolaborador === $codcolaborador;
        if (!$proprio) {
            E::autorizaVer();
        }
        return EscalaCiente::where('codcolaborador', $codcolaborador)
            ->whereNull('assinado')
            ->with('EscalaSemana')
            ->get()
            ->filter(fn($c) => $proprio || E::podeEditar((int) $c->EscalaSemana->codunidadenegocio))
            ->sortBy(fn($c) => $c->EscalaSemana->inicio->toDateString() . sprintf('%012d', $c->codescalaciente))
            ->map(fn($c) => static::monta($c))
            ->values()
            ->all();
    }

    private static function monta(EscalaCiente $ciente): array
    {
        $semana = $ciente->EscalaSemana;
        $col = $ciente->Colaborador()->with('Pessoa:codpessoa,pessoa')->first();
        $alteracoes = DB::select("
            SELECT a.criacao, a.motivo, a.antes, a.depois, d.data, u.usuario, pt.pessoa AS troca
            FROM tblescalaalteracao a
            JOIN tblescaladia d ON d.codescaladia = a.codescaladia
            LEFT JOIN tblusuario u ON u.codusuario = a.codusuariocriacao
            LEFT JOIN tblcolaborador ct ON ct.codcolaborador = a.codcolaboradortroca
            LEFT JOIN tblpessoa pt ON pt.codpessoa = ct.codpessoa
            WHERE d.codescalasemana = :semana AND d.codcolaborador = :col
              AND a.criacao >= :desde
            ORDER BY d.data, a.criacao
        ", [
            'semana' => $ciente->codescalasemana,
            'col' => $ciente->codcolaborador,
            'desde' => $semana->publicacao ? $semana->publicacao->format('Y-m-d H:i:s') : '1900-01-01',
        ]);
        foreach ($alteracoes as $a) {
            $a->antes = $a->antes ? json_decode($a->antes, true) : null;
            $a->depois = $a->depois ? json_decode($a->depois, true) : null;
            $a->texto = EscalaPublicacaoService::descreve($a->data, null, $a->depois ?? []);
            $a->antestexto = $a->antes ? EscalaPublicacaoService::situacao($a->antes) : null;
        }
        return [
            'codescalaciente' => (int) $ciente->codescalaciente,
            'codcolaborador' => (int) $ciente->codcolaborador,
            'nome' => $col->Pessoa->pessoa ?? null,
            'inicio' => $semana->inicio->toDateString(),
            'periodo' => EscalaPublicacaoService::periodo($semana),
            'descricao' => $ciente->descricao,
            'assinado' => $ciente->assinado ? $ciente->assinado->format('Y-m-d H:i:s') : null,
            'assinatura' => $ciente->assinatura,
            // "Confirmado pelo rosto em ..." ou "Sem selfie: sem rosto marcado"
            'rosto' => RostoConfirmacaoService::textoCiente(
                $ciente->RostoConfirmacao?->confirmado?->format('Y-m-d H:i:s'),
                (bool) $ciente->semrosto
            ),
            // só o próprio colaborador assina, no login dele
            'podeassinar' => !$ciente->assinado && static::proprio($ciente),
            'dias' => static::dias($ciente),
            'alteracoes' => $alteracoes,
        ];
    }

    /** Os dias do colaborador na semana do ciente, como no Minha escala. */
    private static function dias(EscalaCiente $ciente): array
    {
        $cod = (int) $ciente->codcolaborador;
        $ini = Carbon::parse($ciente->EscalaSemana->inicio)->startOfDay();
        $fim = $ini->copy()->addDays(6);
        $dias = E::diasGravados([$cod], $ini, $fim)[$cod] ?? [];
        $afast = E::afastamentos([$cod], $ini, $fim)[$cod] ?? [];
        $dados = collect(E::colaboradores($ini, $fim, (int) $ciente->EscalaSemana->codunidadenegocio))
            ->firstWhere('codcolaborador', $cod);
        $nomeUnidade = DB::table('tblunidadenegocio')->pluck('descricao', 'codunidadenegocio')->all();
        $nomeSetor = DB::table('tblsetor')->pluck('setor', 'codsetor')->all();
        $ret = [];
        for ($d = 0; $d < 7; $d++) {
            $data = $ini->copy()->addDays($d)->toDateString();
            $ret[] = MeuPainelEscalaService::linha($data, $dias[$data] ?? null, E::afastamentoNoDia($afast, $data), $dados, $nomeUnidade, $nomeSetor);
        }
        return $ret;
    }

    /**
     * Assina de uma vez os cientes de um colaborador. Cada um guarda a mesma
     * assinatura, a hora, o aparelho e o IP; ou assina todos, ou nenhum.
     *
     * @return \Illuminate\Database\Eloquent\Collection<EscalaCiente>
     */
    public static function assinar(array $codescalacientes, string $assinatura, ?string $aparelho, ?string $ip)
    {
        $cods = array_values(array_unique(array_map('intval', $codescalacientes)));
        $cientes = EscalaCiente::whereIn('codescalaciente', $cods)->lockForUpdate()->get();
        if ($cientes->count() !== count($cods)) {
            abort(404, 'Ciente não encontrado.');
        }
        foreach ($cientes as $ciente) {
            static::autorizaAssinar($ciente);
        }
        if ($cientes->pluck('codcolaborador')->unique()->count() > 1) {
            throw new \Exception('Assine os cientes de um colaborador por vez.');
        }
        if ($cientes->contains(fn($c) => $c->assinado)) {
            throw new \Exception('Algum destes cientes já foi assinado: feche a janela e abra de novo.');
        }
        if (!str_starts_with(trim($assinatura), '<svg') || strlen($assinatura) < 80) {
            throw new \Exception('Assine no quadro antes de confirmar.');
        }
        // quem tem rosto marcado não assina sem a selfie (TASK-320)
        $rosto = RostoConfirmacaoService::exigir();
        $agora = Carbon::now();
        foreach ($cientes as $ciente) {
            $ciente->assinatura = $assinatura;
            $ciente->assinado = $agora;
            $ciente->aparelho = $aparelho ? mb_substr($aparelho, 0, 500) : null;
            $ciente->ip = $ip;
            $ciente->codusuarioassinatura = Auth::user()->codusuario ?? null;
            $ciente->codrostoconfirmacao = $rosto['codrostoconfirmacao'];
            $ciente->semrosto = $rosto['semrosto'];
            $ciente->save();
        }
        return $cientes->fresh();
    }

    /** O usuário logado é o colaborador do ciente (a mesma pessoa). */
    private static function proprio(EscalaCiente $ciente): bool
    {
        $codpessoa = Auth::user()->codpessoa ?? null;
        return $codpessoa && (int) $ciente->Colaborador?->codpessoa === (int) $codpessoa;
    }

    /** Só o próprio colaborador assina, no login dele (TASK-320). */
    public static function autorizaAssinar(EscalaCiente $ciente): void
    {
        abort_unless(static::proprio($ciente), 403, 'Só o próprio colaborador assina o ciente, entrando com o usuário dele.');
    }

    /** Ver: o próprio colaborador, ou quem altera a escala da unidade da semana. */
    public static function autorizaAcesso(EscalaCiente $ciente): void
    {
        $meu = MeuPainelService::resolverColaborador();
        if ($meu && (int) $meu->codcolaborador === (int) $ciente->codcolaborador) {
            return;
        }
        E::autorizaEditar((int) $ciente->EscalaSemana->codunidadenegocio);
    }
}
