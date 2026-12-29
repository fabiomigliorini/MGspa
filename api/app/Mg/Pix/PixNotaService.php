<?php

namespace Mg\Pix;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mg\Filial\Filial;
use Mg\NotaFiscal\NotaFiscal;
use Mg\NotaFiscal\NotaFiscalService;
use Mg\NotaFiscalServico\NotaFiscalServico;
use Mg\Pagamento\PagamentoTituloService;
use Mg\Pessoa\Pessoa;
use Mg\Portador\Portador;
use Mg\Titulo\BoletoBb\BoletoBbService;
use Mg\Titulo\TituloBoleto;

/**
 * QR PIX da NF-e e da NFS-e a prazo, e a baixa automatica do PIX que chega
 * por ele (TASK-389).
 *
 * O QR e' avulso (estatico, PixBrCodeService): a chave da conta da empresa
 * marcada "Recebe o PIX das notas" e o identificador MGP + codpessoa + NF +
 * codnotafiscal (NS + codnotafiscalservico na NFS-e), que volta no
 * tblpix.txid. Sai so' com titulo a receber em aberto: nota de vale, de
 * devolucao ou ja' paga sai sem QR. Com parcela unica ou parcelas iguais, o
 * QR traz o valor; senao o cliente digita.
 *
 * A baixa (amarrar) e' uma excecao da TASK-219/220 (o pagamento so' nasce
 * numa tela que sabe para que serve): aqui o identificador, ou o CPF/CNPJ de
 * quem pagou no BB, leva ao titulo. Na duvida o PIX fica Sem uso, na tela
 * PIX, para alguem decidir.
 */
class PixNotaService
{
    // vencido ha' mais de 7 dias nao baixa sozinho: tem juros a cobrar
    const DIAS_TOLERANCIA = 7;

    const PREFIXO = 'MGP';
    const NFE = 'NF';
    const NFSE = 'NS';

    // ---------------------------------------------------------------
    // O QR da nota
    // ---------------------------------------------------------------

    // QR da NF-e (so' a 55 autorizada, nao cancelada) ou null
    public static function qrNfe(NotaFiscal $nf): ?array
    {
        if ($nf->modelo != NotaFiscalService::MODELO_NFE || empty($nf->nfeautorizacao)
            || !empty($nf->nfecancelamento) || !empty($nf->nfeinutilizacao)) {
            return null;
        }
        $titulos = static::titulosDaNfe($nf->codnotafiscal);
        return static::qr($titulos, $nf->Filial, static::NFE, $nf->codnotafiscal, "NF-e {$nf->numero}");
    }

    // QR da NFS-e autorizada ou null
    public static function qrNfse(NotaFiscalServico $nfs): ?array
    {
        if ($nfs->status != NotaFiscalServico::STATUS_AUTORIZADA) {
            return null;
        }
        $titulos = static::titulosDaNfse($nfs->codnotafiscalservico);
        return static::qr($titulos, $nfs->Filial, static::NFSE, $nfs->codnotafiscalservico, "NFS-e {$nfs->numero}");
    }

    // payload (BR Code), valor (null = o cliente digita) e txid
    private static function qr(array $titulos, ?Filial $filial, string $tipo, int $cod, string $descricao): ?array
    {
        if (empty($titulos) || empty($filial)) {
            return null;
        }
        $portador = static::portadorDaEmpresa($filial->codempresa);
        if (!$portador) {
            return null;
        }
        $saldos = array_unique(array_map(fn ($t) => number_format((float) $t->saldo, 2, '.', ''), $titulos));
        $valor = count($saldos) == 1 ? (float) $saldos[0] : null;
        $txid = static::txid((int) $titulos[0]->codpessoa, $tipo, $cod);
        $titular = $portador->Filial->Pessoa;
        return [
            'payload' => PixBrCodeService::estatico(
                $portador->pixdict,
                $txid,
                $valor,
                $titular->pessoa ?? $titular->fantasia ?? 'MG Papelaria',
                $titular->Cidade->cidade ?? 'Sinop',
                $descricao
            ),
            'valor' => $valor,
            'txid' => $txid,
        ];
    }

    public static function txid(int $codpessoa, string $tipo, int $cod): string
    {
        return static::PREFIXO
            . str_pad((string) $codpessoa, 8, '0', STR_PAD_LEFT)
            . $tipo
            . str_pad((string) $cod, 8, '0', STR_PAD_LEFT);
    }

    // A conta marcada "Recebe o PIX das notas" da empresa, com chave PIX
    public static function portadorDaEmpresa(?int $codempresa): ?Portador
    {
        if (empty($codempresa)) {
            return null;
        }
        return Portador::where('recebepixnota', true)
            ->whereNull('inativo')
            ->whereNotNull('pixdict')
            ->whereIn('codfilial', Filial::where('codempresa', $codempresa)->select('codfilial'))
            ->orderBy('codportador')
            ->first();
    }

    // ---------------------------------------------------------------
    // Os titulos da nota: os das vendas dela, ou os do fechamento que
    // juntou esses titulos. So' a receber e em aberto, do mais antigo.
    // ---------------------------------------------------------------

    public static function titulosDaNfe(int $codnotafiscal): array
    {
        return static::titulosDosNegocios('
            select distinct npb.codnegocio
            from tblnotafiscalprodutobarra nfpb
            join tblnegocioprodutobarra npb on (npb.codnegocioprodutobarra = nfpb.codnegocioprodutobarra)
            where nfpb.codnotafiscal = :cod
        ', $codnotafiscal);
    }

    public static function titulosDaNfse(int $codnotafiscalservico): array
    {
        return static::titulosDosNegocios('
            select distinct sn.codnegocio
            from tblnotafiscalserviconegocio sn
            where sn.codnotafiscalservico = :cod
        ', $codnotafiscalservico);
    }

    private static function titulosDosNegocios(string $sqlNegocios, int $cod): array
    {
        return DB::select("
            with neg as ({$sqlNegocios}),
            tit as (
                select t.codtitulo
                from tblnegocioparcela np
                join tbltitulo t on (t.codnegocioparcela = np.codnegocioparcela)
                where np.codnegocio in (select codnegocio from neg)
                and t.estornado is null
            ),
            ag as (
                select distinct m.codtituloagrupamento
                from tblmovimentotitulo m
                join tbltituloagrupamento ta on (ta.codtituloagrupamento = m.codtituloagrupamento)
                where m.codtitulo in (select codtitulo from tit)
                and ta.cancelamento is null
            )
            select t.codtitulo, t.codpessoa, t.codfilial, t.saldo, t.vencimento
            from tbltitulo t
            where (t.codtitulo in (select codtitulo from tit)
                or t.codtituloagrupamento in (select codtituloagrupamento from ag))
            and t.estornado is null
            and t.valor > 0
            and t.saldo > 0
            order by t.vencimento, t.codtitulo
        ", ['cod' => $cod]);
    }

    // ---------------------------------------------------------------
    // A baixa automatica do PIX que chegou
    // ---------------------------------------------------------------

    /**
     * Chamado na importacao, so' para o PIX novo, sem cobranca e que nao e'
     * de boleto. Baixa e devolve os titulos baixados; nao achando, ou na
     * duvida, deixa o PIX Sem uso e devolve [].
     */
    public static function amarrar(Pix $pix): array
    {
        if (!empty($pix->utilizacao) || !empty($pix->codpixcob) || (float) $pix->valor <= 0) {
            return [];
        }
        try {
            $titulos = static::titulosParaBaixar($pix);
            if (empty($titulos)) {
                return [];
            }
            DB::transaction(fn () => static::baixar($pix, $titulos));
        } catch (\Throwable $e) {
            // o PIX fica Sem uso, como sempre ficou: alguem decide na tela PIX
            Log::warning('PixNotaService::amarrar nao baixou', [
                'codpix' => $pix->codpix,
                'txid' => $pix->txid,
                'erro' => $e->getMessage(),
            ]);
            return [];
        }
        static::baixarBoletos($titulos);
        return $titulos;
    }

    // A regra da TASK-389; [] = fica com o usuario
    public static function titulosParaBaixar(Pix $pix): array
    {
        $codempresa = $pix->Portador->Filial->codempresa ?? null;
        if (empty($codempresa)) {
            return [];
        }
        $valor = round((float) $pix->valor, 2);
        $limite = Carbon::parse($pix->horario)->startOfDay()->subDays(static::DIAS_TOLERANCIA)->format('Y-m-d');

        $nota = static::notaDoTxid($pix->txid);
        if ($nota) {
            $codpessoas = [$nota['codpessoa']];
            $daNota = array_values(array_filter(
                $nota['tipo'] == static::NFE
                    ? static::titulosDaNfe($nota['cod'])
                    : static::titulosDaNfse($nota['cod']),
                fn ($t) => static::daEmpresa($t, $codempresa)
            ));
            // parcela vencida ha' mais de 7 dias: o PIX pode ser dela, com
            // juros a cobrar; nao baixa a seguinte no lugar
            foreach ($daNota as $t) {
                if ($t->vencimento < $limite) {
                    return [];
                }
            }
            // a nota inteira: exatamente o que falta pagar nela
            if (count($daNota) > 1 && abs(static::soma($daNota) - $valor) < 0.005) {
                return $daNota;
            }
        } elseif (!empty($pix->cpf) || !empty($pix->cnpj)) {
            // sem o identificador (pagou direto na chave): quem pagou, pelo
            // documento, so' no banco que manda (o BB; Sicredi e Safra nao)
            $doc = !empty($pix->cpf) ? cpfLimpo($pix->cpf) : cnpjLimpo($pix->cnpj);
            $codpessoas = Pessoa::where('cnpj', $doc)->whereNull('inativo')->pluck('codpessoa')->all();
            $daNota = [];
        } else {
            return [];
        }
        if (empty($codpessoas)) {
            return [];
        }

        // um titulo so' do cliente com o valor, a vencer ou vencido ate' 7 dias
        $candidatos = DB::select('
            select t.codtitulo, t.codpessoa, t.codfilial, t.saldo, t.vencimento
            from tbltitulo t
            join tblfilial f on (f.codfilial = t.codfilial)
            where t.codpessoa in (' . implode(',', array_map('intval', $codpessoas)) . ')
            and f.codempresa = :codempresa
            and t.estornado is null
            and t.valor > 0
            and t.saldo = :valor
            and t.vencimento >= :limite
            order by t.vencimento, t.codtitulo
        ', ['codempresa' => $codempresa, 'valor' => $valor, 'limite' => $limite]);
        if (count($candidatos) == 1) {
            return $candidatos;
        }
        // mais de um: desempata pela nota, a parcela mais antiga dela
        if (count($candidatos) > 1 && !empty($daNota)) {
            $codigos = array_map(fn ($t) => $t->codtitulo, $candidatos);
            foreach ($daNota as $t) {
                if (in_array($t->codtitulo, $codigos)) {
                    return [$t];
                }
            }
        }
        return [];
    }

    // MGP00012345NF39876543 -> codpessoa, tipo (NF/NS) e codigo da nota; em
    // maiusculas ou minusculas, como o banco devolver
    public static function notaDoTxid(?string $txid): ?array
    {
        if (empty($txid) || !preg_match('/^' . static::PREFIXO . '(\d+)(' . static::NFE . '|' . static::NFSE . ')(\d+)$/i', $txid, $m)) {
            return null;
        }
        return ['codpessoa' => (int) $m[1], 'tipo' => strtoupper($m[2]), 'cod' => (int) $m[3]];
    }

    private static function daEmpresa(object $titulo, int $codempresa): bool
    {
        return Filial::where('codfilial', $titulo->codfilial)->value('codempresa') == $codempresa;
    }

    private static function soma(array $titulos): float
    {
        return round(array_sum(array_map(fn ($t) => (float) $t->saldo, $titulos)), 2);
    }

    // a baixa de titulos de sempre (contas), com o PIX inteiro
    private static function baixar(Pix $pix, array $titulos): void
    {
        $nota = static::notaDoTxid($pix->txid);
        $observacao = $nota
            ? 'Baixa automática do PIX pago pelo QR da ' . ($nota['tipo'] == static::NFE ? 'NF-e' : 'NFS-e')
            : 'Baixa automática do PIX pelo CPF/CNPJ de quem pagou';
        PagamentoTituloService::baixar([
            'codpessoa' => (int) $titulos[0]->codpessoa,
            'transacao' => Carbon::parse($pix->horario)->format('Y-m-d H:i:s'),
            'observacao' => $observacao,
            'titulos' => array_map(fn ($t) => [
                'codtitulo' => $t->codtitulo,
                'saldo' => (float) $t->saldo,
                'juros' => 0,
                'multa' => 0,
                'desconto' => 0,
                'total' => (float) $t->saldo,
            ], $titulos),
            'pagamentos' => [[
                'codpix' => $pix->codpix,
                'total' => static::soma($titulos),
            ]],
        ]);
    }

    // titulo com boleto do BB em aberto: pede ao BB a baixa do boleto, senao
    // o cliente ainda pode pagar por ele
    private static function baixarBoletos(array $titulos): void
    {
        $boletos = TituloBoleto::whereIn('codtitulo', array_map(fn ($t) => $t->codtitulo, $titulos))
            ->whereNull('inativo')
            ->whereNotIn('estadotitulocobranca', [6, 7])
            ->get();
        foreach ($boletos as $tb) {
            try {
                BoletoBbService::baixar($tb);
            } catch (\Throwable $e) {
                Log::warning('PixNotaService::baixarBoletos falhou', [
                    'codtituloboleto' => $tb->codtituloboleto,
                    'erro' => $e->getMessage(),
                ]);
            }
        }
    }
}
