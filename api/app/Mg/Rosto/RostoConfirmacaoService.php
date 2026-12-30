<?php

namespace Mg\Rosto;

use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mg\Documento\DocumentoIntegracaoService;
use Mg\Ponto\PontoAparelhoService;
use SimpleSoftwareIO\QrCode\Generator;

/**
 * Confirmar com selfie as operações delicadas (TASK-320). O login continua com
 * usuário e senha; antes de uma operação delicada, quem está logado confirma que é
 * ele pelo rosto.
 *
 *  - O servidor sorteia 2 gestos, em ordem (virar para a esquerda, para a direita,
 *    levantar a cabeça). A tela guia a pessoa com a Human e, a cada passo (de frente,
 *    cada gesto e de frente de novo), manda uma foto; aqui o InsightFace Server lê o
 *    rosto e a prova de vida (TASK-396), o gesto se mede contra a foto de frente e o
 *    rosto se compara com os da galeria da pessoa (tblpessoamidia.assinaturarosto), com
 *    o termo de adesão assinado. A régua é a mesma do ponto. A tela não manda
 *    assinatura nenhuma: quem chamar a API direto precisa mandar as fotos.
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
    const OPERACOES = ['escala-ciente', 'documento'];

    /**
     * Assinar documento (TASK-337): quem assina não tem usuário. A selfie fica guardada
     * como prova, com ou sem rosto marcado; sem ele (o cliente), faz os gestos do mesmo
     * jeito e não há com o que comparar.
     */
    const OPERACAO_DOCUMENTO = 'documento';

    /** O tamanho máximo da selfie guardada. */
    const BYTES_FOTO = 2000000;

    const QUANTIDADE_GESTOS = 2;

    /** As fotos que um código aceita, somados todos os passos e as tentativas. */
    const FOTOS = 60;

    /** A foto do fim é da mesma pessoa da foto de frente (as duas de frente). */
    const MESMO_ROSTO_FINAL = 0.45;

    /** Quanto tempo o código (o do QR code) vale para tirar a selfie. */
    const SEGUNDOS_CODIGO = 120;

    /** Quanto tempo a selfie conferida vale para o mesmo usuário, no mesmo login. */
    const MINUTOS_CONFIRMACAO = 10;

    /** Rostos que não conferem antes de mandar procurar o RH. */
    const TENTATIVAS = 3;

    /** A mesma régua do ponto. */
    const SEMELHANCA_MINIMA = PontoAparelhoService::SEMELHANCA_MINIMA;

    const MENSAGEM_RH = 'Seu rosto não conferiu. Peça ao RH para tirar a foto de novo.';

    const MENSAGEM_ATUALIZAR = 'Atualize o aplicativo: recarregue a página e leia o QR code de novo.';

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
    public static function semelhanca(int $codpessoa, array $assinatura): ?float
    {
        $vetor = InsightFaceService::vetor($assinatura);
        $modelo = InsightFaceService::MODELO;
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
        return RostoGestoService::sortear(static::QUANTIDADE_GESTOS);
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
     * Uma foto do desafio, pelo código (sem login): o passo é 'frente', um dos gestos sorteados
     * (na ordem) ou 'final'. Cada passo confere a prova de vida da foto; a frente e o fim, que o
     * rosto é o da galeria da pessoa (quando ela tem rosto marcado); os gestos e o fim, que é a
     * mesma pessoa da frente; os gestos, a cabeça virada para o lado pedido. O fim confirma.
     * Devolve o próximo passo, ou confirmado, ou o que não deu: a tentativa que não conferiu
     * fica contada (rosto que não é o da galeria, foto sem prova de vida). Uma 'frente' começa
     * tudo de novo a qualquer hora.
     */
    public static function quadro(string $codigo, string $passo, string $foto, ?string $aparelho, ?string $ip): array
    {
        $c = RostoConfirmacao::where('codigo', $codigo)->lockForUpdate()->first();
        abort_unless($c, 404, 'Este código não existe. Leia de novo o QR code da tela.');
        abort_if((bool) $c->confirmado, 409, 'Esta selfie já foi conferida.');
        abort_if($c->tentativas >= static::TENTATIVAS, 422, static::MENSAGEM_RH);
        abort_if($c->validade->isPast(), 410, 'O código venceu. Peça outro na tela.');

        $chave = 'rosto-desafio:' . $c->codrostoconfirmacao;
        $passos = array_merge(['frente'], explode(',', $c->gestos), ['final']);
        $estado = Cache::get($chave, ['passo' => 0, 'fotos' => 0]);
        if ($passo === 'frente') {
            $estado = ['passo' => 0, 'fotos' => $estado['fotos']];
        }
        $estado['fotos']++;
        $segundos = max(1, (int) Carbon::now()->diffInSeconds($c->validade, false));
        $guardar = fn (array $e) => Cache::put($chave, $e, $segundos);
        $guardar($estado);
        abort_if($estado['fotos'] > static::FOTOS, 422, 'Fotos demais para este código. Peça outro na tela.');
        if (($passos[$estado['passo']] ?? null) !== $passo) {
            return static::recusa($c, 'Vamos de novo, do começo.', true);
        }

        // a foto: o rosto, a prova de vida e a posição da cabeça
        try {
            $rosto = InsightFaceService::ler($foto, 'selfie.jpg');
            InsightFaceService::exigirVivo($rosto);
        } catch (HttpResponseException $e) {
            $dados = $e->getResponse()->getData(true);
            if (($dados['motivo'] ?? null) === 'vivo') {
                // foto de foto, tela de celular: conta como tentativa e começa de novo
                $c->update(['tentativas' => $c->tentativas + 1]);
                Cache::forget($chave);
                return static::recusa($c, $dados['message'], true);
            }
            if (in_array($dados['motivo'] ?? null, ['afastar', 'semrosto'], true)) {
                return static::recusa($c, $dados['message']);
            }
            throw $e;
        }
        $medidas = InsightFaceService::medidas($rosto['pontos']);
        abort_unless($medidas, 422, InsightFaceService::MENSAGEM_SEM_ROSTO);
        $temRosto = static::temRosto($c->codpessoa);

        if ($passo === 'frente' || $passo === 'final') {
            if (!RostoGestoService::deFrente($medidas)) {
                return static::recusa($c, 'Olhe bem de frente para a câmera.');
            }
            if ($passo === 'final'
                && InsightFaceService::semelhanca($estado['assinatura'], $rosto['assinatura']) < static::MESMO_ROSTO_FINAL) {
                Cache::forget($chave);
                return static::recusa($c, 'O rosto mudou no meio. Vamos de novo.', true);
            }
            $semelhanca = $temRosto ? static::semelhanca($c->codpessoa, $rosto['assinatura']) : null;
            if ($temRosto && ($semelhanca === null || $semelhanca < static::SEMELHANCA_MINIMA)) {
                $c->update(['tentativas' => $c->tentativas + 1]);
                Cache::forget($chave);
                return static::recusa($c, $c->tentativas < static::TENTATIVAS
                    ? 'O rosto não conferiu. Tente de novo, de frente e com boa luz.'
                    : static::MENSAGEM_RH, true);
            }
            if ($passo === 'frente') {
                $guardar(['passo' => 1, 'fotos' => $estado['fotos'], 'medidas' => $medidas, 'assinatura' => $rosto['assinatura']]);
                return static::avanca($c, $passos[1]);
            }
            // o fim: confirmado, com a selfie do fim guardada no documento (doc-11)
            $c->update([
                'confirmado' => Carbon::now(),
                'semelhanca' => $semelhanca === null ? null : round($semelhanca, 4),
                'modelorosto' => $semelhanca === null ? null : InsightFaceService::MODELO,
                'foto' => $c->operacao === static::OPERACAO_DOCUMENTO ? static::guardarFoto($c, $foto) : null,
                'aparelho' => $aparelho ? mb_substr($aparelho, 0, 500) : null,
                'ip' => $ip,
            ]);
            Cache::forget($chave);
            return ['confirmado' => true, 'passo' => null, 'mensagem' => null] + static::situacao($c);
        }

        // um gesto: a mesma pessoa da frente, com a cabeça virada para o lado pedido
        if (InsightFaceService::semelhanca($estado['assinatura'], $rosto['assinatura']) < RostoGestoService::MESMO_ROSTO) {
            Cache::forget($chave);
            return static::recusa($c, 'O rosto mudou no meio. Vamos de novo.', true);
        }
        if (!RostoGestoService::cumpriu($passo, $estado['medidas'], $medidas)) {
            return static::recusa($c, RostoGestoService::falta($passo));
        }
        $estado['passo']++;
        $guardar($estado);
        return static::avanca($c, $passos[$estado['passo']]);
    }

    /** O passo conferido: o próximo. */
    private static function avanca(RostoConfirmacao $c, string $proximo): array
    {
        return ['confirmado' => false, 'passo' => $proximo, 'mensagem' => null] + static::situacao($c);
    }

    /**
     * A foto que não deu: a mensagem e se a tela tem que começar de novo (do 'frente'). Depois
     * de contar a tentativa, a situação diz se acabou (recusado).
     */
    private static function recusa(RostoConfirmacao $c, string $mensagem, bool $recomecar = false): array
    {
        return ['confirmado' => false, 'passo' => $recomecar ? 'frente' : null, 'mensagem' => $mensagem]
            + static::situacao($c);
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

    /** Guarda a selfie (a foto do fim, em JPEG) em storage/app e devolve o caminho. */
    private static function guardarFoto(RostoConfirmacao $c, string $foto): string
    {
        abort_unless(
            strlen($foto) <= static::BYTES_FOTO && (@getimagesizefromstring($foto)['mime'] ?? null) === 'image/jpeg',
            422,
            'A selfie não chegou. Tente de novo.'
        );
        $caminho = "rosto-confirmacao/{$c->codrostoconfirmacao}.jpg";
        $dir = storage_path('app/rosto-confirmacao');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(storage_path("app/{$caminho}"), $foto);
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
