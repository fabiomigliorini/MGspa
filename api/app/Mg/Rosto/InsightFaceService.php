<?php

namespace Mg\Rosto;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;

/**
 * O reconhecimento facial pelo InsightFace Server (TASK-396), o container insightface do
 * docker-compose da api: o detector, o alinhamento, a prova de vida e a assinatura do rosto
 * são dele, na foto que o celular manda. O navegador não gera mais assinatura nenhuma: o
 * celular só guia a pessoa (o tamanho do rosto, o gesto) e manda a foto.
 *
 * A assinatura são os 512 números do modelo w600k_r50 (pacote buffalo_l), de norma 1: o
 * quanto dois rostos se parecem é a soma de a * b (o cosseno). Assinaturas de modelos
 * diferentes não se comparam: a coluna modelorosto diz de qual modelo é cada uma, e trocar
 * de modelo pede assinar a galeria de novo (php artisan rosto:assinar).
 *
 * O Server roda com a prova de vida em modo observe: devolve a assinatura junto com o
 * resultado da prova de vida, e quem decide é quem chama (exigirVivo). Na dúvida, recusa:
 * resposta sem a prova de vida, com outro modelo ou com outro tamanho de assinatura não vale.
 */
class InsightFaceService
{
    /** O modelo das assinaturas (tblpessoamidia, tblbatida, tblrostoconfirmacao: modelorosto). */
    const MODELO = 'insightface-w600k_r50';

    /** O arquivo do modelo de reconhecimento que o Server tem que estar usando. */
    const ARQUIVO_MODELO = 'w600k_r50.onnx';

    const TAMANHO_ASSINATURA = 512;

    /**
     * A nota mínima da prova de vida (0 a 1). Rosto de verdade na câmera do celular do ponto
     * deu acima de 0,99 nas fotos da produção (TASK-396); é o "standard" do Server.
     */
    const PROVA_DE_VIDA = 0.95;

    /** Quanto espera o Server (ele atende 4 fotos por vez na CPU; as outras fazem fila). */
    const SEGUNDOS = 15;

    const MENSAGEM_AFASTAR = 'Afaste um pouco o rosto da câmera e deixe ele no meio da tela.';
    const MENSAGEM_VIVO = 'Não consegui confirmar o rosto. Olhe para a câmera, com luz no rosto.';
    const MENSAGEM_SEM_ROSTO = 'Não achei rosto na foto.';

    /**
     * Lê o rosto de uma imagem (o conteúdo do arquivo: JPEG, PNG ou WebP): o maior rosto da
     * imagem, com a assinatura, os 5 pontos (olho esquerdo e direito da imagem, nariz, canto
     * esquerdo e direito da boca, em pixels), a caixa, o tamanho da imagem e a prova de vida.
     * Sem rosto, recusa com 422; sem o Server, 503.
     *
     * @return array{assinatura: float[], pontos: array, caixa: array, vivo: ?array}
     */
    public static function ler(string $conteudo, string $nome = 'rosto.jpg'): array
    {
        $chave = (string) config('services.insightface.key');
        static::recusar(503, 'indisponivel', 'O reconhecimento facial não está configurado. Avise o suporte.', $chave === '');
        try {
            $resposta = Http::withToken($chave)
                ->timeout(static::SEGUNDOS)
                ->acceptJson()
                ->attach('image', $conteudo, $nome)
                ->post(rtrim((string) config('services.insightface.url'), '/') . '/v1/embeddings');
        } catch (ConnectionException $e) {
            report($e);
            static::recusar(503, 'indisponivel', 'O reconhecimento facial não respondeu. Tente de novo em instantes.');
        }

        if (!$resposta->successful()) {
            $codigo = (string) $resposta->json('error.code');
            if ($codigo === 'face_not_found') {
                static::recusar(422, 'semrosto', static::MENSAGEM_SEM_ROSTO);
            }
            if (in_array($codigo, ['invalid_image', 'image_too_large', 'request_too_large'], true) || $resposta->status() === 413) {
                static::recusar(422, 'imagem', 'A foto não chegou inteira. Tente de novo.');
            }
            // chave errada, Server ocupado ou com defeito: nada que a pessoa resolva
            report(new \RuntimeException("InsightFace {$resposta->status()} {$codigo} " . $resposta->json('request_id')));
            static::recusar(503, 'indisponivel', $resposta->status() === 503
                ? 'O reconhecimento facial está ocupado. Tente de novo em instantes.'
                : 'O reconhecimento facial não respondeu direito. Avise o suporte.');
        }

        $rosto = $resposta->json('faces.0');
        static::recusar(422, 'semrosto', static::MENSAGEM_SEM_ROSTO, !is_array($rosto));
        static::conferirModelo((array) $resposta->json('model'), (array) ($rosto['embedding'] ?? []));

        return [
            'assinatura' => array_map('floatval', $rosto['embedding']),
            'pontos' => array_map(fn ($p) => [(float) $p[0], (float) $p[1]], (array) ($rosto['landmarks'] ?? [])),
            'caixa' => (array) ($rosto['bbox']['normalized'] ?? []),
            // nulo: o Server não avaliou (prova de vida desligada); exigirVivo recusa
            'vivo' => isset($rosto['liveness']) ? [
                'situacao' => (string) ($rosto['liveness']['status'] ?? ''),
                'nota' => isset($rosto['liveness']['live_score']) ? (float) $rosto['liveness']['live_score'] : null,
            ] : null,
        ];
    }

    /** A foto de rosto guardada (o original da mídia): sem prova de vida, que é do RH. */
    public static function lerArquivo(string $caminho): array
    {
        static::recusar(422, 'semrosto', 'Não achei o arquivo da foto.', !is_file($caminho));
        return static::ler((string) file_get_contents($caminho), basename($caminho));
    }

    /**
     * O rosto da câmera tem que estar vivo: recusa a foto de foto, a tela de celular e a
     * foto de perto demais (sem imagem em volta do rosto, o Server não avalia).
     */
    public static function exigirVivo(array $rosto): void
    {
        $vivo = $rosto['vivo'] ?? null;
        static::recusar(503, 'indisponivel', 'A prova de vida do reconhecimento facial está desligada. Avise o suporte.', $vivo === null);
        static::recusar(422, 'afastar', static::MENSAGEM_AFASTAR, $vivo['situacao'] === 'input_rejected');
        static::recusar(422, 'vivo', static::MENSAGEM_VIVO,
            $vivo['situacao'] !== 'ok' || $vivo['nota'] === null || $vivo['nota'] < static::PROVA_DE_VIDA);
    }

    /** A nota da prova de vida, para guardar (nula quando o Server não avaliou). */
    public static function notaVivo(array $rosto): ?float
    {
        $nota = $rosto['vivo']['nota'] ?? null;
        return $nota === null ? null : round((float) $nota, 4);
    }

    /** O vetor do Postgres ({0.1,-0.2,...}) da assinatura, conferida: 512 números de norma 1. */
    public static function vetor(array $assinatura): string
    {
        $soma = 0.0;
        $nums = [];
        foreach ($assinatura as $v) {
            abort_unless(is_numeric($v) && is_finite((float) $v), 422, 'Assinatura do rosto inválida.');
            $soma += $v * $v;
            $nums[] = sprintf('%.7F', (float) $v);
        }
        abort_unless(
            count($nums) === static::TAMANHO_ASSINATURA && abs(sqrt($soma) - 1) <= 0.01,
            422,
            'Assinatura do rosto inválida.'
        );
        return '{' . implode(',', $nums) . '}';
    }

    /** O quanto dois rostos se parecem (cosseno entre assinaturas de norma 1). */
    public static function semelhanca(array $a, array $b): float
    {
        if (count($a) !== count($b) || !$a) {
            return 0.0;
        }
        $soma = 0.0;
        foreach ($a as $i => $v) {
            $soma += $v * $b[$i];
        }
        return $soma;
    }

    /**
     * O giro da cabeça pelos 5 pontos, na imagem como a câmera manda (sem o espelho da tela),
     * em distâncias entre os olhos, depois de desfazer a inclinação de lado:
     *  - virada: o nariz para a direita da imagem é a pessoa virando para a esquerda DELA
     *    (positivo); a mesma conta da tela (components/midia/rosto.js);
     *  - inclinacao: o nariz abaixo da linha dos olhos; levantar a cabeça diminui.
     *
     * @return array{virada: float, inclinacao: float}|null
     */
    public static function medidas(array $pontos): ?array
    {
        if (count($pontos) < 5) {
            return null;
        }
        [$olhoE, $olhoD, $nariz] = $pontos;
        $dx = $olhoD[0] - $olhoE[0];
        $dy = $olhoD[1] - $olhoE[1];
        $distancia = sqrt($dx * $dx + $dy * $dy);
        if ($distancia <= 0) {
            return null;
        }
        // gira tudo para a linha dos olhos ficar na horizontal
        $cos = $dx / $distancia;
        $sen = $dy / $distancia;
        $meioX = ($olhoE[0] + $olhoD[0]) / 2;
        $meioY = ($olhoE[1] + $olhoD[1]) / 2;
        $nx = $nariz[0] - $meioX;
        $ny = $nariz[1] - $meioY;
        return [
            'virada' => round(($nx * $cos + $ny * $sen) / $distancia, 4),
            'inclinacao' => round((-$nx * $sen + $ny * $cos) / $distancia, 4),
        ];
    }

    /** O Server tem que estar com o modelo das assinaturas guardadas, e a assinatura inteira. */
    private static function conferirModelo(array $modelo, array $assinatura): void
    {
        $reconhecimento = collect($modelo['models'] ?? [])->firstWhere('task', 'face_recognition');
        $certo = ($reconhecimento['file'] ?? null) === static::ARQUIVO_MODELO
            && (int) ($modelo['embedding_dimension'] ?? 0) === static::TAMANHO_ASSINATURA
            && count($assinatura) === static::TAMANHO_ASSINATURA;
        if (!$certo) {
            report(new \RuntimeException('InsightFace com outro modelo: ' . json_encode($reconhecimento)));
        }
        static::recusar(503, 'modelo', 'O reconhecimento facial está com outro modelo. Avise o suporte.', !$certo);
    }

    /**
     * Recusa com a mensagem e o motivo (a tela decide o que mostrar pelo motivo: afastar,
     * vivo, semrosto, imagem, modelo, indisponivel). Sem a condição, recusa sempre.
     */
    public static function recusar(int $status, string $motivo, string $mensagem, bool $se = true): void
    {
        if ($se) {
            throw new HttpResponseException(response()->json(['message' => $mensagem, 'motivo' => $motivo], $status));
        }
    }
}
