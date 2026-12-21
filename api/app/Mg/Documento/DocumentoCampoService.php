<?php

namespace Mg\Documento;

use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\DB;
use Mg\Midia\MidiaService;
use Mg\Midia\MidiaTamanho;
use Mg\Pessoa\PessoaMidiaService;

/**
 * Os campos do cadastro no texto do modelo (TASK-337, doc-11). O editor marca cada campo
 * como <span data-campo="pessoa.nome">; a emissão troca a marca pelo valor do cadastro, sem
 * deixar corrigir ali: falta no cadastro, a emissão recusa e diz o que falta.
 *
 * As fontes são a pessoa que assina, a filial, o colaborador (o contrato do documento: o
 * acordo 5x2) e o próprio documento. Cada processo que acoplar depois registra os campos
 * dele aqui.
 *
 * O HTML do editor passa por limpar() ao gravar o modelo e ao emitir: só as tags e os
 * atributos que o editor usa, porque a página de assinar mostra o texto como HTML.
 *
 * A foto do rosto é a foto principal da galeria, congelada no texto como imagem (entra no
 * hash): no termo de adesão, a pessoa assina à mão autorizando a foto impressa.
 */
class DocumentoCampoService
{
    /** Os campos, pela fonte, na ordem da lista do botão "Campo" do editor. */
    const CAMPOS = [
        'Pessoa' => [
            'pessoa.nome' => 'Nome',
            'pessoa.documento' => 'CPF ou CNPJ',
            'pessoa.rg' => 'RG',
            'pessoa.ctps' => 'Carteira de trabalho',
            'pessoa.seriectps' => 'Série da carteira de trabalho',
            'pessoa.endereco' => 'Endereço',
            'pessoa.cidade' => 'Cidade',
            'pessoa.nascimento' => 'Data de nascimento',
            'pessoa.foto' => 'Foto do rosto',
        ],
        'Filial' => [
            'filial.razaosocial' => 'Razão social',
            'filial.documento' => 'CNPJ ou CPF',
            'filial.endereco' => 'Endereço',
            'filial.cidade' => 'Cidade',
        ],
        'Colaborador' => [
            'colaborador.admissao' => 'Admissão',
            'colaborador.cargo' => 'Cargo',
        ],
        'Documento' => [
            'documento.data' => 'Data da emissão',
        ],
    ];

    /** As tags que o editor produz; o resto perde a tag e fica com o texto. */
    const TAGS = ['div', 'p', 'br', 'b', 'strong', 'i', 'em', 'u', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ol', 'ul', 'li', 'span'];

    /** As que somem com o conteúdo. */
    const TAGS_FORA = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'link', 'meta', 'img', 'svg'];

    /** A lista do botão "Campo": [{fonte, campos: [{campo, rotulo}]}]. */
    public static function lista(): array
    {
        $ret = [];
        foreach (static::CAMPOS as $fonte => $campos) {
            $itens = [];
            foreach ($campos as $campo => $rotulo) {
                $itens[] = ['campo' => $campo, 'rotulo' => $rotulo];
            }
            $ret[] = ['fonte' => $fonte, 'campos' => $itens];
        }
        return $ret;
    }

    /** O nome do campo para a mensagem: "Pessoa: Nome". */
    public static function rotulo(string $campo): string
    {
        foreach (static::CAMPOS as $fonte => $campos) {
            if (isset($campos[$campo])) {
                return "{$fonte}: {$campos[$campo]}";
            }
        }
        return $campo;
    }

    /** O modelo usa algum campo do colaborador: o documento é de um contrato. */
    public static function usaColaborador(?string $html): bool
    {
        return str_contains((string) $html, 'data-campo="colaborador.');
    }

    /** Usa a foto do rosto. */
    public static function usaFoto(?string $html): bool
    {
        return str_contains((string) $html, 'data-campo="pessoa.foto"');
    }

    /**
     * O colaborador ativo da pessoa na filial (o mais recente), para o documento que usa os
     * campos do colaborador e não veio de um contrato escolhido.
     */
    public static function colaboradorAtivo(int $codpessoa, int $codfilial): ?int
    {
        $c = DB::selectOne('
            SELECT codcolaborador FROM tblcolaborador
            WHERE codpessoa = :codpessoa AND codfilial = :codfilial AND rescisao IS NULL
            ORDER BY contratacao DESC, codcolaborador DESC
            LIMIT 1
        ', ['codpessoa' => $codpessoa, 'codfilial' => $codfilial]);
        return $c?->codcolaborador;
    }

    /** Os valores do cadastro: nulo quando o cadastro não tem. */
    public static function valores(int $codpessoa, int $codfilial, Carbon $data, ?int $codcolaborador = null): array
    {
        $pessoa = static::pessoa($codpessoa);
        $filial = DB::selectOne('SELECT codpessoa FROM tblfilial WHERE codfilial = :codfilial', ['codfilial' => $codfilial]);
        abort_unless($filial, 422, 'Filial não encontrada.');
        $empresa = static::pessoa((int) $filial->codpessoa);
        $colaborador = $codcolaborador ? static::colaborador($codcolaborador, $data) : null;

        return [
            'pessoa.nome' => $pessoa->pessoa,
            'pessoa.documento' => static::documento($pessoa),
            'pessoa.rg' => $pessoa->rg,
            'pessoa.ctps' => $pessoa->ctps,
            'pessoa.seriectps' => $pessoa->seriectps,
            'pessoa.endereco' => static::endereco($pessoa),
            'pessoa.cidade' => static::cidade($pessoa),
            'pessoa.nascimento' => $pessoa->nascimento ? Carbon::parse($pessoa->nascimento)->format('d/m/Y') : null,
            // só lê a foto se o texto usa o campo
            'pessoa.foto' => fn () => static::foto($codpessoa),
            'filial.razaosocial' => $empresa->pessoa,
            'filial.documento' => static::documento($empresa),
            'filial.endereco' => static::endereco($empresa),
            'filial.cidade' => static::cidade($empresa),
            'colaborador.admissao' => $colaborador?->contratacao
                ? Carbon::parse($colaborador->contratacao)->format('d/m/Y')
                : null,
            'colaborador.cargo' => $colaborador?->cargo,
            'documento.data' => $data->translatedFormat('j \d\e F \d\e Y'),
        ];
    }

    /**
     * Troca as marcas pelos valores. Devolve o HTML preenchido e os campos que faltam no
     * cadastro (o rótulo de cada um), que a emissão recusa.
     *
     * @return array{texto: string, faltando: string[]}
     */
    public static function preencher(string $html, array $valores): array
    {
        $doc = static::carregar(static::limpar($html));
        $faltando = [];
        $marcas = [];
        foreach ($doc->getElementsByTagName('span') as $span) {
            if ($span->hasAttribute('data-campo')) {
                $marcas[] = $span;
            }
        }
        foreach ($marcas as $span) {
            $campo = $span->getAttribute('data-campo');
            $valor = $valores[$campo] ?? null;
            if ($valor instanceof \Closure) {
                $valor = $valor();
            }
            if ($valor === null || trim((string) $valor) === '') {
                $faltando[] = static::rotulo($campo);
                // na prévia, o que falta aparece no lugar, para quem emite ver onde
                $valor = '{' . static::rotulo($campo) . ': falta no cadastro}';
            } elseif ($campo === 'pessoa.foto') {
                $img = $doc->createElement('img');
                $img->setAttribute('src', $valor);
                // 4 cm de altura: a foto 3:4 sai no tamanho da 3x4 de documento
                $img->setAttribute('style', 'height: 40mm');
                $span->parentNode->replaceChild($img, $span);
                continue;
            }
            $span->parentNode->replaceChild($doc->createTextNode(trim((string) $valor)), $span);
        }
        return ['texto' => static::html($doc), 'faltando' => array_values(array_unique($faltando))];
    }

    /** Só as tags e os atributos que o editor usa. */
    public static function limpar(string $html): string
    {
        $doc = static::carregar($html);
        static::limparNo($doc->documentElement, $doc);
        return static::html($doc);
    }

    private static function limparNo(DOMNode $no, DOMDocument $doc): void
    {
        // de trás para frente: desembrulhar uma tag põe os filhos no lugar dela
        for ($i = $no->childNodes->length - 1; $i >= 0; $i--) {
            $filho = $no->childNodes->item($i);
            if ($filho instanceof DOMElement) {
                $tag = strtolower($filho->tagName);
                if (in_array($tag, static::TAGS_FORA, true)) {
                    $no->removeChild($filho);
                    continue;
                }
                static::limparNo($filho, $doc);
                if (!in_array($tag, static::TAGS, true)) {
                    while ($filho->firstChild) {
                        $no->insertBefore($filho->firstChild, $filho);
                    }
                    $no->removeChild($filho);
                    continue;
                }
                static::limparAtributos($filho, $tag);
            } elseif ($filho->nodeType === XML_COMMENT_NODE) {
                $no->removeChild($filho);
            }
        }
    }

    private static function limparAtributos(DOMElement $el, string $tag): void
    {
        $alinhamento = null;
        $estilo = (string) $el->getAttribute('style');
        if (preg_match('/text-align\s*:\s*(left|center|right|justify)/i', $estilo, $m)) {
            $alinhamento = strtolower($m[1]);
        }
        $align = strtolower((string) $el->getAttribute('align'));
        if (!$alinhamento && in_array($align, ['left', 'center', 'right', 'justify'], true)) {
            $alinhamento = $align;
        }
        $campo = $tag === 'span' ? (string) $el->getAttribute('data-campo') : '';

        foreach (iterator_to_array($el->attributes) as $atributo) {
            $el->removeAttribute($atributo->name);
        }
        if ($alinhamento && $tag !== 'span') {
            $el->setAttribute('style', "text-align: {$alinhamento}");
        }
        if ($campo !== '' && preg_match('/^[a-z]+\.[a-z]+$/', $campo)) {
            $el->setAttribute('data-campo', $campo);
            $el->setAttribute('class', 'bg-blue-1 text-primary');
            $el->setAttribute('contenteditable', 'false');
        }
    }

    private static function carregar(string $html): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="utf-8"?><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        return $doc;
    }

    /** O HTML de dentro da <div> que embrulhou o texto. */
    private static function html(DOMDocument $doc): string
    {
        $ret = '';
        foreach ($doc->documentElement->childNodes as $filho) {
            $ret .= $doc->saveHTML($filho);
        }
        return $ret;
    }

    /** A admissão e o cargo na data da emissão (o cargo que estava valendo). */
    private static function colaborador(int $codcolaborador, Carbon $data): ?object
    {
        return DB::selectOne('
            SELECT c.contratacao,
                (SELECT ca.cargo
                   FROM tblcolaboradorcargo cc
                   JOIN tblcargo ca ON ca.codcargo = cc.codcargo
                  WHERE cc.codcolaborador = c.codcolaborador
                    AND cc.inicio <= :data
                    AND (cc.fim IS NULL OR cc.fim >= :data)
                  ORDER BY cc.inicio DESC
                  LIMIT 1) AS cargo
            FROM tblcolaborador c
            WHERE c.codcolaborador = :codcolaborador
        ', ['codcolaborador' => $codcolaborador, 'data' => $data->toDateString()]);
    }

    /** A foto principal, em JPEG, pronta para o texto; nula sem foto. */
    private static function foto(int $codpessoa): ?string
    {
        $pm = PessoaMidiaService::fotoPrincipal($codpessoa);
        if (!$pm) {
            return null;
        }
        $imagem = imagecreatefromwebp(MidiaService::arquivoTamanho($pm->Midia, MidiaTamanho::CARD));
        abort_unless($imagem, 422, 'Não consegui abrir a foto principal da pessoa.');
        ob_start();
        imagejpeg($imagem, null, 85);
        return 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
    }

    private static function pessoa(int $codpessoa): object
    {
        $p = DB::selectOne('
            SELECT p.pessoa, p.fisica, p.cnpj, p.rg, p.ctps, p.seriectps, p.nascimento,
                   p.endereco, p.numero, p.complemento, p.bairro, p.cep,
                   c.cidade, e.sigla AS uf
            FROM tblpessoa p
            LEFT JOIN tblcidade c ON c.codcidade = p.codcidade
            LEFT JOIN tblestado e ON e.codestado = c.codestado
            WHERE p.codpessoa = :codpessoa
        ', ['codpessoa' => $codpessoa]);
        abort_unless($p, 422, 'Pessoa não encontrada.');
        return $p;
    }

    private static function documento(object $p): ?string
    {
        if (empty($p->cnpj)) {
            return null;
        }
        $numero = str_pad((string) $p->cnpj, $p->fisica ? 11 : 14, '0', STR_PAD_LEFT);
        return $p->fisica ? formataCpf($numero) : formataCnpj($numero);
    }

    private static function endereco(object $p): ?string
    {
        if (empty($p->endereco)) {
            return null;
        }
        $ret = trim($p->endereco);
        if (!empty($p->numero)) {
            $ret .= ', ' . trim($p->numero);
        }
        if (!empty($p->complemento)) {
            $ret .= ', ' . trim($p->complemento);
        }
        if (!empty($p->bairro)) {
            $ret .= ', ' . trim($p->bairro);
        }
        // a cidade é outro campo: o modelo que quiser põe os dois
        return $ret;
    }

    private static function cidade(object $p): ?string
    {
        if (empty($p->cidade)) {
            return null;
        }
        return trim($p->cidade) . (!empty($p->uf) ? '/' . $p->uf : '');
    }
}
