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
use Mg\Pdv\Pdv;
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

    /** O setor do link, que precisa ter fila, com a unidade, a posição dela e o endereço da loja. */
    public static function exigirSetor(int $codsetor): object
    {
        $setor = DB::selectOne('
            select s.codsetor, s.setor, u.codunidadenegocio, u.descricao as unidade, u.latitude, u.longitude,
                p.endereco, p.numero, p.cep, c.cidade, e.sigla as uf
            from tblsetor s
            join tblunidadenegocio u on u.codunidadenegocio = s.codunidadenegocio
            left join tblfilial f on f.codfilial = u.codfilial
            left join tblpessoa p on p.codpessoa = f.codpessoa
            left join tblcidade c on c.codcidade = p.codcidade
            left join tblestado e on e.codestado = c.codestado
            where s.codsetor = :codsetor
            and s.indicadorfila
            and s.inativo is null
            and u.inativo is null
        ', ['codsetor' => $codsetor]);
        abort_unless($setor, 404, 'Setor não encontrado. Confira o link ou leia de novo o QR do totem.');
        return $setor;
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
            'unidade' => $s->unidade,
            'latitude' => $s->latitude !== null ? (float) $s->latitude : null,
            'longitude' => $s->longitude !== null ? (float) $s->longitude : null,
        ], DB::select('
            select s.codsetor, s.setor, u.descricao as unidade, u.latitude, u.longitude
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

    /** O endereço que o QR da tela do totem abre: o passo a passo do setor, com o código do minuto. */
    public static function urlTotem(int $codsetor): string
    {
        $codigo = static::codigoMinuto($codsetor, intdiv(time(), 60));
        return rtrim((string) config('mg.apps.atendimento'), '/') . "/setor/{$codsetor}?presenca={$codigo}";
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
    public static function subirArquivo(int $codsetor, UploadedFile $upload): AtendimentoPedidoArquivo
    {
        static::exigirSetor($codsetor);
        $extensao = strtolower($upload->getClientOriginalExtension() ?: $upload->guessExtension() ?: '');
        $mime = (string) $upload->getMimeType();
        if ($mime === 'application/pdf') {
            $tipo = AtendimentoPedidoArquivo::TIPO_PDF;
            $extensao = 'pdf';
            $paginas = static::paginasPdf($upload->getRealPath());
        } elseif (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $tipo = AtendimentoPedidoArquivo::TIPO_IMAGEM;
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
            return AtendimentoPedidoArquivo::create([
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
    public static function subirFoto(int $codsetor, UploadedFile $upload): AtendimentoPedidoFoto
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
            return AtendimentoPedidoFoto::create([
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
    protected static function arquivosLivres(int $codsetor, array $tokens, ?int $codatendimentopedido = null): array
    {
        $tokens = array_values(array_unique(array_filter($tokens, fn($t) => Str::isUuid($t))));
        abort_if(empty($tokens), 422, 'Mande pelo menos um arquivo.');
        $arquivos = AtendimentoPedidoArquivo::whereIn('token', $tokens)
            ->where('codsetor', $codsetor)
            ->where(function ($q) use ($codatendimentopedido) {
                $q->whereNull('codatendimentopedido');
                if ($codatendimentopedido) {
                    $q->orWhere('codatendimentopedido', $codatendimentopedido);
                }
            })
            ->whereNull('apagado')
            ->orderBy('codatendimentopedidoarquivo')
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
            'filadescricao' => AtendimentoSenha::FILAS[$fila],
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
            return AtendimentoSenha::FILA_PREFERENCIAL;
        }
        if ($comAcabamento || $impressoes > (int) config('mg.atendimento.rapido_paginas')) {
            return AtendimentoSenha::FILA_NORMAL;
        }
        return AtendimentoSenha::FILA_RAPIDO;
    }

    /**
     * A fila que o pedido teria (a mesma regra do envio e do Adiantar): a do pedido de quem ainda
     * está fora da loja, para ele entrar na ordem da tela da fila (TASK-333).
     */
    public static function filaDoPedido(AtendimentoPedido $pedido): string
    {
        $impressoes = 0;
        $comAcabamento = false;
        foreach ($pedido->AtendimentoPedidoArquivoS as $a) {
            $impressoes += (int) $a->paginas * max(1, (int) $a->copias);
            $comAcabamento = $comAcabamento || $a->encadernacao || $a->plastificacao;
        }
        return static::fila((bool) $pedido->preferencial, $comAcabamento, $impressoes);
    }

    /**
     * As páginas do pedido como no contador da impressora (página × cópias), em três grupos: P&B
     * e coloridas do papel que tem as duas cores, e os outros papéis (A3, cartão, fotográfico),
     * que têm um preço só (TASK-333).
     *
     * @param iterable $arquivos AtendimentoPedidoArquivo (ou linhas com papel, cor, paginascor,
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
     * @return array [AtendimentoPedidoArquivo[], array para o orcamento]
     */
    protected static function arquivosDoPassoAPasso(int $codsetor, array $arquivos, ?int $codatendimentopedido = null): array
    {
        $tokens = array_map(fn($a) => (string) ($a['token'] ?? ''), $arquivos);
        abort_if(count($tokens) !== count(array_unique($tokens)), 422, 'O mesmo arquivo está duas vezes no pedido.');
        $livres = [];
        foreach (static::arquivosLivres($codsetor, $tokens, $codatendimentopedido) as $livre) {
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
     * @return array por arquivo: original (AtendimentoPedidoArquivo), selecao, montagem
     *   ({ versao, folha, estado }) e fotos ([AtendimentoPedidoFoto, chave, ordem])
     */
    protected static function fontes(int $codsetor, array $enviados, array $modelos, ?int $codatendimentopedido): array
    {
        $fontes = [];
        foreach (array_values($enviados) as $i => $enviado) {
            $modelo = $modelos[$i];
            $fonte = ['original' => null, 'selecao' => null, 'montagem' => null, 'fotos' => []];

            // o So' algumas: o PDF inteiro e as paginas dele que viraram este arquivo. O inteiro
            // fica sem pedido (o balcao nao imprime ele), e nao pode ser de outro pedido
            if (!empty($enviado['original']) && !empty($enviado['selecao']) && $modelo->tipo === AtendimentoPedidoArquivo::TIPO_PDF) {
                $original = AtendimentoPedidoArquivo::where('token', $enviado['original'])
                    ->where('codsetor', $codsetor)
                    ->where('tipo', AtendimentoPedidoArquivo::TIPO_PDF)
                    ->whereNull('codatendimentopedido')
                    ->whereNull('apagado')
                    ->whereNotExists(function ($q) use ($codatendimentopedido) {
                        $q->select(DB::raw(1))
                            ->from('tblatendimentopedidoarquivo as u')
                            ->whereColumn('u.codatendimentopedidoarquivooriginal', 'tblatendimentopedidoarquivo.codatendimentopedidoarquivo')
                            ->whereNotNull('u.codatendimentopedido');
                        if ($codatendimentopedido) {
                            $q->where('u.codatendimentopedido', '!=', $codatendimentopedido);
                        }
                    })
                    ->first();
                $paginas = $original ? static::paginasDaSelecao((string) $enviado['selecao'], $original->paginas) : null;
                if ($paginas !== null && count($paginas) === $modelo->paginas
                    && $original->codatendimentopedidoarquivo !== $modelo->codatendimentopedidoarquivo) {
                    $fonte['original'] = $original;
                    $fonte['selecao'] = static::escreverPaginas($paginas);
                } else {
                    Log::info('Atendimento: o PDF inteiro do Só algumas não conferiu', ['arquivo' => $modelo->codatendimentopedidoarquivo]);
                }
            }

            // a montagem: o estado das folhas e as fotos, na ordem
            $montagem = $enviado['montagem'] ?? null;
            if (is_array($montagem)) {
                $fotos = array_values(is_array($montagem['fotos'] ?? null) ? $montagem['fotos'] : []);
                $tokens = array_map(fn($f) => is_array($f) ? (string) ($f['token'] ?? '') : '', $fotos);
                $validos = array_filter($tokens, fn($t) => Str::isUuid($t));
                $encontradas = empty($validos) ? collect() : AtendimentoPedidoFoto::whereIn('token', $validos)
                    ->where('codsetor', $codsetor)
                    ->whereNull('apagado')
                    ->where(function ($q) use ($codatendimentopedido) {
                        $q->whereNull('codatendimentopedidoarquivo');
                        if ($codatendimentopedido) {
                            $q->orWhereIn('codatendimentopedidoarquivo', function ($s) use ($codatendimentopedido) {
                                $s->select('codatendimentopedidoarquivo')
                                    ->from('tblatendimentopedidoarquivo')
                                    ->where('codatendimentopedido', $codatendimentopedido);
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
                    Log::info('Atendimento: a montagem foi sem as fotos', ['arquivo' => $modelo->codatendimentopedidoarquivo]);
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
    protected static function gravarArquivos(AtendimentoPedido $pedido, array $modelos, array $orcamento, array $enviados, array $fontes): void
    {
        $enviados = array_values($enviados);
        foreach ($modelos as $i => $modelo) {
            $arquivo = $orcamento['arquivos'][$i];
            $fonte = $fontes[$i];
            $modelo->update([
                'codatendimentopedido' => $pedido->codatendimentopedido,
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
                'codatendimentopedidoarquivooriginal' => $fonte['original']?->codatendimentopedidoarquivo,
                'selecao' => $fonte['selecao'],
                'montagem' => $fonte['montagem'],
            ]);
            $ficam = [];
            foreach ($fonte['fotos'] as [$foto, $chave, $ordem]) {
                $foto->update([
                    'codatendimentopedidoarquivo' => $modelo->codatendimentopedidoarquivo,
                    'chave' => $chave !== '' ? $chave : null,
                    'ordem' => $ordem,
                ]);
                $ficam[] = $foto->codatendimentopedidofoto;
            }
            AtendimentoPedidoFoto::where('codatendimentopedidoarquivo', $modelo->codatendimentopedidoarquivo)
                ->whereNotIn('codatendimentopedidofoto', $ficam ?: [0])
                ->update(['codatendimentopedidoarquivo' => null]);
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

    /** A conta de um pedido já enviado, com os preços de agora (o "Gerar negócio"). */
    public static function orcamentoPedido(AtendimentoPedido $pedido): array
    {
        $arquivos = $pedido->AtendimentoPedidoArquivoS->map(fn($a) => [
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
        return static::orcamento($arquivos, (bool) $pedido->preferencial);
    }

    // ------------------------------------------------------------------
    // O pedido
    // ------------------------------------------------------------------

    /**
     * Envia o pedido: amarra os arquivos, cada um com as suas opções e o seu valor. Quem leu o QR
     * do totem já está na loja: o pedido entra direto na fila, com a espera contada da leitura.
     * Quem disse que está na loja (naloja) também entra, com a espera contada do envio, como no
     * "Já estou na loja" da página do pedido.
     */
    public static function criar(int $codsetor, array $dados): AtendimentoPedido
    {
        static::exigirSetor($codsetor);
        // o pedido feito pela pagina da senha do papel fica naquela senha: o lugar e a fila
        // continuam os do papel (preferencial e' o que o papel diz)
        $senha = null;
        $vazio = null;
        if (!empty($dados['senha'])) {
            AtendimentoSenhaService::travar($codsetor);
            $senha = AtendimentoSenha::where('token', $dados['senha'])->first();
            abort_unless($senha && $senha->codsetor == $codsetor, 422, 'Senha não encontrada neste setor.');
            // o pedido vazio que o balcao abriu (so' o nome, o celular, a observacao) recebe os
            // arquivos; o que ja' tem arquivo nao (TASK-330)
            if ($senha->AtendimentoPedido) {
                $vazio = static::pedidoVazio($senha->AtendimentoPedido) ? $senha->AtendimentoPedido : null;
                abort_unless($vazio, 422, "A senha {$senha->senha} já tem pedido.");
            }
            abort_if(
                $senha->cancelada || $senha->atendida || $senha->pronto,
                422,
                "A senha {$senha->senha} já saiu da fila: pegue outra no totem."
            );
            abort_if($senha->fila === AtendimentoSenha::FILA_RETIRADA, 422, 'A senha de retirada não recebe pedido.');
            $dados['preferencial'] = $senha->fila === AtendimentoSenha::FILA_PREFERENCIAL;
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

        if ($vazio) {
            // o que o balcao ja' anotou fica: o cliente so' preenche o que estava em branco
            $vazio->update([
                'nome' => $vazio->nome ?: $nome,
                'celular' => $vazio->celular ?: $celular,
                'cnpj' => $vazio->cnpj ?: $documento,
                'fisica' => $vazio->cnpj ? $vazio->fisica : $fisica,
                'observacoes' => $observacoes,
                'preferencial' => $preferencial,
                'paginas' => $orcamento['paginas'],
                'valor' => $orcamento['valor'],
            ]);
            static::gravarArquivos($vazio, $modelos, $orcamento, $enviados, $fontes);
            AtendimentoEventoService::registrar(AtendimentoEvento::ARQUIVOS, $senha, $vazio);
            return $vazio->refresh();
        }

        $pedido = AtendimentoPedido::create([
            'codsetor' => $codsetor,
            'token' => (string) Str::uuid(),
            'nome' => $nome,
            'celular' => $celular,
            'cnpj' => $documento,
            'fisica' => $fisica,
            'observacoes' => $observacoes,
            'preferencial' => $preferencial,
            'paginas' => $orcamento['paginas'],
            'valor' => $orcamento['valor'],
        ]);
        static::gravarArquivos($pedido, $modelos, $orcamento, $enviados, $fontes);

        if ($senha) {
            $pedido->update([
                'codatendimentosenha' => $senha->codatendimentosenha,
                'chegada' => $senha->emissao,
            ]);
            AtendimentoEventoService::registrar(AtendimentoEvento::ARQUIVOS, $senha, $pedido);
            return $pedido->refresh();
        }
        AtendimentoEventoService::registrar(AtendimentoEvento::PEDIDO, null, $pedido);
        $leitura = static::presencaLida($codsetor, $dados['presenca'] ?? null);
        if ($leitura) {
            static::porNaFila($pedido, $orcamento['fila'], $leitura);
        } elseif (!empty($dados['naloja'])) {
            static::porNaFila($pedido, $orcamento['fila'], Carbon::now());
        }
        return $pedido->refresh();
    }

    /**
     * A senha pelo WhatsApp: o atendente guarda o lugar na fila (normal) de quem pediu pelo
     * WhatsApp, só com o nome e o celular. Os arquivos ficam no WhatsApp; a espera conta de
     * agora. O cliente acompanha pela página do pedido, que o atendente manda de volta.
     */
    public static function whatsapp(int $codsetor, string $nome, string $celular): AtendimentoPedido
    {
        static::exigirSetor($codsetor);
        $pedido = AtendimentoPedido::create([
            'codsetor' => $codsetor,
            'token' => (string) Str::uuid(),
            'nome' => mb_substr(trim($nome), 0, 100),
            'celular' => numeroLimpo($celular),
            'preferencial' => false,
            'indicadorwhatsapp' => true,
            'paginas' => 0,
            'valor' => 0,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::PEDIDO, null, $pedido);
        $senha = AtendimentoSenhaService::criar($codsetor, AtendimentoSenha::FILA_NORMAL, null);
        $pedido->update(['codatendimentosenha' => $senha->codatendimentosenha]);
        return $pedido->refresh();
    }

    /** O endereço do pedido no app Atendimento (a mensagem do WhatsApp). */
    public static function urlPublica(AtendimentoPedido $pedido): string
    {
        return rtrim((string) config('mg.apps.atendimento'), '/') . '/pedido/' . $pedido->token;
    }

    // ------------------------------------------------------------------
    // O balcão monta e altera o pedido da senha (TASK-330)
    // ------------------------------------------------------------------

    // a chave que o PDV da' ao app Atendimento vale o turno
    const HORAS_CHAVE_BALCAO = 4;

    /** O pedido sem arquivo nenhum: o do WhatsApp e o que o balcão abriu só com o cliente. */
    public static function pedidoVazio(?AtendimentoPedido $pedido): bool
    {
        return $pedido && !$pedido->cancelado && !$pedido->AtendimentoPedidoArquivoS()->exists();
    }

    /**
     * A chave que o PDV dá ao app Atendimento para abrir o pedido desta senha. O app manda junto
     * o login de quem usa o PDV: a chave diz qual senha, o login diz quem.
     */
    public static function chaveBalcao(AtendimentoSenha $senha): string
    {
        $cod = $senha->codatendimentosenha;
        $expira = Carbon::now()->addHours(static::HORAS_CHAVE_BALCAO)->timestamp;
        return "{$cod}.{$expira}." . static::assinar("atendimento-balcao|{$cod}|{$expira}");
    }

    public static function conferirChave(AtendimentoSenha $senha, ?string $chave): void
    {
        $partes = explode('.', (string) $chave);
        $confere = count($partes) === 3
            && $partes[0] === (string) $senha->codatendimentosenha
            && ctype_digit($partes[1])
            && (int) $partes[1] >= Carbon::now()->timestamp
            && hash_equals(static::assinar("atendimento-balcao|{$partes[0]}|{$partes[1]}"), $partes[2]);
        abort_unless($confere, 403, 'Abra o pedido pelo PDV de cópias: este link venceu ou é de outra senha.');
    }

    /** O endereço que o PDV abre na aba nova; a chave vai depois do #, que não sai do navegador. */
    public static function urlBalcao(AtendimentoSenha $senha, string $chave): string
    {
        return rtrim((string) config('mg.apps.atendimento'), '/')
            . "/balcao/{$senha->codatendimentosenha}#chave={$chave}";
    }

    /** Por que o balcão não monta nem altera o pedido desta senha; null quando pode. */
    public static function motivoBalcao(AtendimentoSenha $senha): ?string
    {
        if ($senha->fila === AtendimentoSenha::FILA_RETIRADA) {
            return 'A senha de retirada não tem pedido: altere o da senha do serviço.';
        }
        if ($senha->cancelada) {
            return "A senha {$senha->senha} foi cancelada.";
        }
        if ($senha->atendida) {
            return "A senha {$senha->senha} já foi entregue.";
        }
        if ($senha->pronto) {
            return "A senha {$senha->senha} já está pronta: desfaça o pronto para alterar o pedido.";
        }
        $ativo = AtendimentoSenhaService::negocioAtivo($senha->codatendimentosenha);
        if ($ativo) {
            return 'Já gerou o negócio ' . AtendimentoSenhaService::numeroNegocio($ativo)
                . ': cancele o negócio para alterar o pedido.';
        }
        $pedido = $senha->AtendimentoPedido;
        if ($pedido?->cancelado) {
            return 'O pedido desta senha foi cancelado.';
        }
        if ($pedido && $pedido->AtendimentoPedidoArquivoS()->whereNotNull('apagado')->exists()) {
            return 'Os arquivos deste pedido já foram apagados.';
        }
        return null;
    }

    /**
     * A versão dos arquivos do pedido: quem salva confere que nada mudou desde que abriu (o
     * cliente mandou os arquivos, outro colaborador salvou). O nome e as observações não entram:
     * mudam pelo card do cliente, sem mexer na montagem.
     */
    public static function versaoBalcao(?AtendimentoPedido $pedido): string
    {
        if (!$pedido) {
            return '';
        }
        $linhas = DB::select('
            select codatendimentopedidoarquivo, alteracao
            from tblatendimentopedidoarquivo
            where codatendimentopedido = :codatendimentopedido
            order by codatendimentopedidoarquivo
        ', ['codatendimentopedido' => $pedido->codatendimentopedido]);
        if (empty($linhas)) {
            return '';
        }
        return md5(implode('|', array_map(fn($l) => "{$l->codatendimentopedidoarquivo}@{$l->alteracao}", $linhas)));
    }

    protected static function urlArquivo(AtendimentoPedidoArquivo $arquivo): string
    {
        return URL::temporarySignedRoute(
            'atendimento.pedido.arquivo',
            now()->addHours(static::HORAS_CHAVE_BALCAO),
            ['codatendimentopedidoarquivo' => $arquivo->codatendimentopedidoarquivo]
        );
    }

    /**
     * O arquivo como o passo a passo reabre: as opções, o PDF inteiro do Só algumas e a montagem
     * com as fotos. A montagem que perdeu uma foto (ou é de antes) volta sem o estado: o balcão
     * mexe só nas opções.
     */
    protected static function arquivoBalcao(AtendimentoPedidoArquivo $arquivo): array
    {
        $original = $arquivo->Original && !$arquivo->Original->apagado ? $arquivo->Original : null;
        $fotos = $arquivo->AtendimentoPedidoFotoS;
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
                        ['codatendimentopedidofoto' => $f->codatendimentopedidofoto]
                    ),
                ])->values()->all(),
            ] : null,
        ];
    }

    /** O pedido da senha como o passo a passo do balcão abre. */
    public static function balcao(AtendimentoSenha $senha): array
    {
        $pedido = $senha->AtendimentoPedido;
        $pedido?->load(['AtendimentoPedidoArquivoS.Original', 'AtendimentoPedidoArquivoS.AtendimentoPedidoFotoS']);
        return [
            'setor' => static::setor($senha->codsetor, null),
            'senha' => [
                'codatendimentosenha' => $senha->codatendimentosenha,
                'senha' => $senha->senha,
                'fila' => $senha->fila,
                'descricao' => AtendimentoSenha::FILAS[$senha->fila],
                'nome' => $pedido?->nome,
            ],
            'motivo' => static::motivoBalcao($senha),
            'versao' => static::versaoBalcao($pedido),
            'arquivos' => $pedido && !$pedido->cancelado
                ? $pedido->AtendimentoPedidoArquivoS->map(fn($a) => static::arquivoBalcao($a))->all()
                : [],
        ];
    }

    /** A conta do passo a passo do balcão: com os arquivos do pedido da senha, na fila dela. */
    public static function orcamentoBalcao(AtendimentoSenha $senha, array $arquivos): array
    {
        $codpedido = $senha->AtendimentoPedido?->codatendimentopedido;
        [, $conta] = static::arquivosDoPassoAPasso($senha->codsetor, $arquivos, $codpedido);
        return static::orcamento($conta, $senha->fila === AtendimentoSenha::FILA_PREFERENCIAL);
    }

    /**
     * Salva o pedido que o balcão montou ou alterou: o mesmo passo a passo do cliente, nos
     * arquivos da senha. O pedido novo nasce na senha (a espera é a do papel); o arquivo que o
     * balcão tirou fica sem pedido e a rotina apaga no dia seguinte. A fila é a da senha.
     */
    public static function salvarBalcao(AtendimentoSenha $senha, array $dados): AtendimentoPedido
    {
        AtendimentoSenhaService::travar($senha->codsetor);
        $senha->refresh();
        $motivo = static::motivoBalcao($senha);
        abort_if($motivo !== null, 422, (string) $motivo);
        $pedido = $senha->AtendimentoPedido;
        abort_if(
            (string) ($dados['versao'] ?? '') !== static::versaoBalcao($pedido),
            409,
            'O pedido mudou depois que você abriu (o cliente mandou os arquivos ou alguém salvou antes). '
                . 'Feche esta aba e abra de novo pelo PDV.'
        );
        $codpedido = $pedido?->codatendimentopedido;
        $enviados = array_values($dados['arquivos'] ?? []);
        [$modelos, $conta] = static::arquivosDoPassoAPasso($senha->codsetor, $enviados, $codpedido);
        $preferencial = $senha->fila === AtendimentoSenha::FILA_PREFERENCIAL;
        $orcamento = static::orcamento($conta, $preferencial);
        abort_if($orcamento['erro'], 422, (string) $orcamento['erro']);
        $fontes = static::fontes($senha->codsetor, $enviados, $modelos, $codpedido);

        if ($pedido) {
            $pedido->update([
                'preferencial' => $preferencial,
                'paginas' => $orcamento['paginas'],
                'valor' => $orcamento['valor'],
            ]);
            AtendimentoEventoService::registrar(AtendimentoEvento::PEDIDO_ALTERADO, $senha, $pedido);
            $ficam = array_map(fn($m) => $m->codatendimentopedidoarquivo, $modelos);
            AtendimentoPedidoArquivo::where('codatendimentopedido', $pedido->codatendimentopedido)
                ->whereNotIn('codatendimentopedidoarquivo', $ficam)
                ->get()
                ->each(fn($a) => $a->update(['codatendimentopedido' => null, 'ordem' => null]));
        } else {
            $pedido = AtendimentoPedido::create([
                'codsetor' => $senha->codsetor,
                'token' => (string) Str::uuid(),
                'codatendimentosenha' => $senha->codatendimentosenha,
                'chegada' => $senha->emissao,
                'preferencial' => $preferencial,
                'paginas' => $orcamento['paginas'],
                'valor' => $orcamento['valor'],
            ]);
            AtendimentoEventoService::registrar(AtendimentoEvento::PEDIDO, $senha, $pedido);
        }
        static::gravarArquivos($pedido, $modelos, $orcamento, $enviados, $fontes);
        // a fila do PDV ve' a alteracao do pedido e recarrega o card, mesmo sem mudar o valor
        $pedido->touch();
        return $pedido->refresh();
    }

    /**
     * O nome, o celular, o CPF/CNPJ e a observação do atendimento, pelo card do cliente no PDV.
     * Vale enquanto a senha não foi cancelada, mesmo depois do negócio: não mexe nele. A senha
     * sem pedido ganha o pedido vazio, que o "Mandar os arquivos" do cliente enche.
     */
    public static function alterarCliente(AtendimentoSenha $senha, array $dados): ?AtendimentoPedido
    {
        AtendimentoSenhaService::travar($senha->codsetor);
        $senha->refresh();
        abort_if($senha->cancelada, 422, "A senha {$senha->senha} foi cancelada.");
        abort_if(
            $senha->fila === AtendimentoSenha::FILA_RETIRADA,
            422,
            'A senha de retirada não tem pedido: altere na senha do serviço.'
        );
        [$documento, $fisica] = static::documento($dados['cnpj'] ?? null);
        $valores = [
            'nome' => static::texto($dados['nome'] ?? null, 100),
            'celular' => static::texto(numeroLimpo((string) ($dados['celular'] ?? '')), 20),
            'cnpj' => $documento,
            'fisica' => $fisica,
            'observacoesatendimento' => static::texto($dados['observacoesatendimento'] ?? null, 500),
        ];
        $pedido = $senha->AtendimentoPedido;
        if ($pedido) {
            abort_if($pedido->cancelado, 422, 'O pedido desta senha foi cancelado.');
            $pedido->fill($valores);
            // so' o que mudou entra na historia
            if ($pedido->isDirty()) {
                $pedido->save();
                AtendimentoEventoService::registrar(AtendimentoEvento::CLIENTE, $senha, $pedido);
            }
            return $pedido->refresh();
        }
        if (empty(array_filter($valores, fn($v) => $v !== null))) {
            return null;
        }
        $pedido = AtendimentoPedido::create($valores + [
            'codsetor' => $senha->codsetor,
            'token' => (string) Str::uuid(),
            'codatendimentosenha' => $senha->codatendimentosenha,
            'chegada' => $senha->emissao,
            'preferencial' => $senha->fila === AtendimentoSenha::FILA_PREFERENCIAL,
            'paginas' => 0,
            'valor' => 0,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::PEDIDO, $senha, $pedido);
        return $pedido;
    }

    /**
     * O "Atender sem senha": o cliente chegou ao balcão sem papel. Nasce a senha normal já em
     * atendimento com quem tocou, sem imprimir; com o nome ou o celular, já com o pedido vazio.
     */
    public static function semSenha(Pdv $pdv, ?Usuario $usuario, array $dados): AtendimentoSenha
    {
        abort_unless($pdv->codsetor, 422, 'Este PDV não atende fila de setor.');
        static::exigirSetor($pdv->codsetor);
        AtendimentoSenhaService::travar($pdv->codsetor);
        $senha = AtendimentoSenhaService::criar($pdv->codsetor, AtendimentoSenha::FILA_NORMAL, null);
        $senha->update([
            'chamada' => Carbon::now(),
            'codusuariochamada' => $usuario?->codusuario,
            'codpdvchamada' => $pdv->codpdv,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::CHAMADA, $senha, null, null, $pdv->codpdv);
        static::alterarCliente($senha, $dados);
        return $senha->refresh();
    }

    /**
     * Adiantar: o atendente pega o pedido de quem ainda não chegou. O pedido ganha a senha
     * (a fila que ele teria) já chamada por quem tocou; a chegada fica para o cliente.
     */
    public static function adiantar(AtendimentoPedido $pedido, Pdv $pdv, ?Usuario $usuario): AtendimentoPedido
    {
        AtendimentoSenhaService::travar($pedido->codsetor);
        $pedido->refresh();
        abort_unless($pedido->codsetor == $pdv->codsetor, 403, 'Este pedido é de outro setor.');
        $situacao = static::situacao($pedido);
        abort_if($situacao === static::SITUACAO_CANCELADO, 422, 'Este pedido foi cancelado.');
        abort_unless($situacao === static::SITUACAO_ABERTO, 422, 'Este pedido já está na fila.');
        $orcamento = static::orcamentoPedido($pedido);
        $senha = AtendimentoSenhaService::criar($pedido->codsetor, $orcamento['fila'], null, null, false);
        $senha->update([
            'chamada' => Carbon::now(),
            'codusuariochamada' => $usuario?->codusuario,
            'codpdvchamada' => $pdv->codpdv,
        ]);
        $pedido->update(['codatendimentosenha' => $senha->codatendimentosenha]);
        AtendimentoEventoService::registrar(AtendimentoEvento::ADIANTADO, $senha, $pedido, null, $pdv->codpdv);
        return $pedido->refresh();
    }

    /**
     * Dá a senha ao pedido. A espera conta da leitura do QR (o cliente estava na loja enquanto
     * escolhia).
     */
    protected static function porNaFila(AtendimentoPedido $pedido, string $fila, Carbon $emissao): void
    {
        $emissao = $emissao->copy()->min(Carbon::now());
        $senha = AtendimentoSenhaService::criar($pedido->codsetor, $fila, null, $emissao);
        $pedido->update([
            'codatendimentosenha' => $senha->codatendimentosenha,
            'chegada' => $emissao,
        ]);
    }

    public static function situacao(AtendimentoPedido $pedido): string
    {
        if ($pedido->cancelado) {
            return static::SITUACAO_CANCELADO;
        }
        $senha = $pedido->AtendimentoSenha;
        if (!$senha || $senha->cancelada) {
            return static::SITUACAO_ABERTO;
        }
        if ($senha->atendida) {
            return static::SITUACAO_ATENDIDO;
        }
        if ($senha->pronto) {
            return static::SITUACAO_PRONTO;
        }
        return $senha->chamada ? static::SITUACAO_CHAMADO : static::SITUACAO_FILA;
    }

    /** A senha de retirada que o cliente tirou para buscar o pedido pronto (a que ainda vale). */
    public static function retirada(AtendimentoPedido $pedido): ?AtendimentoSenha
    {
        if (!$pedido->codatendimentosenha) {
            return null;
        }
        return AtendimentoSenha::where('codatendimentosenhaorigem', $pedido->codatendimentosenha)
            ->whereNull('cancelada')
            ->orderByDesc('codatendimentosenha')
            ->first();
    }

    /**
     * O "Já estou na loja", sem conferir onde o cliente está. Sem senha, o pedido entra na fila.
     * Pronto (adiantado, WhatsApp), o cliente ganha a senha de retirada, que qualquer atendente
     * chama. Na fila ou em atendimento, só marca que ele chegou. Tocar de novo não faz nada.
     */
    public static function chegar(AtendimentoPedido $pedido): AtendimentoPedido
    {
        AtendimentoSenhaService::travar($pedido->codsetor);
        $pedido->refresh();
        $situacao = static::situacao($pedido);
        abort_if($situacao === static::SITUACAO_CANCELADO, 422, 'Este pedido foi cancelado.');
        abort_if($situacao === static::SITUACAO_ATENDIDO, 422, 'Este pedido já foi entregue.');
        $agora = Carbon::now();
        if ($situacao === static::SITUACAO_ABERTO) {
            $orcamento = static::orcamentoPedido($pedido);
            static::porNaFila($pedido, $orcamento['fila'], $agora);
            return $pedido->refresh();
        }
        $novaRetirada = $situacao === static::SITUACAO_PRONTO && !static::retirada($pedido);
        // tocar de novo nao grava outra chegada
        if (!$pedido->chegada || $novaRetirada) {
            AtendimentoEventoService::registrar(AtendimentoEvento::CHEGADA, $pedido->AtendimentoSenha, $pedido);
        }
        if ($novaRetirada) {
            $retirada = AtendimentoSenhaService::criar($pedido->codsetor, AtendimentoSenha::FILA_RETIRADA, null);
            $retirada->update(['codatendimentosenhaorigem' => $pedido->codatendimentosenha]);
            AtendimentoEventoService::registrar(AtendimentoEvento::RETIRADA, $retirada);
        }
        if (!$pedido->chegada) {
            $pedido->update(['chegada' => $agora]);
        }
        return $pedido->refresh();
    }

    /**
     * Cancela o pedido: o cliente (sem usuário) ou o atendente. A senha que ele tiver sai da fila.
     * O atendido não cancela.
     */
    public static function cancelar(AtendimentoPedido $pedido, ?Usuario $usuario): AtendimentoPedido
    {
        AtendimentoSenhaService::travar($pedido->codsetor);
        $pedido->refresh();
        abort_if($pedido->cancelado, 422, 'Este pedido já foi cancelado.');
        $senha = $pedido->AtendimentoSenha;
        abort_if($senha?->atendida, 422, 'Este pedido já foi entregue.');
        $agora = Carbon::now();
        $pedido->update([
            'cancelado' => $agora,
            'codusuariocancelado' => $usuario?->codusuario,
        ]);
        // a senha que ja' estava cancelada (o pedido voltou para fora da loja) nao entra no evento
        $cancelouSenha = $senha && !$senha->cancelada;
        if ($cancelouSenha) {
            $senha->update(['cancelada' => $agora, 'codusuariocancelada' => $usuario?->codusuario]);
        }
        AtendimentoEventoService::registrar(AtendimentoEvento::CANCELADA, $cancelouSenha ? $senha : null, $pedido);
        return $pedido->refresh();
    }

    /** O "Desfazer cancelamento" do pedido que ainda não tinha senha (não chegou). */
    public static function descancelar(AtendimentoPedido $pedido, Pdv $pdv): AtendimentoPedido
    {
        AtendimentoSenhaService::travar($pedido->codsetor);
        $pedido->refresh();
        abort_unless($pedido->codsetor == $pdv->codsetor, 403, 'Este pedido é de outro setor.');
        abort_unless($pedido->cancelado, 422, 'Este pedido não está cancelado.');
        $senha = $pedido->AtendimentoSenha;
        if ($senha?->cancelada) {
            AtendimentoSenhaService::descancelar($senha, $pdv);
            return $pedido->refresh();
        }
        $pedido->update(['cancelado' => null, 'codusuariocancelado' => null]);
        AtendimentoEventoService::registrar(AtendimentoEvento::DESCANCELADA, null, $pedido, null, $pdv->codpdv);
        return $pedido->refresh();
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
    protected static function arquivoComOpcoes(AtendimentoPedidoArquivo $arquivo): array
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

    /** A página do pedido no celular do cliente. */
    public static function publico(AtendimentoPedido $pedido): array
    {
        $pedido->loadMissing(['AtendimentoPedidoArquivoS', 'AtendimentoSenha']);
        $situacao = static::situacao($pedido);
        $setor = static::exigirSetor($pedido->codsetor);
        // a vez que o cliente acompanha: a da retirada, quando ele ja' veio buscar o pronto
        $retirada = $situacao === static::SITUACAO_PRONTO ? static::retirada($pedido) : null;
        $senha = null;
        if ($retirada) {
            $senha = AtendimentoSenhaService::publico($retirada->token);
        } elseif ($situacao !== static::SITUACAO_ABERTO && $situacao !== static::SITUACAO_CANCELADO) {
            $senha = AtendimentoSenhaService::publico($pedido->AtendimentoSenha->token);
        }
        return [
            'codatendimentopedido' => $pedido->codatendimentopedido,
            'codsetor' => $pedido->codsetor,
            'setor' => $setor->setor,
            'unidade' => $setor->unidade,
            'situacao' => $situacao,
            'nome' => $pedido->nome,
            'preferencial' => $pedido->preferencial,
            'paginas' => $pedido->paginas,
            'valor' => $pedido->valor,
            'criacao' => $pedido->criacao?->format('Y-m-d H:i:s'),
            'chegada' => $pedido->chegada?->format('Y-m-d H:i:s'),
            'cancelado' => $pedido->cancelado?->format('Y-m-d H:i:s'),
            'whatsapp' => $pedido->indicadorwhatsapp,
            // o que ele escreveu no Confira o pedido; a anotacao do atendimento nunca vem aqui
            'observacoes' => $pedido->observacoes,
            // o codigo abre a previa (publico/pedido/{token}/arquivo/{codigo}) enquanto nao foi apagado
            'arquivos' => $pedido->AtendimentoPedidoArquivoS->map(fn($a) => static::arquivoComOpcoes($a) + [
                'codatendimentopedidoarquivo' => $a->codatendimentopedidoarquivo,
                'apagado' => (bool) $a->apagado,
            ])->all(),
            'senha' => $senha,
            // a linha do tempo do pedido, so' para ler: a do servico, mesmo quando a vez que ele
            // acompanha e' a da retirada (TASK-331)
            'linha' => AtendimentoEventoService::linha($pedido->AtendimentoSenha, $pedido, true),
            'retirada' => (bool) $retirada,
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
    protected static function instrucoes(AtendimentoPedidoArquivo $arquivo): array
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

    /** O pedido na tela da fila do PDV: o cliente, as opções, o valor e os arquivos para baixar. */
    public static function paraAtendente(AtendimentoPedido $pedido): array
    {
        $pedido->loadMissing('AtendimentoPedidoArquivoS');
        return [
            'codatendimentopedido' => $pedido->codatendimentopedido,
            'codatendimentosenha' => $pedido->codatendimentosenha,
            'whatsapp' => $pedido->indicadorwhatsapp,
            // o que o balcao abriu pelo PDV (TASK-330): o do celular nasce sem usuario
            'balcao' => !$pedido->indicadorwhatsapp && $pedido->codusuariocriacao !== null,
            // o pedido de quem ainda nao chegou (adiantado, WhatsApp): o card avisa
            'foradaloja' => !$pedido->chegada,
            'url' => static::urlPublica($pedido),
            'cancelado' => $pedido->cancelado?->format('Y-m-d H:i:s'),
            'nome' => $pedido->nome,
            'celular' => $pedido->celular,
            'cnpj' => $pedido->cnpj,
            'fisica' => $pedido->fisica,
            'observacoes' => $pedido->observacoes,
            'observacoesatendimento' => $pedido->observacoesatendimento,
            'preferencial' => $pedido->preferencial,
            'paginas' => $pedido->paginas,
            // as paginas x copias em P&B, coloridas e outros papeis, nas linhas da fila (TASK-333)
            'impressoes' => static::impressoesPorTipo($pedido->AtendimentoPedidoArquivoS),
            'valor' => $pedido->valor,
            'criacao' => $pedido->criacao?->format('Y-m-d H:i:s'),
            'chegada' => $pedido->chegada?->format('Y-m-d H:i:s'),
            // a fila do PDV recarrega o detalhe quando o pedido muda (o balcao salvou na aba)
            'alteracao' => $pedido->alteracao?->format('Y-m-d H:i:s'),
            'situacao' => static::situacao($pedido),
            'arquivos' => $pedido->AtendimentoPedidoArquivoS->map(fn($a) => static::arquivoComOpcoes($a) + [
                'instrucoes' => static::instrucoes($a),
                'codatendimentopedidoarquivo' => $a->codatendimentopedidoarquivo,
                'tipo' => $a->tipo,
                'apagado' => $a->apagado?->format('Y-m-d H:i:s'),
                // o navegador do PDV abre sem login: a rota e' assinada e vale o turno
                'url' => $a->apagado ? null : URL::temporarySignedRoute(
                    'atendimento.pedido.arquivo',
                    now()->addHours(4),
                    ['codatendimentopedidoarquivo' => $a->codatendimentopedidoarquivo]
                ),
            ])->all(),
        ];
    }

    /**
     * Os pedidos do setor de quem ainda está fora da loja (sem senha), na ordem em que foram
     * mandados, cada um com a fila que teria: a tela da fila os mistura às senhas pela espera
     * desde o envio (TASK-333). O atendente adianta ou cancela.
     */
    public static function abertos(int $codsetor): array
    {
        // o banco ja' separa os em aberto: a fila pergunta a cada poucos segundos
        $pedidos = AtendimentoPedido::where('codsetor', $codsetor)
            ->whereNull('cancelado')
            ->whereRaw('(
                codatendimentosenha is null
                or exists (
                    select 1 from tblatendimentosenha s
                    where s.codatendimentosenha = tblatendimentopedido.codatendimentosenha
                    and s.cancelada is not null
                )
            )')
            ->with(['AtendimentoSenha', 'AtendimentoPedidoArquivoS'])
            ->orderBy('criacao')
            ->get();
        $abertos = [];
        foreach ($pedidos as $pedido) {
            if (static::situacao($pedido) === static::SITUACAO_ABERTO) {
                $abertos[] = static::paraAtendente($pedido) + ['fila' => static::filaDoPedido($pedido)];
            }
        }
        return $abertos;
    }

    /**
     * O que o "Gerar negócio" põe no negócio do PDV: os produtos com a quantidade (preço do
     * catálogo do PDV) e o cliente achado pelo CPF/CNPJ do pedido.
     */
    public static function negocio(AtendimentoPedido $pedido): array
    {
        // o pedido do WhatsApp nao tem arquivo: o negocio abre vazio, so' com o cliente
        $orcamento = $pedido->AtendimentoPedidoArquivoS->isEmpty()
            ? ['itens' => [], 'erro' => null]
            : static::orcamentoPedido($pedido);
        $pessoa = null;
        if ($pedido->cnpj) {
            $pessoa = DB::selectOne('
                select p.codpessoa, p.pessoa, p.fantasia
                from tblpessoa p
                where p.cnpj = :cnpj
                and p.fisica = :fisica
                and p.inativo is null
                order by p.codpessoa
                limit 1
            ', ['cnpj' => $pedido->cnpj, 'fisica' => $pedido->fisica ? 'true' : 'false']);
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
            'cnpj' => $pedido->cnpj,
            'fisica' => $pedido->fisica,
            'nome' => $pedido->nome,
        ];
    }

    // ------------------------------------------------------------------
    // A rotina diária
    // ------------------------------------------------------------------

    /**
     * Apaga do disco os arquivos dos pedidos atendidos ou cancelados há mais de N dias e os que
     * subiram e não viraram pedido. O pedido em aberto mantém o arquivo; o registro fica. O PDF
     * inteiro do Só algumas fica enquanto o arquivo que saiu dele está no disco; a foto da
     * montagem, enquanto a montagem está (TASK-330).
     */
    public static function apagarArquivos(?Carbon $agora = null): int
    {
        $agora = $agora ?? Carbon::now();
        $limite = $agora->copy()->subDays((int) config('mg.atendimento.dias_arquivo'));
        $semPedido = $agora->copy()->subHours(static::HORAS_ARQUIVO_SEM_PEDIDO);
        $lista = DB::select('
            select a.codatendimentopedidoarquivo
            from tblatendimentopedidoarquivo a
            left join tblatendimentopedido p on p.codatendimentopedido = a.codatendimentopedido
            left join tblatendimentosenha s on s.codatendimentosenha = p.codatendimentosenha
            where a.apagado is null
            and (
                (
                    a.codatendimentopedido is null
                    and a.criacao < :sempedido
                    and not exists (
                        select 1
                        from tblatendimentopedidoarquivo u
                        where u.codatendimentopedidoarquivooriginal = a.codatendimentopedidoarquivo
                        and u.codatendimentopedido is not null
                        and u.apagado is null
                    )
                )
                or p.cancelado < :limite1
                or s.atendida < :limite2
            )
        ', ['sempedido' => $semPedido, 'limite1' => $limite, 'limite2' => $limite]);
        $disco = Storage::disk(static::DISK);
        foreach ($lista as $l) {
            $arquivo = AtendimentoPedidoArquivo::find($l->codatendimentopedidoarquivo);
            $disco->delete($arquivo->arquivo);
            $arquivo->update(['apagado' => $agora]);
        }
        // a foto que nao entrou em montagem nenhuma e a da montagem que ja' foi apagada
        $fotos = DB::select('
            select f.codatendimentopedidofoto
            from tblatendimentopedidofoto f
            left join tblatendimentopedidoarquivo a on a.codatendimentopedidoarquivo = f.codatendimentopedidoarquivo
            where f.apagado is null
            and (
                (f.codatendimentopedidoarquivo is null and f.criacao < :sempedido)
                or a.apagado is not null
            )
        ', ['sempedido' => $semPedido]);
        foreach ($fotos as $l) {
            $foto = AtendimentoPedidoFoto::find($l->codatendimentopedidofoto);
            $disco->delete($foto->arquivo);
            $foto->update(['apagado' => $agora]);
        }
        return count($lista) + count($fotos);
    }
}
