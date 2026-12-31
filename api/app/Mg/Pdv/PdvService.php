<?php

namespace Mg\Pdv;

use Mg\Filial\SetorService;
use Mg\Impressora\Impressora;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mg\Filial\Setor;
use Mg\Portador\Portador;
use Mg\Maquineta\MaquinetaService;
use Mg\Titulo\BoletoBb\BoletoBbService;
use Mg\Estoque\EstoqueLocal;
use Mg\NaturezaOperacao\NaturezaOperacao;
use Mg\Negocio\Negocio;
use Mg\Negocio\NegocioService;
use Mg\Ocorrencia\OcorrenciaService;
use Mg\Pagamento\PagamentoService;

class PdvService
{
    // Filial gerencial do dispositivo (TASK-292): a da unidade de negocio do setor, por onde se
    // confere quem manda nele. Sem setor, a fiscal (a do local de estoque, TASK-257)
    public static function filialGerencial(Pdv $pdv): ?int
    {
        return SetorService::filial($pdv->codsetor)
            ?? EstoqueLocal::whereKey($pdv->codestoquelocal)->value('codfilial');
    }

    // o que so' Administrador ou Gerente da filial altera (TASK-46). A filial nao vem da tela:
    // e' a do local de estoque
    const CAMPOS_CADASTRO = [
        'apelido',
        'codsetor',
        'codportador',
        'monitoramento',
        'minutosesquecido',
        'observacoes',
    ];

    // o que o proprio PDV tambem altera: os padroes dos negocios dele
    const CAMPOS_CONFIGURACAO = [
        'codestoquelocal',
        'codnaturezaoperacao',
        'codimpressora',
        'codmaquineta',
        'codportadorpix',
    ];

    // o que so' o Administrador altera: as funcoes do dispositivo (TASK-400). Somam-se: vende (pdv),
    // consulta precos e faz orcamento, sem pagamento nem fechamento (quiosque), bate o ponto
    // (TASK-313), tira as senhas do atendimento no navegador (totem, TASK-323) ou no app do POS
    // (totempos, o MGpos no Gertec, TASK-332) e abre o patio do Agro sem login (TASK-383)
    const FUNCOES = [
        'pdv' => 'PDV',
        'quiosque' => 'Consulta de Preços',
        'ponto' => 'Bater o Ponto',
        'totem' => 'Senhas da Fila (PWA)',
        'totempos' => 'Senhas da Fila (POS)',
        'patio' => 'Pátio do Agro',
    ];

    // sem estes o dispositivo nao e' ativado
    const OBRIGATORIOS_ATIVAR = [
        'apelido' => 'Apelido',
        'codsetor' => 'Setor',
    ];

    // so' quem faz negocio usa: PDV e quiosque
    const OBRIGATORIOS_ATIVAR_NEGOCIO = [
        'codestoquelocal' => 'Local de Estoque',
        'codnaturezaoperacao' => 'Natureza de Operação',
    ];

    // Cadastrar (TASK-46): o navegador vira um dispositivo, que nasce inativo; ativar e' o que o
    // autoriza. O cadastro quem preenche e' o Administrador/Gerente, na pagina dele.
    // Clicar duas vezes devolve o mesmo dispositivo.
    public static function cadastrar(
        $uuid,
        $ip,
        $latitude,
        $longitude,
        $precisao,
        $desktop,
        $navegador,
        $versaonavegador,
        $plataforma
    ) {
        $pdv = Pdv::where('uuid', $uuid)->first();
        if ($pdv) {
            return $pdv;
        }
        $pdv = Pdv::create([
            'uuid' => $uuid,
            'inativo' => Carbon::now(),
            'desktop' => $desktop,
            'navegador' => $navegador,
            'versaonavegador' => $versaonavegador,
            'plataforma' => $plataforma,
            'codsetor' => Setor::whereNull('inativo')->first()->codsetor,
        ]);
        static::registrarLocalizacao($pdv, $ip, $latitude, $longitude, $precisao);
        // fresh(): o minutosesquecido vem do default da tabela
        return $pdv->fresh();
    }

    // Sincronizacao: atualiza o que o navegador sabe de si; nao cadastra (isso e' o cadastrar)
    public static function dispositivo(
        $uuid,
        $ip,
        $latitude,
        $longitude,
        $precisao,
        $desktop,
        $navegador,
        $versaonavegador,
        $plataforma,
        $legado = null
    ) {
        $pdv = Pdv::where('uuid', $uuid)->first();
        if (!$pdv) {
            abort(404, 'Dispositivo não cadastrado! Abra o Meu Dispositivo e clique em Cadastrar.');
        }
        $pdv->desktop = $desktop;
        $pdv->navegador = $navegador;
        $pdv->versaonavegador = $versaonavegador;
        $pdv->plataforma = $plataforma;

        if (!empty($legado)) {
            static::migrarConfiguracao($pdv, $legado);
        }

        $pdv->save();
        static::registrarLocalizacao($pdv, $ip, $latitude, $longitude, $precisao);
        return $pdv;
    }

    // Historico (TASK-46): uma linha por periodo no mesmo lugar. Com o mesmo IP e a mesma posicao
    // da ultima linha, so' conta mais uma sincronizacao nela (a alteracao vira a da ultima);
    // mudou qualquer um, linha nova
    public static function registrarLocalizacao(Pdv $pdv, $ip, $latitude, $longitude, $precisao)
    {
        $latitude = is_null($latitude) ? null : (float) $latitude;
        $longitude = is_null($longitude) ? null : (float) $longitude;
        $ultima = $pdv->UltimaLocalizacao()->first();
        if (
            $ultima
            && $ultima->ip === $ip
            && $ultima->latitude === $latitude
            && $ultima->longitude === $longitude
        ) {
            $ultima->sincronizacoes++;
            $ultima->save();
            return $ultima;
        }
        return PdvLocalizacao::create([
            'codpdv' => $pdv->codpdv,
            'ip' => $ip,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'precisao' => $precisao,
        ]);
    }

    // O PDV avisa no fim da sincronizacao a data da completa: a mais antiga entre as de cada
    // cadastro baixado (pessoas, produtos, pranchetas...), a mesma que o botao Sincronizar mostra
    public static function sincronizacaoCompleta(Pdv $pdv, $completa)
    {
        $pdv->sincronizacaocompleta = $completa;
        $pdv->save();
        return $pdv;
    }

    // Uma vez por PDV (TASK-46): a configuracao que estava so' no navegador
    // preenche as colunas ainda vazias; o que ja esta na tabela prevalece.
    public static function migrarConfiguracao(Pdv $pdv, array $legado)
    {
        if (empty($pdv->codestoquelocal) && !empty($legado['codestoquelocal'])) {
            $estoque = EstoqueLocal::find($legado['codestoquelocal']);
            $pdv->codestoquelocal = $estoque?->codestoquelocal;
        }
        if (empty($pdv->codnaturezaoperacao) && !empty($legado['codnaturezaoperacao'])) {
            $pdv->codnaturezaoperacao = NaturezaOperacao::find($legado['codnaturezaoperacao'])?->codnaturezaoperacao;
        }
        if (empty($pdv->codimpressora) && !empty($legado['impressora'])) {
            $pdv->codimpressora = Impressora::where('impressora', $legado['impressora'])->value('codimpressora');
        }
        if (empty($pdv->codportadorpix) && !empty($legado['codportador'])) {
            $pdv->codportadorpix = Portador::find($legado['codportador'])?->codportador;
        }
        if (empty($pdv->codmaquineta)) {
            $pdv->codmaquineta = static::maquinetaLegado($legado);
        }
    }

    // o navegador guardava o POS PagarMe ou o PDV Saurus; a maquineta e' o
    // cadastro unificado (a SafraPay e' uma por PDV Saurus).
    public static function maquinetaLegado(array $legado)
    {
        $maquineta = $legado['maquineta'] ?? null;
        if ($maquineta === 'pagarme' && !empty($legado['codpagarmepos'])) {
            $regs = DB::select('
                select codmaquineta from tblmaquineta
                where codpagarmepos = :codpagarmepos and inativo is null
            ', ['codpagarmepos' => $legado['codpagarmepos']]);
        } elseif ($maquineta === 'saurus' && !empty($legado['codsauruspos'])) {
            $regs = DB::select('
                select codmaquineta from tblmaquineta
                where codsauruspdv = :codsauruspdv and inativo is null
            ', ['codsauruspdv' => $legado['codsauruspos']]);
        } else {
            return null;
        }
        return count($regs) === 1 ? $regs[0]->codmaquineta : null;
    }

    // os 20 registros mais recentes feitos no dispositivo, para a pagina dele. Rapido por causa
    // dos indices (codpdv, data) do pdv_configuracao.sql: so' com o de codpdv o Postgres desce o
    // indice da data inteiro filtrando o PDV
    public static function registros(int $codpdv)
    {
        $negocios = DB::select('
            select
                n.codnegocio, n.lancamento, n.valortotal, n.codnegociostatus,
                ns.negociostatus, nat.naturezaoperacao, p.fantasia, u.usuario
            from tblnegocio n
            inner join tblnegociostatus ns on (ns.codnegociostatus = n.codnegociostatus)
            inner join tblnaturezaoperacao nat on (nat.codnaturezaoperacao = n.codnaturezaoperacao)
            left join tblpessoa p on (p.codpessoa = n.codpessoa)
            left join tblusuario u on (u.codusuario = n.codusuario)
            where n.codpdv = :codpdv
            order by n.lancamento desc
            limit 20
        ', ['codpdv' => $codpdv]);

        $pagamentos = DB::select('
            select
                pg.codpagamento, pg.transacao, pg.meio, pg.estado, abs(pg.total) as total, pg.valortroco,
                pg.parcelas, pg.codpixcob, pg.codnegocio, p.fantasia
            from tblpagamento pg
            left join tblpessoa p on (p.codpessoa = pg.codpessoa)
            where pg.codpdv = :codpdv
            order by pg.transacao desc
            limit 20
        ', ['codpdv' => $codpdv]);
        foreach ($pagamentos as $pag) {
            $pag->estadodescricao = PagamentoService::ESTADOS[$pag->estado] ?? $pag->estado;
        }

        $ocorrencias = OcorrenciaService::listar(
            'o.codpdv = :codpdv',
            ['codpdv' => $codpdv],
            'o.criacao desc',
            20
        );

        $localizacoes = DB::select('
            select
                l.codpdvlocalizacao, l.criacao, l.alteracao, l.sincronizacoes, host(l.ip) as ip,
                l.latitude, l.longitude, l.precisao
            from tblpdvlocalizacao l
            where l.codpdv = :codpdv
            order by l.codpdvlocalizacao desc
            limit 20
        ', ['codpdv' => $codpdv]);

        return [
            'negocios' => $negocios,
            'pagamentos' => $pagamentos,
            'ocorrencias' => $ocorrencias,
            'localizacoes' => $localizacoes,
        ];
    }

    // O uuid e' a senha do dispositivo (TASK-197): vem no cabecalho X-Pdv, nunca na query
    // string (que vai para o log), e nao aparece em tela, lista nem cobranca
    public static function uuid(Request $request): ?string
    {
        return $request->header('X-Pdv');
    }

    // dispositivo ativo (inativo vazio) com este uuid; com uuid repetido, vale o ativo
    public static function podeAcessar($uuid)
    {
        if (!Str::isUuid((string) $uuid)) {
            return false;
        }
        $pdv = Pdv::where('uuid', $uuid)->whereNull('inativo')->first();
        return $pdv ?: false;
    }

    // o dispositivo ativo que tem a funcao PDV (TASK-400)
    public static function podeVender($uuid)
    {
        $pdv = static::podeAcessar($uuid);
        return $pdv && $pdv->pdv ? $pdv : false;
    }

    // o middleware `pdv` chama nas rotas que exigem o dispositivo (TASK-400): `pdv` = quem vende;
    // `pdv:orcamento` = quem vende ou o quiosque (consultar, montar o negocio); `pdv:ativo` = basta
    // estar ativo (ponto e senhas, que conferem a funcao delas)
    public static function autoriza(Request $request, ?string $modo = null)
    {
        if (!$pdv = static::podeAcessar(static::uuid($request))) {
            abort(403, 'Dispositivo não cadastrado ou inativo! Abra o Meu Dispositivo.');
        }
        $pode = match ($modo) {
            null => $pdv->pdv,
            'orcamento' => $pdv->fazNegocio(),
            'ativo' => true,
        };
        if (!$pode) {
            abort(403, $pdv->quiosque
                ? 'Este dispositivo só consulta preços e faz orçamento. Isso é feito no PDV.'
                : 'Este dispositivo não está habilitado como PDV. Peça ao Administrador.');
        }
        return $pdv;
    }

    // o quiosque grava so' o orcamento: negocio aberto, sem pagamento nem parcela (TASK-400)
    public static function exigirSoOrcamento(Pdv $pdv, array $negocio): void
    {
        if ($pdv->pdv) {
            return;
        }
        abort_if(!empty($negocio['pagamentos']) || !empty($negocio['parcelas']), 403,
            'Este dispositivo só faz orçamento, não lança pagamento. Receba no PDV.');
        abort_if((int) ($negocio['codnegociostatus'] ?? 0) !== NegocioService::STATUS_ABERTO, 403,
            'Este dispositivo só altera orçamento em aberto.');
    }

    // o quiosque cancela so' o orcamento que ele mesmo fez: em aberto, sem venda reaberta nem
    // pagamento (TASK-400)
    public static function exigirOrcamentoProprio(Pdv $pdv, Negocio $negocio): void
    {
        if ($pdv->pdv) {
            return;
        }
        $proprio = $negocio->codpdv == $pdv->codpdv
            && $negocio->codnegociostatus == NegocioService::STATUS_ABERTO
            && empty($negocio->reabertura)
            && !$negocio->PagamentoS()->where('estado', '!=', PagamentoService::ESTADO_CANCELADO)->exists();
        abort_unless($proprio, 403,
            'Este dispositivo só cancela o orçamento em aberto que ele mesmo fez. Cancele no PDV.');
    }

    // cada funcao exige so' o que usa (TASK-400)
    public static function exigirParaAtivar(Pdv $pdv)
    {
        $marcadas = array_filter(array_keys(static::FUNCOES), fn ($funcao) => $pdv->$funcao);
        if (empty($marcadas)) {
            abort(422, 'O dispositivo ativo precisa de pelo menos uma função: '
                . implode(', ', static::FUNCOES) . '.');
        }
        $obrigatorios = static::OBRIGATORIOS_ATIVAR + ($pdv->fazNegocio() ? static::OBRIGATORIOS_ATIVAR_NEGOCIO : []);
        $faltam = array_filter($obrigatorios, fn ($campo) => blank($pdv->$campo), ARRAY_FILTER_USE_KEY);
        if (!empty($faltam)) {
            abort(422, 'Para o dispositivo ficar ativo, preencha: ' . implode(', ', $faltam) . '.');
        }
        // a fila e' do setor: em setor sem fila o totem nao emite
        if ($pdv->tiraSenha()) {
            $setor = Setor::find($pdv->codsetor);
            abort_unless($setor?->indicadorfila, 422,
                "O setor {$setor?->setor} não tem fila de senhas. Troque o setor ou desmarque Senhas da Fila.");
        }
    }

    // ativar e' autorizar: o dispositivo passa a fazer o que as funcoes dele dizem (TASK-46)
    public static function ativar(Pdv $pdv)
    {
        static::exigirParaAtivar($pdv);
        $pdv->update(['inativo' => null]);
        return $pdv;
    }

    public static function inativar(Pdv $pdv)
    {
        $pdv->update(['inativo' => Carbon::now()]);
        return $pdv;
    }

    public static function naturezaOperacao()
    {
        $sincronizado = date('Y-m-d H:i:s');
        $sql = '
            select 
                nat.codnaturezaoperacao, 
                nat.naturezaoperacao, 
                nat.codoperacao, 
                nat.estoque, 
                nat.compra, 
                nat.venda, 
                nat.vendadevolucao, 
                nat.transferencia,
                nat.financeiro,
                nat.codnaturezaoperacaodevolucao,
                nat.preco,
                nat.emitida,
                -- gera movimento no destino (TASK-55): o PDV mostra a Loja destino
                exists (
                    select 1 from tblestoquemovimentotipo f
                    where f.codestoquemovimentotipoorigem = nat.codestoquemovimentotipo
                ) as movimentadestino,
                :sincronizado as sincronizado
            from tblnaturezaoperacao nat 
            ';
        $regs = DB::select($sql, [
            'sincronizado' => $sincronizado
        ]);
        return $regs;
    }

    public static function estoqueLocal()
    {
        $sincronizado = date('Y-m-d H:i:s');
        $sql = '
            select 
                t.codestoquelocal,
                t.estoquelocal,
                t.deposito,
                t.controlaestoque,
                t.defeito,
                t.inativo,
                t.sigla,
                f.codfilial,
                f.filial,
                f.codpessoa,
                f.codempresa,
                p.fantasia,
                p.pessoa,
                p.cnpj,
                p.telefone1 as telefone,
                p.endereco,
                p.numero,
                p.complemento,
                p.bairro,
                c.cidade,
                e.sigla as uf,
                :sincronizado as sincronizado
            from tblestoquelocal t 
            inner join tblfilial f on (f.codfilial = t.codfilial)
            inner join tblpessoa p on (p.codpessoa = f.codpessoa)
            inner join tblcidade c on (c.codcidade = p.codcidade)
            inner join tblestado e on (e.codestado = c.codestado)
            ';
        $regs = DB::select($sql, [
            'sincronizado' => $sincronizado
        ]);
        $boleto = [];
        foreach ($regs as $reg) {
            // maquinetas ativas da filial + compartilhadas (cartão integrado e manual no Receber)
            $reg->MaquinetaS = MaquinetaService::paraPdv($reg->codfilial);
            // filial sem conta que emita boleto: o PDV mostra a condicao desabilitada (TASK-300)
            $boleto[$reg->codfilial] ??= BoletoBbService::portadorDaFilial($reg->codfilial) !== null;
            $reg->boleto = $boleto[$reg->codfilial];
        }
        return $regs;
    }

    // setores para o select offline do negocio (TASK-292): vem tambem os inativos, para o negocio
    // antigo mostrar o nome; o select so' oferece os ativos. Unidade e telefones vao no orcamento
    public static function setor()
    {
        $sincronizado = date('Y-m-d H:i:s');
        $sql = '
            select
                s.codsetor,
                s.setor,
                s.codtiposetor,
                s.inativo,
                s.telefone,
                s.celular,
                u.codunidadenegocio,
                u.descricao as unidadenegocio,
                :sincronizado as sincronizado
            from tblsetor s
            inner join tblunidadenegocio u on (u.codunidadenegocio = s.codunidadenegocio)
            ';
        return DB::select($sql, [
            'sincronizado' => $sincronizado
        ]);
    }

    public static function formaPagamento()
    {
        $sincronizado = date('Y-m-d H:i:s');
        $sql = '
            select 
                fp.codformapagamento,
                fp.formapagamento,
                fp.boleto,
                fp.fechamento,
                fp.notafiscal,
                fp.parcelas,
                fp.diasentreparcelas,
                fp.avista,
                fp.lio,
                fp.pix,
                fp.pagarme,
                fp.integracao,
                :sincronizado as sincronizado
            from tblformapagamento fp
            where fp.inativo is null
            ';
        $regs = DB::select($sql, [
            'sincronizado' => $sincronizado
        ]);
        return $regs;
    }

    /**
     * Catalogo de modelos de vale compras para o cache offline do PDV.
     *
     * Espelha formaPagamento(): consulta crua, carimbo "sincronizado" em
     * todas as linhas e so' o que esta' ativo. Os itens de cada modelo vem
     * dentro dele, e de proposito SO' com codprodutobarra / quantidade /
     * valorunitario: descricao, barras e imagem o PDV ja' tem no cache de
     * produtos, e repeti-las aqui inflaria a carga (204 modelos x ~21 itens)
     * sem acrescentar nada.
     *
     * O catalogo e' sazonal: fora da temporada ele pode voltar VAZIO, e
     * quem consome precisa aguentar isso (ver sincronizarValeModelo no
     * front).
     */
    public static function valeModelo()
    {
        $sincronizado = date('Y-m-d H:i:s');
        $sql = '
            select
                vm.codvalemodelo,
                vm.modelo,
                vm.codpessoafavorecido,
                p.fantasia as favorecido,
                vm.valorprodutos,
                vm.valoravulso,
                vm.valorvale,
                vm.observacoes,
                :sincronizado as sincronizado
            from tblvalemodelo vm
            left join tblpessoa p on (p.codpessoa = vm.codpessoafavorecido)
            where vm.inativo is null
            order by vm.modelo
            ';
        $regs = DB::select($sql, [
            'sincronizado' => $sincronizado
        ]);

        // Uma consulta so' para os itens de todos os modelos (em vez de uma
        // por modelo), agrupada em memoria.
        $itens = DB::select('
            select
                vmpb.codvalemodelo,
                vmpb.codprodutobarra,
                vmpb.quantidade,
                vmpb.valorunitario
            from tblvalemodeloprodutobarra vmpb
            order by vmpb.codvalemodeloprodutobarra
        ');
        $porModelo = [];
        foreach ($itens as $item) {
            $porModelo[$item->codvalemodelo][] = $item;
        }
        foreach ($regs as $reg) {
            $reg->itens = $porModelo[$reg->codvalemodelo] ?? [];
        }

        return $regs;
    }

    // grava so' os campos que vieram: quem nao altera o cadastro nem manda (o controller recusa)
    public static function update(Pdv $pdv, array $data)
    {
        $data = array_intersect_key(
            $data,
            array_flip(array_merge(
                static::CAMPOS_CADASTRO,
                static::CAMPOS_CONFIGURACAO,
                array_keys(static::FUNCOES)
            ))
        );
        foreach (['monitoramento', 'minutosesquecido'] as $campo) {
            if (array_key_exists($campo, $data) && $data[$campo] === '') {
                $data[$campo] = null;
            }
        }
        $pdv->fill($data);
        if ($pdv->minutosesquecido === null) {
            $pdv->minutosesquecido = 120;
        }
        if ($pdv->minutosesquecido < 10) {
            abort(422, 'O tempo para considerar o negócio esquecido precisa ser de pelo menos 10 minutos!');
        }
        if (!empty($pdv->codportador)) {
            $portador = Portador::findOrFail($pdv->codportador);
            if ($portador->tipo !== Portador::TIPO_ESPECIE) {
                abort(422, "O portador {$portador->portador} não é em espécie!");
            }
            // gaveta de outra filial e' permitida (TASK-292): o xerox da Centro vende pela FDF e o
            // dinheiro entra no caixa da loja. O cadastro do PDV avisa que a gaveta e' de outra filial
        }
        // trocar a funcao do que ja' esta' ativo pede o mesmo que ativar (TASK-400)
        if (!$pdv->inativo && $pdv->isDirty(array_keys(static::FUNCOES))) {
            static::exigirParaAtivar($pdv);
        }
        $pdv->save();
        return $pdv;
    }
}
