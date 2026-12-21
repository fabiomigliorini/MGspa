<?php

namespace Mg\Rosto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mg\Documento\DocumentoIntegracaoService;
use Mg\Pessoa\PessoaMidiaService;
use Mg\Ponto\PontoAparelhoService;
use SimpleSoftwareIO\QrCode\Generator;

/**
 * Confirmar com selfie as operações delicadas (TASK-320). O login continua com
 * usuário e senha; antes de uma operação delicada, quem está logado confirma que é
 * ele pelo rosto.
 *
 *  - O servidor sorteia 2 gestos, em ordem (piscar, virar para a esquerda, para a
 *    direita, levantar a cabeça); a Human confere cada um no navegador e manda a
 *    assinatura do rosto, que aqui se compara com os rostos da galeria da pessoa
 *    (tblpessoamidia.assinaturarosto), com o termo de adesão assinado. A régua é a
 *    mesma do ponto. Limite conhecido: quem chama a API direto dizendo que cumpriu
 *    os gestos passa; a conferência dos quadros no servidor fica para depois.
 *  - A câmera é a do próprio aparelho ou, sem câmera, a de qualquer celular que leia
 *    o QR code: o código vale uma vez só, por 2 minutos, e só serve para a selfie
 *    daquela pessoa naquela operação. O celular não precisa estar logado.
 *  - Conferida, a confirmação vale 10 minutos para o mesmo usuário, só no login que
 *    pediu (o token do aparelho).
 *  - Guarda o resultado (quem, quando, a operação e a semelhança). A foto, só ao
 *    assinar documento: a selfie vai para a página de evidências do PDF (doc-11).
 *  - Sem rosto marcado (ou sem o termo de adesão), cada operação decide o caminho;
 *    no ciente, assina só com o desenho.
 */
class RostoConfirmacaoService
{
    /** As operações que pedem a selfie. */
    const OPERACOES = ['escala-ciente', 'ponto-ciente', 'documento'];

    /**
     * Assinar documento (TASK-337): quem assina não tem usuário. A selfie fica guardada
     * como prova, com ou sem rosto marcado; sem ele (o cliente), faz os gestos do mesmo
     * jeito e não há com o que comparar.
     */
    const OPERACAO_DOCUMENTO = 'documento';

    /** O tamanho máximo da selfie guardada. */
    const BYTES_FOTO = 2000000;

    /** Os gestos que o servidor sorteia; a tela sabe mostrar e conferir cada um. */
    const GESTOS = ['piscar', 'esquerda', 'direita', 'cima'];

    const QUANTIDADE_GESTOS = 2;

    /** Quanto tempo o código (o do QR code) vale para tirar a selfie. */
    const SEGUNDOS_CODIGO = 120;

    /** Quanto tempo a selfie conferida vale para o mesmo usuário, no mesmo login. */
    const MINUTOS_CONFIRMACAO = 10;

    /** Rostos que não conferem antes de mandar procurar o RH. */
    const TENTATIVAS = 3;

    /** A mesma régua do ponto. */
    const SEMELHANCA_MINIMA = PontoAparelhoService::SEMELHANCA_MINIMA;

    const MENSAGEM_RH = 'Seu rosto não conferiu. Peça ao RH para tirar a foto de novo.';

    /** O login do aparelho: o id do token do Passport. */
    private static function token(): string
    {
        return (string) (Auth::user()?->token()?->id ?? '');
    }

    /**
     * A pessoa tem rosto que confere: foto marcada como rosto, fora da lixeira, e o
     * termo de adesão assinado e não cancelado (o uso do rosto está nele, doc-11).
     */
    public static function temRosto(?int $codpessoa): bool
    {
        if (!$codpessoa) {
            return false;
        }
        $termo = DocumentoIntegracaoService::sqlTemTermo('pm.codpessoa');
        return (bool) DB::selectOne("
            SELECT 1 AS tem
            FROM tblpessoamidia pm
            JOIN tblmidia m ON m.codmidia = pm.codmidia AND m.inativo IS NULL
            WHERE pm.codpessoa = :codpessoa
              AND pm.assinaturarosto IS NOT NULL
              AND {$termo}
            LIMIT 1
        ", ['codpessoa' => $codpessoa]);
    }

    /** O quanto o rosto parece com o mais parecido da galeria da pessoa (cosseno), ou nulo. */
    public static function semelhanca(int $codpessoa, array $assinatura, string $modelo): ?float
    {
        $vetor = PessoaMidiaService::assinaturaPg($assinatura, $modelo);
        $termo = DocumentoIntegracaoService::sqlTemTermo('pm.codpessoa');
        $reg = DB::selectOne("
            SELECT MAX(s.semelhanca) AS semelhanca
            FROM tblpessoamidia pm
            JOIN tblmidia m ON m.codmidia = pm.codmidia AND m.inativo IS NULL
            CROSS JOIN LATERAL (
                SELECT SUM(a * b) AS semelhanca
                FROM unnest(pm.assinaturarosto, CAST(:q AS real[])) AS t(a, b)
            ) s
            WHERE pm.codpessoa = :codpessoa
              AND pm.assinaturarosto IS NOT NULL
              AND pm.modelorosto = :modelo
              AND {$termo}
        ", [
            'q' => $vetor,
            'codpessoa' => $codpessoa,
            'modelo' => $modelo,
        ]);
        return isset($reg->semelhanca) ? (float) $reg->semelhanca : null;
    }

    /** A selfie conferida que ainda vale para o usuário logado, neste login. */
    public static function valendo(): ?RostoConfirmacao
    {
        $usuario = Auth::user();
        if (!$usuario) {
            return null;
        }
        return RostoConfirmacao::where('codusuario', $usuario->codusuario)
            ->where('codpessoa', $usuario->codpessoa)
            ->where('token', static::token())
            ->where('confirmado', '>=', Carbon::now()->subMinutes(static::MINUTOS_CONFIRMACAO))
            ->orderByDesc('confirmado')
            ->first();
    }

    /**
     * Antes da operação delicada. Sem rosto, ou com uma selfie que ainda vale, não
     * precisa de outra; senão, sorteia o desafio e devolve o código e o QR code.
     */
    public static function pedir(string $operacao): array
    {
        abort_unless(in_array($operacao, static::OPERACOES, true), 422, 'Operação desconhecida.');
        $usuario = Auth::user();
        if (!static::temRosto($usuario->codpessoa)) {
            return ['necessaria' => false, 'semrosto' => true];
        }
        if (static::valendo()) {
            return ['necessaria' => false, 'semrosto' => false];
        }
        $gestos = static::sortearGestos();
        $c = RostoConfirmacao::create([
            'codpessoa' => $usuario->codpessoa,
            'codusuario' => $usuario->codusuario,
            'token' => static::token(),
            'operacao' => $operacao,
            'codigo' => Str::random(40),
            'gestos' => implode(',', $gestos),
            'validade' => Carbon::now()->addSeconds(static::SEGUNDOS_CODIGO),
        ]);
        $url = rtrim((string) config('mg.apps.pessoas'), '/') . '/rosto/' . $c->codigo;
        $qrcode = (new Generator())->format('svg')->size(240)->margin(1)->generate($url);
        return [
            'necessaria' => true,
            'semrosto' => false,
            'codigo' => $c->codigo,
            'gestos' => $gestos,
            'url' => $url,
            'qrcode' => 'data:image/svg+xml;base64,' . base64_encode((string) $qrcode),
        ] + static::situacao($c);
    }

    /**
     * A selfie de quem assina documento, pelo link (sem login): sorteia o desafio para a
     * pessoa que assina. Sem rosto que confere, a selfie vai junto e fica guardada.
     */
    public static function pedirDocumento(int $codpessoa): array
    {
        $c = RostoConfirmacao::create([
            'codpessoa' => $codpessoa,
            'operacao' => static::OPERACAO_DOCUMENTO,
            'codigo' => Str::random(40),
            'gestos' => implode(',', static::sortearGestos()),
            'validade' => Carbon::now()->addSeconds(static::SEGUNDOS_CODIGO),
        ]);
        return [
            'codigo' => $c->codigo,
            'gestos' => explode(',', $c->gestos),
            'semrosto' => !static::temRosto($codpessoa),
        ] + static::situacao($c);
    }

    private static function sortearGestos(): array
    {
        $disponiveis = static::GESTOS;
        $gestos = [];
        for ($i = 0; $i < static::QUANTIDADE_GESTOS; $i++) {
            $k = random_int(0, count($disponiveis) - 1);
            $gestos[] = $disponiveis[$k];
            array_splice($disponiveis, $k, 1);
        }
        return $gestos;
    }

    /** Como está a confirmação: aguardando, confirmado, vencido ou recusado. */
    public static function situacao(RostoConfirmacao $c): array
    {
        if ($c->confirmado) {
            $situacao = 'confirmado';
        } elseif ($c->tentativas >= static::TENTATIVAS) {
            $situacao = 'recusado';
        } elseif ($c->validade->isPast()) {
            $situacao = 'vencido';
        } else {
            $situacao = 'aguardando';
        }
        return [
            'situacao' => $situacao,
            'validade' => $c->validade->format('Y-m-d H:i:s'),
            // a tela conta o tempo pelo relógio do servidor
            'segundos' => (int) max(0, floor(Carbon::now()->diffInSeconds($c->validade, false))),
            'tentativas' => $c->tentativas,
            'mensagem' => $situacao === 'recusado' ? static::MENSAGEM_RH : null,
        ];
    }

    /** O computador que pediu acompanha o celular: só o mesmo usuário, no mesmo login. */
    public static function doUsuario(string $codigo): RostoConfirmacao
    {
        $c = RostoConfirmacao::where('codigo', $codigo)->first();
        abort_unless(
            $c && $c->codusuario === (int) Auth::id() && $c->token === static::token(),
            404,
            'Confirmação não encontrada.'
        );
        return $c;
    }

    /** O desafio para a câmera, pelo código (sem login): os gestos e o primeiro nome. */
    public static function desafio(string $codigo): array
    {
        $c = RostoConfirmacao::with('Pessoa:codpessoa,pessoa')->where('codigo', $codigo)->first();
        abort_unless($c, 404, 'Este código não existe. Leia de novo o QR code da tela.');
        return [
            'gestos' => explode(',', $c->gestos),
            'nome' => Str::before(trim((string) $c->Pessoa?->pessoa), ' '),
        ] + static::situacao($c);
    }

    /**
     * Confere o rosto, pelo código (sem login). Devolve confirmado ou a mensagem do
     * que não deu; a tentativa que não conferiu fica contada.
     */
    public static function conferir(string $codigo, array $assinatura, string $modelo, ?string $aparelho, ?string $ip, ?string $foto = null): array
    {
        $c = RostoConfirmacao::where('codigo', $codigo)->lockForUpdate()->first();
        abort_unless($c, 404, 'Este código não existe. Leia de novo o QR code da tela.');
        abort_if((bool) $c->confirmado, 409, 'Esta selfie já foi conferida.');
        abort_if($c->tentativas >= static::TENTATIVAS, 422, static::MENSAGEM_RH);
        abort_if($c->validade->isPast(), 410, 'O código venceu. Peça outro na tela.');

        // assinar documento sem rosto marcado: os gestos passaram no aparelho, a selfie fica
        // guardada como prova (doc-11)
        if ($c->operacao === static::OPERACAO_DOCUMENTO && !static::temRosto($c->codpessoa)) {
            $c->update([
                'confirmado' => Carbon::now(),
                'foto' => static::guardarFoto($c, $foto),
                'aparelho' => $aparelho ? mb_substr($aparelho, 0, 500) : null,
                'ip' => $ip,
            ]);
            return ['confirmado' => true, 'mensagem' => null] + static::situacao($c);
        }

        $semelhanca = static::semelhanca($c->codpessoa, $assinatura, $modelo);
        if ($semelhanca !== null && $semelhanca >= static::SEMELHANCA_MINIMA) {
            $c->update([
                'confirmado' => Carbon::now(),
                'semelhanca' => round($semelhanca, 4),
                // no documento, a selfie conferida também vai para o PDF (doc-11)
                'foto' => $c->operacao === static::OPERACAO_DOCUMENTO ? static::guardarFoto($c, $foto) : null,
                'aparelho' => $aparelho ? mb_substr($aparelho, 0, 500) : null,
                'ip' => $ip,
            ]);
            return ['confirmado' => true, 'mensagem' => null] + static::situacao($c);
        }
        $c->update(['tentativas' => $c->tentativas + 1]);
        $restantes = static::TENTATIVAS - $c->tentativas;
        return [
            'confirmado' => false,
            'mensagem' => $restantes > 0
                ? 'O rosto não conferiu. Tente de novo, de frente e com boa luz.'
                : static::MENSAGEM_RH,
        ] + static::situacao($c);
    }

    /**
     * Na operação delicada: a selfie que ainda vale para o usuário logado, ou
     * semrosto quando ele não tem rosto que confere. Sem selfie, recusa.
     *
     * @return array{codrostoconfirmacao: ?int, semrosto: bool}
     */
    public static function exigir(): array
    {
        $usuario = Auth::user();
        if (!static::temRosto($usuario?->codpessoa)) {
            return ['codrostoconfirmacao' => null, 'semrosto' => true];
        }
        $c = static::valendo();
        abort_unless($c, 422, 'Confirme com a selfie antes de assinar.');
        return ['codrostoconfirmacao' => $c->codrostoconfirmacao, 'semrosto' => false];
    }

    /** Guarda a selfie (JPEG em data URL) em storage/app e devolve o caminho. */
    private static function guardarFoto(RostoConfirmacao $c, ?string $foto): string
    {
        abort_unless(
            $foto && preg_match('/^data:image\/jpeg;base64,([A-Za-z0-9+\/=]+)$/', $foto, $m),
            422,
            'A selfie não chegou. Tente de novo.'
        );
        $bytes = base64_decode($m[1], true);
        abort_unless(
            $bytes !== false && strlen($bytes) <= static::BYTES_FOTO
                && (@getimagesizefromstring($bytes)['mime'] ?? null) === 'image/jpeg',
            422,
            'A selfie não chegou. Tente de novo.'
        );
        $caminho = "rosto-confirmacao/{$c->codrostoconfirmacao}.jpg";
        $dir = storage_path('app/rosto-confirmacao');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(storage_path("app/{$caminho}"), $bytes);
        return $caminho;
    }

    /** O texto que vai embaixo da assinatura do ciente. */
    public static function textoCiente(?string $confirmado, bool $semrosto): ?string
    {
        if ($confirmado) {
            return 'Confirmado pelo rosto em ' . Carbon::parse($confirmado)->format('d/m/Y H:i');
        }
        return $semrosto ? 'Sem selfie: sem rosto marcado' : null;
    }
}
