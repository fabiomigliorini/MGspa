<?php

namespace Mg\Pagamento;

use Carbon\Carbon;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Mg\Dispositivo\DispositivoService;

/**
 * Listagem unica de pagamentos (M6.1 doc-3): venda e titulo, em qualquer
 * estado. Ajuste, transferencia e item do caixa nao sao pagamento (movimento
 * do portador). A mesma consulta serve o contas (v1/pagamento, filiais do
 * usuario) e o PDV (v1/pdv/pagamento, travada no PDV). Cada filtro e' uma
 * coluna do pagamento (TASK-363).
 */
class PagamentoListaService
{
    // origem do pagamento: o documento que ele quitou
    const ORIGEM_VENDA = 'V';
    const ORIGEM_TITULO = 'T';

    const ORIGENS = [
        self::ORIGEM_VENDA => 'Venda',
        self::ORIGEM_TITULO => 'Títulos',
    ];

    const FILTROS = [
        'codpagamento',
        'transacao_de',
        'transacao_ate',
        'valor_de',
        'valor_ate',
        'codfilial',
        'coddispositivo',
        'coddispositivoperfil',
        'codportador',
        'meio',
        'estado',
        'origem',
        'codpessoa',
        'codmaquineta',
        'documento',
        'codusuariocriacao',
    ];

    const RELACOES = [
        'Pessoa:codpessoa,fantasia',
        'Negocio:codnegocio,codpessoa,lancamento',
        'Portador:codportador,portador,codfilial,tipo',
        'Maquineta:codmaquineta,apelido,codpessoa,codfilial',
        'DispositivoPerfil:coddispositivoperfil,coddispositivo,apelido',
        'DispositivoPerfil.Dispositivo:coddispositivo,apelido',
        'UsuarioCriacao:codusuario,usuario',
        'MovimentoTituloS:codmovimentotitulo,codpagamento,codtitulo,codtipomovimentotitulo,codmovimentotituloestorno',
        'MovimentoTituloS.Titulo:codtitulo,numero',
    ];

    // Venda ou titulo (o acerto de RH conta como titulo)
    public static function origem(Pagamento $pag): string
    {
        return empty($pag->codnegocio) ? static::ORIGEM_TITULO : static::ORIGEM_VENDA;
    }

    // CR entrou dinheiro, DB saiu, CP encontro de contas: o sinal do total
    public static function operacao(Pagamento $pag): string
    {
        if ((int) $pag->meio == PagamentoService::MEIO_COMPENSACAO) {
            return 'CP';
        }
        return $pag->total < 0 ? 'DB' : 'CR';
    }

    // Valor com o sinal da liquidacao antiga (relatorio): negativo = entrou,
    // positivo = saiu
    public static function valorComSinal(Pagamento $pag): float
    {
        return -(float) $pag->total;
    }

    // Quem pagou ou recebeu (na venda, o cliente)
    public static function pessoa(Pagamento $pag)
    {
        return $pag->Pessoa;
    }

    // O where da listagem e do relatorio, sobre "tblpagamento p" (TASK-363): cada filtro escrito
    // para cair num indice. Subconsulta so' fora de OR (dentro de OR o Postgres le a tabela
    // inteira). Devolve [sql, params].
    public static function filtrar(array $filtros): array
    {
        $where = [];
        $params = [];

        if (array_key_exists('filiais_permitidas', $filtros) && $filtros['filiais_permitidas'] !== null) {
            $filiais = static::inteiros($filtros['filiais_permitidas']);
            $where[] = empty($filiais) ? 'false' : 'p.codfilial in (' . implode(', ', $filiais) . ')';
        }

        if (!empty($filtros['codpagamento'])) {
            $cod = preg_replace('/[^0-9]/', '', (string) $filtros['codpagamento']);
            if ($cod === '') {
                $where[] = 'false';
            } else {
                $where[] = '(p.codpagamento = :codpagamento or p.codliquidacaotituloantigo = :codliquidacaotituloantigo)';
                $params['codpagamento'] = (int) $cod;
                $params['codliquidacaotituloantigo'] = (int) $cod;
            }
        }

        // estado so' quando escolhido
        if (!empty($filtros['estado'])) {
            $estados = array_values(array_intersect(array_keys(PagamentoService::ESTADOS), (array) $filtros['estado']));
            $where[] = empty($estados) ? 'false' : "p.estado in ('" . implode("', '", $estados) . "')";
        }

        if (!empty($filtros['transacao_de'])) {
            $where[] = 'p.transacao >= :transacao_de';
            $params['transacao_de'] = Carbon::parse($filtros['transacao_de'])->startOfDay()->format('Y-m-d H:i:s');
        }
        if (!empty($filtros['transacao_ate'])) {
            $where[] = 'p.transacao <= :transacao_ate';
            $params['transacao_ate'] = Carbon::parse($filtros['transacao_ate'])->endOfDay()->format('Y-m-d H:i:s');
        }

        // faixa de valor: o total que a linha mostra (sem o sinal)
        if (isset($filtros['valor_de']) && is_numeric($filtros['valor_de'])) {
            $where[] = 'abs(p.total) >= :valor_de';
            $params['valor_de'] = (float) $filtros['valor_de'];
        }
        if (isset($filtros['valor_ate']) && is_numeric($filtros['valor_ate'])) {
            $where[] = 'abs(p.total) <= :valor_ate';
            $params['valor_ate'] = (float) $filtros['valor_ate'];
        }

        foreach (['codfilial', 'coddispositivoperfil', 'codportador', 'codpessoa', 'codmaquineta', 'codusuariocriacao'] as $col) {
            if (!empty($filtros[$col])) {
                $where[] = "p.{$col} = :{$col}";
                $params[$col] = (int) $filtros[$col];
            }
        }

        // todos os perfis do dispositivo (TASK-401)
        if (!empty($filtros['coddispositivo'])) {
            $perfis = DispositivoService::codperfis((int) $filtros['coddispositivo']);
            $where[] = 'p.coddispositivoperfil in (' . implode(', ', $perfis ?: [0]) . ')';
        }

        if (!empty($filtros['meio'])) {
            $meios = static::inteiros($filtros['meio']);
            $where[] = empty($meios) ? 'false' : 'p.meio in (' . implode(', ', $meios) . ')';
        }

        // venda ou titulo: as duas juntas e' tudo
        $origens = array_values(array_intersect(array_keys(static::ORIGENS), (array) ($filtros['origem'] ?? [])));
        if (count($origens) == 1) {
            $where[] = $origens[0] == static::ORIGEM_VENDA ? 'p.codnegocio is not null' : 'p.codnegocio is null';
        }

        // numero do documento: a venda, ou um titulo baixado cujo numero contem o texto
        if (!empty($filtros['documento'])) {
            $doc = trim((string) $filtros['documento']);
            $codnegocio = ltrim($doc, '#');
            $sql = 'select mt.codpagamento from tblmovimentotitulo mt
                join tbltitulo t on (t.codtitulo = mt.codtitulo)
                where t.numero ilike :documento';
            $params['documento'] = '%' . $doc . '%';
            if (ctype_digit($codnegocio)) {
                $sql .= '
                union
                select pn.codpagamento from tblpagamento pn where pn.codnegocio = :documento_codnegocio';
                $params['documento_codnegocio'] = (int) $codnegocio;
            }
            $where[] = "p.codpagamento in ({$sql})";
        }

        return [empty($where) ? 'true' : implode("\n            and ", $where), $params];
    }

    private static function inteiros($valores): array
    {
        return array_values(array_unique(array_map('intval', (array) $valores)));
    }

    // Uma pagina, a mais recente primeiro. Sem contar o resto: a linha a mais diz se tem
    // proxima pagina (TASK-363)
    public static function listar(array $filtros, int $porPagina = 50): Paginator
    {
        [$where, $params] = static::filtrar($filtros);
        $pagina = Paginator::resolveCurrentPage();
        $params['limite'] = $porPagina + 1;
        $params['deslocamento'] = ($pagina - 1) * $porPagina;
        $linhas = DB::select("
            select p.*
            from tblpagamento p
            where {$where}
            order by p.transacao desc, p.codpagamento desc
            limit :limite offset :deslocamento
        ", $params);
        $pags = Pagamento::hydrate($linhas)->load(static::RELACOES);
        return new Paginator($pags, $porPagina, $pagina, ['path' => Paginator::resolveCurrentPath()]);
    }

    public static function carregar(int $id): Pagamento
    {
        return Pagamento::with([
            'Pessoa',
            'Negocio:codnegocio,codpessoa,codfilial,coddispositivoperfil,lancamento,valortotal,codnegociostatus',
            'Portador:codportador,portador,codfilial,tipo',
            'Maquineta:codmaquineta,apelido,serial,codpessoa',
            'DispositivoPerfil:coddispositivoperfil,coddispositivo,apelido',
            'DispositivoPerfil.Dispositivo:coddispositivo,apelido',
            'Filial:codfilial,filial',
            'PagamentoOrigem:codpagamento,meio,total,transacao,codnegocio',
            'PagamentoContrarioS:codpagamento,codpagamentoorigem,meio,estado,total,transacao',
            'UsuarioCriacao:codusuario,usuario',
            'UsuarioAlteracao:codusuario,usuario',
            'MovimentoTituloS' => function ($q) {
                $q->orderBy('codmovimentotitulo')
                    ->with([
                        'Titulo:codtitulo,codpessoa,codfilial,numero,vencimento,fatura,nossonumero,boleto,gerencial,codportador,codtituloagrupamento,valor,saldo',
                        'Titulo.Pessoa:codpessoa,fantasia',
                        'Titulo.Filial:codfilial,filial',
                        'Titulo.Portador:codportador,portador',
                        'TipoMovimentoTitulo:codtipomovimentotitulo,tipomovimentotitulo',
                    ]);
            },
        ])->findOrFail($id);
    }
}
