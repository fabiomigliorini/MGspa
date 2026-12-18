<?php

namespace Mg\Atendimento;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Negocio\Negocio;
use Mg\Negocio\NegocioStatus;

/**
 * A história do atendimento (TASK-331): cada passo grava um evento na ordem em que aconteceu, e
 * a linha do tempo mostra os eventos um a um, do mais antigo ao mais novo, com o vai e volta (Na
 * fila → Em atendimento → Na fila → Em atendimento → Pago…). Embaixo, em cinza, as etapas que
 * ainda faltam. A situação de agora continua nas colunas da senha; o evento é só a história. O PDV
 * vê quem fez e o número do negócio; o cliente vê as mudanças de situação e só as alterações que
 * ele mesmo fez.
 */
class AtendimentoEventoService
{
    const ETAPA_FORA = 'foradaloja';
    const ETAPA_FILA = 'fila';
    const ETAPA_ATENDIMENTO = 'atendimento';
    const ETAPA_PAGO = 'pago';
    const ETAPA_PRONTO = 'pronto';
    const ETAPA_ENTREGUE = 'entregue';
    const ETAPA_CANCELADO = 'cancelado';

    const ETAPAS = [
        self::ETAPA_FORA => ['nome' => 'Fora da loja', 'icone' => 'smartphone'],
        self::ETAPA_FILA => ['nome' => 'Na fila', 'icone' => 'confirmation_number'],
        self::ETAPA_ATENDIMENTO => ['nome' => 'Em atendimento', 'icone' => 'campaign'],
        self::ETAPA_PAGO => ['nome' => 'Pago', 'icone' => 'payments'],
        self::ETAPA_PRONTO => ['nome' => 'Serviço pronto', 'icone' => 'inventory_2'],
        self::ETAPA_ENTREGUE => ['nome' => 'Entregue', 'icone' => 'done_all'],
        self::ETAPA_CANCELADO => ['nome' => 'Cancelado', 'icone' => 'block'],
    ];

    // a situação em que cada evento deixa o atendimento; o que não está aqui (arquivos, negócio
    // gerado ou cancelado, cliente chegou…) é um evento menor, que não muda a situação. O pedido
    // sem senha e a devolvida que perdeu a senha (o adiantado que voltou) ficam fora da loja; o
    // cancelamento desfeito volta para a situação de antes
    const ETAPA_DO_EVENTO = [
        AtendimentoEvento::SENHA => self::ETAPA_FILA,
        AtendimentoEvento::NAO_VEIO => self::ETAPA_FILA,
        AtendimentoEvento::DEVOLVIDA => self::ETAPA_FILA,
        AtendimentoEvento::ADIANTADO => self::ETAPA_ATENDIMENTO,
        AtendimentoEvento::CHAMADA => self::ETAPA_ATENDIMENTO,
        AtendimentoEvento::ASSUMIDA => self::ETAPA_ATENDIMENTO,
        AtendimentoEvento::NEGOCIO_FECHADO => self::ETAPA_PAGO,
        AtendimentoEvento::PRONTO => self::ETAPA_PRONTO,
        AtendimentoEvento::PRONTO_DESFEITO => self::ETAPA_ATENDIMENTO,
        AtendimentoEvento::ENTREGUE => self::ETAPA_ENTREGUE,
        AtendimentoEvento::REABERTA => self::ETAPA_ATENDIMENTO,
        AtendimentoEvento::CANCELADA => self::ETAPA_CANCELADO,
    ];

    // o caminho padrão, de onde saem as etapas que faltam; a retirada não paga nem fica pronta
    const CAMINHO = [
        self::ETAPA_FILA,
        self::ETAPA_ATENDIMENTO,
        self::ETAPA_PAGO,
        self::ETAPA_PRONTO,
        self::ETAPA_ENTREGUE,
    ];
    const CAMINHO_RETIRADA = [self::ETAPA_FILA, self::ETAPA_ATENDIMENTO, self::ETAPA_ENTREGUE];

    // o que o cliente vê das alterações: só as que ele mesmo fez (sem usuário)
    const ALTERACOES_DO_CLIENTE = [
        AtendimentoEvento::ARQUIVOS,
        AtendimentoEvento::PEDIDO_ALTERADO,
        AtendimentoEvento::CLIENTE,
    ];

    // ------------------------------------------------------------------
    // Gravar
    // ------------------------------------------------------------------

    /** O PDV da requisição (o X-Pdv do middleware pdv), quando ela veio de um. */
    public static function pdvDaRequisicao(): ?int
    {
        $pdv = request()->attributes->get('pdv');
        return $pdv?->codpdv;
    }

    /**
     * Grava o evento. A senha leva junto o pedido dela, para a história ficar no pedido quando o
     * Devolver do adiantado apaga a senha; a de retirada não tem pedido. Quem fez é o usuário
     * logado (vazio: o cliente ou o totem); o PDV, o da requisição.
     */
    public static function registrar(
        string $evento,
        ?AtendimentoSenha $senha,
        ?AtendimentoPedido $pedido = null,
        ?int $codnegocio = null,
        ?int $codpdv = null
    ): AtendimentoEvento {
        $codpedido = $pedido?->codatendimentopedido;
        if (!$codpedido && $senha) {
            $codpedido = AtendimentoPedido::where('codatendimentosenha', $senha->codatendimentosenha)
                ->value('codatendimentopedido');
        }
        return AtendimentoEvento::create([
            'codatendimentosenha' => $senha?->codatendimentosenha,
            'codatendimentopedido' => $codpedido,
            'evento' => $evento,
            'codnegocio' => $codnegocio,
            'codpdv' => $codpdv ?? static::pdvDaRequisicao(),
        ]);
    }

    /**
     * O negócio fechou, foi cancelado ou reaberto (de qualquer lugar: o PDV, o gerente, a
     * importação): grava nas senhas ligadas a ele. Chamado pelo Negocio::booted, depois do save.
     */
    public static function negocioMudou(Negocio $negocio): void
    {
        if (!$negocio->wasChanged('codnegociostatus')) {
            return;
        }
        $evento = match ((int) $negocio->codnegociostatus) {
            NegocioStatus::FECHADO => AtendimentoEvento::NEGOCIO_FECHADO,
            NegocioStatus::CANCELADO => AtendimentoEvento::NEGOCIO_CANCELADO,
            NegocioStatus::ABERTO => AtendimentoEvento::NEGOCIO_REABERTO,
            default => null,
        };
        if (!$evento) {
            return;
        }
        $senhas = AtendimentoSenha::whereIn(
            'codatendimentosenha',
            AtendimentoSenhaNegocio::where('codnegocio', $negocio->codnegocio)->select('codatendimentosenha')
        )->get();
        foreach ($senhas as $senha) {
            static::registrar($evento, $senha, null, $negocio->codnegocio, static::pdvDaRequisicao() ?? $negocio->codpdv);
        }
    }

    // ------------------------------------------------------------------
    // A linha do tempo
    // ------------------------------------------------------------------

    /**
     * Os eventos do atendimento, do mais antigo ao mais novo: os da senha, os do pedido (o que
     * aconteceu antes de ele ter senha) e, no serviço, a senha de retirada que veio buscar.
     */
    protected static function eventos(?AtendimentoSenha $senha, ?AtendimentoPedido $pedido): array
    {
        $campos = '
            e.codatendimentoevento, e.codatendimentosenha, e.codatendimentopedido, e.evento,
            e.codnegocio, e.criacao, e.codusuariocriacao, u.usuario, pdv.apelido as pdv,
            s.fila, s.numero, o.fila as origemfila, o.numero as origemnumero
        ';
        $juncoes = '
            left join tblusuario u on u.codusuario = e.codusuariocriacao
            left join tblpdv pdv on pdv.codpdv = e.codpdv
            left join tblatendimentosenha s on s.codatendimentosenha = e.codatendimentosenha
            left join tblatendimentosenha o on o.codatendimentosenha = s.codatendimentosenhaorigem
        ';
        $partes = [];
        $bind = [];
        if ($senha) {
            $partes[] = "select {$campos} from tblatendimentoevento e {$juncoes} where e.codatendimentosenha = :senha";
            $bind['senha'] = $senha->codatendimentosenha;
            // o cliente que pegou a senha de retirada para buscar este serviço
            $partes[] = "select {$campos} from tblatendimentoevento e {$juncoes}
                where s.codatendimentosenhaorigem = :origem and e.evento = :retirada";
            $bind['origem'] = $senha->codatendimentosenha;
            $bind['retirada'] = AtendimentoEvento::RETIRADA;
        }
        if ($pedido) {
            $sql = "select {$campos} from tblatendimentoevento e {$juncoes}
                where e.codatendimentopedido = :pedido";
            $bind['pedido'] = $pedido->codatendimentopedido;
            // com a senha, só os do pedido que não são dela: os dela já vieram acima
            if ($senha) {
                $sql .= ' and (e.codatendimentosenha is null or e.codatendimentosenha <> :senhapedido)';
                $bind['senhapedido'] = $senha->codatendimentosenha;
            }
            $partes[] = $sql;
        }
        if (empty($partes)) {
            return [];
        }
        return DB::select(
            implode(' union all ', $partes) . ' order by criacao, codatendimentoevento',
            $bind
        );
    }

    /** O negócio como o atendente fala: #00012345. */
    protected static function numeroNegocio(?int $codnegocio): string
    {
        return '#' . str_pad((string) $codnegocio, 8, '0', STR_PAD_LEFT);
    }

    /**
     * O texto do evento. O do cliente fala com ele e não diz quem fez nem o número do negócio.
     * A senha é a da linha do tempo (a de retirada fala da senha do serviço, e o serviço, da
     * retirada).
     */
    protected static function descricao(object $e, ?AtendimentoSenha $senha, ?AtendimentoPedido $pedido, bool $cliente): string
    {
        $rotulo = $e->fila ? AtendimentoSenhaService::rotulo($e->fila, (int) $e->numero) : null;
        $origem = $e->origemfila ? AtendimentoSenhaService::rotulo($e->origemfila, (int) $e->origemnumero) : null;
        $negocio = static::numeroNegocio($e->codnegocio);
        $doCliente = $e->codusuariocriacao === null;
        return match ($e->evento) {
            AtendimentoEvento::PEDIDO => match (true) {
                (bool) $pedido?->indicadorwhatsapp => 'Lugar guardado pelo WhatsApp',
                !$doCliente => 'Pedido aberto no balcão',
                default => $cliente ? 'Pedido enviado' : 'Pedido enviado pelo celular',
            },
            AtendimentoEvento::ARQUIVOS => $cliente ? 'Você mandou os arquivos' : 'Cliente mandou os arquivos',
            AtendimentoEvento::PEDIDO_ALTERADO => 'Pedido alterado no balcão',
            AtendimentoEvento::CLIENTE => 'Dados do cliente alterados',
            AtendimentoEvento::CHEGADA => $cliente ? 'Você chegou na loja' : 'Cliente chegou na loja',
            AtendimentoEvento::SENHA => $rotulo ? "Senha {$rotulo}" : 'Senha',
            AtendimentoEvento::RETIRADA => $senha && $e->codatendimentosenha == $senha->codatendimentosenha
                ? ($origem ? "Veio buscar a senha {$origem}" : 'Veio buscar')
                : ($cliente ? "Você pegou a senha {$rotulo} para buscar" : "Cliente pegou a senha {$rotulo} para buscar"),
            AtendimentoEvento::NAO_VEIO => $cliente
                ? 'Não respondeu à chamada: voltou para a fila'
                : 'Não veio: voltou para a fila',
            AtendimentoEvento::DEVOLVIDA => $e->codatendimentosenha === null
                ? 'Voltou para fora da loja'
                : ($cliente ? 'Voltou para a fila' : 'Devolvida à fila, no mesmo lugar'),
            AtendimentoEvento::ADIANTADO => $cliente
                ? 'A loja começou o seu pedido'
                : 'Adiantado, com o cliente fora da loja',
            AtendimentoEvento::CHAMADA => $cliente ? 'Chamada: vá até o balcão' : 'Chamada',
            AtendimentoEvento::ASSUMIDA => 'Assumida',
            AtendimentoEvento::NEGOCIO_GERADO => $cliente ? 'Venda aberta' : "Negócio {$negocio} gerado",
            AtendimentoEvento::NEGOCIO_FECHADO => $cliente ? 'Pago' : "Negócio {$negocio} fechado",
            AtendimentoEvento::NEGOCIO_CANCELADO => $cliente ? 'Venda cancelada' : "Negócio {$negocio} cancelado",
            AtendimentoEvento::NEGOCIO_REABERTO => $cliente ? 'Venda reaberta' : "Negócio {$negocio} reaberto",
            AtendimentoEvento::PRONTO => $cliente ? 'Serviço pronto' : 'Pronto',
            AtendimentoEvento::PRONTO_DESFEITO => $cliente ? 'Voltou para a produção' : 'Pronto desfeito',
            AtendimentoEvento::ENTREGUE => 'Entregue',
            AtendimentoEvento::REABERTA => $cliente ? 'Reaberto' : 'Reaberta',
            AtendimentoEvento::CANCELADA => match (true) {
                $cliente => $doCliente ? 'Você cancelou' : 'Cancelado',
                $doCliente => 'Cancelada pelo cliente',
                default => 'Cancelada',
            },
            AtendimentoEvento::DESCANCELADA => 'Cancelamento desfeito',
            default => $e->evento,
        };
    }

    /** A situação do negócio, como a linha do tempo mostra. */
    public static function situacaoNegocio(int $codnegociostatus): string
    {
        return match ($codnegociostatus) {
            NegocioStatus::FECHADO => 'fechado',
            NegocioStatus::CANCELADO => 'cancelado',
            default => 'aberto',
        };
    }

    /**
     * A linha do tempo do atendimento: os pontos, do mais antigo ao mais novo, e depois as etapas
     * que faltam. O ponto 'situacao' é o evento que mudou a situação (o nome da situação e o que
     * aconteceu); o 'evento', o que aconteceu sem mudar a situação; o 'falta', a etapa do caminho
     * padrão que ainda não aconteceu. Entregue ou cancelado, não falta nada.
     */
    public static function linha(?AtendimentoSenha $senha, ?AtendimentoPedido $pedido, bool $cliente): array
    {
        $retirada = $senha?->fila === AtendimentoSenha::FILA_RETIRADA;
        $data = fn($v) => $v ? Carbon::parse($v)->format('Y-m-d H:i:s') : null;
        $negocios = ($senha && !$retirada) ? AtendimentoSenhaService::negocios($senha->codatendimentosenha) : [];
        $situacaoNegocio = array_column($negocios, 'situacao', 'codnegocio');

        // a situação de agora: a da senha; sem ela (ou com ela cancelada e o pedido valendo), o
        // pedido está fora da loja
        if ($senha && !$senha->cancelada) {
            $agora = match (true) {
                (bool) $senha->atendida => static::ETAPA_ENTREGUE,
                (bool) $senha->pronto => static::ETAPA_PRONTO,
                (bool) $senha->chamada => static::ETAPA_ATENDIMENTO,
                default => static::ETAPA_FILA,
            };
        } elseif ($pedido && !$pedido->cancelado && !$retirada) {
            $agora = static::ETAPA_FORA;
        } else {
            $agora = static::ETAPA_CANCELADO;
        }

        // entregue pela senha de retirada: a que foi entregue junto, na mesma hora. A T de uma
        // entrega que depois foi reaberta não conta
        $pela = (!$retirada && $agora === static::ETAPA_ENTREGUE)
            ? AtendimentoSenha::where('codatendimentosenhaorigem', $senha->codatendimentosenha)
                ->whereRaw(
                    'atendida = (select x.atendida from tblatendimentosenha x where x.codatendimentosenha = ?)',
                    [$senha->codatendimentosenha]
                )
                ->orderByDesc('codatendimentosenha')
                ->first()
            : null;

        $nome = fn($etapa) => ($cliente && $etapa === static::ETAPA_FORA)
            ? 'Pedido enviado'
            : static::ETAPAS[$etapa]['nome'];

        $pontos = [];
        $situacao = null;
        $antesDoCancelamento = null;
        $ultimaEntrega = null;
        foreach (static::eventos($senha, $pedido) as $e) {
            // a situação em que o evento deixou o atendimento (null: não mudou)
            $etapa = static::ETAPA_DO_EVENTO[$e->evento] ?? null;
            if ($e->evento === AtendimentoEvento::PEDIDO && $e->codatendimentosenha === null) {
                $etapa = static::ETAPA_FORA;
            }
            if ($e->evento === AtendimentoEvento::DEVOLVIDA && $e->codatendimentosenha === null) {
                $etapa = static::ETAPA_FORA;
            }
            if ($e->evento === AtendimentoEvento::CANCELADA) {
                $antesDoCancelamento = $situacao;
            }
            if ($e->evento === AtendimentoEvento::DESCANCELADA) {
                $etapa = $antesDoCancelamento ?? static::ETAPA_FILA;
            }
            if ($etapa) {
                $situacao = $etapa;
            }

            if ($cliente) {
                if ($e->evento === AtendimentoEvento::ASSUMIDA) {
                    continue;
                }
                if (in_array($e->evento, static::ALTERACOES_DO_CLIENTE, true) && $e->codusuariocriacao !== null) {
                    continue;
                }
            }

            $descricao = static::descricao($e, $senha, $pedido, $cliente);
            $ponto = $etapa
                ? ['tipo' => 'situacao', 'etapa' => $etapa, 'nome' => $nome($etapa), 'icone' => static::ETAPAS[$etapa]['icone']]
                : ['tipo' => 'evento'];
            // o que repete o nome da situação não se escreve duas vezes
            if ($etapa && in_array(mb_strtolower($descricao), [mb_strtolower($ponto['nome']), 'pronto', 'cancelada'], true)) {
                $descricao = null;
            }
            $ponto['evento'] = $e->evento;
            $ponto['descricao'] = $descricao;
            $ponto['hora'] = $data($e->criacao);
            if (!$cliente) {
                $ponto['usuario'] = $e->usuario;
                $ponto['pdv'] = $e->pdv;
                $ponto['codnegocio'] = $e->codnegocio ? (int) $e->codnegocio : null;
                $ponto['negocio'] = $e->codnegocio ? ($situacaoNegocio[(int) $e->codnegocio] ?? null) : null;
            }
            if ($e->evento === AtendimentoEvento::ENTREGUE) {
                $ultimaEntrega = count($pontos);
            }
            $pontos[] = $ponto;
        }

        // a entrega de agora diz por qual senha de retirada saiu
        if ($pela && $ultimaEntrega !== null && !$pontos[$ultimaEntrega]['descricao']) {
            $pontos[$ultimaEntrega]['descricao'] = $cliente ? "Pela senha {$pela->senha}" : "pela {$pela->senha}";
        }

        // as etapas que faltam: o caminho fixo, do status atual até o fim. Fora da loja é a primeira
        // etapa do pedido feito pelo celular, no lugar do Na fila. Pago e Pronto não têm ordem entre
        // si: o Pago falta enquanto não tem negócio fechado (ou ainda tem um aberto), mesmo depois
        // do pronto
        $faltam = [];
        if (!in_array($agora, [static::ETAPA_ENTREGUE, static::ETAPA_CANCELADO], true)) {
            $caminho = $retirada ? static::CAMINHO_RETIRADA : static::CAMINHO;
            if ($agora === static::ETAPA_FORA) {
                $caminho[0] = static::ETAPA_FORA;
            }
            $passou = array_search($agora, $caminho, true);
            $fechados = array_filter($negocios, fn($n) => $n['situacao'] === 'fechado');
            $abertos = array_filter($negocios, fn($n) => $n['situacao'] === 'aberto');
            $pago = !empty($fechados) && empty($abertos);
            foreach ($caminho as $i => $etapa) {
                $falta = $etapa === static::ETAPA_PAGO ? !$pago : $i > $passou;
                if (!$falta) {
                    continue;
                }
                $falta = [
                    'tipo' => 'falta',
                    'etapa' => $etapa,
                    'nome' => $nome($etapa),
                    'icone' => static::ETAPAS[$etapa]['icone'],
                ];
                if (!$cliente && $etapa === static::ETAPA_PAGO) {
                    $falta['negocios'] = $negocios;
                }
                $faltam[] = $falta;
            }
        }

        return array_merge($pontos, $faltam);
    }
}
