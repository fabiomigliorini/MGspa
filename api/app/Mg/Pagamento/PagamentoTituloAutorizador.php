<?php

namespace Mg\Pagamento;

use Mg\Conferencia\ConferenciaAutorizador;
use Mg\Pix\Pix;
use Mg\Portador\LancamentoDataService;
use Mg\Portador\Portador;
use Mg\Portador\PortadorAutorizador;
use Mg\Portador\PortadorUsuario;
use Mg\Usuario\UsuarioService;

// Quem ve e quem mexe em pagamento de titulo, vale e adiantamento (contas e
// PDV). Mexer no dinheiro e' pelo PAPEL DO USUARIO NO PORTADOR (conceito do
// Fabio, 09/10/2026; doc-4): o dinheiro entra num portador = depositante;
// sai, cancela ou corrige = operador; alterar data e data de antes do
// go-live = gestor. Pelo negocios, a gaveta do proprio PDV nao pede papel,
// menos o de gestor (TASK-276); o resto da forma (cartao digitado, cheque,
// vale) continua pelo papel no portador dela.
// O PIX QR Code e o cartao da maquininha integrada nao pedem papel, como na venda.
// Ver a listagem continua pela filial (Admin/Financeiro/Cobranca em tudo;
// Gerente e Caixa nas filiais deles).
class PagamentoTituloAutorizador
{
    private const GRUPOS_IRRESTRITOS = ['Administrador', 'Financeiro', 'Cobranca'];

    public static function temAcessoIrrestrito(int $codusuario): bool
    {
        foreach (self::GRUPOS_IRRESTRITOS as $g) {
            if (UsuarioService::temGrupo($codusuario, $g)) {
                return true;
            }
        }
        return false;
    }

    public static function filiaisRestritas(int $codusuario): ?array
    {
        if (self::temAcessoIrrestrito($codusuario)) {
            return null;
        }
        $caixa = UsuarioService::filiaisDoUsuarioNoGrupo($codusuario, 'Caixa');
        $gerente = UsuarioService::filiaisDoUsuarioNoGrupo($codusuario, 'Gerente');
        return array_values(array_unique(array_merge($caixa, $gerente)));
    }

    public static function filial(Pagamento $pag): ?int
    {
        return $pag->Portador->codfilial ?? $pag->codfilial;
    }

    public static function podeVer(Pagamento $pag, int $codusuario): bool
    {
        if (self::temAcessoIrrestrito($codusuario)) {
            return true;
        }
        $codfilial = self::filial($pag);
        if (empty($codfilial)) {
            return false;
        }
        return in_array((int) $codfilial, array_map('intval', self::filiaisRestritas($codusuario)));
    }

    // o papel que o usuario precisa ter no portador, ou o motivo de nao poder
    public static function motivoPapel(int $codusuario, ?Portador $portador, string $papel, string $acao): ?string
    {
        if (!$portador) {
            return null;
        }
        // a gaveta do PDV que esta' pedindo nao pede papel, menos o de gestor
        // (TASK-276)
        if ($papel != PortadorUsuario::PAPEL_GESTOR && $portador->codportador == PortadorAutorizador::livre()) {
            return null;
        }
        if (PortadorAutorizador::pode($portador->codportador, $papel, $codusuario)) {
            return null;
        }
        return "{$acao} em {$portador->portador}: só "
            . mb_strtolower(PortadorUsuario::PAPEIS[$papel])
            . ($papel == PortadorUsuario::PAPEL_GESTOR ? '' : ' ou acima')
            . ' do portador.';
    }

    // O dinheiro que o banco ou a adquirente ja' confirmou: o PIX que pagou um
    // QR Code nosso e o cartao da maquininha integrada (Stone, SafraPay).
    // Recusar aqui deixa o cliente pago e o titulo aberto. Nao pede papel,
    // como na venda (Fabio, 30/11 e 03/12/2026). O PIX que caiu pela chave
    // pede. Pago, sem uso e no valor certo quem confere e' o pagar() de cada um.
    private static function dinheiroConfirmado(array $forma): bool
    {
        if (!empty($forma['codpagarmepedido']) || !empty($forma['codsauruspedido'])) {
            return true;
        }
        if (empty($forma['codpix'])) {
            return false;
        }
        return Pix::where('codpix', (int) $forma['codpix'])->whereNotNull('codpixcob')->exists();
    }

    // A forma da baixa/vale: entra dinheiro no portador = depositante; sai =
    // operador; encontro de contas e compensacao = operador no Encontro de
    // Contas; pagamento que ja' existe = pelo sentido dele. Com data de antes
    // do go-live, fora da conferencia: so' o gestor (Fabio, 15/10/2026)
    public static function motivoBloqueioForma(int $codusuario, array $forma, bool $entrada, ?\Mg\Dispositivo\DispositivoPerfil $pdv = null, bool $antesDoRazao = false): ?string
    {
        if (!$antesDoRazao && static::dinheiroConfirmado($forma)) {
            return null;
        }
        $portador = PagamentoTituloService::portadorPrevisto($forma, $entrada, $pdv);
        $papel = $entrada ? PortadorUsuario::PAPEL_DEPOSITANTE : PortadorUsuario::PAPEL_OPERADOR;
        if ((int) ($forma['meio'] ?? 0) == PagamentoService::MEIO_COMPENSACAO) {
            $papel = PortadorUsuario::PAPEL_OPERADOR;
        }
        if ($antesDoRazao) {
            $papel = PortadorUsuario::PAPEL_GESTOR;
        }
        $acao = ($entrada ? 'Receber' : 'Pagar') . ($antesDoRazao ? ' com data antes do go-live' : '');
        return static::motivoPapel($codusuario, $portador, $papel, $acao);
    }

    // Baixa de titulos (contas e PDV): pela forma; titulos que se anulam =
    // encontro de contas
    public static function motivoBloqueioBaixa(int $codusuario, array $dados, ?\Mg\Dispositivo\DispositivoPerfil $pdv = null): ?string
    {
        $liquido = PagamentoTituloService::liquido($dados['titulos'] ?? []);
        $formas = array_values($dados['pagamentos'] ?? []);
        $antesDoRazao = LancamentoDataService::antesDoRazao($dados['transacao'] ?? null);
        if (abs($liquido) < 0.005 || empty($formas)) {
            $papel = $antesDoRazao ? PortadorUsuario::PAPEL_GESTOR : PortadorUsuario::PAPEL_OPERADOR;
            if (PortadorAutorizador::pode(Portador::ENCONTRO_CONTAS, $papel, $codusuario)) {
                return null;
            }
            return $antesDoRazao
                ? 'Encontro de contas com data antes do go-live: só gestor do portador Encontro de Contas.'
                : 'Encontro de contas: só operador ou gestor do portador Encontro de Contas.';
        }
        foreach ($formas as $f) {
            $motivo = static::motivoBloqueioForma($codusuario, $f, $liquido < 0, $pdv, $antesDoRazao);
            if ($motivo !== null) {
                return $motivo;
            }
        }
        return null;
    }

    // Vale/adiantamento (contas e PDV): pela forma, no sentido do tipo
    public static function motivoBloqueioAdiantamento(int $codusuario, array $dados, ?\Mg\Dispositivo\DispositivoPerfil $pdv = null): ?string
    {
        $tipo = \Mg\Titulo\TipoTitulo::find((int) ($dados['codtipotitulo'] ?? 0));
        $entrada = $tipo ? !$tipo->ehReceber() : true;
        $antesDoRazao = LancamentoDataService::antesDoRazao($dados['transacao'] ?? null);
        foreach (array_values($dados['pagamentos'] ?? []) as $f) {
            $motivo = static::motivoBloqueioForma($codusuario, $f, $entrada, $pdv, $antesDoRazao);
            if ($motivo !== null) {
                return $motivo;
            }
        }
        return null;
    }

    // Cancelar, corrigir pelo lapis, devolver: operador do
    // portador do pagamento (o pendente ainda sem portador fica com o
    // Encontro de Contas)
    public static function motivoBloqueioMutacao(Pagamento $pag, int $codusuario, string $acao = 'Alterar'): ?string
    {
        $portador = $pag->Portador ?? Portador::find(Portador::ENCONTRO_CONTAS);
        return static::motivoPapel($codusuario, $portador, PortadorUsuario::PAPEL_OPERADOR, $acao);
    }

    // o pagamento integrado da venda: Gerente da filial, Financeiro ou Admin,
    // como o Reabrir (decisao do Fabio, 16/10/2026)
    public static function motivoBloqueioEstorno(Pagamento $pag, int $codusuario): ?string
    {
        if (!empty($pag->codnegocio)) {
            return ConferenciaAutorizador::pode($pag->codfilial)
                ? null
                : 'Pagamento de venda: só Financeiro, Administrador ou Gerente da filial.';
        }
        return self::motivoBloqueioMutacao($pag, $codusuario, 'Cancelar');
    }

    public static function motivoBloqueioEdicao(Pagamento $pag, int $codusuario): ?string
    {
        return self::motivoBloqueioMutacao($pag, $codusuario, 'Corrigir');
    }
}
