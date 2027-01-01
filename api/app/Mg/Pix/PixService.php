<?php

namespace Mg\Pix;

use Carbon\Carbon;
use Mg\Impressora\ImpressoraService;

use Dompdf\Dompdf;

use Mg\NaturezaOperacao\Operacao;
use Mg\Negocio\Negocio;
use Mg\Pagamento\Pagamento;
use Mg\Pagamento\PagamentoService;
use Mg\Portador\Portador;
use Mg\Pix\Safra\PixSafraService;
use Mg\Pix\Sicredi\PixSicrediService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Pessoa\Pessoa;

class PixService
{
    // validade da cobranca em segundos (TASK-306)
    const EXPIRACAO = 43200;

    // txid de 35 digitos: codpixcob(8) + codnegocio(8, zeros sem negocio) +
    // valor em centavos(14) + aleatorio(5). O dev e a producao apontam para a
    // mesma conta no banco e numeram o codpixcob cada um do seu lado: so' o
    // numero da cobranca repetia o txid entre os dois (TASK-306). Nada le o
    // numero de dentro do txid: o vinculo PIX x cobranca e' o txid gravado.
    public static function txid(PixCob $cob): string
    {
        return str_pad($cob->codpixcob, 8, '0', STR_PAD_LEFT)
            . str_pad($cob->codnegocio ?? 0, 8, '0', STR_PAD_LEFT)
            . str_pad((string) round($cob->valororiginal * 100), 14, '0', STR_PAD_LEFT)
            . str_pad(random_int(0, 99999), 5, '0', STR_PAD_LEFT);
    }

    public static function criarPixCobNegocio(Negocio $negocio)
    {
        // Valida se é de saída
        if ($negocio->NaturezaOperacao->codoperacao != Operacao::SAIDA) {
            throw new \Exception("Operação não é de saída!", 1);
        }

        // calcula saldo a pagar do negocio
        $pago = \Mg\Negocio\NegocioService::valorPago($negocio);
        $saldo = $negocio->valortotal - $pago;
        if ($saldo <= 0) {
            throw new \Exception("Não existe saldo à pagar para gerar o PIX!", 1);
        }

        // procura ou cria registro
        $cob = new PixCob([
            'codnegocio' => $negocio->codnegocio,
            'valororiginal' => $saldo
        ]);

        // 12 horas = 12 * 60 * 60: cobre o expediente do dia (TASK-306)
        $cob->expiracao = static::EXPIRACAO;

        // Status NOVA
        $status = PixCobStatus::firstOrCreate([
            'pixcobstatus' => 'NOVA'
        ]);
        $cob->codpixcobstatus = $status->codpixcobstatus;

        // CNPJ ou CPF
        if (!empty($negocio->Pessoa->cnpj)) {
            $cob->nome = $negocio->Pessoa->pessoa;
            if ($negocio->Pessoa->fisica) {
                $cob->cpf = $negocio->Pessoa->cnpj;
            } else {
                $cob->cnpj = $negocio->Pessoa->cnpj;
            }
            // } elseif (!empty($negocio->cpf)) {
            // $cob->cpf = $negocio->cpf;
        }

        // Texto para ser apresentado pro cliente
        $codnegocio = str_pad($negocio->codnegocio, 8, '0', STR_PAD_LEFT);
        $cob->solicitacaopagador = "MG Papelaria! Pagamento referente negócio #{$codnegocio}!";

        //procura portador do BB pra filial com convenio
        $portador = Portador::where('codfilial', $negocio->codfilial)
            ->whereNull('inativo')
            ->where('codbanco', 1)
            ->whereNotNull('pixdict')
            ->orderBy('codportador')
            ->first();

        //procura portador do BB sem filial com convenio
        if ($portador === null) {
            $portador = Portador::whereNull('codfilial')
                ->whereNull('inativo')
                ->where('codbanco', 1)
                ->whereNotNull('pixdict')
                ->orderBy('codportador')
                ->first();
        }

        // se nao localizou nenhum portador
        if ($portador === null) {
            throw new \Exception('Nenhum portador disponível para a filial');
        }

        $cob->codportador = $portador->codportador;
        $cob->save();

        $cob->txid = static::txid($cob);
        $cob->save();

        return $cob;
    }

    // Cobranca PIX do wizard do PDV para um documento (M5 doc-3): o negocio,
    // ou nenhum (recebimento no balcao, M7), com a pessoa que paga
    // PDV nulo: cobranca feita pelo contas (recebimento de titulo, M6.1)
    public static function criarPixCobPdv(Float $valor, ?DispositivoPerfil $pdv, ?Negocio $negocio, int $codportador = null, ?Pessoa $pessoa = null)
    {
        $pessoa = $negocio->Pessoa ?? $pessoa;
        $codfilial = $negocio->codfilial ?? $pdv->Dispositivo->EstoqueLocal->codfilial ?? null;

        // procura ou cria registro
        $cob = new PixCob([
            'codnegocio' => $negocio->codnegocio ?? null,
            'coddispositivoperfil' => $pdv->coddispositivoperfil ?? null,
            'valororiginal' => $valor
        ]);

        // 12 horas = 12 * 60 * 60: cobre o expediente do dia (TASK-306)
        $cob->expiracao = static::EXPIRACAO;

        // Status NOVA
        $status = PixCobStatus::firstOrCreate([
            'pixcobstatus' => 'NOVA'
        ]);
        $cob->codpixcobstatus = $status->codpixcobstatus;

        // CNPJ ou CPF
        if (!empty($pessoa->cnpj)) {
            $cob->nome = $pessoa->pessoa;
            if ($pessoa->fisica) {
                $cob->cpf = $pessoa->cnpj;
            } else {
                $cob->cnpj = $pessoa->cnpj;
            }
        }

        // Texto para ser apresentado pro cliente. O perfil vai pelo codigo: o uuid e' a senha do
        // dispositivo (TASK-197)
        if ($negocio && $pdv) {
            $codnegocio = str_pad($negocio->codnegocio, 8, '0', STR_PAD_LEFT);
            $coddispositivoperfil = str_pad($pdv->coddispositivoperfil, 8, '0', STR_PAD_LEFT);
            $cob->solicitacaopagador = "MG Papelaria! Pagamento referente negócio #{$codnegocio} dispositivo #{$coddispositivoperfil}!";
        } elseif ($pdv) {
            $coddispositivoperfil = str_pad($pdv->coddispositivoperfil, 8, '0', STR_PAD_LEFT);
            $cob->solicitacaopagador = "MG Papelaria! Pagamento dispositivo #{$coddispositivoperfil}!";
        } else {
            $cob->solicitacaopagador = "MG Papelaria! Pagamento de títulos!";
        }

        // Se codportador informado, busca direto
        if ($codportador) {
            $portador = Portador::where('codportador', $codportador)
                ->whereNull('inativo')
                ->whereNotNull('pixdict')
                ->first();
        } else {
            // Fallback: procura portador do BB pra filial com convenio
            $portador = Portador::where('codfilial', $codfilial)
                ->whereNull('inativo')
                ->where('codbanco', 1)
                ->whereNotNull('pixdict')
                ->orderBy('codportador')
                ->first();

            // Procura portador do BB sem filial com convenio
            if ($portador === null) {
                $portador = Portador::whereNull('codfilial')
                    ->whereNull('inativo')
                    ->where('codbanco', 1)
                    ->whereNotNull('pixdict')
                    ->orderBy('codportador')
                    ->first();
            }
        }

        // se nao localizou nenhum portador
        if ($portador === null) {
            throw new \Exception('Nenhum portador disponível para a filial');
        }

        $cob->codportador = $portador->codportador;
        $cob->save();

        $cob->txid = static::txid($cob);
        $cob->save();

        return $cob;
    }

    public static function transmitirPixCob(PixCob $cob)
    {
        if (empty($cob->Portador->pixdict)) {
            throw new \Exception("Não existe Chave PIX DICT cadastrada para o portador!", 1);
        }
        switch ($cob->Portador->Banco->numerobanco) {
            case 1:
                PixBbService::transmitirPixCob($cob);
                break;

            case 748:
                PixSicrediService::transmitirPixCob($cob);
                break;

            case 422:
                PixSafraService::transmitirPixCob($cob);
                break;

            default:
                throw new \Exception("Sem integração definida para o Banco {$cob->Portador->Banco->numerobanco}!", 1);
                break;
        }
        // ATIVA so' quando o banco devolveu o QR (TASK-328)
        if (!empty($cob->qrcode) && $cob->PixCobStatus->pixcobstatus == 'NOVA') {
            static::gravarStatus($cob, 'ATIVA');
        }
        return $cob;
    }

    public static function consultarPixCob(PixCob $cob)
    {
        if (empty($cob->Portador->pixdict)) {
            throw new \Exception("Não existe Chave PIX DICT cadastrada para o portador!", 1);
        }
        switch ($cob->Portador->Banco->numerobanco) {
            case 1:
                PixBbService::consultarPixCob($cob);
                break;

            case 748:
                PixSicrediService::consultarPixCob($cob);
                break;

            case 422:
                PixSafraService::consultarPixCob($cob);
                break;

            default:
                throw new \Exception("Sem integração definida para o Banco {$cob->Portador->Banco->numerobanco}!", 1);
                break;
        }
        // a consulta so' traz o PIX; o status e' o que a gente confere (TASK-328)
        $cob->refresh();
        static::conferirStatus($cob);
        return $cob;
    }

    // cancela no banco: o QR para de aceitar pagamento. Sem consultar antes:
    // se ja' foi paga, o banco recusa e o erro dele volta para a tela (TASK-306)
    public static function cancelarPixCob(PixCob $cob)
    {
        if ($cob->PixCobStatus->pixcobstatus != 'ATIVA') {
            throw new \Exception("Só a cobrança ATIVA pode ser cancelada!", 1);
        }
        switch ($cob->Portador->Banco->numerobanco) {
            case 1:
                $status = PixBbService::cancelarPixCob($cob);
                break;

            case 748:
                $status = PixSicrediService::cancelarPixCob($cob);
                break;

            case 422:
                $status = PixSafraService::cancelarPixCob($cob);
                break;

            default:
                throw new \Exception("Sem integração definida para o Banco {$cob->Portador->Banco->numerobanco}!", 1);
                break;
        }
        // cancelada so' quando o banco aceitou o nosso pedido; outra resposta
        // nao e' gravada: a cobranca continua ATIVA ate' o PIX dela aparecer
        // ou vencer pelo nosso relogio (TASK-328)
        if ($status != 'REMOVIDA_PELO_USUARIO_RECEBEDOR') {
            throw new \Exception("O banco não cancelou a cobrança: lá ela está {$status}!", 1);
        }
        static::gravarStatus($cob, 'REMOVIDA_PELO_USUARIO_RECEBEDOR');
        return $cob;
    }

    // O status da cobranca e' o que a gente conferiu, nunca o que o banco
    // manda: se o sistema do banco falhar, nao repetimos o erro aqui. O Safra
    // ja' respondeu CONCLUIDA sem o PIX e a venda ficou sem o pagamento
    // (TASK-328). Paga = tem PIX gravado; ATIVA = o banco devolveu o QR;
    // cancelada = o nosso pedido de cancelar aceito; vencida = nosso relogio.
    public static function conferirStatus(PixCob $cob)
    {
        if ($cob->PixS()->exists()) {
            static::gravarStatus($cob, 'CONCLUIDA');
            return;
        }
        $status = $cob->PixCobStatus->pixcobstatus;
        // CONCLUIDA sem PIX: copiada do banco antes da TASK-328
        if ($status == 'CONCLUIDA') {
            $status = 'ATIVA';
        }
        if ($status == 'ATIVA' && static::vencida($cob)) {
            $status = 'EXPIRADO';
        }
        static::gravarStatus($cob, $status);
    }

    // vencida pelo nosso relogio: criacao + expiracao (o banco conta da
    // transmissao, segundos depois)
    public static function vencida(PixCob $cob): bool
    {
        return $cob->criacao->copy()->addSeconds($cob->expiracao)->isPast();
    }

    public static function gravarStatus(PixCob $cob, string $status)
    {
        $st = PixCobStatus::firstOrCreate([
            'pixcobstatus' => $status
        ]);
        if ($cob->codpixcobstatus != $st->codpixcobstatus) {
            $cob->update(['codpixcobstatus' => $st->codpixcobstatus]);
        }
        $cob->unsetRelation('PixCobStatus');
    }

    // fechar ou cancelar a venda (NegocioService::cancelarCobrancasAbertas):
    // pergunta ao banco antes; a paga vira pagamento da venda e fica, so' a que
    // continua ATIVA e' cancelada. Banco fora do ar nao segura a venda:
    // registra no log e a cobranca vence sozinha (TASK-306)
    public static function cancelarPixCobAtivasNegocio(Negocio $negocio)
    {
        $cobs = $negocio->PixCobS()->whereHas('PixCobStatus', function ($q) {
            $q->where('pixcobstatus', 'ATIVA');
        })->get();
        foreach ($cobs as $cob) {
            try {
                $cob = static::consultarPixCob($cob);
                if ($cob->PixCobStatus->pixcobstatus == 'ATIVA') {
                    static::cancelarPixCob($cob);
                }
            } catch (\Throwable $th) {
                Log::error("Erro ao cancelar a cobrança PIX {$cob->codpixcob} do negócio {$negocio->codnegocio}: {$th->getMessage()}");
            }
        }
    }

    public static function importarPix(Portador $portador, array $arrPix, PixCob $pixCob = null)
    {
        $pix = Pix::firstOrNew([
            'e2eid' => $arrPix['endToEndId'],
        ]);
        $pix->codportador = $portador->codportador;
        $pix->txid = $arrPix['txid'] ?? null;
        if (empty($pix->codpixcob) && !empty($pix->txid)) {
            $pixCob = PixCob::where('codportador', $pix->codportador)
                ->where('txid', $pix->txid)->first();
        }
        if (!empty($pixCob)) {
            $pix->codpixcob = $pixCob->codpixcob;
        }
        $pix->valor = $arrPix['valor'] ?? null;

        $horario = Carbon::parse($arrPix['horario'] ?? null);
        $horario->setTimezone(config('app.timezone'));
        $pix->horario = $horario;

        if (isset($arrPix['pagador'])) {
            $pix->nome = $arrPix['pagador']['nome'] ?? null;
            $pix->cpf = $arrPix['pagador']['cpf'] ?? null;
            $pix->cnpj = cnpjLimpo($arrPix['pagador']['cnpj'] ?? null);
        }
        if (!empty($pix->nome)) {
            $pix->nome = primeiraLetraMaiuscula($pix->nome);
        }
        $pix->infopagador = $arrPix['infoPagador'] ?? null;
        $pix->save();

        $arrDevs = $arrPix['devolucoes'] ?? [];
        foreach ($arrDevs as $arrDev) {
            $pixDevolucao = PixDevolucao::firstOrNew([
                'codpix' => $pix->codpix,
                'rtrid' => $arrDev['rtrId']
            ]);
            $pixDevolucao->id = $arrDev['id'] ?? null;
            $pixDevolucao->valor = $arrDev['valor'] ?? null;
            if (!empty($arrDev['horario']['solicitacao'])) {
                $pixDevolucao->solicitacao = Carbon::parse($arrDev['horario']['solicitacao']);
            }
            if (!empty($arrDev['horario']['liquidacao'])) {
                $pixDevolucao->liquidacao = Carbon::parse($arrDev['horario']['liquidacao']);
            }
            $status = PixDevolucaoStatus::firstOrCreate([
                'pixdevolucaostatus' => $arrDev['status']
            ]);
            $pixDevolucao->codpixdevolucaostatus = $status->codpixdevolucaostatus;
            $pixDevolucao->save();
        }

        // o PIX nao vira pagamento sozinho (TASK-219): so' o PIX QR da venda
        // paga a venda; o do boleto ja' entra usado (quem baixa e' o retorno);
        // o do QR da nota a prazo (ou o do CPF de quem pagou, no BB) baixa o
        // titulo quando a regra acha um so' (TASK-389), uma vez, ao chegar
        if (!empty($pix->codpixcob)) {
            // PIX gravado: a cobranca dele esta' paga (TASK-328)
            static::conferirStatus($pix->PixCob);
            static::processarPixCobNegocio($pix->PixCob);
        } elseif (!PixUsoService::boleto($pix) && $pix->wasRecentlyCreated) {
            PixNotaService::amarrar($pix);
        }
        return $pix;
    }

    // Pessoa do pagador (CPF/CNPJ do PIX ou da cobranca), quando cadastrada
    public static function pessoaDoPagador($cpf, $cnpj): ?int
    {
        $doc = !empty($cpf) ? cpfLimpo($cpf) : cnpjLimpo($cnpj);
        if (empty($doc)) {
            return null;
        }
        return Pessoa::where('cnpj', $doc)->whereNull('inativo')->orderBy('codpessoa')->value('codpessoa');
    }

    // PIX QR da venda confirmado vira o pagamento efetivado da venda (o banco
    // ja' confirmou, M4 doc-3) e o PIX fica usado por ele. Sem venda
    // (recebimento de titulo, vale, adiantamento) nao cria pagamento: o
    // wizard grava o pagamento com o PIX ao finalizar; fechado antes, o PIX
    // fica sem uso na tela PIX (TASK-219).
    public static function processarPixCobNegocio(PixCob $cob)
    {
        if (empty($cob->codnegocio)) {
            return;
        }
        $valorpagamento = $cob->PixS()->sum('valor');
        if ($valorpagamento <= 0) {
            return;
        }
        $pag = Pagamento::firstOrNew([
            'codpixcob' => $cob->codpixcob
        ]);
        PagamentoService::preencher($pag, [
            'codnegocio' => $cob->codnegocio,
            'codfilial' => $cob->Negocio->codfilial ?? $cob->DispositivoPerfil->Dispositivo->EstoqueLocal->codfilial ?? $cob->Portador->codfilial,
            'coddispositivoperfil' => $cob->coddispositivoperfil ?? $cob->Negocio->coddispositivoperfil ?? null,
            'meio' => PagamentoService::MEIO_PIX,
            'principal' => $valorpagamento,
            'codportador' => $cob->codportador,
            'codpessoa' => $cob->Negocio->codpessoa,
            'codpix' => $cob->PixS[0]->codpix,
            'autorizacao' => $cob->PixS[0]->e2eid,
        ]);
        $pag->save();
        if ($pag->estado != PagamentoService::ESTADO_CANCELADO) {
            PagamentoService::efetivar($pag);
            foreach ($cob->PixS as $pix) {
                PixUsoService::usar($pix, $pag);
            }
        }
        \Mg\Negocio\NegocioService::fecharSePago($cob->Negocio);
    }

    // folga para tras na consulta dos PIX recebidos: o PIX que o banco lista
    // com atraso (TASK-328)
    const FOLGA_CONSULTA_HORAS = 1;

    // de onde a consulta dos PIX recebidos comeca: de onde a ultima consulta
    // completa chegou (tblportador.pixconsultadoate), menos a folga. Sem
    // nenhuma ainda, as ultimas $horas. Assim, o banco que ficar um dia fora
    // do ar e' consultado de onde parou, e nao so' as ultimas horas (TASK-328)
    public static function inicioConsulta(Portador $portador, int $horas = 36): Carbon
    {
        if (!empty($portador->pixconsultadoate)) {
            return $portador->pixconsultadoate->copy()->subHours(static::FOLGA_CONSULTA_HORAS);
        }
        return Carbon::now()->subHours($horas);
    }

    // a consulta dos PIX recebidos veio completa (todas as paginas) ate' $fim:
    // a proxima comeca dali. So' anda para frente. Buraco que sobrar (consulta
    // manual que comecou depois) e' achado pela conciliacao bancaria (TASK-328)
    public static function consultaCompleta(Portador $portador, Carbon $fim)
    {
        $fim = $fim->format('Y-m-d H:i:s');
        DB::update('
            update tblportador
            set pixconsultadoate = ?
            where codportador = ?
            and (pixconsultadoate is null or pixconsultadoate < ?)
        ', [$fim, $portador->codportador, $fim]);
    }

    public static function consultarPix(
        Portador $portador,
        Carbon $inicio = null,
        Carbon $fim = null,
        int $pagina = 0
    ) {
        if (empty($portador->pixdict)) {
            throw new \Exception("Não existe Chave PIX DICT cadastrada para o portador!", 1);
        }
        switch ($portador->Banco->numerobanco) {
            case 1:
                $pixRecebidos = PixBbService::consultarPix(
                    $portador,
                    $inicio,
                    $fim,
                    $pagina
                );
                break;

            case 748:
                $pixRecebidos = PixSicrediService::consultarPix(
                    $portador,
                    $inicio,
                    $fim,
                    $pagina
                );
                break;

            case 422:
                $pixRecebidos = PixSafraService::consultarPix(
                    $portador,
                    $inicio,
                    $fim,
                    $pagina
                );
                break;

            default:
                throw new \Exception("Sem integração definida para o Banco {$portador->Banco->numerobanco}!", 1);
                break;
        }
        return $pixRecebidos;
    }

    public static function pdf(PixCob $cob)
    {
        switch ($cob->Portador->Banco->numerobanco) {
            case 1:
                if (empty($cob->qrcode)) {
                    throw new \Exception('Sem QRcode registrado!', 1);
                }
                $qrcode = PixBbApiService::qrCode($cob->qrcode);
                $qrcode = 'data:image/png;base64,' . base64_encode($qrcode);
                break;

            case 748:
            case 422:
                if (empty($cob->qrcode)) {
                    throw new \Exception('Sem QRcode registrado!', 1);
                }
                $qrcode = PixBbApiService::qrCode($cob->qrcode);
                $qrcode = 'data:image/png;base64,' . base64_encode($qrcode);
                break;

            default:
                throw new \Exception("Sem integração definida para o Banco {$cob->Portador->Banco->numerobanco}!", 1);
                break;
        }


        $html = view('pix/imprimir', ['cob' => $cob, 'qrcode' => $qrcode])->render();
        $dompdf = new Dompdf();

        $options = $dompdf->getOptions();
        $options->setDefaultFont('helvetica');
        $dompdf->setOptions($options);

        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper([0, 0, 204, 650]);
        $dompdf->render();
        $pdf = $dompdf->output();
        return $pdf;
    }

    public static function imprimirQrCode(PixCob $cob, $impressora)
    {
        $url = \URL::temporarySignedRoute('pix.cob.pdf', now()->addMinutes(10), ['codpixcob' => $cob->codpixcob]);
        ImpressoraService::publicar(ImpressoraService::resolver($impressora), $url, ['fit-to-page'], 1);
    }

    public static function listagem(
        $page = 1,
        $per_page = 50,
        $sort = 'horario',
        $nome = null,
        $cpf = null,
        $negocio = 'todos',
        float $valorinicial = null,
        float $valorfinal = null,
        Carbon $horarioinicial = null,
        Carbon $horariofinal = null,
        $uso = 'todos',
        $codportador = null
    ) {

        if (empty($page)) {
            $page = 1;
        }

        $from = $per_page * ($page - 1);
        $params = [
            'limit' => $per_page,
            'offset' => $from
        ];

        $inner = '
            select
                pix.horario as horario,
                pix.valor as valor,
                pix.codpix,
                pix.nome,
                pix.cpf,
                pix.cnpj,
                cob.codpixcob,
                cob.codnegocio,
                u.codusuario,
                u.usuario,
                port.codportador,
                port.portador,
                port.codbanco,
                pix.e2eid,
                pix.txid,
                pix.infopagador,
                pix.utilizacao,
                uu.usuario as usuarioutilizacao,
                cob.criacao as cobrancacriacao,
                uc.usuario as usuariocobranca,
                ' . DispositivoPerfil::SQL_NOME . ' as pdv
            from tblpix pix
            left join tblusuario uu on (uu.codusuario = pix.codusuarioutilizacao)
        ';

        switch ($negocio) {
            case 'com':
                $inner .= ' inner join tblpixcob cob on (cob.codpixcob = pix.codpixcob) ';
                break;
            default:
                $inner .= ' left join tblpixcob cob on (cob.codpixcob = pix.codpixcob) ';
                break;
        }

        $inner .= '
            left join tblportador port on (port.codportador = pix.codportador)
            left join tblnegocio n on (n.codnegocio = cob.codnegocio)
            left join tblusuario u on (u.codusuario = n.codusuario)
            left join tblusuario uc on (uc.codusuario = cob.codusuariocriacao)
            ' . DispositivoPerfil::sqlJoin('cob.coddispositivoperfil') . '
        ';

        // o pagamento que usou o PIX: o do PIX ou o da cobranca dele
        // (TASK-363); so' das linhas da pagina
        $sql = "select resultado.*,
                (select p.codpagamento from tblpagamento p
                    where p.estado <> 'C'
                    and (p.codpix = resultado.codpix or p.codpixcob = resultado.codpixcob)
                    order by p.codpagamento limit 1) as codpagamento
            from ({$inner}) resultado ";

        $where = 'where';

        if (!empty($nome)) {
            $sql .= " {$where} nome ilike :nome ";
            $params['nome'] = '%' . str_replace(' ', '%', $nome) . '%';
            $where = 'and';
        }

        switch ($negocio) {
            case 'sem':
                $sql .= " {$where} codnegocio is null ";
                $where = 'and';
                break;
        }

        // sem uso: ninguem gravou pagamento com ele nem marcou (TASK-219)
        switch ($uso) {
            case 'sem':
                $sql .= " {$where} utilizacao is null ";
                $where = 'and';
                break;
            case 'usado':
                $sql .= " {$where} utilizacao is not null ";
                $where = 'and';
                break;
        }

        if (!empty($codportador)) {
            $sql .= " {$where} codportador = :codportador ";
            $params['codportador'] = $codportador;
            $where = 'and';
        }

        if (!empty($horarioinicial)) {
            $sql .= " {$where} horario >= :horarioinicial ";
            $params['horarioinicial'] = $horarioinicial->format('Y-m-d H:i:s');
            $where = 'and';
        }

        if (!empty($horariofinal)) {
            $sql .= " {$where} horario <= :horariofinal ";
            $params['horariofinal'] = $horariofinal->format('Y-m-d H:i:s');
            $where = 'and';
        }

        if (!empty($valorinicial)) {
            $sql .= " {$where} valor >= :valorinicial ";
            $params['valorinicial'] = $valorinicial;
            $where = 'and';
        }

        if (!empty($valorfinal)) {
            $sql .= " {$where} valor <= :valorfinal ";
            $params['valorfinal'] = $valorfinal;
            $where = 'and';
        }

        if (!empty($cpf)) {
            $cpf = documentoLimpo($cpf);
            if (!empty($cpf)) {
                $sql .= " {$where} coalesce(to_char(cpf, '00000000000'), cnpj) ilike :cpf ";
                $params['cpf'] = "%{$cpf}%";
                $where = 'and';
            }
        }

        switch ($sort) {
            case 'nome':
                $sql .= ' order by nome asc, horario desc, codpix desc ';
                break;
            case 'valor':
                $sql .= ' order by valor desc, horario desc, codpix desc ';
                break;
            case 'horario':
            default:
                $sql .= ' order by horario desc, codpix desc ';
                break;
        }

        $sql .= '
            limit :limit
            offset :offset
        ';
        $data = DB::select($sql, $params);

        foreach ($data as $reg) {
            $reg->valor = doubleval($reg->valor);
        }

        return [
            'data' => $data,
            'current_page' => $page,
            'per_page' => $per_page,
            'from' => $from,
            'to' => $from + count($data),
        ];
    }

    // Cobrancas pendentes: ATIVA, sem PIX e ainda no prazo (o cliente ainda pode pagar). Lista
    // a parte dos PIX recebidos, com os mesmos filtros, para nao ser confundida com dinheiro
    public static function pendentes(
        $page = 1,
        $per_page = 50,
        $nome = null,
        $cpf = null,
        $negocio = 'todos',
        float $valorinicial = null,
        float $valorfinal = null,
        Carbon $horarioinicial = null,
        Carbon $horariofinal = null,
        $codportador = null
    ) {
        $sql = "
            select
                cob.codpixcob,
                cob.criacao as horario,
                cob.criacao + cob.expiracao * interval '1 second' as vencimento,
                cob.valororiginal as valor,
                cob.nome,
                cob.cpf,
                cob.cnpj,
                cob.txid,
                cob.codnegocio,
                port.codportador,
                port.portador,
                port.codbanco,
                uc.usuario as usuariocobranca,
                " . DispositivoPerfil::SQL_NOME . " as pdv
            from tblpixcob cob
            inner join tblpixcobstatus st on (st.codpixcobstatus = cob.codpixcobstatus)
            left join tblportador port on (port.codportador = cob.codportador)
            left join tblusuario uc on (uc.codusuario = cob.codusuariocriacao)
            " . DispositivoPerfil::sqlJoin('cob.coddispositivoperfil') . "
            where st.pixcobstatus = 'ATIVA'
            and cob.criacao + cob.expiracao * interval '1 second' > now()
            and not exists (select 1 from tblpix p where p.codpixcob = cob.codpixcob)
        ";
        $params = [];

        if (!empty($nome)) {
            $sql .= ' and cob.nome ilike :nome ';
            $params['nome'] = '%' . str_replace(' ', '%', $nome) . '%';
        }
        if ($negocio == 'sem') {
            $sql .= ' and cob.codnegocio is null ';
        }
        if (!empty($codportador)) {
            $sql .= ' and cob.codportador = :codportador ';
            $params['codportador'] = $codportador;
        }
        if (!empty($horarioinicial)) {
            $sql .= ' and cob.criacao >= :horarioinicial ';
            $params['horarioinicial'] = $horarioinicial->format('Y-m-d H:i:s');
        }
        if (!empty($horariofinal)) {
            $sql .= ' and cob.criacao <= :horariofinal ';
            $params['horariofinal'] = $horariofinal->format('Y-m-d H:i:s');
        }
        if (!empty($valorinicial)) {
            $sql .= ' and cob.valororiginal >= :valorinicial ';
            $params['valorinicial'] = $valorinicial;
        }
        if (!empty($valorfinal)) {
            $sql .= ' and cob.valororiginal <= :valorfinal ';
            $params['valorfinal'] = $valorfinal;
        }
        if (!empty($cpf)) {
            $cpf = documentoLimpo($cpf);
            if (!empty($cpf)) {
                $sql .= " and coalesce(to_char(cob.cpf, '00000000000'), cob.cnpj) ilike :cpf ";
                $params['cpf'] = "%{$cpf}%";
            }
        }

        $sql .= ' order by cob.criacao desc, cob.codpixcob desc limit :limit offset :offset ';
        $params['limit'] = $per_page;
        $params['offset'] = $per_page * (max(1, (int) $page) - 1);
        $data = DB::select($sql, $params);
        foreach ($data as $reg) {
            $reg->valor = doubleval($reg->valor);
        }
        return $data;
    }

    public static function descobreNome($cnpjCpf)
    {

        $sql = '
            select
                pi.cpf,
                pi.cnpj,
                pi.nome
            from tblpix pi
            where coalesce(pi.cnpj, to_char(pi.cpf, \'FM00000000000\')) = :cnpjCpf
            ORDER BY criacao desc
            LIMIT 1
        ';

        $result = DB::select($sql, [
            'cnpjCpf' => cnpjCpfLimpo($cnpjCpf)
        ]);

        return $result[0] ?? null;
    }
}
