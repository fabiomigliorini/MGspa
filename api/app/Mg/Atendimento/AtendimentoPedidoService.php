<?php

namespace Mg\Atendimento;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Mg\Filial\SetorService;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Usuario\Usuario;
use Smalot\PdfParser\Config as PdfConfig;
use Smalot\PdfParser\Parser as PdfParser;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pedido de cópias pelo celular (TASK-324). O cliente abre o link do setor (o QR do totem, o link
 * que o setor divulga ou a lista da página inicial, só dos setores com fila), manda os arquivos,
 * escolhe as opções de cada um e envia. Quem leu o QR do totem já está na loja: o pedido entra
 * na fila ao enviar. Os outros tocam "Já estou na loja" quando chegam. A senha é preferencial se
 * ele marcou; normal com acabamento ou acima do limite de páginas; senão rápido.
 *
 * O preço é estimado pelos produtos de cópias no cadastro (config mg.atendimento): a faixa A, B
 * ou C sai do total de cada papel no pedido. O atendente confere no balcão.
 */
class AtendimentoPedidoService
{
    const DISK = 'atendimento';

    // a prova de presenca que o QR do totem da' vale tanto (o cliente monta o pedido na loja)
    const PRESENCA_MINUTOS = 60;

    // arquivo que subiu e nao virou pedido: a rotina apaga no dia seguinte
    const HORAS_ARQUIVO_SEM_PEDIDO = 24;

    // o maior arquivo, em KB: cabe no upload_max_filesize do PHP (16M) e no nginx (20M). O celular
    // recebe o limite e recusa antes de subir, porque acima do nginx a resposta nem chega a ele.
    const TAMANHO_MAXIMO_KB = 16384;

    const SITUACAO_ABERTO = 'aberto';
    const SITUACAO_FILA = 'fila';
    const SITUACAO_CHAMADO = 'chamado';
    const SITUACAO_PRONTO = 'pronto';
    const SITUACAO_ATENDIDO = 'atendido';
    const SITUACAO_CANCELADO = 'cancelado';

    // ------------------------------------------------------------------
    // O setor
    // ------------------------------------------------------------------

    /** O setor do link: o nome no endereço (/copias/setor/centro, TASK-367) ou o número. */
    public static function codsetorDoLink(string $setor): int
    {
        if (ctype_digit($setor)) {
            return (int) $setor;
        }
        $codsetor = DB::selectOne('select codsetor from tblsetor where slug = ?', [$setor])?->codsetor;
        abort_unless($codsetor, 404, 'Setor não encontrado. Confira o link ou leia de novo o QR do totem.');
        return (int) $codsetor;
    }

    /** O setor do link, que precisa ter fila, com a unidade, a posição dela e o endereço da loja. */
    public static function exigirSetor(int $codsetor): object
    {
        $setor = static::setorComEndereco($codsetor, true);
        abort_unless($setor, 404, 'Setor não encontrado. Confira o link ou leia de novo o QR do totem.');
        return $setor;
    }

    /**
     * O setor com a unidade e o endereço da loja. A página do atendimento abre mesmo depois que o
     * setor deixou de ter fila: só o link novo exige a fila ($fila).
     */
    protected static function setorComEndereco(int $codsetor, bool $fila): ?object
    {
        return DB::selectOne('
            select s.codsetor, s.setor, s.slug, u.codunidadenegocio, u.descricao as unidade, u.latitude, u.longitude,
                p.endereco, p.numero, p.cep, c.cidade, e.sigla as uf
            from tblsetor s
            join tblunidadenegocio u on u.codunidadenegocio = s.codunidadenegocio
            left join tblfilial f on f.codfilial = u.codfilial
            left join tblpessoa p on p.codpessoa = f.codpessoa
            left join tblcidade c on c.codcidade = p.codcidade
            left join tblestado e on e.codestado = c.codestado
            where s.codsetor = :codsetor
        ' . ($fila ? '
            and s.indicadorfila
            and s.inativo is null
            and u.inativo is null
        ' : ''), ['codsetor' => $codsetor]);
    }

    /**
     * Os setores com fila, para o cliente escolher na página inicial. A distância é conta do
     * celular: a localização dele não vem para cá.
     */
    public static function setores(): array
    {
        return array_map(fn($s) => [
            'codsetor' => (int) $s->codsetor,
            'setor' => $s->setor,
            // o nome no endereço: /copias/setor/centro (TASK-367)
            'slug' => $s->slug,
            'unidade' => $s->unidade,
            'latitude' => $s->latitude !== null ? (float) $s->latitude : null,
            'longitude' => $s->longitude !== null ? (float) $s->longitude : null,
        ], DB::select('
            select s.codsetor, s.setor, s.slug, u.descricao as unidade, u.latitude, u.longitude
            from tblsetor s
            join tblunidadenegocio u on u.codunidadenegocio = s.codunidadenegocio
            where s.indicadorfila
            and s.inativo is null
            and u.inativo is null
            order by s.setor
        '));
    }

    /** O que o passo a passo precisa: o setor, o catálogo com o preço da faixa A e as regras. */
    public static function setor(int $codsetor, ?string $codigoPresenca): array
    {
        $setor = static::exigirSetor($codsetor);
        $config = config('mg.atendimento');
        $barrasA = [];
        foreach ($config['papeis'] as $papel) {
            foreach ($papel['barras'] as $faixas) {
                $barrasA[] = $faixas['A'];
            }
        }
        foreach ($config['encadernacao'] as $kits) {
            foreach ($kits as $barras) {
                $barrasA[] = $barras;
            }
        }
        foreach ($config['plastificacao'] as $faixas) {
            $barrasA[] = $faixas['A'];
        }
        $produtos = static::produtos($barrasA);
        $papeis = [];
        foreach ($config['papeis'] as $chave => $papel) {
            $temCor = isset($papel['barras']['pb']);
            $papeis[] = [
                'papel' => $chave,
                'descricao' => $papel['descricao'],
                'tamanho' => $papel['tamanho'],
                'frenteverso' => (bool) $papel['frenteverso'],
                // leva foto (montagem de fotos): o sulfite nao
                'foto' => (bool) ($papel['foto'] ?? true),
                'temcor' => $temCor,
                // ate' quantas folhas por copia encaderna; null, nao encaderna
                'encadernacaofolhas' => isset($config['encadernacao'][$papel['tamanho']])
                    ? max(array_keys($config['encadernacao'][$papel['tamanho']]))
                    : null,
                // o kit de encadernacao de cada faixa de folhas (um por copia), do menor ao maior
                'encadernacao' => array_map(
                    fn($ate, $barras) => ['folhas' => (int) $ate, 'preco' => $produtos[$barras]->preco ?? null],
                    array_keys($config['encadernacao'][$papel['tamanho']] ?? []),
                    $config['encadernacao'][$papel['tamanho']] ?? []
                ),
                // a plastificacao de uma folha na faixa A (a mais cara); null, nao plastifica
                'plastificacao' => isset($config['plastificacao'][$papel['tamanho']])
                    ? ($produtos[$config['plastificacao'][$papel['tamanho']]['A']]->preco ?? null)
                    : null,
                // o preco da pagina na faixa A (a mais cara): "a partir de" sai do orcamento
                'preco' => $temCor
                    ? [
                        'pb' => $produtos[$papel['barras']['pb']['A']]->preco ?? null,
                        'cor' => $produtos[$papel['barras']['cor']['A']]->preco ?? null,
                    ]
                    : ['unico' => $produtos[$papel['barras']['unico']['A']]->preco ?? null],
            ];
        }
        return [
            'codsetor' => (int) $setor->codsetor,
            'setor' => $setor->setor,
            'unidade' => $setor->unidade,
            'latitude' => $setor->latitude !== null ? (float) $setor->latitude : null,
            'longitude' => $setor->longitude !== null ? (float) $setor->longitude : null,
            // o endereco da loja (o da filial), para o cliente abrir no app de mapa
            'endereco' => $setor->endereco,
            'numero' => $setor->numero,
            'cep' => $setor->cep,
            'cidade' => $setor->cidade,
            'uf' => $setor->uf,
            'raio' => (int) $config['raio'],
            'rapidopaginas' => (int) $config['rapido_paginas'],
            'faixas' => $config['faixas'],
            'tamanhomaximo' => static::TAMANHO_MAXIMO_KB * 1024,
            'papeis' => $papeis,
            // acima de tantas folhas plastificadas no pedido, a folha sai mais barata
            'plastificacaob' => (int) $config['plastificacao_b'],
            // leu o QR do totem: a prova de que esta' na loja, para o "Ja estou na loja"
            'presenca' => $codigoPresenca ? static::presencaPeloCodigo($codsetor, $codigoPresenca) : null,
        ];
    }

    // ------------------------------------------------------------------
    // O QR do totem: troca a cada minuto e prova que o cliente está na loja
    // ------------------------------------------------------------------

    protected static function assinar(string $texto): string
    {
        return hash_hmac('sha256', $texto, (string) config('app.key'));
    }

    /** O código do QR do totem num minuto. */
    public static function codigoMinuto(int $codsetor, int $minuto): string
    {
        return substr(static::assinar("atendimento-totem|{$codsetor}|{$minuto}"), 0, 12);
    }

    /**
     * O endereço que o QR da tela do totem abre: o passo a passo do setor no app loja, pelo nome
     * do setor (o número, se ele não tem nome), com o código do minuto.
     */
    public static function urlTotem(int $codsetor): string
    {
        $codigo = static::codigoMinuto($codsetor, intdiv(time(), 60));
        $setor = DB::selectOne('select slug from tblsetor where codsetor = ?', [$codsetor])?->slug ?: $codsetor;
        return rtrim((string) config('mg.apps.loja'), '/') . "/copias/setor/{$setor}?presenca={$codigo}";
    }

    /**
     * Troca o código do QR (deste minuto ou do anterior) por uma prova de presença que vale uma
     * hora: o cliente lê o QR e monta o pedido; a vaga na fila conta da hora da leitura.
     */
    public static function presencaPeloCodigo(int $codsetor, string $codigo): ?string
    {
        $minuto = intdiv(time(), 60);
        $valido = hash_equals(static::codigoMinuto($codsetor, $minuto), $codigo)
            || hash_equals(static::codigoMinuto($codsetor, $minuto - 1), $codigo);
        if (!$valido) {
            return null;
        }
        $expira = time() + static::PRESENCA_MINUTOS * 60;
        return $expira . '.' . static::assinar("atendimento-presenca|{$codsetor}|{$expira}");
    }

    /**
     * A hora em que o cliente leu o QR do totem, se a prova de presença vale (assinada, desta
     * loja e dentro da hora). A prova guarda quando vence; a leitura foi uma hora antes.
     */
    public static function presencaLida(int $codsetor, ?string $presenca): ?Carbon
    {
        if (!$presenca || !preg_match('/^(\d+)\.([0-9a-f]{64})$/', $presenca, $m)) {
            return null;
        }
        if ((int) $m[1] < time()) {
            return null;
        }
        if (!hash_equals(static::assinar("atendimento-presenca|{$codsetor}|{$m[1]}"), $m[2])) {
            return null;
        }
        return Carbon::now()->setTimestamp((int) $m[1] - static::PRESENCA_MINUTOS * 60);
    }

    // ------------------------------------------------------------------
    // Os arquivos
    // ------------------------------------------------------------------

    /** Sobe um arquivo (PDF ou foto) e conta as páginas. O pedido amarra depois, no envio. */
    public static function subirArquivo(int $codsetor, UploadedFile $upload): AtendimentoArquivo
    {
        static::exigirSetor($codsetor);
        $extensao = strtolower($upload->getClientOriginalExtension() ?: $upload->guessExtension() ?: '');
        $mime = (string) $upload->getMimeType();
        if ($mime === 'application/pdf') {
            $tipo = AtendimentoArquivo::TIPO_PDF;
            $extensao = 'pdf';
            $paginas = static::paginasPdf($upload->getRealPath());
        } elseif (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $tipo = AtendimentoArquivo::TIPO_IMAGEM;
            $extensao = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
            $paginas = 1;
        } else {
            abort(422, 'Mande só PDF ou foto (JPG ou PNG). Word e PowerPoint: salve como PDF antes.');
        }
        $token = (string) Str::uuid();
        $caminho = Carbon::now()->format('Y/m') . "/{$token}.{$extensao}";
        $disco = Storage::disk(static::DISK);
        $disco->putFileAs(dirname($caminho), $upload, basename($caminho));
        $nome = mb_substr(trim($upload->getClientOriginalName()) ?: "arquivo.{$extensao}", 0, 200);
        try {
            return AtendimentoArquivo::create([
                'codsetor' => $codsetor,
                'token' => $token,
                'nome' => $nome,
                'arquivo' => $caminho,
                'tipo' => $tipo,
                'paginas' => $paginas,
                'tamanho' => $upload->getSize(),
            ]);
        } catch (\Throwable $e) {
            // sem a linha a rotina diaria nunca acharia o arquivo: sai do disco agora
            $disco->delete($caminho);
            throw $e;
        }
    }

    /**
     * As páginas do PDF. O que não abre (corrompido, ou não é PDF) é recusado, e o protegido
     * também: o atendente não consegue imprimir o de senha. A biblioteca não separa a senha de
     * abrir da proteção só contra cópia, então os dois ficam de fora.
     */
    public static function paginasPdf(string $caminho): int
    {
        try {
            $config = new PdfConfig();
            $config->setRetainImageContent(false);
            // le' o protegido para recusar com a mensagem certa, e nao com a de PDF corrompido
            $config->setIgnoreEncryption(true);
            $documento = (new PdfParser([], $config))->parseFile($caminho);
            $protegido = $documento->getTrailer()->has('Encrypt');
            $paginas = count($documento->getPages());
        } catch (\Throwable $e) {
            Log::info('Atendimento: PDF não abriu', ['erro' => $e->getMessage()]);
            $protegido = false;
            $paginas = 0;
        }
        abort_if(
            $protegido,
            422,
            'Este PDF está protegido com senha. Salve uma cópia sem senha (Imprimir › Salvar como '
                . 'PDF) e mande de novo. Se não conseguir, o atendente te ajuda quando chegar a sua vez.'
        );
        abort_if(
            $paginas < 1,
            422,
            'Não consegui abrir este PDF para contar as páginas. Salve de novo em PDF e mande outra vez.'
        );
        return $paginas;
    }

    /**
     * Sobe uma foto da montagem (TASK-330): o celular manda cada uma enquanto o cliente monta as
     * folhas, para o balcão poder reabrir a montagem. O envio do pedido amarra no arquivo dela.
     */
    public static function subirFoto(int $codsetor, UploadedFile $upload): AtendimentoFoto
    {
        static::exigirSetor($codsetor);
        $mime = (string) $upload->getMimeType();
        $extensoes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        abort_unless(isset($extensoes[$mime]), 422, 'Mande só foto (JPG ou PNG).');
        $token = (string) Str::uuid();
        $caminho = Carbon::now()->format('Y/m') . "/fotos/{$token}.{$extensoes[$mime]}";
        $disco = Storage::disk(static::DISK);
        $disco->putFileAs(dirname($caminho), $upload, basename($caminho));
        $nome = mb_substr(trim($upload->getClientOriginalName()) ?: "foto.{$extensoes[$mime]}", 0, 200);
        try {
            return AtendimentoFoto::create([
                'codsetor' => $codsetor,
                'token' => $token,
                'nome' => $nome,
                'arquivo' => $caminho,
                'tamanho' => $upload->getSize(),
            ]);
        } catch (\Throwable $e) {
            $disco->delete($caminho);
            throw $e;
        }
    }

    /**
     * O arquivo que subiu neste setor e ainda não é de pedido nenhum; no balcão, também o que já
     * é do pedido que o colaborador altera (TASK-330).
     */
    protected static function arquivosLivres(int $codsetor, array $tokens, ?int $codatendimento = null): array
    {
        $tokens = array_values(array_unique(array_filter($tokens, fn($t) => Str::isUuid($t))));
        abort_if(empty($tokens), 422, 'Mande pelo menos um arquivo.');
        $arquivos = AtendimentoArquivo::whereIn('token', $tokens)
            ->where('codsetor', $codsetor)
            ->where(function ($q) use ($codatendimento) {
                $q->whereNull('codatendimento');
                if ($codatendimento) {
                    $q->orWhere('codatendimento', $codatendimento);
                }
            })
            ->whereNull('apagado')
            ->orderBy('codatendimentoarquivo')
            ->get();
        abort_if(
            $arquivos->count() !== count($tokens),
            422,
            'Algum arquivo não está mais disponível. Mande os arquivos de novo.'
        );
        return $arquivos->all();
    }

    // ------------------------------------------------------------------
    // O preço
    // ------------------------------------------------------------------

    /** Os produtos do catálogo pelas barras, com o preço de venda (o mesmo do PDV). */
    protected static function produtos(array $barras): array
    {
        if (empty($barras)) {
            return [];
        }
        $lista = DB::select('
            select
                pb.barras, pb.codprodutobarra, p.codproduto, p.produto,
                coalesce(pe.preco, p.preco * coalesce(pe.quantidade, 1)) as preco
            from tblprodutobarra pb
            join tblproduto p on p.codproduto = pb.codproduto
            left join tblprodutoembalagem pe on pe.codprodutoembalagem = pb.codprodutoembalagem
            where pb.barras in (' . implode(',', array_fill(0, count($barras), '?')) . ')
            and p.inativo is null
        ', array_values($barras));
        $produtos = [];
        foreach ($lista as $p) {
            $p->preco = (float) $p->preco;
            $produtos[$p->barras] = $p;
        }
        return $produtos;
    }

    /**
     * As opções de um arquivo, conferidas: o papel do catálogo, a cor (só no papel que tem preto e
     * branco e colorido), as páginas coloridas quando só algumas têm cor, o frente e verso (só no
     * papel que tem), as cópias, a encadernação (sozinha ou junto com o arquivo anterior) e a
     * plastificação (as duas podem vir juntas).
     */
    public static function opcoesArquivo(array $opcoes): array
    {
        $papel = config('mg.atendimento.papeis.' . ($opcoes['papel'] ?? ''));
        abort_unless(is_array($papel), 422, 'Escolha o papel.');
        $cor = isset($papel['barras']['pb']) && !empty($opcoes['cor']);
        $paginascor = null;
        if ($cor && trim((string) ($opcoes['paginascor'] ?? '')) !== '') {
            $total = (int) ($opcoes['paginas'] ?? 0);
            $coloridas = static::lerPaginas($opcoes['paginascor'], $total);
            // todas coloridas e' o colorido inteiro
            if (count($coloridas) < $total) {
                $paginascor = static::escreverPaginas($coloridas);
            }
        }
        return [
            'papel' => $opcoes['papel'],
            'cor' => $cor,
            'paginascor' => $paginascor,
            'frenteverso' => $papel['frenteverso'] && !empty($opcoes['frenteverso']),
            'copias' => max(1, (int) ($opcoes['copias'] ?? 1)),
            'encadernacao' => !empty($opcoes['encadernacao']),
            'encadernacaoanterior' => !empty($opcoes['encadernacao']) && !empty($opcoes['encadernacaoanterior']),
            'plastificacao' => !empty($opcoes['plastificacao']),
        ];
    }

    /**
     * As páginas de um PDF escritas pelo cliente ("2-4, 9" ou "2 a 4; 9"), em ordem e sem repetir.
     * Recusa o que não entende e a página que o arquivo não tem.
     *
     * @return int[]
     */
    public static function lerPaginas(string $texto, int $total): array
    {
        $partes = preg_split('/[,;\s]+/', preg_replace('/\s*(-|–|\ba\b)\s*/iu', '-', trim($texto)), -1, PREG_SPLIT_NO_EMPTY);
        abort_if(empty($partes), 422, 'Informe as páginas coloridas, como 2-4, 9.');
        $paginas = [];
        foreach ($partes as $parte) {
            abort_unless(preg_match('/^(\d+)(?:-(\d+))?$/', $parte, $m), 422, "Não entendi as páginas coloridas \"{$parte}\".");
            $de = (int) $m[1];
            $ate = isset($m[2]) ? (int) $m[2] : $de;
            abort_if($de < 1 || $de > $ate, 422, "As páginas coloridas \"{$parte}\" não existem.");
            abort_if($ate > $total, 422, "O arquivo tem {$total} páginas; a {$ate} não existe.");
            for ($p = $de; $p <= $ate; $p++) {
                $paginas[$p] = $p;
            }
        }
        ksort($paginas);
        return array_values($paginas);
    }

    /** As páginas de volta em texto, curto: [2, 3, 4, 9] vira "2-4, 9". */
    public static function escreverPaginas(array $paginas): string
    {
        $trechos = [];
        foreach ($paginas as $p) {
            $ultimo = count($trechos) - 1;
            if ($ultimo >= 0 && $p === $trechos[$ultimo][1] + 1) {
                $trechos[$ultimo][1] = $p;
            } else {
                $trechos[] = [$p, $p];
            }
        }
        return implode(', ', array_map(fn($t) => $t[0] === $t[1] ? "{$t[0]}" : "{$t[0]}-{$t[1]}", $trechos));
    }

    /** A faixa de preço da impressão pela quantidade: quanto mais, mais barato. */
    protected static function faixa(int $quantidade): string
    {
        $faixas = config('mg.atendimento.faixas');
        if ($quantidade >= (int) $faixas['C']) {
            return 'C';
        }
        return $quantidade >= (int) $faixas['B'] ? 'B' : 'A';
    }

    /**
     * A conta do pedido, arquivo por arquivo: as impressões (páginas × cópias), o kit de
     * encadernação (um por cópia, pelo número de folhas; os arquivos encadernados junto com o
     * anterior somam as folhas num kit só, cobrado no primeiro) e a plastificação (uma por folha),
     * cada item com o tipo (impressao, com a cor; encadernacao; plastificacao). A
     * faixa sai do total do mesmo produto no pedido, como o PDV cobraria: dois arquivos de 60
     * páginas A4 preto e branco somam 120 e os dois ficam na faixa B. Devolve a conta de cada
     * arquivo, os produtos somados, o total, a fila e o motivo quando alguma opção não cabe.
     *
     * @param array $arquivos cada um com paginas e as opções (papel, cor, frenteverso, copias, acabamento)
     */
    public static function orcamento(array $arquivos, bool $preferencial): array
    {
        abort_if(empty($arquivos), 422, 'Mande pelo menos um arquivo.');
        $config = config('mg.atendimento');
        $arquivos = array_values($arquivos);

        // as quantidades de cada arquivo e os totais de cada produto no pedido
        $contas = [];
        $impressoesProduto = [];
        $plastificacaoTamanho = [];
        foreach ($arquivos as $arquivo) {
            $opcoes = static::opcoesArquivo($arquivo);
            $papel = $config['papeis'][$opcoes['papel']];
            $paginas = (int) $arquivo['paginas'];
            // cada arquivo comeca numa folha nova
            $folhas = $opcoes['frenteverso'] ? (int) ceil($paginas / 2) : $paginas;
            $impressoes = $paginas * $opcoes['copias'];
            // as paginas de cada cor: o colorido so' nas coloridas soma as duas
            if (!isset($papel['barras']['pb'])) {
                $porCor = ['unico' => $paginas];
            } elseif (!$opcoes['cor']) {
                $porCor = ['pb' => $paginas];
            } elseif ($opcoes['paginascor'] === null) {
                $porCor = ['cor' => $paginas];
            } else {
                $coloridas = count(static::lerPaginas($opcoes['paginascor'], $paginas));
                $porCor = ['cor' => $coloridas, 'pb' => $paginas - $coloridas];
            }
            $impressoesCor = [];
            foreach ($porCor as $chaveCor => $paginasCor) {
                $produto = "{$opcoes['papel']}|{$chaveCor}";
                $impressoesCor[$chaveCor] = $paginasCor * $opcoes['copias'];
                $impressoesProduto[$produto] = ($impressoesProduto[$produto] ?? 0) + $impressoesCor[$chaveCor];
            }
            if ($opcoes['plastificacao']) {
                $plastificacaoTamanho[$papel['tamanho']] = ($plastificacaoTamanho[$papel['tamanho']] ?? 0)
                    + $folhas * $opcoes['copias'];
            }
            $contas[] = $opcoes + [
                'paginas' => $paginas,
                'folhas' => $folhas,
                'impressoes' => $impressoes,
                'impressoescor' => $impressoesCor,
            ];
        }

        // os produtos de cada arquivo, na faixa do total do pedido
        $erro = null;
        foreach ($contas as $i => $conta) {
            $papel = $config['papeis'][$conta['papel']];
            $itens = [];
            $faixas = [];
            foreach ($conta['impressoescor'] as $chaveCor => $impressoesCor) {
                $faixa = static::faixa($impressoesProduto["{$conta['papel']}|{$chaveCor}"]);
                $faixas[] = $faixa;
                $itens[] = [
                    'tipo' => 'impressao',
                    'cor' => $chaveCor,
                    'barras' => $papel['barras'][$chaveCor][$faixa],
                    'quantidade' => $impressoesCor,
                ];
            }
            $erroArquivo = null;
            if ($conta['encadernacaoanterior']) {
                // vai na encadernacao do anterior: o kit ja' saiu no primeiro do grupo
                $anterior = $contas[$i - 1] ?? null;
                $tamanhoAnterior = $anterior ? $config['papeis'][$anterior['papel']]['tamanho'] : null;
                if (!$anterior) {
                    $erroArquivo = 'O primeiro arquivo não tem anterior para encadernar junto.';
                } elseif (!$anterior['encadernacao']) {
                    $erroArquivo = 'O arquivo anterior não tem encadernação para juntar.';
                } elseif ($tamanhoAnterior !== $papel['tamanho']) {
                    $erroArquivo = "Para encadernar junto, o papel tem que ser {$tamanhoAnterior}, como o do anterior.";
                } elseif ($anterior['copias'] !== $conta['copias']) {
                    $erroArquivo = "Para encadernar junto, as cópias têm que ser as do anterior ({$anterior['copias']}).";
                }
            } elseif ($conta['encadernacao']) {
                // as folhas dos que vem logo depois, encadernados junto com este
                $folhasGrupo = $conta['folhas'];
                for ($j = $i + 1; $j < count($contas) && $contas[$j]['encadernacaoanterior']; $j++) {
                    $folhasGrupo += $contas[$j]['folhas'];
                }
                $kits = $config['encadernacao'][$papel['tamanho']] ?? [];
                $kit = null;
                foreach ($kits as $ate => $barras) {
                    if ($folhasGrupo <= $ate) {
                        $kit = $barras;
                        break;
                    }
                }
                if (!$kits) {
                    $erroArquivo = "Encadernação não existe no papel {$papel['descricao']}.";
                } elseif (!$kit) {
                    $erroArquivo = "Encadernação no {$papel['tamanho']} até " . max(array_keys($kits))
                        . ' folhas por cópia; ' . ($folhasGrupo === $conta['folhas']
                            ? "este arquivo tem {$folhasGrupo}."
                            : "os arquivos encadernados juntos somam {$folhasGrupo}.");
                } else {
                    $itens[] = ['tipo' => 'encadernacao', 'barras' => $kit, 'quantidade' => $conta['copias']];
                }
            }
            if ($conta['plastificacao']) {
                $faixaPlast = $plastificacaoTamanho[$papel['tamanho']] > (int) $config['plastificacao_b'] ? 'B' : 'A';
                $itens[] = [
                    'tipo' => 'plastificacao',
                    'barras' => $config['plastificacao'][$papel['tamanho']][$faixaPlast],
                    'quantidade' => $conta['folhas'] * $conta['copias'],
                ];
            }
            if ($erroArquivo && !$erro) {
                $erro = count($contas) > 1 ? 'Arquivo ' . ($i + 1) . ": {$erroArquivo}" : $erroArquivo;
            }
            $contas[$i]['faixa'] = implode('/', array_unique($faixas));
            $contas[$i]['itens'] = $itens;
            $contas[$i]['erro'] = $erroArquivo;
        }

        // os precos: de cada arquivo e somados por produto (o que vai no negocio)
        $barras = [];
        foreach ($contas as $conta) {
            foreach ($conta['itens'] as $item) {
                $barras[$item['barras']] = $item['barras'];
            }
        }
        $produtos = static::produtos(array_values($barras));
        $somados = [];
        $valor = 0.0;
        $saida = [];
        foreach ($contas as $conta) {
            $valorArquivo = 0.0;
            $itens = [];
            foreach ($conta['itens'] as $item) {
                $p = $produtos[$item['barras']] ?? null;
                abort_unless($p, 422, "O produto {$item['barras']} do catálogo de cópias não está no cadastro. Avise a loja.");
                $item['codprodutobarra'] = (int) $p->codprodutobarra;
                $item['codproduto'] = (int) $p->codproduto;
                $item['produto'] = $p->produto;
                $item['preco'] = $p->preco;
                $item['total'] = round($p->preco * $item['quantidade'], 2);
                $valorArquivo += $item['total'];
                $itens[] = $item;
                if (!isset($somados[$item['barras']])) {
                    $somados[$item['barras']] = array_merge($item, ['quantidade' => 0, 'total' => 0.0]);
                }
                $somados[$item['barras']]['quantidade'] += $item['quantidade'];
            }
            $valor += $valorArquivo;
            $saida[] = [
                'papel' => $conta['papel'],
                'cor' => $conta['cor'],
                'paginascor' => $conta['paginascor'],
                'frenteverso' => $conta['frenteverso'],
                'copias' => $conta['copias'],
                'encadernacao' => $conta['encadernacao'],
                'encadernacaoanterior' => $conta['encadernacaoanterior'],
                'plastificacao' => $conta['plastificacao'],
                'descricao' => static::descricaoOpcoes($conta),
                'paginas' => $conta['paginas'],
                'folhas' => $conta['folhas'],
                'impressoes' => $conta['impressoes'],
                'faixa' => $conta['faixa'],
                'itens' => $itens,
                'valor' => round($valorArquivo, 2),
                'erro' => $conta['erro'],
            ];
        }
        foreach ($somados as $b => $item) {
            $somados[$b]['total'] = round($item['preco'] * $item['quantidade'], 2);
        }

        $impressoes = array_sum(array_column($contas, 'impressoes'));
        $comAcabamento = count(array_filter($contas, fn($c) => $c['encadernacao'] || $c['plastificacao'])) > 0;
        $fila = static::fila($preferencial, $comAcabamento, $impressoes);
        return [
            'arquivos' => $saida,
            'paginas' => array_sum(array_column($contas, 'paginas')),
            'impressoes' => $impressoes,
            'itens' => array_values($somados),
            'valor' => round($valor, 2),
            'fila' => $fila,
            'filadescricao' => Atendimento::FILAS[$fila],
            'erro' => $erro,
        ];
    }

    /**
     * Preferencial se marcou; normal se algum arquivo tem acabamento ou o pedido passa do limite
     * de impressões; senão rápido.
     */
    public static function fila(bool $preferencial, bool $comAcabamento, int $impressoes): string
    {
        if ($preferencial) {
            return Atendimento::FILA_PREFERENCIAL;
        }
        if ($comAcabamento || $impressoes > (int) config('mg.atendimento.rapido_paginas')) {
            return Atendimento::FILA_NORMAL;
        }
        return Atendimento::FILA_RAPIDO;
    }

    /**
     * As páginas do pedido como no contador da impressora (página × cópias), em três grupos: P&B
     * e coloridas do papel que tem as duas cores, e os outros papéis (A3, cartão, fotográfico),
     * que têm um preço só (TASK-333).
     *
     * @param iterable $arquivos AtendimentoArquivo (ou linhas com papel, cor, paginascor,
     *                           paginas e copias)
     * @return array{pb: int, cor: int, outros: int}
     */
    public static function impressoesPorTipo(iterable $arquivos): array
    {
        $total = ['pb' => 0, 'cor' => 0, 'outros' => 0];
        foreach ($arquivos as $a) {
            if (!$a->papel) {
                continue;
            }
            $paginas = (int) $a->paginas;
            $copias = max(1, (int) $a->copias);
            $papel = config("mg.atendimento.papeis.{$a->papel}");
            if (!isset($papel['barras']['pb'])) {
                $total['outros'] += $paginas * $copias;
            } elseif (!$a->cor) {
                $total['pb'] += $paginas * $copias;
            } else {
                // a fila consulta a cada poucos segundos: o texto que nao se le conta tudo colorido,
                // em vez de derrubar a tela
                try {
                    $coloridas = $a->paginascor === null
                        ? $paginas
                        : count(static::lerPaginas($a->paginascor, $paginas));
                } catch (HttpException $e) {
                    $coloridas = $paginas;
                }
                $total['cor'] += $coloridas * $copias;
                $total['pb'] += ($paginas - $coloridas) * $copias;
            }
        }
        return $total;
    }

    /**
     * Os arquivos do passo a passo (os que subiram, na ordem do cliente) com as páginas de cada
     * um e as opções que ele escolheu.
     *
     * @param array $arquivos cada um com o token e as opções
     * @return array [AtendimentoArquivo[], array para o orcamento]
     */
    protected static function arquivosDoPassoAPasso(int $codsetor, array $arquivos, ?int $codatendimento = null): array
    {
        $tokens = array_map(fn($a) => (string) ($a['token'] ?? ''), $arquivos);
        abort_if(count($tokens) !== count(array_unique($tokens)), 422, 'O mesmo arquivo está duas vezes no pedido.');
        $livres = [];
        foreach (static::arquivosLivres($codsetor, $tokens, $codatendimento) as $livre) {
            $livres[$livre->token] = $livre;
        }
        $modelos = [];
        $conta = [];
        foreach ($arquivos as $arquivo) {
            $modelo = $livres[$arquivo['token'] ?? ''] ?? null;
            abort_unless($modelo, 422, 'Algum arquivo não está mais disponível. Mande os arquivos de novo.');
            $modelos[] = $modelo;
            $conta[] = ['paginas' => $modelo->paginas] + $arquivo;
        }
        return [$modelos, $conta];
    }

    /** As páginas da seleção do Só algumas, ou null quando o texto não confere. */
    protected static function paginasDaSelecao(string $texto, int $total): ?array
    {
        try {
            return static::lerPaginas($texto, $total);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * As fontes de cada arquivo, para o balcão reabrir (TASK-330): o PDF inteiro de onde saíram
     * as páginas do Só algumas, com quais foram, e a montagem de fotos, com o estado das folhas e
     * as fotos. A fonte tem que ter subido neste setor e estar livre, ou ser do pedido que o
     * balcão altera. O que não confere fica de fora sem recusar o pedido: só não reabre.
     *
     * @return array por arquivo: original (AtendimentoArquivo), selecao, montagem
     *   ({ versao, folha, estado }) e fotos ([AtendimentoFoto, chave, ordem])
     */
    protected static function fontes(int $codsetor, array $enviados, array $modelos, ?int $codatendimento): array
    {
        $fontes = [];
        foreach (array_values($enviados) as $i => $enviado) {
            $modelo = $modelos[$i];
            $fonte = ['original' => null, 'selecao' => null, 'montagem' => null, 'fotos' => []];

            // o So' algumas: o PDF inteiro e as paginas dele que viraram este arquivo. O inteiro
            // fica sem pedido (o balcao nao imprime ele), e nao pode ser de outro pedido
            if (!empty($enviado['original']) && !empty($enviado['selecao']) && $modelo->tipo === AtendimentoArquivo::TIPO_PDF) {
                $original = AtendimentoArquivo::where('token', $enviado['original'])
                    ->where('codsetor', $codsetor)
                    ->where('tipo', AtendimentoArquivo::TIPO_PDF)
                    ->whereNull('codatendimento')
                    ->whereNull('apagado')
                    ->whereNotExists(function ($q) use ($codatendimento) {
                        $q->select(DB::raw(1))
                            ->from('tblatendimentoarquivo as u')
                            ->whereColumn('u.codatendimentoarquivooriginal', 'tblatendimentoarquivo.codatendimentoarquivo')
                            ->whereNotNull('u.codatendimento');
                        if ($codatendimento) {
                            $q->where('u.codatendimento', '!=', $codatendimento);
                        }
                    })
                    ->first();
                $paginas = $original ? static::paginasDaSelecao((string) $enviado['selecao'], $original->paginas) : null;
                if ($paginas !== null && count($paginas) === $modelo->paginas
                    && $original->codatendimentoarquivo !== $modelo->codatendimentoarquivo) {
                    $fonte['original'] = $original;
                    $fonte['selecao'] = static::escreverPaginas($paginas);
                } else {
                    Log::info('Atendimento: o PDF inteiro do Só algumas não conferiu', ['arquivo' => $modelo->codatendimentoarquivo]);
                }
            }

            // a montagem: o estado das folhas e as fotos, na ordem
            $montagem = $enviado['montagem'] ?? null;
            if (is_array($montagem)) {
                $fotos = array_values(is_array($montagem['fotos'] ?? null) ? $montagem['fotos'] : []);
                $tokens = array_map(fn($f) => is_array($f) ? (string) ($f['token'] ?? '') : '', $fotos);
                $validos = array_filter($tokens, fn($t) => Str::isUuid($t));
                $encontradas = empty($validos) ? collect() : AtendimentoFoto::whereIn('token', $validos)
                    ->where('codsetor', $codsetor)
                    ->whereNull('apagado')
                    ->where(function ($q) use ($codatendimento) {
                        $q->whereNull('codatendimentoarquivo');
                        if ($codatendimento) {
                            $q->orWhereIn('codatendimentoarquivo', function ($s) use ($codatendimento) {
                                $s->select('codatendimentoarquivo')
                                    ->from('tblatendimentoarquivo')
                                    ->where('codatendimento', $codatendimento);
                            });
                        }
                    })
                    ->get()
                    ->keyBy('token');
                $estado = $montagem['estado'] ?? null;
                $confere = !empty($fotos)
                    && count($validos) === count($fotos)
                    && count(array_unique($validos)) === count($validos)
                    && $encontradas->count() === count($validos)
                    && is_array($estado)
                    && strlen((string) json_encode($estado)) <= 1048576
                    && in_array($montagem['folha'] ?? null, ['A4', 'A3'], true)
                    && (int) ($montagem['versao'] ?? 0) >= 1;
                if ($confere) {
                    $fonte['montagem'] = [
                        'versao' => (int) $montagem['versao'],
                        'folha' => $montagem['folha'],
                        'estado' => $estado,
                    ];
                    foreach ($fotos as $ordem => $f) {
                        $fonte['fotos'][] = [$encontradas[$f['token']], mb_substr((string) ($f['chave'] ?? ''), 0, 40), $ordem + 1];
                    }
                } else {
                    Log::info('Atendimento: a montagem foi sem as fotos', ['arquivo' => $modelo->codatendimentoarquivo]);
                }
            }
            $fontes[] = $fonte;
        }
        return $fontes;
    }

    /**
     * Amarra os arquivos ao pedido, na ordem, cada um com as suas opções, o valor e as fontes (o
     * PDF inteiro do Só algumas e as fotos da montagem). A foto que saiu da montagem fica livre:
     * a rotina apaga no dia seguinte.
     */
    protected static function gravarArquivos(Atendimento $pedido, array $modelos, array $orcamento, array $enviados, array $fontes): void
    {
        $enviados = array_values($enviados);
        foreach ($modelos as $i => $modelo) {
            $arquivo = $orcamento['arquivos'][$i];
            $fonte = $fontes[$i];
            $modelo->update([
                'codatendimento' => $pedido->codatendimento,
                'ordem' => $i + 1,
                'papel' => $arquivo['papel'],
                'cor' => $arquivo['cor'],
                'paginascor' => $arquivo['paginascor'],
                'frenteverso' => $arquivo['frenteverso'],
                'copias' => $arquivo['copias'],
                'encadernacao' => $arquivo['encadernacao'],
                'encadernacaoanterior' => $arquivo['encadernacaoanterior'],
                'plastificacao' => $arquivo['plastificacao'],
                'fotos' => $enviados[$i]['fotos'] ?? null,
                'valor' => $arquivo['valor'],
                'codatendimentoarquivooriginal' => $fonte['original']?->codatendimentoarquivo,
                'selecao' => $fonte['selecao'],
                'montagem' => $fonte['montagem'],
            ]);
            $ficam = [];
            foreach ($fonte['fotos'] as [$foto, $chave, $ordem]) {
                $foto->update([
                    'codatendimentoarquivo' => $modelo->codatendimentoarquivo,
                    'chave' => $chave !== '' ? $chave : null,
                    'ordem' => $ordem,
                ]);
                $ficam[] = $foto->codatendimentofoto;
            }
            AtendimentoFoto::where('codatendimentoarquivo', $modelo->codatendimentoarquivo)
                ->whereNotIn('codatendimentofoto', $ficam ?: [0])
                ->update(['codatendimentoarquivo' => null]);
        }
    }

    /** O CPF ou CNPJ informado, conferido: [documento, fisica], ou [null, null] em branco. */
    protected static function documento(?string $informado): array
    {
        if (trim((string) $informado) === '') {
            return [null, null];
        }
        $limpo = documentoLimpo($informado);
        $fisica = ctype_digit($limpo) && strlen($limpo) <= 11;
        $documento = cnpjCpfLimpo($limpo, $fisica);
        abort_unless(
            $fisica ? cpfValido($documento) : cnpjValido($documento),
            422,
            'CPF ou CNPJ inválido. Confira os números ou deixe em branco.'
        );
        return [$documento, $fisica];
    }

    /** O texto opcional, sem espaço nas pontas; vazio vira null. */
    protected static function texto(?string $texto, int $maximo): ?string
    {
        $texto = trim((string) $texto);
        return $texto === '' ? null : mb_substr($texto, 0, $maximo);
    }

    /** O orçamento do passo a passo, antes de enviar. */
    public static function orcamentoArquivos(int $codsetor, array $arquivos, bool $preferencial): array
    {
        static::exigirSetor($codsetor);
        [, $conta] = static::arquivosDoPassoAPasso($codsetor, $arquivos);
        return static::orcamento($conta, $preferencial);
    }

    /** A conta de um pedido já enviado, com os preços de agora (o "Gerar negócio"), na fila dele. */
    public static function orcamentoPedido(Atendimento $pedido): array
    {
        $arquivos = $pedido->AtendimentoArquivoS->map(fn($a) => [
            'paginas' => $a->paginas,
            'papel' => $a->papel,
            'cor' => $a->cor,
            'paginascor' => $a->paginascor,
            'frenteverso' => $a->frenteverso,
            'copias' => $a->copias,
            'encadernacao' => $a->encadernacao,
            'encadernacaoanterior' => $a->encadernacaoanterior,
            'plastificacao' => $a->plastificacao,
        ])->all();
        return static::orcamento($arquivos, $pedido->fila === Atendimento::FILA_PREFERENCIAL);
    }

    // ------------------------------------------------------------------
    // O pedido
    // ------------------------------------------------------------------

    /**
     * Envia o pedido: amarra os arquivos, cada um com as suas opções e o seu valor, e grava a
     * fila (TASK-343). Quem leu o QR do totem já está na loja: o pedido entra direto na fila, com
     * a espera contada da leitura. Quem disse que está na loja (naloja) também entra, com a espera
     * contada do envio, como no "Já estou na loja" da página do atendimento. O pedido feito pela
     * página da senha do papel (senha = o token dela) fica naquele atendimento, com a espera do
     * papel: a senha normal passa para a fila rápida quando o pedido cabe nela, com o número do
     * papel (TASK-386).
     */
    public static function criar(int $codsetor, array $dados): Atendimento
    {
        static::exigirSetor($codsetor);
        $papel = null;
        if (!empty($dados['senha'])) {
            AtendimentoSenhaService::travar($codsetor);
            $papel = Str::isUuid((string) $dados['senha'])
                ? Atendimento::where('token', $dados['senha'])->first()
                : null;
            abort_unless($papel && $papel->codsetor == $codsetor, 422, 'Senha não encontrada neste setor.');
            abort_if(
                $papel->cancelada || $papel->atendida || $papel->pronto,
                422,
                "A senha {$papel->senha} já saiu da fila: pegue outra no totem."
            );
            abort_if($papel->fila === Atendimento::FILA_RETIRADA, 422, 'A senha de retirada não recebe pedido.');
            // o atendimento que o balcao abriu (so' o nome, o celular, a observacao) recebe os
            // arquivos; o que ja' tem arquivo nao (TASK-330)
            abort_if($papel->AtendimentoArquivoS()->exists(), 422, "A senha {$papel->senha} já tem pedido.");
            $dados['preferencial'] = $papel->fila === Atendimento::FILA_PREFERENCIAL;
        }
        $preferencial = !empty($dados['preferencial']);
        $enviados = array_values($dados['arquivos'] ?? []);
        [$modelos, $conta] = static::arquivosDoPassoAPasso($codsetor, $enviados);
        $orcamento = static::orcamento($conta, $preferencial);
        abort_if($orcamento['erro'], 422, (string) $orcamento['erro']);
        [$documento, $fisica] = static::documento($dados['cnpj'] ?? null);
        $fontes = static::fontes($codsetor, $enviados, $modelos, null);
        $nome = mb_substr(trim((string) ($dados['nome'] ?? '')), 0, 100);
        $celular = numeroLimpo((string) ($dados['celular'] ?? ''));
        $observacoes = static::texto($dados['observacoes'] ?? null, 500);

        if ($papel) {
            // o que o balcao ja' anotou fica: o cliente so' preenche o que estava em branco
            $papel->update([
                'nome' => $papel->nome ?: $nome,
                'celular' => $papel->celular ?: $celular,
                'cnpj' => $papel->cnpj ?: $documento,
                'fisica' => $papel->cnpj ? $papel->fisica : $fisica,
                'observacoes' => $observacoes,
                'paginas' => $orcamento['paginas'],
                'valor' => $orcamento['valor'],
            ]);
            // quem adianta pela senha normal vai para a fila rapida quando o pedido cabe nela, com
            // a emissao do papel (nao perde o que ja' esperou). O numero e' o do papel: a N003
            // continua N003, porque e' ela que o atendente chama e o cliente tem na mao (TASK-386).
            // A ja' chamada esta' sendo atendida e fica como esta'.
            if (
                $papel->fila === Atendimento::FILA_NORMAL
                && $orcamento['fila'] === Atendimento::FILA_RAPIDO
                && !$papel->chamada
            ) {
                $papel->update(['fila' => Atendimento::FILA_RAPIDO]);
            }
            static::gravarArquivos($papel, $modelos, $orcamento, $enviados, $fontes);
            AtendimentoEventoService::registrar(AtendimentoEvento::ARQUIVOS, $papel);
            return $papel->refresh();
        }

        $pedido = Atendimento::create([
            'codsetor' => $codsetor,
            'fila' => $orcamento['fila'],
            'token' => (string) Str::uuid(),
            'nome' => $nome,
            'celular' => $celular,
            'cnpj' => $documento,
            'fisica' => $fisica,
            'observacoes' => $observacoes,
            'paginas' => $orcamento['paginas'],
            'valor' => $orcamento['valor'],
        ]);
        static::gravarArquivos($pedido, $modelos, $orcamento, $enviados, $fontes);
        AtendimentoEventoService::registrar(AtendimentoEvento::PEDIDO, $pedido);
        $leitura = static::presencaLida($codsetor, $dados['presenca'] ?? null);
        if ($leitura) {
            static::porNaFila($pedido, $leitura);
        } elseif (!empty($dados['naloja'])) {
            static::porNaFila($pedido, Carbon::now());
        }
        return $pedido->refresh();
    }

    /**
     * A senha pelo WhatsApp: o atendente guarda o lugar na fila (normal) de quem pediu pelo
     * WhatsApp, só com o nome e o celular. Os arquivos ficam no WhatsApp; a espera conta de
     * agora. O cliente acompanha pela página do atendimento, que o atendente manda de volta.
     */
    public static function whatsapp(int $codsetor, string $nome, string $celular): Atendimento
    {
        static::exigirSetor($codsetor);
        $atendimento = Atendimento::create([
            'codsetor' => $codsetor,
            'fila' => Atendimento::FILA_NORMAL,
            'token' => (string) Str::uuid(),
            'nome' => mb_substr(trim($nome), 0, 100),
            'celular' => numeroLimpo($celular),
            'indicadorwhatsapp' => true,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::PEDIDO, $atendimento);
        AtendimentoSenhaService::numerar($atendimento, Carbon::now());
        AtendimentoEventoService::registrar(AtendimentoEvento::SENHA, $atendimento);
        return $atendimento->refresh();
    }

    // ------------------------------------------------------------------
    // O balcão monta e altera o pedido do atendimento (TASK-330)
    // ------------------------------------------------------------------

    // a chave que o PDV da' ao app loja vale o turno
    const HORAS_CHAVE_BALCAO = 4;

    /**
     * A chave que o PDV dá ao app loja para abrir o pedido deste atendimento. O app manda
     * junto o login de quem usa o PDV: a chave diz qual atendimento, o login diz quem.
     */
    public static function chaveBalcao(Atendimento $atendimento): string
    {
        $cod = $atendimento->codatendimento;
        $expira = Carbon::now()->addHours(static::HORAS_CHAVE_BALCAO)->timestamp;
        return "{$cod}.{$expira}." . static::assinar("atendimento-balcao|{$cod}|{$expira}");
    }

    public static function conferirChave(Atendimento $atendimento, ?string $chave): void
    {
        $partes = explode('.', (string) $chave);
        $confere = count($partes) === 3
            && $partes[0] === (string) $atendimento->codatendimento
            && ctype_digit($partes[1])
            && (int) $partes[1] >= Carbon::now()->timestamp
            && hash_equals(static::assinar("atendimento-balcao|{$partes[0]}|{$partes[1]}"), $partes[2]);
        abort_unless($confere, 403, 'Abra o pedido pelo PDV de cópias: este link venceu ou é de outro atendimento.');
    }

    /** O endereço que o PDV abre na aba nova; a chave vai depois do #, que não sai do navegador. */
    public static function urlBalcao(Atendimento $atendimento, string $chave): string
    {
        return rtrim((string) config('mg.apps.loja'), '/')
            . "/copias/balcao/{$atendimento->codatendimento}#chave={$chave}";
    }

    /** Por que o balcão não monta nem altera o pedido deste atendimento; null quando pode. */
    public static function motivoBalcao(Atendimento $atendimento): ?string
    {
        if ($atendimento->fila === Atendimento::FILA_RETIRADA) {
            return 'A senha de retirada não tem pedido: altere o da senha do serviço.';
        }
        if ($atendimento->cancelada) {
            return AtendimentoSenhaService::nome($atendimento) . ' foi '
                . AtendimentoSenhaService::concorda($atendimento, 'cancelado') . '.';
        }
        if ($atendimento->atendida) {
            return "A senha {$atendimento->senha} já foi entregue.";
        }
        if ($atendimento->pronto) {
            return "A senha {$atendimento->senha} já está pronta: desfaça o pronto para alterar o pedido.";
        }
        if ($atendimento->numero === null) {
            return 'O cliente ainda não chegou na loja: adiante o pedido para alterar.';
        }
        $ativo = AtendimentoSenhaService::negocioAtivo($atendimento->codatendimento);
        if ($ativo) {
            return 'Já gerou o negócio ' . AtendimentoSenhaService::numeroNegocio($ativo)
                . ': cancele o negócio para alterar o pedido.';
        }
        if ($atendimento->AtendimentoArquivoS()->whereNotNull('apagado')->exists()) {
            return 'Os arquivos deste pedido já foram apagados.';
        }
        return null;
    }

    /**
     * A versão dos arquivos do pedido: quem salva confere que nada mudou desde que abriu (o
     * cliente mandou os arquivos, outro colaborador salvou). O nome e as observações não entram:
     * mudam pelo card do cliente, sem mexer na montagem.
     */
    public static function versaoBalcao(Atendimento $atendimento): string
    {
        $linhas = DB::select('
            select codatendimentoarquivo, alteracao
            from tblatendimentoarquivo
            where codatendimento = :codatendimento
            order by codatendimentoarquivo
        ', ['codatendimento' => $atendimento->codatendimento]);
        if (empty($linhas)) {
            return '';
        }
        return md5(implode('|', array_map(fn($l) => "{$l->codatendimentoarquivo}@{$l->alteracao}", $linhas)));
    }

    protected static function urlArquivo(AtendimentoArquivo $arquivo): string
    {
        return URL::temporarySignedRoute(
            'atendimento.pedido.arquivo',
            now()->addHours(static::HORAS_CHAVE_BALCAO),
            ['codatendimentoarquivo' => $arquivo->codatendimentoarquivo]
        );
    }

    /**
     * O arquivo como o passo a passo reabre: as opções, o PDF inteiro do Só algumas e a montagem
     * com as fotos. A montagem que perdeu uma foto (ou é de antes) volta sem o estado: o balcão
     * mexe só nas opções.
     */
    protected static function arquivoBalcao(AtendimentoArquivo $arquivo): array
    {
        $original = $arquivo->Original && !$arquivo->Original->apagado ? $arquivo->Original : null;
        $fotos = $arquivo->AtendimentoFotoS;
        $montagem = $arquivo->montagem
            && $fotos->isNotEmpty()
            && $fotos->every(fn($f) => !$f->apagado);
        return [
            'token' => $arquivo->token,
            'nome' => $arquivo->nome,
            'tipo' => $arquivo->tipo,
            'paginas' => $arquivo->paginas,
            'tamanho' => $arquivo->tamanho,
            'url' => static::urlArquivo($arquivo),
            'fotos' => $arquivo->fotos,
            'opcoes' => [
                'papel' => $arquivo->papel,
                'cor' => (bool) $arquivo->cor,
                'paginascor' => $arquivo->paginascor,
                'frenteverso' => (bool) $arquivo->frenteverso,
                'copias' => (int) $arquivo->copias,
                'encadernacao' => (bool) $arquivo->encadernacao,
                'encadernacaoanterior' => (bool) $arquivo->encadernacaoanterior,
                'plastificacao' => (bool) $arquivo->plastificacao,
            ],
            'original' => $original ? [
                'token' => $original->token,
                'nome' => $original->nome,
                'paginas' => $original->paginas,
                'tamanho' => $original->tamanho,
                'url' => static::urlArquivo($original),
            ] : null,
            'selecao' => $original ? $arquivo->selecao : null,
            'montagem' => $montagem ? [
                'versao' => $arquivo->montagem['versao'] ?? null,
                'folha' => $arquivo->montagem['folha'] ?? null,
                'estado' => $arquivo->montagem['estado'] ?? null,
                'fotos' => $fotos->map(fn($f) => [
                    'token' => $f->token,
                    'chave' => $f->chave,
                    'nome' => $f->nome,
                    'tamanho' => $f->tamanho,
                    'url' => URL::temporarySignedRoute(
                        'atendimento.pedido.foto',
                        now()->addHours(static::HORAS_CHAVE_BALCAO),
                        ['codatendimentofoto' => $f->codatendimentofoto]
                    ),
                ])->values()->all(),
            ] : null,
        ];
    }

    /** O pedido do atendimento como o passo a passo do balcão abre. */
    public static function balcao(Atendimento $atendimento): array
    {
        $atendimento->load(['AtendimentoArquivoS.Original', 'AtendimentoArquivoS.AtendimentoFotoS']);
        return [
            'setor' => static::setor($atendimento->codsetor, null),
            'atendimento' => [
                'codatendimento' => $atendimento->codatendimento,
                'senha' => $atendimento->senha,
                'fila' => $atendimento->fila,
                'descricao' => Atendimento::FILAS[$atendimento->fila],
                'nome' => $atendimento->nome,
            ],
            'motivo' => static::motivoBalcao($atendimento),
            'versao' => static::versaoBalcao($atendimento),
            'arquivos' => $atendimento->cancelada
                ? []
                : $atendimento->AtendimentoArquivoS->map(fn($a) => static::arquivoBalcao($a))->all(),
        ];
    }

    /** A conta do passo a passo do balcão: com os arquivos do atendimento, na fila dele. */
    public static function orcamentoBalcao(Atendimento $atendimento, array $arquivos): array
    {
        [, $conta] = static::arquivosDoPassoAPasso($atendimento->codsetor, $arquivos, $atendimento->codatendimento);
        return static::orcamento($conta, $atendimento->fila === Atendimento::FILA_PREFERENCIAL);
    }

    /**
     * Salva o pedido que o balcão montou ou alterou: o mesmo passo a passo do cliente, nos
     * arquivos do atendimento. O arquivo que o balcão tirou fica sem atendimento e a rotina apaga
     * no dia seguinte. A fila é a da senha.
     */
    public static function salvarBalcao(Atendimento $atendimento, array $dados): Atendimento
    {
        AtendimentoSenhaService::travar($atendimento->codsetor);
        $atendimento->refresh();
        $motivo = static::motivoBalcao($atendimento);
        abort_if($motivo !== null, 422, (string) $motivo);
        abort_if(
            (string) ($dados['versao'] ?? '') !== static::versaoBalcao($atendimento),
            409,
            'O pedido mudou depois que você abriu (o cliente mandou os arquivos ou alguém salvou antes). '
                . 'Feche esta aba e abra de novo pelo PDV.'
        );
        $cod = $atendimento->codatendimento;
        $enviados = array_values($dados['arquivos'] ?? []);
        [$modelos, $conta] = static::arquivosDoPassoAPasso($atendimento->codsetor, $enviados, $cod);
        $orcamento = static::orcamento($conta, $atendimento->fila === Atendimento::FILA_PREFERENCIAL);
        abort_if($orcamento['erro'], 422, (string) $orcamento['erro']);
        $fontes = static::fontes($atendimento->codsetor, $enviados, $modelos, $cod);

        $tinha = $atendimento->AtendimentoArquivoS()->exists();
        $atendimento->update([
            'paginas' => $orcamento['paginas'],
            'valor' => $orcamento['valor'],
        ]);
        AtendimentoEventoService::registrar(
            $tinha ? AtendimentoEvento::PEDIDO_ALTERADO : AtendimentoEvento::PEDIDO,
            $atendimento
        );
        $ficam = array_map(fn($m) => $m->codatendimentoarquivo, $modelos);
        AtendimentoArquivo::where('codatendimento', $cod)
            ->whereNotIn('codatendimentoarquivo', $ficam)
            ->get()
            ->each(fn($a) => $a->update(['codatendimento' => null, 'ordem' => null]));
        static::gravarArquivos($atendimento, $modelos, $orcamento, $enviados, $fontes);
        // a fila do PDV ve' a alteracao do pedido e recarrega o card, mesmo sem mudar o valor
        $atendimento->touch();
        return $atendimento->refresh();
    }

    /**
     * O nome, o celular, o CPF/CNPJ e a observação do atendimento, pelo card do cliente no PDV.
     * Vale enquanto o atendimento não foi cancelado, mesmo depois do negócio: não mexe nele.
     */
    public static function alterarCliente(Atendimento $atendimento, array $dados): Atendimento
    {
        AtendimentoSenhaService::travar($atendimento->codsetor);
        $atendimento->refresh();
        abort_if(
            $atendimento->cancelada,
            422,
            AtendimentoSenhaService::nome($atendimento) . ' foi '
                . AtendimentoSenhaService::concorda($atendimento, 'cancelado') . '.'
        );
        abort_if(
            $atendimento->fila === Atendimento::FILA_RETIRADA,
            422,
            'A senha de retirada não tem pedido: altere na senha do serviço.'
        );
        [$documento, $fisica] = static::documento($dados['cnpj'] ?? null);
        $atendimento->fill([
            'nome' => static::texto($dados['nome'] ?? null, 100),
            'celular' => static::texto(numeroLimpo((string) ($dados['celular'] ?? '')), 20),
            'cnpj' => $documento,
            'fisica' => $fisica,
            'observacoesatendimento' => static::texto($dados['observacoesatendimento'] ?? null, 500),
        ]);
        // so' o que mudou entra na historia
        if ($atendimento->isDirty()) {
            $atendimento->save();
            AtendimentoEventoService::registrar(AtendimentoEvento::CLIENTE, $atendimento);
        }
        return $atendimento->refresh();
    }

    /**
     * O "Atender sem senha": o cliente chegou ao balcão sem papel. Nasce a senha normal já em
     * atendimento com quem tocou, sem imprimir, com o nome e o celular que o atendente digitou.
     */
    public static function semSenha(DispositivoPerfil $pdv, ?Usuario $usuario, array $dados): Atendimento
    {
        abort_unless($pdv->Dispositivo->codsetor, 422, 'Este dispositivo não atende fila de setor.');
        static::exigirSetor($pdv->Dispositivo->codsetor);
        AtendimentoSenhaService::travar($pdv->Dispositivo->codsetor);
        $atendimento = AtendimentoSenhaService::criar($pdv->Dispositivo->codsetor, Atendimento::FILA_NORMAL, null);
        $atendimento->update([
            'chamada' => Carbon::now(),
            'codusuariochamada' => $usuario?->codusuario,
            'coddispositivoperfilchamada' => $pdv->coddispositivoperfil,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::CHAMADA, $atendimento, null, $pdv->coddispositivoperfil);
        static::alterarCliente($atendimento, $dados);
        return $atendimento->refresh();
    }

    /**
     * Adiantar: o atendente pega o pedido de quem ainda não chegou. O atendimento ganha o número
     * (na fila gravada no envio) já chamado por quem tocou; a chegada fica para o cliente.
     */
    public static function adiantar(Atendimento $atendimento, DispositivoPerfil $pdv, ?Usuario $usuario): Atendimento
    {
        AtendimentoSenhaService::travar($atendimento->codsetor);
        $atendimento->refresh();
        abort_unless($atendimento->codsetor == $pdv->Dispositivo->codsetor, 403, 'Este pedido é de outro setor.');
        abort_if($atendimento->cancelada, 422, 'Este pedido foi cancelado.');
        abort_unless($atendimento->numero === null, 422, 'Este pedido já está na fila.');
        $agora = Carbon::now();
        AtendimentoSenhaService::numerar($atendimento, $agora);
        $atendimento->update([
            'chamada' => $agora,
            'codusuariochamada' => $usuario?->codusuario,
            'coddispositivoperfilchamada' => $pdv->coddispositivoperfil,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::ADIANTADO, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento->refresh();
    }

    /**
     * Põe o pedido na fila: o número, na fila gravada no envio. A espera conta da leitura do QR
     * (o cliente estava na loja enquanto escolhia).
     */
    protected static function porNaFila(Atendimento $atendimento, Carbon $emissao): void
    {
        $emissao = $emissao->copy()->min(Carbon::now());
        AtendimentoSenhaService::numerar($atendimento, $emissao);
        $atendimento->update(['chegada' => $emissao]);
        AtendimentoEventoService::registrar(AtendimentoEvento::SENHA, $atendimento);
    }

    /** Onde o atendimento está, como a página do cliente e a listagem mostram. */
    public static function situacao(Atendimento $atendimento): string
    {
        if ($atendimento->cancelada) {
            return static::SITUACAO_CANCELADO;
        }
        if ($atendimento->numero === null) {
            return static::SITUACAO_ABERTO;
        }
        if ($atendimento->atendida) {
            return static::SITUACAO_ATENDIDO;
        }
        if ($atendimento->pronto) {
            return static::SITUACAO_PRONTO;
        }
        return $atendimento->chamada ? static::SITUACAO_CHAMADO : static::SITUACAO_FILA;
    }

    /** A senha de retirada que o cliente tirou para buscar o pedido pronto (a que ainda vale). */
    public static function retirada(Atendimento $atendimento): ?Atendimento
    {
        return Atendimento::where('codatendimentoorigem', $atendimento->codatendimento)
            ->whereNull('cancelada')
            ->orderByDesc('codatendimento')
            ->first();
    }

    /**
     * O "Já estou na loja", sem conferir onde o cliente está. Fora da loja, o pedido entra na
     * fila. Pronto (adiantado, WhatsApp), o cliente ganha a senha de retirada, que qualquer
     * atendente chama. Na fila ou em atendimento, só marca que ele chegou. Tocar de novo não faz
     * nada.
     */
    public static function chegar(Atendimento $atendimento): Atendimento
    {
        AtendimentoSenhaService::travar($atendimento->codsetor);
        $atendimento->refresh();
        $situacao = static::situacao($atendimento);
        abort_if($situacao === static::SITUACAO_CANCELADO, 422, 'Este pedido foi cancelado.');
        abort_if($situacao === static::SITUACAO_ATENDIDO, 422, 'Este pedido já foi entregue.');
        $agora = Carbon::now();
        if ($situacao === static::SITUACAO_ABERTO) {
            static::porNaFila($atendimento, $agora);
            return $atendimento->refresh();
        }
        $novaRetirada = $situacao === static::SITUACAO_PRONTO && !static::retirada($atendimento);
        // tocar de novo nao grava outra chegada
        if (!$atendimento->chegada || $novaRetirada) {
            AtendimentoEventoService::registrar(AtendimentoEvento::CHEGADA, $atendimento);
        }
        if ($novaRetirada) {
            $retirada = AtendimentoSenhaService::criar($atendimento->codsetor, Atendimento::FILA_RETIRADA, null);
            $retirada->update(['codatendimentoorigem' => $atendimento->codatendimento]);
            AtendimentoEventoService::registrar(AtendimentoEvento::RETIRADA, $retirada);
        }
        if (!$atendimento->chegada) {
            $atendimento->update(['chegada' => $agora]);
        }
        return $atendimento->refresh();
    }

    // ------------------------------------------------------------------
    // O que cada tela vê
    // ------------------------------------------------------------------

    /**
     * As opções de um arquivo em texto: "A4 sulfite · colorido · frente e verso · 2 cópias ·
     * encadernação · plastificação".
     */
    public static function descricaoOpcoes(array $opcoes): string
    {
        $papel = config("mg.atendimento.papeis.{$opcoes['papel']}");
        $partes = [$papel['descricao'] ?? $opcoes['papel']];
        if (isset($papel['barras']['pb'])) {
            $partes[] = !$opcoes['cor'] ? 'preto e branco'
                : (empty($opcoes['paginascor']) ? 'colorido' : "colorido só nas páginas {$opcoes['paginascor']}");
        }
        if ($opcoes['frenteverso']) {
            $partes[] = 'frente e verso';
        }
        $partes[] = $opcoes['copias'] == 1 ? '1 cópia' : "{$opcoes['copias']} cópias";
        foreach (static::acabamentos($opcoes, $papel) as $acabamento) {
            $partes[] = mb_strtolower($acabamento);
        }
        return implode(' · ', $partes);
    }

    /**
     * A encadernação e a plastificação do arquivo, em texto (o A3 encaderna na borda menor; o
     * arquivo junto com o anterior vai na mesma encadernação).
     */
    protected static function acabamentos(array $opcoes, ?array $papel): array
    {
        $acabamentos = [];
        if (!empty($opcoes['encadernacaoanterior'])) {
            $acabamentos[] = 'Encadernação junto com o arquivo anterior';
        } elseif (!empty($opcoes['encadernacao'])) {
            // o A3 so' encaderna na borda menor: o atendente le' aqui
            $acabamentos[] = ($papel['tamanho'] ?? null) === 'A3' ? 'Encadernação na borda menor' : 'Encadernação';
        }
        if (!empty($opcoes['plastificacao'])) {
            $acabamentos[] = 'Plastificação';
        }
        return $acabamentos;
    }

    /** O arquivo do pedido com as suas opções. */
    protected static function arquivoComOpcoes(AtendimentoArquivo $arquivo): array
    {
        return [
            'nome' => $arquivo->nome,
            'paginas' => $arquivo->paginas,
            // a montagem das fotos: quantas fotos tem
            'fotos' => $arquivo->fotos,
            'opcoes' => static::descricaoOpcoes([
                'papel' => $arquivo->papel,
                'cor' => $arquivo->cor,
                'paginascor' => $arquivo->paginascor,
                'frenteverso' => $arquivo->frenteverso,
                'copias' => $arquivo->copias,
                'encadernacao' => $arquivo->encadernacao,
                'encadernacaoanterior' => $arquivo->encadernacaoanterior,
                'plastificacao' => $arquivo->plastificacao,
            ]),
            'valor' => $arquivo->valor,
        ];
    }

    /**
     * A página do atendimento no celular do cliente (TASK-343): a do papel do totem, a do pedido
     * do celular e a do WhatsApp são a mesma. A vez que ele acompanha é a da senha; a da
     * retirada, quando ele já veio buscar o pronto.
     */
    public static function publico(Atendimento $atendimento): array
    {
        $atendimento->loadMissing(['AtendimentoArquivoS', 'AtendimentoOrigem']);
        $situacao = static::situacao($atendimento);
        $setor = static::setorComEndereco($atendimento->codsetor, false);
        $retirada = $situacao === static::SITUACAO_PRONTO ? static::retirada($atendimento) : null;
        $vez = null;
        if ($retirada) {
            $vez = AtendimentoSenhaService::vez($retirada);
        } elseif ($atendimento->numero !== null && $situacao !== static::SITUACAO_CANCELADO) {
            $vez = AtendimentoSenhaService::vez($atendimento);
        }
        $arquivos = $atendimento->AtendimentoArquivoS;
        return [
            'codatendimento' => $atendimento->codatendimento,
            'codsetor' => $atendimento->codsetor,
            // o nome do setor no endereço do app loja (/copias/setor/centro)
            'slug' => $setor->slug,
            'setor' => $setor->setor,
            'unidade' => $setor->unidade,
            'situacao' => $situacao,
            'senha' => $atendimento->senha,
            'fila' => $atendimento->fila,
            'descricao' => Atendimento::FILAS[$atendimento->fila],
            'nome' => $atendimento->nome,
            'paginas' => $atendimento->paginas,
            'valor' => $atendimento->valor,
            'criacao' => $atendimento->criacao?->format('Y-m-d H:i:s'),
            'chegada' => $atendimento->chegada?->format('Y-m-d H:i:s'),
            'cancelada' => $atendimento->cancelada?->format('Y-m-d H:i:s'),
            'whatsapp' => $atendimento->indicadorwhatsapp,
            // o que ele escreveu no Confira o pedido; a anotacao do atendimento nunca vem aqui
            'observacoes' => $atendimento->observacoes,
            // o codigo abre a previa (publico/atendimento/{token}/arquivo/{codigo}) enquanto nao foi apagado
            'arquivos' => $arquivos->map(fn($a) => static::arquivoComOpcoes($a) + [
                'codatendimentoarquivo' => $a->codatendimentoarquivo,
                'apagado' => (bool) $a->apagado,
            ])->all(),
            'vez' => $vez,
            'retirada' => (bool) $retirada,
            // a retirada: a senha do servico que ela veio buscar
            'origem' => $atendimento->AtendimentoOrigem?->senha,
            // o "Adiantar meu pedido": a senha do papel sem arquivo, que ainda nao saiu da fila
            'mandararquivos' => $atendimento->numero !== null
                && $atendimento->fila !== Atendimento::FILA_RETIRADA
                && !$atendimento->indicadorwhatsapp
                && $arquivos->isEmpty()
                && in_array($situacao, [static::SITUACAO_FILA, static::SITUACAO_CHAMADO], true),
            // a linha do tempo, so' para ler: sem quem fez e sem o numero do negocio (TASK-331)
            'linha' => AtendimentoEventoService::linha($atendimento, true),
            // o endereco da loja, para quem ainda vai buscar
            'endereco' => $setor->endereco,
            'numero' => $setor->numero,
            'cep' => $setor->cep,
            'cidade' => $setor->cidade,
            'uf' => $setor->uf,
        ];
    }

    /**
     * O que fazer com o arquivo, uma opção por campo: o card do atendente mostra cada uma em
     * destaque (o que foge do comum, em cor).
     */
    protected static function instrucoes(AtendimentoArquivo $arquivo): array
    {
        $papel = config("mg.atendimento.papeis.{$arquivo->papel}");
        return [
            'papel' => $papel['descricao'] ?? $arquivo->papel,
            // o papel sem preto e branco (fotografico) nao tem cor para escolher
            'temcor' => isset($papel['barras']['pb']),
            'cor' => (bool) $arquivo->cor,
            // com cor, so' estas saem coloridas ("2-4, 9"); nulo = todas
            'paginascor' => $arquivo->cor ? $arquivo->paginascor : null,
            'frenteverso' => (bool) $arquivo->frenteverso,
            'copias' => (int) $arquivo->copias,
            'acabamentos' => static::acabamentos([
                'encadernacao' => $arquivo->encadernacao,
                'encadernacaoanterior' => $arquivo->encadernacaoanterior,
                'plastificacao' => $arquivo->plastificacao,
            ], $papel),
        ];
    }

    /**
     * Dos atendimentos, os que o cliente montou pelo celular (TASK-343): o pedido ou os arquivos
     * chegaram sem usuário. O resto nasceu no balcão.
     *
     * @return int[]
     */
    public static function pelocelular(array $codigos): array
    {
        $codigos = array_values(array_unique(array_map('intval', $codigos)));
        if (empty($codigos)) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($codigos), '?'));
        $linhas = DB::select("
            select distinct e.codatendimento
            from tblatendimentoevento e
            where e.codatendimento in ({$marcas})
            and e.evento in (?, ?)
            and e.codusuariocriacao is null
        ", array_merge($codigos, [AtendimentoEvento::PEDIDO, AtendimentoEvento::ARQUIVOS]));
        return array_map(fn($l) => (int) $l->codatendimento, $linhas);
    }

    /**
     * O atendimento na tela do PDV: o cliente, as opções, o valor e os arquivos para baixar. Se
     * o pedido veio pelo celular ($pelocelular) a tela pergunta antes a pelocelular().
     */
    public static function paraAtendente(Atendimento $atendimento, ?bool $pelocelular = null): array
    {
        $atendimento->loadMissing('AtendimentoArquivoS');
        $pelocelular ??= in_array($atendimento->codatendimento, static::pelocelular([$atendimento->codatendimento]), true);
        return [
            'codatendimento' => $atendimento->codatendimento,
            'whatsapp' => $atendimento->indicadorwhatsapp,
            // o que o balcao montou pelo PDV (TASK-330): o do celular chega sem usuario
            'balcao' => !$atendimento->indicadorwhatsapp && !$pelocelular,
            // o pedido de quem ainda nao chegou (adiantado, WhatsApp): o card avisa
            'foradaloja' => !$atendimento->chegada,
            'url' => AtendimentoSenhaService::urlPublica($atendimento),
            'cancelada' => $atendimento->cancelada?->format('Y-m-d H:i:s'),
            'nome' => $atendimento->nome,
            'celular' => $atendimento->celular,
            'cnpj' => $atendimento->cnpj,
            'fisica' => $atendimento->fisica,
            'observacoes' => $atendimento->observacoes,
            'observacoesatendimento' => $atendimento->observacoesatendimento,
            'preferencial' => $atendimento->fila === Atendimento::FILA_PREFERENCIAL,
            'paginas' => $atendimento->paginas,
            // as paginas x copias em P&B, coloridas e outros papeis, nas linhas da fila (TASK-333)
            'impressoes' => static::impressoesPorTipo($atendimento->AtendimentoArquivoS),
            'valor' => $atendimento->valor,
            'criacao' => $atendimento->criacao?->format('Y-m-d H:i:s'),
            'chegada' => $atendimento->chegada?->format('Y-m-d H:i:s'),
            // a fila do PDV recarrega o detalhe quando o atendimento muda (o balcao salvou na aba)
            'alteracao' => $atendimento->alteracao?->format('Y-m-d H:i:s'),
            'situacao' => static::situacao($atendimento),
            'arquivos' => $atendimento->AtendimentoArquivoS->map(fn($a) => static::arquivoComOpcoes($a) + [
                'instrucoes' => static::instrucoes($a),
                'codatendimentoarquivo' => $a->codatendimentoarquivo,
                'tipo' => $a->tipo,
                'apagado' => $a->apagado?->format('Y-m-d H:i:s'),
                // o navegador do PDV abre sem login: a rota e' assinada e vale o turno
                'url' => $a->apagado ? null : URL::temporarySignedRoute(
                    'atendimento.pedido.arquivo',
                    now()->addHours(4),
                    ['codatendimentoarquivo' => $a->codatendimentoarquivo]
                ),
            ])->all(),
        ];
    }

    /**
     * O que o "Gerar negócio" põe no negócio do PDV: os produtos com a quantidade (preço do
     * catálogo do PDV) e o cliente achado pelo CPF/CNPJ do atendimento.
     */
    public static function negocio(Atendimento $atendimento): array
    {
        // o atendimento sem arquivo (WhatsApp, o papel sem pedido): o negocio abre vazio, so' com o cliente
        $orcamento = $atendimento->AtendimentoArquivoS->isEmpty()
            ? ['itens' => [], 'erro' => null]
            : static::orcamentoPedido($atendimento);
        $pessoa = null;
        if ($atendimento->cnpj) {
            $pessoa = DB::selectOne('
                select p.codpessoa, p.pessoa, p.fantasia
                from tblpessoa p
                where p.cnpj = :cnpj
                and p.fisica = :fisica
                and p.inativo is null
                order by p.codpessoa
                limit 1
            ', ['cnpj' => $atendimento->cnpj, 'fisica' => $atendimento->fisica ? 'true' : 'false']);
        }
        return [
            'itens' => array_map(fn($i) => [
                'codprodutobarra' => $i['codprodutobarra'],
                'barras' => $i['barras'],
                'produto' => $i['produto'],
                'quantidade' => $i['quantidade'],
                'preco' => $i['preco'],
            ], $orcamento['itens']),
            'erro' => $orcamento['erro'],
            'codpessoa' => $pessoa?->codpessoa,
            'pessoa' => $pessoa ? ($pessoa->fantasia ?: $pessoa->pessoa) : null,
            'cnpj' => $atendimento->cnpj,
            'fisica' => $atendimento->fisica,
            'nome' => $atendimento->nome,
        ];
    }

    // ------------------------------------------------------------------
    // A rotina diária
    // ------------------------------------------------------------------

    /**
     * Apaga do disco os arquivos dos atendimentos entregues ou cancelados há mais de N dias e os
     * que subiram e não viraram pedido. O atendimento em aberto mantém o arquivo; o registro
     * fica. O PDF inteiro do Só algumas fica enquanto o arquivo que saiu dele está no disco; a
     * foto da montagem, enquanto a montagem está (TASK-330).
     */
    public static function apagarArquivos(?Carbon $agora = null): int
    {
        $agora = $agora ?? Carbon::now();
        $limite = $agora->copy()->subDays((int) config('mg.atendimento.dias_arquivo'));
        $semPedido = $agora->copy()->subHours(static::HORAS_ARQUIVO_SEM_PEDIDO);
        $lista = DB::select('
            select x.codatendimentoarquivo
            from tblatendimentoarquivo x
            left join tblatendimento a on a.codatendimento = x.codatendimento
            where x.apagado is null
            and (
                (
                    x.codatendimento is null
                    and x.criacao < :sempedido
                    and not exists (
                        select 1
                        from tblatendimentoarquivo u
                        where u.codatendimentoarquivooriginal = x.codatendimentoarquivo
                        and u.codatendimento is not null
                        and u.apagado is null
                    )
                )
                or a.cancelada < :limite1
                or a.atendida < :limite2
            )
        ', ['sempedido' => $semPedido, 'limite1' => $limite, 'limite2' => $limite]);
        $disco = Storage::disk(static::DISK);
        foreach ($lista as $l) {
            $arquivo = AtendimentoArquivo::find($l->codatendimentoarquivo);
            $disco->delete($arquivo->arquivo);
            $arquivo->update(['apagado' => $agora]);
        }
        // a foto que nao entrou em montagem nenhuma e a da montagem que ja' foi apagada
        $fotos = DB::select('
            select f.codatendimentofoto
            from tblatendimentofoto f
            left join tblatendimentoarquivo x on x.codatendimentoarquivo = f.codatendimentoarquivo
            where f.apagado is null
            and (
                (f.codatendimentoarquivo is null and f.criacao < :sempedido)
                or x.apagado is not null
            )
        ', ['sempedido' => $semPedido]);
        foreach ($fotos as $l) {
            $foto = AtendimentoFoto::find($l->codatendimentofoto);
            $disco->delete($foto->arquivo);
            $foto->update(['apagado' => $agora]);
        }
        return count($lista) + count($fotos);
    }
}
