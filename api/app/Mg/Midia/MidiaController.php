<?php

namespace Mg\Midia;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Mg\MgController;

/**
 * Entrega das imagens (TASK-82), em routes/web.php, sem o prefixo /api:
 *   /midia/publico/{uuid}/{tamanho}.webp   o nginx entrega do disco; so cai
 *                                           aqui quando o tamanho ainda nao
 *                                           foi gerado
 *   /midia/privado/{uuid}/{tamanho}.webp?expires=...&signature=...
 *                                           sempre aqui: confere a assinatura
 * A palavra tem que bater com o tipo da imagem; excluida (lixeira) = 404.
 */
class MidiaController extends MgController
{
    private static function midiaAtiva(string $uuid, bool $publico): Midia
    {
        $midia = Midia::where('uuid', $uuid)->whereNull('inativo')->first();
        if (!$midia || $midia->tipo->publico() !== $publico) {
            abort(404);
        }
        return $midia;
    }

    private static function tamanho(string $arquivo): MidiaTamanho
    {
        $tamanho = MidiaTamanho::tryFrom(basename($arquivo, '.webp'));
        if (!$tamanho) {
            abort(404);
        }
        return $tamanho;
    }

    public function publico(string $uuid, string $arquivo)
    {
        $midia = static::midiaAtiva($uuid, true);
        $caminho = MidiaService::arquivoTamanho($midia, static::tamanho($arquivo));
        return response()->file($caminho, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    public function privado(Request $request, string $uuid, string $arquivo)
    {
        if (!$request->hasValidSignature()) {
            abort(403, 'Link vencido ou inválido.');
        }
        $midia = static::midiaAtiva($uuid, false);
        $caminho = MidiaService::arquivoTamanho($midia, static::tamanho($arquivo));
        // o navegador guarda ate o link vencer: a URL do dia seguinte e' outra
        $segundos = max(0, (int) $request->query('expires') - Carbon::now()->getTimestamp());
        return response()->file($caminho, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => "private, max-age={$segundos}, immutable",
            // o editor le o full por fetch para girar ou cortar; a assinatura ja e' a senha
            'Access-Control-Allow-Origin' => '*',
        ]);
    }
}
