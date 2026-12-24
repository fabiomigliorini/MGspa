<?php

namespace Mg\Midia;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\EncodedImageInterface;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * Motor de imagens midia (TASK-82): grava o original, gera os tamanhos, monta a
 * URL e cuida da lixeira. Nao sabe de dono (pessoa, produto...): quem amarra a
 * midia ao dono e' o service do dono (PessoaMidiaService).
 *
 * Disco (config filesystems.disks.midia.root, /opt/www/Arquivos/Midia):
 *   original/ab/cd/{uuid}.{jpg|png|webp}
 *   publico/ab/cd/{uuid}/{tamanho}.webp   <- o nginx entrega direto
 *   privado/ab/cd/{uuid}/{tamanho}.webp   <- so pelo Laravel, com o link assinado
 * ab/cd = os 4 primeiros caracteres do uuid, so no disco.
 */
class MidiaService
{
    // qualidade do original quando ele precisa ser regravado (reduzido ao teto)
    const QUALIDADE_ORIGINAL = 90;
    // qualidade do original compacto (MidiaTipo::compacto), sempre em WebP
    const QUALIDADE_COMPACTA = 60;
    // qualidade dos tamanhos gerados
    const QUALIDADE_TAMANHO = 82;
    // dias na lixeira antes de apagar de vez
    const DIAS_LIXEIRA = 30;
    // dias sem uso para um tamanho gerado ser apagado
    const DIAS_SEM_USO = 30;

    public static function raiz(): string
    {
        return rtrim(config('filesystems.disks.midia.root'), '/');
    }

    private static function subpasta(string $uuid): string
    {
        return substr($uuid, 0, 2) . '/' . substr($uuid, 2, 2);
    }

    public static function caminhoOriginal(Midia $midia): string
    {
        return static::raiz() . '/original/' . static::subpasta($midia->uuid)
            . "/{$midia->uuid}.{$midia->extensao}";
    }

    public static function pastaTamanhos(Midia $midia): string
    {
        return static::raiz() . '/' . $midia->tipo->palavra() . '/'
            . static::subpasta($midia->uuid) . '/' . $midia->uuid;
    }

    public static function caminhoTamanho(Midia $midia, MidiaTamanho $tamanho): string
    {
        return static::pastaTamanhos($midia) . "/{$tamanho->value}.webp";
    }

    private static function manager(): ImageManager
    {
        return ImageManager::usingDriver(GdDriver::class);
    }

    /**
     * Grava uma imagem nova. O arquivo e' a foto ja cortada pelo editor
     * (MgUpload): fica no formato em que veio (jpg, png ou webp), sem EXIF (o
     * GD nao grava metadado), na posicao certa e reduzida ao teto do tipo.
     */
    public static function criar(string $arquivo, MidiaTipo $tipo): Midia
    {
        $info = @getimagesize($arquivo);
        $extensao = match ($info['mime'] ?? null) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new Exception('A imagem precisa ser JPG, PNG ou WebP.'),
        };
        if ($tipo->compacto()) {
            $extensao = 'webp';
        }

        $imagem = static::manager()->decodePath($arquivo);
        $imagem->orient();
        $imagem->scaleDown($tipo->teto(), $tipo->teto());

        $midia = new Midia([
            'uuid' => (string) Str::uuid(),
            'tipo' => $tipo,
            'extensao' => $extensao,
        ]);
        $destino = static::caminhoOriginal($midia);

        // regrava sempre, mesmo dentro do teto: e' o que tira o EXIF
        $qualidade = $tipo->compacto() ? self::QUALIDADE_COMPACTA : self::QUALIDADE_ORIGINAL;
        static::gravar(static::codificarOriginal($imagem, $extensao, $qualidade), $destino);

        $midia->largura = $imagem->width();
        $midia->altura = $imagem->height();
        $midia->bytes = filesize($destino);
        $midia->save();
        return $midia;
    }

    private static function codificarOriginal(ImageInterface $imagem, string $extensao, int $qualidade): EncodedImageInterface
    {
        return $imagem->encode(match ($extensao) {
            'png' => new PngEncoder(),
            'webp' => new WebpEncoder(quality: $qualidade),
            default => new JpegEncoder(quality: $qualidade),
        });
    }

    /**
     * Caminho do tamanho pedido, gerado na primeira vez, com trava para dois
     * pedidos ao mesmo tempo nao gerarem duas vezes.
     */
    public static function arquivoTamanho(Midia $midia, MidiaTamanho $tamanho): string
    {
        $destino = static::caminhoTamanho($midia, $tamanho);
        if (is_file($destino)) {
            return $destino;
        }

        return Cache::lock("midia:{$midia->uuid}:{$tamanho->value}", 60)->block(30, function () use ($midia, $tamanho, $destino) {
            if (is_file($destino)) {
                return $destino;
            }
            $imagem = static::manager()->decodePath(static::caminhoOriginal($midia));
            if ($lado = $tamanho->lado()) {
                $imagem->scaleDown($lado, $lado);
            }
            static::gravar($imagem->encode(new WebpEncoder(quality: self::QUALIDADE_TAMANHO)), $destino);
            return $destino;
        });
    }

    /**
     * Um tamanho de uma imagem da lixeira, gerado na memoria: nao vai para o
     * disco, senao o nginx voltaria a entregar a publica excluida.
     */
    public static function tamanhoLixeira(Midia $midia, MidiaTamanho $tamanho): string
    {
        $imagem = static::manager()->decodePath(static::caminhoOriginal($midia));
        $lado = $tamanho->lado();
        if ($lado !== null) {
            $imagem->scaleDown($lado, $lado);
        }
        return $imagem->encode(new WebpEncoder(quality: self::QUALIDADE_TAMANHO))->toString();
    }

    /**
     * Grava num .tmp e renomeia: quem le nunca pega o arquivo pela metade.
     */
    private static function gravar(EncodedImageInterface $codificada, string $destino): void
    {
        static::criarPasta(dirname($destino));
        $tmp = $destino . '.' . Str::random(8) . '.tmp';
        file_put_contents($tmp, $codificada->toString());
        @chmod($tmp, 0664);
        if (!rename($tmp, $destino)) {
            @unlink($tmp);
            throw new Exception("Não foi possível gravar a imagem em {$destino}.");
        }
    }

    private static function criarPasta(string $pasta): void
    {
        if (is_dir($pasta)) {
            return;
        }
        static::criarPasta(dirname($pasta));
        if (!@mkdir($pasta, 0775) && !is_dir($pasta)) {
            throw new Exception("Não foi possível criar a pasta {$pasta}.");
        }
        @chmod($pasta, 0775);
    }

    /**
     * O link assinado vence a meia-noite do dia seguinte: vale entre 24 e 48
     * horas, e a URL se repete o dia inteiro (o navegador aproveita o cache).
     */
    public static function expiracao(): Carbon
    {
        return Carbon::today()->addDays(2);
    }

    /**
     * A URL pronta do tamanho: a publica sem assinatura, a privada assinada.
     * O front nunca monta endereco de imagem.
     */
    public static function url(Midia $midia, MidiaTamanho $tamanho = MidiaTamanho::THUMB): string
    {
        $parametros = ['uuid' => $midia->uuid, 'arquivo' => "{$tamanho->value}.webp"];
        if ($midia->tipo->publico()) {
            return route('midia.publico', $parametros);
        }
        return URL::temporarySignedRoute('midia.privado', static::expiracao(), $parametros);
    }

    /**
     * As URLs de todos os tamanhos.
     */
    public static function urls(Midia $midia): array
    {
        $ret = [];
        foreach (MidiaTamanho::cases() as $tamanho) {
            $ret[$tamanho->value] = static::url($midia, $tamanho);
        }
        return $ret;
    }

    /**
     * Manda para a lixeira. Os tamanhos ja gerados saem do disco na hora: o
     * nginx deixa de entregar a publica e o Laravel recusa a excluida.
     */
    public static function excluir(Midia $midia): Midia
    {
        if (empty($midia->inativo)) {
            $midia->update(['inativo' => Carbon::now()]);
        }
        static::apagarTamanhos($midia);
        return $midia;
    }

    public static function restaurar(Midia $midia): Midia
    {
        $midia->update(['inativo' => null]);
        return $midia;
    }

    /**
     * Apaga de vez: original, tamanhos e a linha (a ligacao com o dono sai
     * junto, pelo ON DELETE CASCADE).
     */
    public static function apagar(Midia $midia): void
    {
        static::apagarTamanhos($midia);
        @unlink(static::caminhoOriginal($midia));
        $midia->delete();
    }

    private static function apagarTamanhos(Midia $midia): void
    {
        $pasta = static::pastaTamanhos($midia);
        if (!is_dir($pasta)) {
            return;
        }
        foreach (glob("{$pasta}/*") ?: [] as $arquivo) {
            @unlink($arquivo);
        }
        @rmdir($pasta);
    }

    /**
     * Apaga de vez o que esta na lixeira ha mais de 30 dias. Devolve quantas.
     */
    public static function esvaziarLixeira(): int
    {
        $limite = Carbon::now()->subDays(self::DIAS_LIXEIRA);
        $qtd = 0;
        Midia::whereNotNull('inativo')
            ->where('inativo', '<', $limite)
            ->orderBy('codmidia')
            ->chunkById(200, function ($midias) use (&$qtd) {
                foreach ($midias as $midia) {
                    static::apagar($midia);
                    $qtd++;
                }
            }, 'codmidia');
        return $qtd;
    }

    /**
     * Apaga os tamanhos gerados que ninguem pediu nos ultimos 30 dias, pela
     * data de acesso do arquivo (o relatime do ext4 atualiza uma vez por dia;
     * com noatime nao funciona). O original nunca sai por aqui: o tamanho
     * nasce de novo no proximo pedido. Devolve quantos arquivos apagou.
     */
    public static function limparTamanhos(): int
    {
        $limite = Carbon::now()->subDays(self::DIAS_SEM_USO)->getTimestamp();
        $limiteTmp = Carbon::now()->subDay()->getTimestamp();
        $qtd = 0;
        foreach (['publico', 'privado'] as $palavra) {
            $raiz = static::raiz() . "/{$palavra}";
            if (!is_dir($raiz)) {
                continue;
            }
            $iterador = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterador as $item) {
                $caminho = $item->getPathname();
                if ($item->isDir()) {
                    // pasta do uuid que ficou vazia
                    @rmdir($caminho);
                    continue;
                }
                $tmp = str_ends_with($caminho, '.tmp');
                if (($tmp && $item->getMTime() < $limiteTmp) || (!$tmp && $item->getATime() < $limite)) {
                    if (@unlink($caminho)) {
                        $qtd++;
                    }
                }
            }
        }
        return $qtd;
    }
}
