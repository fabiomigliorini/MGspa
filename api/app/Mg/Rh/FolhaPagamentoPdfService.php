<?php

namespace Mg\Rh;

use Smalot\PdfParser\Parser;

/**
 * Lê os holerites do PDF que o escritório contábil manda (TASK-291).
 *
 * Só o formato do holerite (Folha Mensal, 13º adiantamento e integral): férias
 * e rescisão vêm em outro formulário e são digitadas.
 *
 * O texto do PDF sai fora de ordem, então a leitura é pela POSIÇÃO de cada
 * texto na página, a partir dos rótulos impressos no holerite:
 *   - "Nome do Funcionário": logo abaixo dele vem o nome; à esquerda, abaixo do
 *     rótulo "Código", o código do funcionário no escritório;
 *   - acima do nome ficam a empresa, o CNPJ (ou o CEI, na Fazenda), o tipo
 *     ("Folha Mensal", "13o. Adiantamento") e a referência ("Novembro de 2026");
 *   - "Valor Líquido": o valor fica à direita, na mesma altura. O rótulo pode
 *     vir partido ("Va" + "lor Líquido", desde dezembro/2026), então vale o
 *     pedaço que termina em "Líquido".
 * Cada holerite vem duas vezes (as duas vias); quem deduplica é quem chama.
 */
class FolhaPagamentoPdfService
{
    // Tipo impresso no canto do holerite => tblfolhapagamento.tipo
    const TIPOS_PDF = [
        'FOLHA MENSAL' => FolhaPagamento::TIPO_MENSAL,
        '13O. ADIANTAMENTO' => FolhaPagamento::TIPO_DECIMO_PRIMEIRA,
        '13O. INTEGRAL' => FolhaPagamento::TIPO_DECIMO_SEGUNDA,
    ];

    const REGEX_REFERENCIA = '/^(Janeiro|Fevereiro|Março|Abril|Maio|Junho|Julho|Agosto|Setembro|Outubro|Novembro|Dezembro) de \d{4}$/u';
    // Aceita o CNPJ alfanumérico (TASK-283).
    const REGEX_CNPJ = '/[0-9A-Z]{2}\.[0-9A-Z]{3}\.[0-9A-Z]{3}\/[0-9A-Z]{4}-\d{2}/';
    const REGEX_VALOR = '/^\d{1,3}(\.\d{3})*,\d{2}$/';

    // O cabeçalho (empresa, CNPJ, tipo, referência) vai até ~32 pontos acima
    // do rótulo "Nome do Funcionário".
    const ALTURA_CABECALHO = 40;

    /**
     * Holerites do PDF, um por via:
     * [['cnpj', 'tipo_pdf', 'referencia', 'codigo', 'nome', 'valor'], ...]
     */
    public static function holerites(string $arquivo): array
    {
        try {
            $pdf = (new Parser())->parseFile($arquivo);
        } catch (\Throwable $e) {
            throw new \Exception('Não foi possível ler este PDF. Confira se é o PDF dos holerites que o escritório mandou.');
        }

        $holerites = [];
        foreach ($pdf->getPages() as $page) {
            $itens = [];
            foreach ($page->getDataTm() as $item) {
                $texto = trim(preg_replace('/\s+/u', ' ', (string) $item[1]));
                if ($texto === '') {
                    continue;
                }
                $itens[] = ['x' => (float) $item[0][4], 'y' => (float) $item[0][5], 't' => $texto];
            }

            // Um rótulo "Nome do Funcionário" por holerite, de cima para baixo.
            $rotulos = array_values(array_filter($itens, fn ($i) => $i['t'] === 'Nome do Funcionário'));
            usort($rotulos, fn ($a, $b) => $b['y'] <=> $a['y']);

            foreach ($rotulos as $n => $rotulo) {
                $topo = $rotulo['y'] + static::ALTURA_CABECALHO;
                $base = isset($rotulos[$n + 1]) ? $rotulos[$n + 1]['y'] + static::ALTURA_CABECALHO : -INF;
                $bloco = array_values(array_filter($itens, fn ($i) => $i['y'] <= $topo && $i['y'] > $base));

                $holerite = static::lerHolerite($rotulo, $bloco);
                if ($holerite) {
                    $holerites[] = $holerite;
                }
            }
        }

        return $holerites;
    }

    protected static function lerHolerite(array $rotulo, array $bloco): ?array
    {
        $linhaNome = fn ($i) => $i['y'] < $rotulo['y'] - 3 && $i['y'] > $rotulo['y'] - 16;

        $codigo = null;
        $nome = null;
        $cnpj = null;
        $tipo = null;
        $referencia = null;
        $rotuloValor = null;

        foreach ($bloco as $i) {
            if ($linhaNome($i) && $i['x'] < $rotulo['x'] - 3 && preg_match('/^\d+$/', $i['t'])) {
                $codigo = $i['t'];
            } elseif ($linhaNome($i) && abs($i['x'] - $rotulo['x']) < 5) {
                $nome = $i['t'];
            } elseif (preg_match(static::REGEX_CNPJ, $i['t'], $m)) {
                $cnpj = $cnpj ?? $m[0];
            } elseif (isset(static::TIPOS_PDF[static::normalizar($i['t'])])) {
                $tipo = $tipo ?? $i['t'];
            } elseif (preg_match(static::REGEX_REFERENCIA, $i['t'])) {
                $referencia = $referencia ?? $i['t'];
            } elseif (str_ends_with($i['t'], 'Líquido')) {
                $rotuloValor = $i;
            }
        }

        if ($nome === null || $rotuloValor === null) {
            return null;
        }

        // O líquido: o valor à direita do rótulo, na mesma altura.
        $valor = null;
        $xValor = -INF;
        foreach ($bloco as $i) {
            if (abs($i['y'] - $rotuloValor['y']) <= 6
                && $i['x'] > $rotuloValor['x'] + 30
                && $i['x'] > $xValor
                && preg_match(static::REGEX_VALOR, $i['t'])) {
                $valor = static::valor($i['t']);
                $xValor = $i['x'];
            }
        }
        if ($valor === null) {
            return null;
        }

        return [
            'cnpj' => $cnpj,
            'tipo_pdf' => $tipo,
            'referencia' => $referencia,
            'codigo' => $codigo,
            'nome' => $nome,
            'valor' => $valor,
        ];
    }

    public static function tipo(?string $tipoPdf): ?int
    {
        return $tipoPdf === null ? null : (static::TIPOS_PDF[static::normalizar($tipoPdf)] ?? null);
    }

    // Maiúsculas, sem acento e com um espaço só: é assim que o nome do PDF se
    // compara com o do cadastro.
    public static function normalizar(?string $texto): string
    {
        $texto = \Illuminate\Support\Str::ascii((string) $texto);
        return strtoupper(trim(preg_replace('/\s+/', ' ', $texto)));
    }

    protected static function valor(string $texto): float
    {
        return round((float) str_replace(['.', ','], ['', '.'], $texto), 2);
    }
}
