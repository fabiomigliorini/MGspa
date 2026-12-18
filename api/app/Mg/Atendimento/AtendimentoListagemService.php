<?php

namespace Mg\Atendimento;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A listagem de atendimentos (TASK-323): cada linha é um atendimento, a senha do balcão, a do
 * pedido pelo celular ou o pedido que nunca chegou. A senha de retirada que veio buscar um
 * serviço pronto é parte do atendimento dele e não vira linha. O detalhe traz a linha do tempo
 * (TASK-331), reabre a entregue e desfaz o cancelamento.
 */
class AtendimentoListagemService
{
    const POR_PAGINA = 50;

    const SITUACOES = [
        'fila' => 'Na fila',
        'chamado' => 'Em atendimento',
        'pronto' => 'Pronto',
        'atendido' => 'Entregue',
        'cancelado' => 'Cancelado',
        'aberto' => 'Fora da loja',
    ];

    // as senhas (sem as retiradas de um pronto) e os pedidos que ainda nao tem senha
    const SQL = '
        select
            a.*,
            case
                when a.cancelada is not null then \'cancelado\'
                when a.atendida is not null then \'atendido\'
                when a.pronto is not null then \'pronto\'
                when a.chamada is not null then \'chamado\'
                when a.codatendimentosenha is not null then \'fila\'
                else \'aberto\'
            end as situacao
        from (
            select
                s.codatendimentosenha, p.codatendimentopedido, s.codsetor, s.fila, s.numero,
                coalesce(p.criacao, s.emissao) as inicio, s.emissao, s.chamada, s.pronto, s.atendida,
                coalesce(s.cancelada, p.cancelado) as cancelada,
                s.codusuariochamada, s.codusuariopronto, s.codusuarioatendida,
                p.nome, p.celular, p.valor, p.paginas, p.indicadorwhatsapp, p.chegada,
                p.observacoes, p.observacoesatendimento
            from tblatendimentosenha s
            left join tblatendimentopedido p on p.codatendimentosenha = s.codatendimentosenha
            where s.codatendimentosenhaorigem is null
            union all
            select
                null, p.codatendimentopedido, p.codsetor, null, null,
                p.criacao, null, null, null, null,
                p.cancelado,
                null, null, null,
                p.nome, p.celular, p.valor, p.paginas, p.indicadorwhatsapp, p.chegada,
                p.observacoes, p.observacoesatendimento
            from tblatendimentopedido p
            where p.codatendimentosenha is null
        ) a
    ';

    /** A listagem, da mais nova para a mais antiga, nos filtros que vierem. */
    public static function pesquisar(array $filtros, int $pagina): array
    {
        $where = ['true'];
        $bind = [];
        foreach (['codsetor', 'codatendimentopedido', 'fila', 'situacao'] as $campo) {
            if (!empty($filtros[$campo])) {
                $where[] = "l.{$campo} = :{$campo}";
                $bind[$campo] = $filtros[$campo];
            }
        }
        // a senha como sai no papel (N005) ou so' o numero
        $senha = strtoupper(trim((string) ($filtros['senha'] ?? '')));
        if ($senha !== '') {
            if (preg_match('/^([A-Z])?\s*0*(\d+)$/', $senha, $m)) {
                $where[] = 'l.numero = :numero';
                $bind['numero'] = (int) $m[2];
                if ($m[1] !== '') {
                    $fila = array_search($m[1], AtendimentoSenha::PREFIXOS, true);
                    $where[] = 'l.fila = :filasenha';
                    $bind['filasenha'] = $fila === false ? '-' : $fila;
                }
            } else {
                $where[] = 'false';
            }
        }
        if (!empty($filtros['codusuario'])) {
            // quem chamou, quem aprontou ou quem entregou
            $where[] = '(l.codusuariochamada = :u1 or l.codusuariopronto = :u2 or l.codusuarioatendida = :u3)';
            $bind['u1'] = $bind['u2'] = $bind['u3'] = $filtros['codusuario'];
        }
        if (!empty($filtros['cliente'])) {
            $where[] = '(l.nome ilike :nome or l.celular like :celular)';
            $bind['nome'] = '%' . preg_replace('/\s+/', '%', trim($filtros['cliente'])) . '%';
            $digitos = preg_replace('/\D/', '', $filtros['cliente']);
            $bind['celular'] = $digitos === '' ? '-' : "%{$digitos}%";
        }
        if (!empty($filtros['de'])) {
            $where[] = 'l.inicio >= :de';
            $bind['de'] = substr($filtros['de'], 0, 10) . ' 00:00:00';
        }
        if (!empty($filtros['ate'])) {
            $where[] = 'l.inicio <= :ate';
            $bind['ate'] = substr($filtros['ate'], 0, 10) . ' 23:59:59';
        }
        $offset = (max(1, $pagina) - 1) * static::POR_PAGINA;
        $linhas = DB::select('
            select l.*, st.setor, uc.usuario as usuariochamada, ua.usuario as usuarioatendida
            from (' . static::SQL . ') l
            left join tblsetor st on st.codsetor = l.codsetor
            left join tblusuario uc on uc.codusuario = l.codusuariochamada
            left join tblusuario ua on ua.codusuario = l.codusuarioatendida
            where ' . implode("\n            and ", $where) . '
            order by l.inicio desc, l.codatendimentosenha desc nulls last, l.codatendimentopedido desc
            limit ' . static::POR_PAGINA . ' offset ' . $offset, $bind);
        return array_map(fn($l) => static::linha($l), $linhas);
    }

    protected static function linha(object $l): array
    {
        $data = fn($v) => $v ? Carbon::parse($v)->format('Y-m-d H:i:s') : null;
        return [
            'codatendimentosenha' => $l->codatendimentosenha ? (int) $l->codatendimentosenha : null,
            'codatendimentopedido' => $l->codatendimentopedido ? (int) $l->codatendimentopedido : null,
            'senha' => $l->codatendimentosenha ? AtendimentoSenhaService::rotulo($l->fila, (int) $l->numero) : null,
            'fila' => $l->fila,
            'filadescricao' => $l->fila ? AtendimentoSenha::FILAS[$l->fila] : null,
            'codsetor' => (int) $l->codsetor,
            'setor' => $l->setor,
            'situacao' => $l->situacao,
            'situacaodescricao' => static::SITUACOES[$l->situacao],
            'inicio' => $data($l->inicio),
            'chamada' => $data($l->chamada),
            'pronto' => $data($l->pronto),
            'atendida' => $data($l->atendida),
            'cancelada' => $data($l->cancelada),
            'usuariochamada' => $l->usuariochamada,
            'usuarioatendida' => $l->usuarioatendida,
            'nome' => $l->nome,
            'celular' => $l->celular,
            'valor' => $l->valor !== null ? (float) $l->valor : null,
            'paginas' => $l->paginas !== null ? (int) $l->paginas : null,
            'whatsapp' => (bool) $l->indicadorwhatsapp,
            // o recado do cliente e a anotacao do atendimento (TASK-330)
            'observacoes' => $l->observacoes,
            'observacoesatendimento' => $l->observacoesatendimento,
        ];
    }

    /**
     * O pedido do detalhe, com a conta de cada arquivo: os produtos, as quantidades e os preços
     * de agora (os mesmos do "Gerar negócio"). Produto fora do cadastro deixa a conta de fora e
     * o detalhe mostra o valor do envio.
     */
    protected static function pedidoComConta(AtendimentoPedido $pedido): array
    {
        $ret = AtendimentoPedidoService::paraAtendente($pedido) + [
            'usuariocancelado' => $pedido->UsuarioCancelado?->usuario,
        ];
        $conta = null;
        if ($pedido->AtendimentoPedidoArquivoS->isNotEmpty()) {
            try {
                $conta = AtendimentoPedidoService::orcamentoPedido($pedido);
            } catch (HttpException $e) {
                $conta = null;
            }
        }
        foreach ($ret['arquivos'] as $i => $arquivo) {
            $c = $conta['arquivos'][$i] ?? null;
            $ret['arquivos'][$i]['conta'] = $c ? [
                'paginas' => $c['paginas'],
                'copias' => $c['copias'],
                'impressoes' => $c['impressoes'],
                'itens' => array_map(fn($item) => [
                    'produto' => $item['produto'],
                    'quantidade' => $item['quantidade'],
                    'preco' => $item['preco'],
                    'total' => $item['total'],
                ], $c['itens']),
                'valor' => $c['valor'],
                'erro' => $c['erro'],
            ] : null;
        }
        return $ret;
    }

    /**
     * O detalhe de um atendimento: a senha (com o pedido dela) ou o pedido que nunca chegou, com
     * a linha do tempo (TASK-331) e as retiradas que vieram buscar o pronto. A senha de retirada
     * tem a linha do tempo dela e mostra o cliente e os trabalhos do serviço que veio buscar.
     */
    public static function detalhe(?AtendimentoSenha $senha, ?AtendimentoPedido $pedido): array
    {
        $origem = null;
        if ($senha && $senha->fila === AtendimentoSenha::FILA_RETIRADA) {
            $origem = $senha->AtendimentoSenhaOrigem;
            $pedido = $origem?->AtendimentoPedido;
        } elseif ($senha) {
            $pedido = $senha->AtendimentoPedido;
        } elseif ($pedido) {
            $senha = $pedido->AtendimentoSenha;
        }
        abort_unless($senha || $pedido, 404);
        $data = fn($v) => $v?->format('Y-m-d H:i:s');
        $retiradas = $senha
            ? AtendimentoSenha::where('codatendimentosenhaorigem', $senha->codatendimentosenha)
                ->orderBy('codatendimentosenha')
                ->get()
                ->map(fn($r) => [
                    'codatendimentosenha' => $r->codatendimentosenha,
                    'senha' => $r->senha,
                    'emissao' => $data($r->emissao),
                    'chamada' => $data($r->chamada),
                    'atendida' => $data($r->atendida),
                    'cancelada' => $data($r->cancelada),
                ])->all()
            : [];
        $situacao = $senha && !$senha->cancelada
            ? match (AtendimentoSenhaService::situacao($senha)) {
                'atendida' => 'atendido',
                'pronta' => 'pronto',
                'chamada' => 'chamado',
                default => 'fila',
            }
            : ($pedido?->cancelado || $senha?->cancelada ? 'cancelado' : 'aberto');
        return [
            'situacao' => $situacao,
            'situacaodescricao' => static::SITUACOES[$situacao],
            'codsetor' => $senha?->codsetor ?? $pedido->codsetor,
            'setor' => ($senha ?? $pedido)->Setor?->setor,
            'senha' => $senha ? [
                'codatendimentosenha' => $senha->codatendimentosenha,
                'senha' => $senha->senha,
                'fila' => $senha->fila,
                'descricao' => AtendimentoSenha::FILAS[$senha->fila],
                'emissao' => $data($senha->emissao),
                'retorno' => $data($senha->retorno),
                'chamada' => $data($senha->chamada),
                'usuariochamada' => $senha->UsuarioChamada?->usuario,
                'pdvchamada' => $senha->PdvChamada?->apelido,
                'pronto' => $data($senha->pronto),
                'usuariopronto' => $senha->UsuarioPronto?->usuario,
                'atendida' => $data($senha->atendida),
                'usuarioatendida' => $senha->UsuarioAtendida?->usuario,
                'cancelada' => $data($senha->cancelada),
                'usuariocancelada' => $senha->UsuarioCancelada?->usuario,
                // por que o balcao nao monta nem altera o pedido; null quando pode (TASK-330)
                'motivopedido' => AtendimentoPedidoService::motivoBalcao($senha),
            ] : null,
            'pedido' => $pedido ? static::pedidoComConta($pedido) : null,
            'retiradas' => $retiradas,
            // a linha do tempo do PDV: a da senha (a retirada tem a dela) ou a do pedido que
            // ainda nao tem senha
            'linha' => AtendimentoEventoService::linha($senha, $origem ? null : $pedido, false),
            // a senha de retirada: o servico pronto que ela veio buscar
            'origem' => $origem ? [
                'codatendimentosenha' => $origem->codatendimentosenha,
                'senha' => $origem->senha,
                'situacao' => AtendimentoSenhaService::situacao($origem),
                'pronto' => $data($origem->pronto),
                'negocios' => AtendimentoSenhaService::negocios($origem->codatendimentosenha),
            ] : null,
        ];
    }
}
