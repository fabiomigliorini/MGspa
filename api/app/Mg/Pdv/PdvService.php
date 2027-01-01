<?php

namespace Mg\Pdv;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Maquineta\MaquinetaService;
use Mg\Titulo\BoletoBb\BoletoBbService;
use Mg\Negocio\Negocio;
use Mg\Negocio\NegocioService;
use Mg\Pagamento\PagamentoService;

class PdvService
{
    // O uuid e' a senha do perfil (TASK-197): vem no cabecalho X-Pdv, nunca na query
    // string (que vai para o log), e nao aparece em tela, lista nem cobranca
    public static function uuid(Request $request): ?string
    {
        return $request->header('X-Pdv');
    }

    // o perfil ativo com este uuid, se o dispositivo dele tambem esta' ativo (TASK-401); com uuid
    // repetido, vale o que entra
    public static function podeAcessar($uuid)
    {
        if (!Str::isUuid((string) $uuid)) {
            return false;
        }
        $pdv = DispositivoPerfil::with('Dispositivo')
            ->where('uuid', $uuid)
            ->whereNull('inativo')
            ->whereHas('Dispositivo', fn ($q) => $q->whereNull('inativo'))
            ->orderByDesc('coddispositivoperfil')
            ->first();
        return $pdv ?: false;
    }

    // o perfil que entra, de um dispositivo com a funcao PDV (TASK-400)
    public static function podeVender($uuid)
    {
        $pdv = static::podeAcessar($uuid);
        return $pdv && $pdv->Dispositivo->pdv ? $pdv : false;
    }

    // o middleware `pdv` chama nas rotas que exigem o dispositivo (TASK-400): `pdv` = quem vende;
    // `pdv:orcamento` = quem vende ou o quiosque (consultar, montar o negocio); `pdv:ativo` = basta
    // estar ativo (ponto e senhas, que conferem a funcao delas). O $pdv das rotas e' o perfil; as
    // funcoes e a configuracao sao do $pdv->Dispositivo
    public static function autoriza(Request $request, ?string $modo = null)
    {
        if (!$pdv = static::podeAcessar(static::uuid($request))) {
            abort(403, 'Este perfil não está liberado ou o dispositivo está inativo! Abra o Meu Dispositivo.');
        }
        $pode = match ($modo) {
            null => $pdv->Dispositivo->pdv,
            'orcamento' => $pdv->Dispositivo->fazNegocio(),
            'ativo' => true,
        };
        if (!$pode) {
            abort(403, $pdv->Dispositivo->quiosque
                ? 'Este dispositivo só consulta preços e faz orçamento. Isso é feito no PDV.'
                : 'Este dispositivo não está habilitado como PDV. Peça ao Administrador.');
        }
        return $pdv;
    }

    // o quiosque grava so' o orcamento: negocio aberto, sem pagamento nem parcela (TASK-400)
    public static function exigirSoOrcamento(DispositivoPerfil $pdv, array $negocio): void
    {
        if ($pdv->Dispositivo->pdv) {
            return;
        }
        abort_if(!empty($negocio['pagamentos']) || !empty($negocio['parcelas']), 403,
            'Este dispositivo só faz orçamento, não lança pagamento. Receba no PDV.');
        abort_if((int) ($negocio['codnegociostatus'] ?? 0) !== NegocioService::STATUS_ABERTO, 403,
            'Este dispositivo só altera orçamento em aberto.');
    }

    // o quiosque cancela so' o orcamento que ele mesmo fez: em aberto, sem venda reaberta nem
    // pagamento (TASK-400)
    public static function exigirOrcamentoProprio(DispositivoPerfil $pdv, Negocio $negocio): void
    {
        if ($pdv->Dispositivo->pdv) {
            return;
        }
        $proprio = $negocio->coddispositivoperfil == $pdv->coddispositivoperfil
            && $negocio->codnegociostatus == NegocioService::STATUS_ABERTO
            && empty($negocio->reabertura)
            && !$negocio->PagamentoS()->where('estado', '!=', PagamentoService::ESTADO_CANCELADO)->exists();
        abort_unless($proprio, 403,
            'Este dispositivo só cancela o orçamento em aberto que ele mesmo fez. Cancele no PDV.');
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
}
