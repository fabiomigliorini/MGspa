<?php

namespace Mg\Rh;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mg\Usuario\Usuario;

/**
 * PDFs do escritório guardados no lote da folha (TASK-291).
 *
 * Mesmo jeito dos anexos da pessoa (PessoaAnexoService): uma pasta por lote no
 * disco `folha-pagamento`, com `ativos/`, `inativos/` (a lixeira) e um
 * `indice.json` com o nome original, o tamanho e quem guardou. Não há tabela.
 *
 * O PDF importado na tela do lote ainda não tem lote: o Importar PDF guarda uma
 * cópia em `_temporarios/` e devolve o código dela; ao gravar o lote, essas
 * cópias são movidas para a pasta dele. Temporário com mais de um dia é apagado
 * na próxima importação.
 */
class FolhaPagamentoArquivoService
{
    const DISCO = 'folha-pagamento';
    const TEMPORARIOS = '_temporarios';
    const STATUS = ['ativos', 'inativos'];
    const REGEX_TEMPORARIO = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    protected static function disco()
    {
        return Storage::disk(static::DISCO);
    }

    public static function diretorio(int $codfolhapagamento): string
    {
        return (string) $codfolhapagamento;
    }

    // --- TEMPORÁRIOS (PDF importado antes de o lote existir) ---

    public static function guardarTemporario(string $caminhoUpload): string
    {
        static::limparTemporarios();
        $temporario = (string) Str::uuid();
        static::disco()->put(static::TEMPORARIOS . "/{$temporario}.pdf", file_get_contents($caminhoUpload));
        return $temporario;
    }

    protected static function limparTemporarios(): void
    {
        $limite = time() - 86400;
        foreach (static::disco()->files(static::TEMPORARIOS) as $arquivo) {
            if (static::disco()->lastModified($arquivo) < $limite) {
                static::disco()->delete($arquivo);
            }
        }
    }

    /**
     * Move para o lote os PDFs importados na tela ($pdfs: [{temporario, nome}]).
     * Confere todos antes de mover o primeiro: se um sumiu, nada é movido.
     */
    public static function salvarTemporarios(int $codfolhapagamento, array $pdfs): void
    {
        $origens = [];
        foreach ($pdfs as $pdf) {
            $temporario = (string) ($pdf['temporario'] ?? '');
            $origem = static::TEMPORARIOS . "/{$temporario}.pdf";
            if (!preg_match(static::REGEX_TEMPORARIO, $temporario) || !static::disco()->exists($origem)) {
                throw new \Exception(
                    'O PDF "' . ($pdf['nome'] ?? '') . '" importado na tela não está mais no servidor. Importe de novo antes de gravar.'
                );
            }
            $origens[] = [$origem, (string) ($pdf['nome'] ?? 'holerites.pdf')];
        }

        foreach ($origens as [$origem, $nomeOriginal]) {
            static::guardar($codfolhapagamento, $nomeOriginal, fn ($destino) => static::disco()->move($origem, $destino));
        }
    }

    // --- PDFs DO LOTE ---

    public static function adicionar(int $codfolhapagamento, UploadedFile $arquivo): void
    {
        static::guardar(
            $codfolhapagamento,
            $arquivo->getClientOriginalName(),
            fn ($destino) => static::disco()->put($destino, file_get_contents($arquivo->getRealPath()))
        );
    }

    /**
     * Grava em ativos/ com um nome único e registra no índice. $gravar recebe o
     * caminho de destino e faz a cópia ou a movimentação.
     */
    protected static function guardar(int $codfolhapagamento, string $nomeOriginal, callable $gravar): void
    {
        $dir = static::diretorio($codfolhapagamento);
        $base = Str::slug(pathinfo($nomeOriginal, PATHINFO_FILENAME)) ?: 'holerites';
        $nome = uniqid() . '-' . Str::limit($base, 80, '') . '.pdf';
        $destino = "{$dir}/ativos/{$nome}";

        $gravar($destino);

        $indice = static::indice($dir);
        $agora = date('Y-m-d H:i:s');
        $codusuario = Auth::user()->codusuario ?? null;
        $indice['ativos'][$nome] = [
            'label' => $nomeOriginal,
            'tamanho' => static::disco()->size($destino),
            'codusuariocriacao' => $codusuario,
            'criacao' => $agora,
            'codusuarioalteracao' => $codusuario,
            'alteracao' => $agora,
        ];
        static::salvarIndice($dir, $indice);
    }

    public static function listagem(int $codfolhapagamento): array
    {
        $indice = static::indice(static::diretorio($codfolhapagamento));
        $usuarios = [];
        $ret = [];
        foreach (static::STATUS as $status) {
            $ret[$status] = [];
            foreach ($indice[$status] as $nome => $dados) {
                $cod = $dados['codusuarioalteracao'] ?? $dados['codusuariocriacao'] ?? null;
                if ($cod && !array_key_exists($cod, $usuarios)) {
                    $usuarios[$cod] = optional(Usuario::find($cod))->usuario;
                }
                $ret[$status][] = array_merge($dados, [
                    'nome' => $nome,
                    'usuario' => $cod ? $usuarios[$cod] : null,
                ]);
            }
            // mais novo primeiro
            usort($ret[$status], fn ($a, $b) => strcmp($b['alteracao'] ?? '', $a['alteracao'] ?? ''));
        }
        return $ret;
    }

    // Manda para a lixeira (inativos/).
    public static function inativar(int $codfolhapagamento, string $nome): void
    {
        static::mover($codfolhapagamento, $nome, 'ativos', 'inativos');
    }

    // Tira da lixeira.
    public static function ativar(int $codfolhapagamento, string $nome): void
    {
        static::mover($codfolhapagamento, $nome, 'inativos', 'ativos');
    }

    // Exclui de vez: só o que já está na lixeira.
    public static function excluir(int $codfolhapagamento, string $nome): void
    {
        $dir = static::diretorio($codfolhapagamento);
        $indice = static::indice($dir);
        if (!isset($indice['inativos'][$nome])) {
            throw new \Exception('Só se exclui de vez um PDF que está na lixeira.');
        }
        static::disco()->delete("{$dir}/inativos/{$nome}");
        unset($indice['inativos'][$nome]);
        static::salvarIndice($dir, $indice);
    }

    public static function response(int $codfolhapagamento, string $status, string $nome)
    {
        $dir = static::diretorio($codfolhapagamento);
        $indice = static::indice($dir);
        if (!in_array($status, static::STATUS) || !isset($indice[$status][$nome])) {
            abort(404, 'PDF não encontrado.');
        }
        $label = $indice[$status][$nome]['label'] ?? $nome;
        return static::disco()->response("{$dir}/{$status}/{$nome}", $label, [
            'Content-Type' => 'application/pdf',
        ], 'inline');
    }

    protected static function mover(int $codfolhapagamento, string $nome, string $de, string $para): void
    {
        $dir = static::diretorio($codfolhapagamento);
        $indice = static::indice($dir);
        if (!isset($indice[$de][$nome])) {
            throw new \Exception('PDF não encontrado.');
        }
        static::disco()->move("{$dir}/{$de}/{$nome}", "{$dir}/{$para}/{$nome}");
        $dados = $indice[$de][$nome];
        $dados['codusuarioalteracao'] = Auth::user()->codusuario ?? null;
        $dados['alteracao'] = date('Y-m-d H:i:s');
        unset($indice[$de][$nome]);
        $indice[$para][$nome] = $dados;
        static::salvarIndice($dir, $indice);
    }

    protected static function indice(string $dir): array
    {
        $indice = [];
        if (static::disco()->exists("{$dir}/indice.json")) {
            $indice = json_decode(static::disco()->get("{$dir}/indice.json"), true) ?: [];
        }
        return [
            'ativos' => $indice['ativos'] ?? [],
            'inativos' => $indice['inativos'] ?? [],
        ];
    }

    protected static function salvarIndice(string $dir, array $indice): void
    {
        static::disco()->put("{$dir}/indice.json", json_encode($indice, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}
