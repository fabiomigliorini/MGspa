<?php

namespace Mg\Rh;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Filial\Filial;
use Mg\Titulo\TituloService;

/**
 * Lote da folha de pagamento (TASK-291).
 *
 * O lote é a própria folha: o RH registra o líquido de cada colaborador e o
 * lote gera UM título a pagar, anônimo, com o total. O título sai em nome da
 * própria filial, sem portador; quem diz de onde o dinheiro saiu é o pagamento,
 * quando o Financeiro baixa o título pela tela normal do contas.
 *
 * O lote se altera até o título ter qualquer baixa, e o título acompanha (valor,
 * vencimento, observação). No contas o título fica travado: só se baixa
 * (Titulo::geradoAutomaticamente).
 */
class FolhaPagamentoService
{
    // Conta contábil "Folha de Pagamento", criada com código fixo pelo
    // api/database/folha_pagamento.sql.
    const CODCONTACONTABIL = 1000;
    const CODTIPOTITULO = TituloService::TIPO_DUPLICATA_PAGAR;

    /**
     * Lotes para a lista. Filtros: codfilial, tipo, ano (da data de pagamento),
     * inativo (1 ativos, 2 inativos, 9 todos; padrão ativos).
     */
    public static function listar(array $filtro)
    {
        $qry = FolhaPagamento::with(['Filial', 'Titulo'])
            ->withCount('FolhaPagamentoColaboradorS');

        if (!empty($filtro['codfilial'])) {
            $qry->where('codfilial', $filtro['codfilial']);
        }
        if (!empty($filtro['tipo'])) {
            $qry->where('tipo', $filtro['tipo']);
        }
        if (!empty($filtro['ano'])) {
            $qry->whereYear('pagamento', (int) $filtro['ano']);
        }
        switch ((int) ($filtro['inativo'] ?? 1)) {
            case 2:
                $qry->whereNotNull('inativo');
                break;
            case 9:
                break;
            default:
                $qry->whereNull('inativo');
        }

        return $qry->orderBy('pagamento', 'desc')
            ->orderBy('codfolhapagamento', 'desc')
            ->get();
    }

    /**
     * Colaboradores da filial para o formulário do lote: todos os vínculos da
     * filial, com `ativo` para a lista já vir com quem está trabalhando. O
     * rescindido entra pelo "+ Colaborador" (lote de rescisão).
     */
    public static function colaboradores(int $codfilial): array
    {
        return DB::select("
            SELECT
                c.codcolaborador,
                c.codpessoa,
                p.pessoa AS nome,
                p.cnpj   AS cpf,
                p.fisica,
                c.numerocontabilidade,
                c.contratacao,
                c.rescisao,
                (c.rescisao IS NULL OR c.rescisao >= current_date) AS ativo
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE c.codfilial = :codfilial
            ORDER BY p.pessoa, c.contratacao DESC
        ", ['codfilial' => $codfilial]);
    }

    /**
     * Linhas gravadas de um lote, com o nome e o CPF do cadastro.
     */
    public static function linhas(int $codfolhapagamento): array
    {
        return DB::select("
            SELECT
                i.codfolhapagamentocolaborador,
                i.codcolaborador,
                c.codpessoa,
                p.pessoa AS nome,
                p.cnpj   AS cpf,
                p.fisica,
                c.numerocontabilidade,
                i.valor
            FROM tblfolhapagamentocolaborador i
            JOIN tblcolaborador c ON c.codcolaborador = i.codcolaborador
            JOIN tblpessoa p      ON p.codpessoa = c.codpessoa
            WHERE i.codfolhapagamento = :codfolhapagamento
            ORDER BY p.pessoa
        ", ['codfolhapagamento' => $codfolhapagamento]);
    }

    /**
     * Grava o lote com as linhas que têm valor e cria o título a pagar.
     *
     * $dados: codfilial, tipo, pagamento, observacao, itens [{codcolaborador, valor}].
     */
    public static function finalizar(array $dados): FolhaPagamento
    {
        $codfilial = (int) $dados['codfilial'];
        $tipo = (int) $dados['tipo'];
        $linhas = static::linhasValidas($codfilial, $dados['itens'] ?? []);
        $valor = round(array_sum(array_column($linhas, 'valor')), 2);

        $filial = Filial::findOrFail($codfilial);
        if (empty($filial->codpessoa)) {
            throw new \Exception("A filial {$filial->filial} não tem pessoa cadastrada para o título.");
        }

        // O número do título é o código do lote, que precisa existir antes do
        // título: o lote guarda o codtitulo como NOT NULL.
        $codfolhapagamento = (int) DB::selectOne(
            "SELECT nextval('tblfolhapagamento_codfolhapagamento_seq') AS cod"
        )->cod;

        $hoje = Carbon::today()->toDateString();
        $titulo = TituloService::criar([
            'codtipotitulo' => static::CODTIPOTITULO,
            'codfilial' => $codfilial,
            'codportador' => null,
            'codpessoa' => $filial->codpessoa,
            'codcontacontabil' => static::CODCONTACONTABIL,
            'valor' => $valor,
            'numero' => static::numeroTitulo($codfolhapagamento),
            'transacao' => $hoje,
            'emissao' => $hoje,
            'vencimento' => $dados['pagamento'],
            // Só o tipo: a data de pagamento não diz a que mês a folha se
            // refere (a de novembro é paga em dezembro).
            'observacao' => FolhaPagamento::TIPO_DESCRICAO[$tipo],
        ]);

        $folha = new FolhaPagamento([
            'codfilial' => $codfilial,
            'tipo' => $tipo,
            'pagamento' => $dados['pagamento'],
            'valor' => $valor,
            'codtitulo' => $titulo->codtitulo,
            'observacao' => $dados['observacao'] ?? null,
        ]);
        $folha->codfolhapagamento = $codfolhapagamento;
        $folha->save();

        foreach ($linhas as $l) {
            (new FolhaPagamentoColaborador([
                'codfolhapagamento' => $codfolhapagamento,
                'codcolaborador' => $l['codcolaborador'],
                'valor' => $l['valor'],
            ]))->save();
        }

        // Os PDFs importados na tela ficam guardados no lote.
        FolhaPagamentoArquivoService::salvarTemporarios($codfolhapagamento, $dados['pdfs'] ?? []);

        return $folha->refresh();
    }

    /**
     * Altera o lote enquanto o título não tem baixa nenhuma. A filial não muda
     * (a lista de colaboradores depende dela). O título acompanha: valor (a
     * diferença entra como ajuste), vencimento e observação.
     */
    public static function alterar(int $codfolhapagamento, array $dados): FolhaPagamento
    {
        $folha = FolhaPagamento::with('Titulo')->lockForUpdate()->findOrFail($codfolhapagamento);
        static::verificarEditavel($folha);

        if (!empty($dados['codfilial']) && (int) $dados['codfilial'] !== $folha->codfilial) {
            throw new \Exception('A filial do lote não muda. Inative este lote e faça outro na filial certa.');
        }

        $tipo = (int) $dados['tipo'];
        $linhas = static::linhasValidas($folha->codfilial, $dados['itens'] ?? []);
        $valor = round(array_sum(array_column($linhas, 'valor')), 2);

        // Linhas: troca o conjunto inteiro pelo que veio da tela.
        $novos = [];
        foreach ($linhas as $l) {
            $novos[$l['codcolaborador']] = $l['valor'];
        }
        foreach ($folha->FolhaPagamentoColaboradorS()->get() as $item) {
            if (!array_key_exists($item->codcolaborador, $novos)) {
                $item->delete();
                continue;
            }
            if (round($item->valor, 2) != $novos[$item->codcolaborador]) {
                $item->valor = $novos[$item->codcolaborador];
                $item->save();
            }
            unset($novos[$item->codcolaborador]);
        }
        foreach ($novos as $codcolaborador => $v) {
            (new FolhaPagamentoColaborador([
                'codfolhapagamento' => $folha->codfolhapagamento,
                'codcolaborador' => $codcolaborador,
                'valor' => $v,
            ]))->save();
        }

        $folha->tipo = $tipo;
        $folha->pagamento = $dados['pagamento'];
        $folha->observacao = $dados['observacao'] ?? null;
        $folha->valor = $valor;
        $folha->save();

        $titulo = $folha->getRelationValue('Titulo');
        $titulo->vencimento = $dados['pagamento'];
        $titulo->observacao = FolhaPagamento::TIPO_DESCRICAO[$tipo];
        $titulo->save();
        if (round(abs((float) $titulo->valor), 2) != $valor) {
            TituloService::ajustarValor($titulo, $valor);
        }

        FolhaPagamentoArquivoService::salvarTemporarios($folha->codfolhapagamento, $dados['pdfs'] ?? []);

        return $folha->refresh();
    }

    /**
     * Inativa o lote e estorna o título. Só sem baixa: as linhas ficam
     * gravadas, como histórico do que foi lançado.
     */
    public static function inativar(int $codfolhapagamento): FolhaPagamento
    {
        $folha = FolhaPagamento::with('Titulo')->lockForUpdate()->findOrFail($codfolhapagamento);
        static::verificarEditavel($folha);

        TituloService::estornar($folha->getRelationValue('Titulo'));

        $folha->inativo = Carbon::now();
        $folha->save();

        return $folha->refresh();
    }

    /**
     * Arquivo de importação da folha no BB (Folhas de Pagamento → Importar
     * arquivo): `CPF;Valor`, CPF só com os dígitos e valor com ponto. O BB já
     * tem os favorecidos cadastrados, então não vão agência e conta. Formato
     * conferido com um arquivo importado no BB em 21/11/2026.
     *
     * Devolve [nome do arquivo, conteúdo].
     */
    public static function arquivoBb(int $codfolhapagamento): array
    {
        $folha = FolhaPagamento::findOrFail($codfolhapagamento);
        if ($folha->inativo) {
            throw new \Exception('Este lote está inativo: não gera arquivo para o banco.');
        }

        $linhas = ['CPF;Valor'];
        $semCpf = [];
        foreach (static::linhas($codfolhapagamento) as $l) {
            $cpf = preg_replace('/\D/', '', (string) $l->cpf);
            if (!$l->fisica || strlen($cpf) == 0 || strlen($cpf) > 11) {
                $semCpf[] = $l->nome;
                continue;
            }
            $linhas[] = str_pad($cpf, 11, '0', STR_PAD_LEFT) . ';' . number_format((float) $l->valor, 2, '.', '');
        }

        if ($semCpf) {
            throw new \Exception('Sem CPF no cadastro: ' . implode(', ', $semCpf) . '.');
        }

        return ["folha-{$codfolhapagamento}.csv", implode("\n", $linhas) . "\n"];
    }

    /**
     * Lê o PDF do escritório e casa cada holerite com um colaborador da filial
     * do lote. Não grava nada: quem preenche a tela é o front.
     *
     * Colaborador: pelo código do escritório (numerocontabilidade); sem achar,
     * pelo nome idêntico (sem acento nem maiúsculas) e só se houver um. Mais de
     * um volta como candidatos; nenhum volta sem colaborador.
     *
     * CNPJ diferente do da filial recusa; PDF sem CNPJ (o da Fazenda vem com
     * CEI) só avisa.
     */
    public static function importarPdf(int $codfilial, string $arquivo): array
    {
        $holerites = FolhaPagamentoPdfService::holerites($arquivo);
        if (empty($holerites)) {
            throw new \Exception(
                'Este PDF não está no formato do holerite do escritório (Folha Mensal ou 13º). '
                . 'Férias e rescisão são digitadas.'
            );
        }

        $avisos = [];

        // CNPJ
        $filial = Filial::with('Pessoa')->findOrFail($codfilial);
        $cnpjs = array_unique(array_filter(array_column($holerites, 'cnpj')));
        if (count($cnpjs) > 1) {
            throw new \Exception('O PDF tem holerites de mais de um CNPJ: ' . implode(', ', $cnpjs) . '.');
        }
        $cnpj = $cnpjs ? reset($cnpjs) : null;
        if ($cnpj) {
            $cnpjFilial = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) optional($filial->Pessoa)->cnpj));
            if (strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $cnpj)) !== $cnpjFilial) {
                throw new \Exception("Este PDF é do CNPJ {$cnpj}, que não é o da filial {$filial->filial}.");
            }
        } else {
            $avisos[] = 'PDF sem CNPJ: confira se é da filial do lote.';
        }

        // Tipo e referência: os do primeiro holerite que trouxer.
        $tipoPdf = null;
        $referencia = null;
        foreach ($holerites as $h) {
            $tipoPdf = $tipoPdf ?? $h['tipo_pdf'];
            $referencia = $referencia ?? $h['referencia'];
        }
        $tipo = FolhaPagamentoPdfService::tipo($tipoPdf);
        if ($tipoPdf && !$tipo) {
            $avisos[] = "Tipo \"{$tipoPdf}\" do PDF não reconhecido: o tipo do lote ficou como estava.";
        }

        // Colaboradores da filial, para casar por código e por nome.
        $porCodigo = [];
        $porNome = [];
        foreach (static::colaboradores($codfilial) as $c) {
            if (!empty($c->numerocontabilidade)) {
                $porCodigo[ltrim(trim($c->numerocontabilidade), '0')][] = $c;
            }
            $porNome[FolhaPagamentoPdfService::normalizar($c->nome)][] = $c;
        }
        // Com dois vínculos para o mesmo código ou nome, o ativo resolve.
        $resolver = function (array $lista) {
            if (count($lista) > 1) {
                $ativos = array_values(array_filter($lista, fn ($c) => $c->ativo));
                if (count($ativos) == 1) {
                    return $ativos;
                }
            }
            return $lista;
        };

        $linhas = [];
        $vistos = [];
        foreach ($holerites as $h) {
            // As duas vias do mesmo holerite viram uma linha só.
            $chave = ($h['codigo'] ?? '') . '|' . FolhaPagamentoPdfService::normalizar($h['nome']);
            if (isset($vistos[$chave])) {
                if ($vistos[$chave] != $h['valor']) {
                    $avisos[] = "{$h['nome']}: o PDF traz dois valores diferentes; ficou o primeiro.";
                }
                continue;
            }
            $vistos[$chave] = $h['valor'];

            $codigo = $h['codigo'] !== null ? ltrim($h['codigo'], '0') : null;
            $achados = $codigo !== null && isset($porCodigo[$codigo]) ? $resolver($porCodigo[$codigo]) : [];
            if (empty($achados)) {
                $achados = $resolver($porNome[FolhaPagamentoPdfService::normalizar($h['nome'])] ?? []);
            }

            $linhas[] = [
                'codigo' => $h['codigo'],
                'nome' => $h['nome'],
                'valor' => $h['valor'],
                'codcolaborador' => count($achados) == 1 ? (int) $achados[0]->codcolaborador : null,
                'candidatos' => count($achados) > 1
                    ? array_map(fn ($c) => (int) $c->codcolaborador, $achados)
                    : [],
            ];
        }

        return [
            'cnpj' => $cnpj,
            'tipo' => $tipo,
            'tipo_pdf' => $tipoPdf,
            'referencia' => $referencia,
            'avisos' => $avisos,
            'linhas' => $linhas,
        ];
    }

    /**
     * Grava o código do escritório no cadastro do colaborador (o "Corrigir
     * código" da tela do lote). Recusa o código que já é de outro colaborador
     * da mesma filial. Devolve a linha do colaborador como a de colaboradores().
     */
    public static function corrigirCodigo(int $codcolaborador, ?string $codigo): object
    {
        $colaborador = \Mg\Colaborador\Colaborador::findOrFail($codcolaborador);
        $codigo = trim((string) $codigo);
        $codigo = $codigo === '' ? null : $codigo;

        if ($codigo !== null) {
            $outro = DB::selectOne("
                SELECT p.pessoa
                FROM tblcolaborador c
                JOIN tblpessoa p ON p.codpessoa = c.codpessoa
                WHERE c.codfilial = :codfilial
                  AND c.codcolaborador <> :codcolaborador
                  AND ltrim(trim(c.numerocontabilidade), '0') = ltrim(:codigo, '0')
                LIMIT 1
            ", [
                'codfilial' => $colaborador->codfilial,
                'codcolaborador' => $codcolaborador,
                'codigo' => $codigo,
            ]);
            if ($outro) {
                throw new \Exception("O código {$codigo} já é de {$outro->pessoa} nesta filial.");
            }
        }

        $colaborador->numerocontabilidade = $codigo;
        $colaborador->save();

        foreach (static::colaboradores($colaborador->codfilial) as $c) {
            if ((int) $c->codcolaborador === $codcolaborador) {
                return $c;
            }
        }
        throw new \Exception('Colaborador não encontrado na filial.');
    }

    /**
     * Folhas pagas a um colaborador (card na tela da pessoa): só lotes ativos.
     */
    public static function doColaborador(int $codcolaborador): array
    {
        $linhas = DB::select("
            SELECT
                f.codfolhapagamento,
                f.tipo,
                f.pagamento,
                f.observacao,
                fil.filial,
                i.valor
            FROM tblfolhapagamentocolaborador i
            JOIN tblfolhapagamento f ON f.codfolhapagamento = i.codfolhapagamento
            JOIN tblfilial fil       ON fil.codfilial = f.codfilial
            WHERE i.codcolaborador = :codcolaborador
              AND f.inativo IS NULL
            ORDER BY f.pagamento DESC, f.codfolhapagamento DESC
        ", ['codcolaborador' => $codcolaborador]);

        foreach ($linhas as $l) {
            $l->tipo_descricao = FolhaPagamento::TIPO_DESCRICAO[$l->tipo] ?? (string) $l->tipo;
        }

        return $linhas;
    }

    public static function numeroTitulo(int $codfolhapagamento): string
    {
        return 'FOLHA ' . str_pad((string) $codfolhapagamento, 8, '0', STR_PAD_LEFT);
    }

    /**
     * Lote inativo, título estornado ou com qualquer baixa: não se mexe mais.
     */
    protected static function verificarEditavel(FolhaPagamento $folha): void
    {
        if ($folha->inativo) {
            throw new \Exception('Este lote está inativo.');
        }
        $titulo = $folha->getRelationValue('Titulo');
        if (!empty($titulo->estornado)) {
            throw new \Exception('O título deste lote está estornado.');
        }
        if (round((float) $titulo->valor, 2) != round((float) $titulo->saldo, 2)) {
            throw new \Exception(
                'O título deste lote já teve baixa no contas: o lote não pode mais ser alterado nem inativado. '
                . 'Se a baixa foi engano, o Financeiro cancela o pagamento antes.'
            );
        }
    }

    /**
     * Linhas do formulário: só as que têm valor, de colaboradores da filial do
     * lote, sem repetir. Junta todos os erros antes de recusar.
     */
    protected static function linhasValidas(int $codfilial, array $itens): array
    {
        $daFilial = [];
        foreach (static::colaboradores($codfilial) as $c) {
            $daFilial[(int) $c->codcolaborador] = $c->nome;
        }

        $linhas = [];
        $erros = [];
        foreach ($itens as $item) {
            $cod = (int) ($item['codcolaborador'] ?? 0);
            $valor = round((float) ($item['valor'] ?? 0), 2);
            if ($valor <= 0) {
                continue;
            }
            if (!isset($daFilial[$cod])) {
                $erros[] = "Colaborador #{$cod} não é desta filial.";
                continue;
            }
            if (isset($linhas[$cod])) {
                $erros[] = "{$daFilial[$cod]}: repetido no lote.";
                continue;
            }
            $linhas[$cod] = ['codcolaborador' => $cod, 'valor' => $valor];
        }

        if ($erros) {
            throw new \Exception(implode(' ', $erros));
        }
        if (empty($linhas)) {
            throw new \Exception('Nenhum colaborador com valor no lote.');
        }

        return array_values($linhas);
    }
}
