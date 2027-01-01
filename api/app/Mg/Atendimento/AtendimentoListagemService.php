<?php

namespace Mg\Atendimento;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A listagem de atendimentos (TASK-323): cada linha é um atendimento, com senha ou o pedido de
 * quem ainda não chegou na loja (TASK-343). A senha de retirada que veio buscar um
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

    // os atendimentos, sem as retiradas que vieram buscar um pronto (TASK-343: uma tabela so')
    const SQL = '
        select
            a.codatendimento, a.codsetor, a.fila, a.filanumero, a.numero, a.criacao as inicio, a.emissao,
            a.chamada,
            a.pronto, a.atendida, a.cancelada, a.codusuariochamada, a.codusuariopronto,
            a.codusuarioatendida, a.nome, a.celular, a.valor, a.paginas, a.indicadorwhatsapp, a.chegada,
            a.observacoes, a.observacoesatendimento,
            case
                when a.cancelada is not null then \'cancelado\'
                when a.numero is null then \'aberto\'
                when a.atendida is not null then \'atendido\'
                when a.pronto is not null then \'pronto\'
                when a.chamada is not null then \'chamado\'
                else \'fila\'
            end as situacao
        from tblatendimento a
        where a.codatendimentoorigem is null
    ';

    /** A listagem, da mais nova para a mais antiga, nos filtros que vierem. */
    public static function pesquisar(array $filtros, int $pagina): array
    {
        $where = ['true'];
        $bind = [];
        foreach (['codsetor', 'codatendimento', 'fila', 'situacao'] as $campo) {
            if (!empty($filtros[$campo])) {
                $where[] = "l.{$campo} = :{$campo}";
                $bind[$campo] = $filtros[$campo];
            }
        }
        // a senha como sai no papel (N005) ou so' o numero; a letra e' a do contador (TASK-386)
        $senha = strtoupper(trim((string) ($filtros['senha'] ?? '')));
        if ($senha !== '') {
            if (preg_match('/^([A-Z])?\s*0*(\d+)$/', $senha, $m)) {
                $where[] = 'l.numero = :numero';
                $bind['numero'] = (int) $m[2];
                if ($m[1] !== '') {
                    $fila = array_search($m[1], Atendimento::PREFIXOS, true);
                    $where[] = 'l.filanumero = :filasenha';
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
            order by l.inicio desc, l.codatendimento desc
            limit ' . static::POR_PAGINA . ' offset ' . $offset, $bind);
        return array_map(fn($l) => static::linha($l), $linhas);
    }

    protected static function linha(object $l): array
    {
        $data = fn($v) => $v ? Carbon::parse($v)->format('Y-m-d H:i:s') : null;
        return [
            'codatendimento' => (int) $l->codatendimento,
            'senha' => $l->numero !== null ? AtendimentoSenhaService::rotulo($l->filanumero, (int) $l->numero) : null,
            'fila' => $l->fila,
            'filadescricao' => Atendimento::FILAS[$l->fila],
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
    protected static function pedidoComConta(Atendimento $atendimento): array
    {
        $ret = AtendimentoPedidoService::paraAtendente($atendimento) + [
            'usuariocancelada' => $atendimento->UsuarioCancelada?->usuario,
        ];
        $conta = null;
        if ($atendimento->AtendimentoArquivoS->isNotEmpty()) {
            try {
                $conta = AtendimentoPedidoService::orcamentoPedido($atendimento);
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
     * O detalhe de um atendimento, com a linha do tempo (TASK-331) e as retiradas que vieram
     * buscar o pronto. A senha só existe depois que o cliente chegou na loja (ou o atendente
     * adiantou). A senha de retirada tem a linha do tempo dela e mostra o cliente e os trabalhos
     * do serviço que veio buscar.
     */
    public static function detalhe(Atendimento $atendimento): array
    {
        $origem = $atendimento->fila === Atendimento::FILA_RETIRADA ? $atendimento->AtendimentoOrigem : null;
        $pedido = $atendimento->fila === Atendimento::FILA_RETIRADA ? $origem : $atendimento;
        $data = fn($v) => $v?->format('Y-m-d H:i:s');
        $retiradas = Atendimento::where('codatendimentoorigem', $atendimento->codatendimento)
            ->orderBy('codatendimento')
            ->get()
            ->map(fn($r) => [
                'codatendimento' => $r->codatendimento,
                'senha' => $r->senha,
                'emissao' => $data($r->emissao),
                'chamada' => $data($r->chamada),
                'atendida' => $data($r->atendida),
                'cancelada' => $data($r->cancelada),
            ])->all();
        $situacao = AtendimentoPedidoService::situacao($atendimento);
        $a = $atendimento;
        return [
            'codatendimento' => $a->codatendimento,
            'situacao' => $situacao,
            'situacaodescricao' => static::SITUACOES[$situacao],
            'codsetor' => $a->codsetor,
            'setor' => $a->Setor?->setor,
            // a senha: so' de quem ja' esta' na fila
            'senha' => $a->numero !== null ? [
                'codatendimento' => $a->codatendimento,
                'senha' => $a->senha,
                'fila' => $a->fila,
                'descricao' => Atendimento::FILAS[$a->fila],
                'emissao' => $data($a->emissao),
                'retorno' => $data($a->retorno),
                'chamada' => $data($a->chamada),
                'usuariochamada' => $a->UsuarioChamada?->usuario,
                'pdvchamada' => $a->DispositivoPerfilChamada?->apelido,
                'pronto' => $data($a->pronto),
                'usuariopronto' => $a->UsuarioPronto?->usuario,
                'atendida' => $data($a->atendida),
                'usuarioatendida' => $a->UsuarioAtendida?->usuario,
                'cancelada' => $data($a->cancelada),
                'usuariocancelada' => $a->UsuarioCancelada?->usuario,
                // por que o balcao nao monta nem altera o pedido; null quando pode (TASK-330)
                'motivopedido' => AtendimentoPedidoService::motivoBalcao($a),
            ] : null,
            'pedido' => $pedido ? static::pedidoComConta($pedido) : null,
            'retiradas' => $retiradas,
            // a linha do tempo do PDV: a do atendimento (a retirada tem a dela)
            'linha' => AtendimentoEventoService::linha($a, false),
            // a senha de retirada: o servico pronto que ela veio buscar
            'origem' => $origem ? [
                'codatendimento' => $origem->codatendimento,
                'senha' => $origem->senha,
                'situacao' => AtendimentoSenhaService::situacao($origem),
                'pronto' => $data($origem->pronto),
                'negocios' => AtendimentoSenhaService::negocios($origem->codatendimento),
            ] : null,
        ];
    }
}
