<?php

namespace Mg\Atendimento;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Mg\Filial\SetorService;
use Mg\Impressora\Impressora;
use Mg\Impressora\ImpressoraService;
use Mg\Negocio\Negocio;
use Mg\Negocio\NegocioStatus;
use Mg\Pdv\Pdv;
use Mg\Usuario\Usuario;

/**
 * Fila de senhas de cópias (TASK-323). O totem da entrada emite a senha (preferencial, normal
 * ou a retirada do "Vim buscar"). A fila é uma só, na ordem do peso de cada senha: espera ÷
 * meta da fila dela (.env, em minutos), como o nível de serviço do Qmatic e o balanceamento do
 * Novo SGA. O atendente toca na senha que quer (o treinamento manda pegar a primeira), gera o
 * negócio, marca pronta quando o cliente vem buscar depois e entrega (a coluna atendida).
 *
 * A senha não vence: fica na fila até ser entregue ou cancelada. O "Não veio" devolve a
 * chamada para a fila, na mesma fila, com a espera contando de novo (retorno). Cada passo grava
 * um evento na história (TASK-331); a senha pode ter mais de um negócio (o cancelado, o
 * duplicado), na tblatendimentosenhanegocio.
 */
class AtendimentoSenhaService
{
    // chave do pg_advisory_xact_lock da fila de cada setor (o numero da task)
    const TRAVA = 323;

    /** Meta de espera de cada fila, em minutos (nunca menos de 1). */
    public static function metas(): array
    {
        $metas = [];
        foreach (array_keys(AtendimentoSenha::FILAS) as $fila) {
            $metas[$fila] = max(1, (int) config("mg.atendimento.metas.{$fila}"));
        }
        return $metas;
    }

    /** Uma fila de setor por vez emite e chama: o número e a próxima não se repetem. */
    public static function travar(int $codsetor): void
    {
        DB::select('select pg_advisory_xact_lock(:trava, :codsetor)', [
            'trava' => static::TRAVA,
            'codsetor' => $codsetor,
        ]);
    }

    // ------------------------------------------------------------------
    // O totem
    // ------------------------------------------------------------------

    /** Só o dispositivo que o Administrador habilitou emite senha (tblpdv.totem). */
    public static function exigirTotem(Pdv $pdv): void
    {
        abort_unless(
            $pdv->totem,
            403,
            'Este dispositivo não está habilitado como totem de senhas. Peça ao Administrador.'
        );
        abort_unless($pdv->codsetor, 422, 'O totem não tem setor no cadastro do dispositivo.');
        // a fila e' do setor: o totem so' abre em setor com fila (tblsetor.indicadorfila)
        abort_unless(
            $pdv->Setor?->indicadorfila,
            422,
            "O setor {$pdv->Setor?->setor} não tem fila de senhas. Peça ao Administrador para trocar o setor no cadastro do dispositivo."
        );
    }

    /** O que a tela do totem mostra: o nome do xerox e as filas que ele emite. */
    public static function totem(Pdv $pdv): array
    {
        $unidade = SetorService::unidade($pdv->codsetor);
        return [
            'codpdv' => $pdv->codpdv,
            'apelido' => $pdv->apelido,
            'setor' => $pdv->Setor?->setor,
            'unidade' => $unidade?->descricao,
            // desligado, a tela avisa e nao mostra os botoes
            'totem' => (bool) $pdv->totem,
            // setor sem fila: a tela tambem avisa e nao mostra os botoes
            'fila' => (bool) $pdv->Setor?->indicadorfila,
            'impressora' => $pdv->Impressora?->descricao,
            'filas' => array_map(fn($f) => [
                'fila' => $f,
                'descricao' => AtendimentoSenha::FILAS[$f],
            ], AtendimentoSenha::FILAS_TOTEM),
        ];
    }

    /**
     * A senha do totem. A de retirada pode já sair ligada ao serviço pronto que o cliente achou
     * pelo final do celular (TASK-331); sem ele, nasce solta e o atendente liga ao chamar.
     */
    public static function emitir(Pdv $pdv, string $fila, ?int $codorigem = null): AtendimentoSenha
    {
        static::exigirTotem($pdv);
        abort_unless(in_array($fila, AtendimentoSenha::FILAS_TOTEM, true), 422, 'Fila inválida!');
        $origem = null;
        if ($codorigem) {
            abort_unless($fila === AtendimentoSenha::FILA_RETIRADA, 422, 'Só a senha de retirada busca um serviço.');
            static::travar($pdv->codsetor);
            $origem = AtendimentoSenha::find($codorigem);
            static::exigirOrigem($origem, $pdv->codsetor, null);
        }
        $senha = static::criar($pdv->codsetor, $fila, $pdv->codpdv);
        if ($origem) {
            $senha->update(['codatendimentosenhaorigem' => $origem->codatendimentosenha]);
            AtendimentoEventoService::registrar(AtendimentoEvento::RETIRADA, $senha, null, null, $pdv->codpdv);
        }
        return $senha;
    }

    /**
     * O serviço que a senha de retirada vem buscar: do setor, pronto, ainda não entregue e sem
     * outra retirada esperando por ele.
     */
    protected static function exigirOrigem(?AtendimentoSenha $origem, int $codsetor, ?AtendimentoSenha $retirada): void
    {
        abort_unless($origem && $origem->codsetor == $codsetor, 422, 'Serviço não encontrado neste setor.');
        abort_if($origem->fila === AtendimentoSenha::FILA_RETIRADA, 422, 'Escolha a senha do serviço, não a de retirada.');
        abort_if($origem->cancelada, 422, "A senha {$origem->senha} foi cancelada.");
        abort_if($origem->atendida, 422, "A senha {$origem->senha} já foi entregue.");
        abort_unless($origem->pronto, 422, "A senha {$origem->senha} ainda não está pronta.");
        $outra = AtendimentoSenha::where('codatendimentosenhaorigem', $origem->codatendimentosenha)
            ->whereNull('atendida')
            ->whereNull('cancelada')
            ->when($retirada, fn($q) => $q->where('codatendimentosenha', '<>', $retirada->codatendimentosenha))
            ->first();
        abort_if($outra, 422, "A senha {$origem->senha} já está sendo buscada pela {$outra?->senha}.");
    }

    /**
     * A senha nova da fila do setor: a do totem (com o PDV) e a do pedido pelo celular no "Já
     * estou na loja" (sem PDV, TASK-324).
     */
    public static function criar(
        int $codsetor,
        string $fila,
        ?int $codpdv,
        ?Carbon $emissao = null,
        bool $registrar = true
    ): AtendimentoSenha {
        abort_unless(array_key_exists($fila, AtendimentoSenha::FILAS), 422, 'Fila inválida!');
        static::travar($codsetor);
        // o numero e' continuo por setor e fila e nunca recomeca (N1523)
        $numero = (int) DB::selectOne('
            select coalesce(max(numero), 0) + 1 as numero
            from tblatendimentosenha
            where codsetor = :codsetor
            and fila = :fila
        ', ['codsetor' => $codsetor, 'fila' => $fila])->numero;
        $senha = AtendimentoSenha::create([
            'codsetor' => $codsetor,
            'fila' => $fila,
            'numero' => $numero,
            'codpdv' => $codpdv,
            // o pedido do celular que leu o QR do totem espera desde a leitura
            'emissao' => $emissao ?? Carbon::now(),
            // o endereco publico (o QR) ja' sai na resposta do totem
            'token' => (string) Str::uuid(),
        ]);
        // o Adiantar grava o dele: a senha ja' nasce em atendimento
        if ($registrar) {
            AtendimentoEventoService::registrar(AtendimentoEvento::SENHA, $senha, null, null, $codpdv);
        }
        return $senha;
    }

    /**
     * Manda o papel para a térmica do totem pelo MGprint. Fora da transação e sem derrubar a
     * senha: o MGprint não confirma a impressão, então o totem sempre mostra a senha e o QR na
     * tela. Devolve o motivo quando nem chegou a mandar.
     */
    public static function imprimir(AtendimentoSenha $senha, Pdv $pdv): ?string
    {
        $impressora = $pdv->codimpressora ? Impressora::find($pdv->codimpressora) : null;
        if (!$impressora) {
            return 'O totem não tem impressora no cadastro do dispositivo.';
        }
        // a senha e' bobina de 80 mm: em etiqueta ou A5 sairia cortada
        if ($impressora->tipo !== Impressora::TIPO_TERMICA) {
            return "A impressora {$impressora->descricao} não é térmica: escolha a térmica do totem.";
        }
        $url = URL::temporarySignedRoute(
            'atendimento.senha.termica',
            now()->addMinutes(10),
            ['codatendimentosenha' => $senha->codatendimentosenha]
        );
        try {
            ImpressoraService::publicar($impressora, $url, [], 1);
        } catch (\Throwable $e) {
            return 'Não consegui mandar a senha para a impressora.';
        }
        return null;
    }

    /** O endereço público da senha no app Atendimento: o que o QR abre. */
    public static function urlPublica(AtendimentoSenha $senha): string
    {
        return rtrim((string) config('mg.apps.atendimento'), '/') . '/senha/' . $senha->token;
    }

    /** O QR do endereço público, em SVG (o Dompdf desenha; o servidor não tem Imagick). */
    public static function qrSvg(string $texto, int $tamanho = 180): string
    {
        $renderer = new ImageRenderer(new RendererStyle($tamanho, 1), new SvgImageBackEnd());
        return (new Writer($renderer))->writeString($texto);
    }

    /** O papel da senha: bobina de 80 mm. */
    public static function pdf(AtendimentoSenha $senha): string
    {
        $senha->loadMissing('Setor');
        $unidade = SetorService::unidade($senha->codsetor);
        $qr = 'data:image/svg+xml;base64,' . base64_encode(static::qrSvg(static::urlPublica($senha)));
        $html = view('atendimento.senha-termica', [
            'senha' => $senha,
            'unidade' => $unidade?->descricao,
            'qr' => $qr,
        ])->render();
        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
        $dompdf->loadHtml($html, 'UTF-8');
        // 80 mm de largura (226,77 pt) por uns 90 mm: a senha, o QR, o convite e a hora
        $dompdf->setPaper([0.0, 0.0, 226.77, 255.0], 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }


    // ------------------------------------------------------------------
    // A ordem da fila
    // ------------------------------------------------------------------

    /** A senha impressa (N005) a partir da fila e do número. */
    public static function rotulo(string $fila, int $numero): string
    {
        return (AtendimentoSenha::PREFIXOS[$fila] ?? '?') . str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
    }

    /**
     * As senhas que esperam, na ordem do peso de agora: a maior espera ÷ meta primeiro; empate,
     * a que esperava antes. A espera conta do papel (emissao) ou da volta pelo "Não veio"
     * (retorno). É a mesma conta da posição na página pública e da tela da fila.
     */
    public static function ordenar(array $senhas, Carbon $agora): array
    {
        $metas = static::metas();
        foreach ($senhas as $s) {
            $desde = Carbon::parse($s->desde ?? $s->emissao);
            // Carbon 3: com sinal e em float
            $s->espera = max(0, (int) floor($desde->diffInSeconds($agora)));
            $s->meta = $metas[$s->fila];
            $s->indice = round($s->espera / ($s->meta * 60), 4);
        }
        usort($senhas, function ($a, $b) {
            if ($a->indice != $b->indice) {
                return $b->indice <=> $a->indice;
            }
            return [$a->desde ?? $a->emissao, $a->codatendimentosenha] <=> [$b->desde ?? $b->emissao, $b->codatendimentosenha];
        });
        return $senhas;
    }

    /** As senhas do setor que esperam ser chamadas, de qualquer dia. */
    protected static function aguardando(int $codsetor): array
    {
        return DB::select('
            select s.codatendimentosenha, s.fila, s.numero, s.emissao, coalesce(s.retorno, s.emissao) as desde
            from tblatendimentosenha s
            where s.codsetor = :codsetor
            and s.chamada is null
            and s.atendida is null
            and s.cancelada is null
        ', ['codsetor' => $codsetor]);
    }

    // ------------------------------------------------------------------
    // O atendente (o PDV do setor, logado)
    // ------------------------------------------------------------------

    /** A senha é do setor do PDV e não foi cancelada. */
    protected static function exigirDoSetor(AtendimentoSenha $senha, Pdv $pdv): void
    {
        abort_unless($senha->codsetor == $pdv->codsetor, 403, 'Esta senha é de outro setor.');
        abort_if($senha->cancelada, 422, "A senha {$senha->senha} foi cancelada.");
    }

    /** Trava a fila do setor e relê a senha: dois atendentes tocando na mesma ao mesmo tempo. */
    protected static function relida(AtendimentoSenha $senha, Pdv $pdv): AtendimentoSenha
    {
        static::travar($senha->codsetor);
        $senha->refresh();
        static::exigirDoSetor($senha, $pdv);
        return $senha;
    }

    protected static function quemChamou(AtendimentoSenha $senha): string
    {
        return $senha->UsuarioChamada?->usuario ?? 'outro atendente';
    }

    /** O atendente tocou na senha da fila: chama aquela. */
    public static function chamar(AtendimentoSenha $senha, Pdv $pdv, ?Usuario $usuario): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        abort_if(
            $senha->chamada,
            422,
            "A senha {$senha->senha} acabou de ser chamada por " . static::quemChamou($senha) . '.'
        );
        $senha->update([
            'chamada' => Carbon::now(),
            'codusuariochamada' => $usuario?->codusuario,
            'codpdvchamada' => $pdv->codpdv,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::CHAMADA, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /** O "Não veio": a senha chamada volta para a fila, na mesma fila, com a espera de agora. */
    public static function devolver(AtendimentoSenha $senha, Pdv $pdv): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_unless($senha->chamada, 422, "A senha {$senha->senha} não está chamada.");
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        abort_if($senha->pronto, 422, "A senha {$senha->senha} já está pronta.");
        // o pedido adiantado: o cliente nem foi chamado, nao tem como nao ter vindo
        $pedido = $senha->AtendimentoPedido;
        abort_if(
            $pedido && !$pedido->chegada && !$pedido->indicadorwhatsapp,
            422,
            'O cliente deste pedido ainda não chegou: marque Pronto quando terminar.'
        );
        $senha->update([
            'chamada' => null,
            'codusuariochamada' => null,
            'codpdvchamada' => null,
            'retorno' => Carbon::now(),
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::NAO_VEIO, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /**
     * O "Devolver à fila": desfaz a chamada e a senha volta para o mesmo lugar, com a espera de
     * antes (chamou errado, ou vai atender depois). O "Não veio" é outro: a espera conta de agora.
     * No pedido adiantado, desfaz o Adiantar: o pedido volta para fora da loja.
     */
    public static function desfazerChamada(AtendimentoSenha $senha, Pdv $pdv): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_unless($senha->chamada, 422, "A senha {$senha->senha} não está chamada.");
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        abort_if($senha->pronto, 422, "A senha {$senha->senha} já está pronta.");
        // o pedido adiantado: sem o cliente na loja, a senha nao tem lugar na fila. Desfaz o
        // Adiantar: o pedido volta para fora da loja e a senha que o Adiantar criou deixa de
        // existir (o proximo Adiantar tira outra). Com negocio gerado, recusa.
        $pedido = $senha->AtendimentoPedido;
        if ($pedido && !$pedido->chegada && !$pedido->indicadorwhatsapp) {
            $ativo = static::negocioAtivo($senha->codatendimentosenha);
            abort_if(
                $ativo,
                422,
                "A senha {$senha->senha} já gerou o negócio " . static::numeroNegocio($ativo) . ': cancele o negócio antes.'
            );
            // a historia fica no pedido: a senha some e o evento perde so' a senha
            AtendimentoEventoService::registrar(AtendimentoEvento::DEVOLVIDA, $senha, $pedido, null, $pdv->codpdv);
            $pedido->update(['codatendimentosenha' => null]);
            $senha->delete();
            return $senha;
        }
        $senha->update([
            'chamada' => null,
            'codusuariochamada' => null,
            'codpdvchamada' => null,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::DEVOLVIDA, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /** O botão "Assumir": o atendimento do colega passa para quem tocou. */
    public static function assumir(AtendimentoSenha $senha, Pdv $pdv, ?Usuario $usuario): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_unless($senha->chamada, 422, "A senha {$senha->senha} não está chamada.");
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        $senha->update([
            'codusuariochamada' => $usuario?->codusuario,
            'codpdvchamada' => $pdv->codpdv,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::ASSUMIDA, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /** O botão "Pronto": o serviço está feito e espera o cliente buscar (grupo Prontos). */
    public static function aprontar(AtendimentoSenha $senha, Pdv $pdv, ?Usuario $usuario): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_unless($senha->chamada, 422, "A senha {$senha->senha} não está chamada.");
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        abort_if($senha->pronto, 422, "A senha {$senha->senha} já está pronta.");
        abort_if(
            $senha->fila === AtendimentoSenha::FILA_RETIRADA,
            422,
            'A senha de retirada não fica pronta: dê Entregue quando entregar.'
        );
        $senha->update([
            'pronto' => Carbon::now(),
            'codusuariopronto' => $usuario?->codusuario,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::PRONTO, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /**
     * O "Desfazer pronto": o Pronto que foi clicado errado (ou o serviço que precisa refazer). A
     * senha volta para o "Eu atendo" de quem desfez. Com o cliente já na loja pela senha de
     * retirada, recusa: a retirada se cancela antes.
     */
    public static function desfazerPronto(AtendimentoSenha $senha, Pdv $pdv, ?Usuario $usuario): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_unless($senha->pronto, 422, "A senha {$senha->senha} não está pronta.");
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        $retirada = AtendimentoSenha::where('codatendimentosenhaorigem', $senha->codatendimentosenha)
            ->whereNull('atendida')
            ->whereNull('cancelada')
            ->first();
        abort_if(
            $retirada,
            422,
            "O cliente já pegou a senha de retirada {$retirada?->senha}: cancele a retirada antes."
        );
        $senha->update([
            'pronto' => null,
            'codusuariopronto' => null,
            'codusuariochamada' => $usuario?->codusuario,
            'codpdvchamada' => $pdv->codpdv,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::PRONTO_DESFEITO, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /**
     * O "Entregue" (a coluna atendida). A senha de retirada entrega também o serviço pronto que
     * ela veio buscar; o pronto entregue direto no balcão encerra a retirada que o cliente tirou.
     */
    public static function atender(AtendimentoSenha $senha, Pdv $pdv, ?Usuario $usuario): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_unless($senha->chamada, 422, 'A senha ainda não foi chamada.');
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        // a cobranca: o atendimento so' encerra com o negocio fechado. A senha de retirada nao
        // tem negocio; a que encerra junto o servico pronto exige o negocio dele.
        if ($senha->fila !== AtendimentoSenha::FILA_RETIRADA) {
            static::exigirCobrada($senha);
        } elseif ($senha->codatendimentosenhaorigem) {
            $origem = AtendimentoSenha::find($senha->codatendimentosenhaorigem);
            if ($origem && !$origem->atendida && !$origem->cancelada) {
                static::exigirCobrada($origem);
            }
        }
        $agora = Carbon::now();
        $dados = [
            'atendida' => $agora,
            'codusuarioatendida' => $usuario?->codusuario,
        ];
        $senha->update($dados);
        AtendimentoEventoService::registrar(AtendimentoEvento::ENTREGUE, $senha, null, null, $pdv->codpdv);
        $ligadas = [];
        if ($senha->codatendimentosenhaorigem) {
            $ligadas[] = $senha->codatendimentosenhaorigem;
        }
        foreach (AtendimentoSenha::where('codatendimentosenhaorigem', $senha->codatendimentosenha)->pluck('codatendimentosenha') as $cod) {
            $ligadas[] = $cod;
        }
        foreach ($ligadas as $cod) {
            $outra = AtendimentoSenha::find($cod);
            if ($outra && !$outra->atendida && !$outra->cancelada) {
                // a retirada que ninguem chamou: o pronto foi entregue direto no balcao
                $outra->update($dados + ['chamada' => $outra->chamada ?? $agora]);
                AtendimentoEventoService::registrar(AtendimentoEvento::ENTREGUE, $outra, null, null, $pdv->codpdv);
            }
        }
        return $senha;
    }

    /**
     * O atendimento cobrado: pelo menos um negócio da senha fechado e nenhum aberto (o cancelado
     * não conta).
     */
    protected static function exigirCobrada(AtendimentoSenha $senha): void
    {
        $negocios = static::negocios($senha->codatendimentosenha);
        foreach ($negocios as $n) {
            abort_if(
                $n['situacao'] === 'aberto',
                422,
                'Feche ou cancele o negócio ' . static::numeroNegocio($n['codnegocio'])
                    . " da senha {$senha->senha} antes de entregar."
            );
        }
        foreach ($negocios as $n) {
            if ($n['situacao'] === 'fechado') {
                return;
            }
        }
        abort(422, "Gere o negócio da senha {$senha->senha} e feche antes de entregar.");
    }

    /** O negócio como o atendente fala: #00012345. */
    public static function numeroNegocio(?int $codnegocio): string
    {
        return '#' . str_pad((string) $codnegocio, 8, '0', STR_PAD_LEFT);
    }

    /**
     * Os negócios da senha, do mais antigo ao mais novo, com a situação de cada um: aberto,
     * fechado ou cancelado (TASK-331).
     */
    public static function negocios(int $codatendimentosenha): array
    {
        $linhas = DB::select('
            select n.codnegocio, n.codnegociostatus
            from tblatendimentosenhanegocio sn
            inner join tblnegocio n on n.codnegocio = sn.codnegocio
            where sn.codatendimentosenha = :codatendimentosenha
            order by sn.criacao, sn.codatendimentosenhanegocio
        ', ['codatendimentosenha' => $codatendimentosenha]);
        return array_map(fn($n) => [
            'codnegocio' => (int) $n->codnegocio,
            'situacao' => AtendimentoEventoService::situacaoNegocio((int) $n->codnegociostatus),
        ], $linhas);
    }

    /** O negócio que ainda vale (aberto ou fechado), o mais novo; null quando não tem. */
    public static function negocioAtivo(int $codatendimentosenha): ?int
    {
        $ativo = null;
        foreach (static::negocios($codatendimentosenha) as $n) {
            if ($n['situacao'] !== 'cancelado') {
                $ativo = $n['codnegocio'];
            }
        }
        return $ativo;
    }

    /** O "Reabrir": a entregue volta para "Eu atendo" de quem reabriu. */
    public static function reabrir(AtendimentoSenha $senha, Pdv $pdv, ?Usuario $usuario): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_unless($senha->atendida, 422, "A senha {$senha->senha} não foi entregue.");
        $senha->update([
            'atendida' => null,
            'codusuarioatendida' => null,
            'pronto' => null,
            'codusuariopronto' => null,
            'codusuariochamada' => $usuario?->codusuario,
            'codpdvchamada' => $pdv->codpdv,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::REABERTA, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /** O "Cancelar": a senha sai da fila; a do pedido cancela o pedido junto. */
    public static function cancelar(AtendimentoSenha $senha, Pdv $pdv, ?Usuario $usuario): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        $pedido = $senha->AtendimentoPedido;
        if ($pedido && !$pedido->cancelado) {
            AtendimentoPedidoService::cancelar($pedido, $usuario);
            return $senha->refresh();
        }
        $senha->update([
            'cancelada' => Carbon::now(),
            'codusuariocancelada' => $usuario?->codusuario,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::CANCELADA, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /** O "Desfazer cancelamento" da listagem: a senha volta para onde estava (e o pedido dela). */
    public static function descancelar(AtendimentoSenha $senha, Pdv $pdv): AtendimentoSenha
    {
        static::travar($senha->codsetor);
        $senha->refresh();
        abort_unless($senha->codsetor == $pdv->codsetor, 403, 'Esta senha é de outro setor.');
        abort_unless($senha->cancelada, 422, "A senha {$senha->senha} não está cancelada.");
        $pedido = $senha->AtendimentoPedido;
        if ($pedido?->cancelado) {
            $pedido->update(['cancelado' => null, 'codusuariocancelado' => null]);
        }
        $senha->update(['cancelada' => null, 'codusuariocancelada' => null]);
        AtendimentoEventoService::registrar(AtendimentoEvento::DESCANCELADA, $senha, $pedido, null, $pdv->codpdv);
        return $senha;
    }

    /**
     * O "Gerar negócio": amarra à senha o negócio que o PDV acabou de abrir para ela. A senha que
     * já tem negócio valendo (aberto ou fechado) não gera outro; o cancelado libera. O negócio
     * duplicado de um que já é da senha (codnegocioorigem) entra junto, mesmo com o outro valendo
     * (TASK-331).
     */
    public static function ligarNegocio(
        AtendimentoSenha $senha,
        Pdv $pdv,
        int $codnegocio,
        ?int $codnegocioorigem = null
    ): AtendimentoSenha {
        // a trava do setor e a senha relida: dois PDVs gerando o negocio da mesma senha
        static::relida($senha, $pdv);
        abort_unless($senha->chamada, 422, 'A senha ainda não foi chamada.');
        abort_if(
            $senha->fila === AtendimentoSenha::FILA_RETIRADA,
            422,
            'A senha de retirada não tem negócio: gere no serviço pronto que ela veio buscar.'
        );
        $negocio = Negocio::findOrFail($codnegocio);
        abort_unless($negocio->codpdv == $pdv->codpdv, 422, 'O negócio não é deste PDV.');
        $ligado = AtendimentoSenhaNegocio::where('codatendimentosenha', $senha->codatendimentosenha)
            ->where('codnegocio', $codnegocio)
            ->exists();
        if ($ligado) {
            return $senha;
        }
        if ($codnegocioorigem) {
            abort_unless(
                AtendimentoSenhaNegocio::where('codatendimentosenha', $senha->codatendimentosenha)
                    ->where('codnegocio', $codnegocioorigem)
                    ->exists(),
                422,
                'O negócio duplicado não é da senha ' . $senha->senha . '.'
            );
        } else {
            $ativo = static::negocioAtivo($senha->codatendimentosenha);
            abort_if(
                $ativo,
                422,
                "A senha {$senha->senha} já gerou o negócio " . static::numeroNegocio($ativo) . '.'
            );
        }
        // o PDV reaproveita o negocio vazio (o de uma senha cujo cliente desistiu): o negocio
        // gerado e' de uma senha so', a ultima que o gerou
        if (!$codnegocioorigem) {
            DB::delete('
                delete from tblatendimentosenhanegocio sn
                using tblatendimentosenha s
                where s.codatendimentosenha = sn.codatendimentosenha
                and sn.codnegocio = :codnegocio
                and s.codsetor = :codsetor
            ', ['codnegocio' => $codnegocio, 'codsetor' => $senha->codsetor]);
        }
        AtendimentoSenhaNegocio::create([
            'codatendimentosenha' => $senha->codatendimentosenha,
            'codnegocio' => $codnegocio,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::NEGOCIO_GERADO, $senha, null, $codnegocio, $pdv->codpdv);
        return $senha;
    }

    /**
     * O "Veio buscar" da senha de retirada que nasceu solta (ou ligada ao serviço errado): o
     * atendente escolhe o serviço pronto do setor que o cliente veio buscar (TASK-331).
     */
    public static function ligarOrigem(AtendimentoSenha $senha, Pdv $pdv, int $codorigem): AtendimentoSenha
    {
        static::relida($senha, $pdv);
        abort_unless(
            $senha->fila === AtendimentoSenha::FILA_RETIRADA,
            422,
            'Só a senha de retirada busca um serviço pronto.'
        );
        abort_if($senha->atendida, 422, "A senha {$senha->senha} já foi entregue.");
        if ($senha->codatendimentosenhaorigem == $codorigem) {
            return $senha;
        }
        static::exigirOrigem(AtendimentoSenha::find($codorigem), $senha->codsetor, $senha);
        $senha->update(['codatendimentosenhaorigem' => $codorigem]);
        AtendimentoEventoService::registrar(AtendimentoEvento::RETIRADA, $senha, null, null, $pdv->codpdv);
        return $senha;
    }

    /**
     * O "Vim buscar" do totem: os serviços prontos do setor cujo celular termina nos dígitos que
     * o cliente digitou, com o nome abreviado e o valor para ele escolher o dele. O que já tem
     * retirada esperando não aparece.
     */
    public static function prontosPeloCelular(Pdv $pdv, string $final): array
    {
        static::exigirTotem($pdv);
        $final = preg_replace('/\D/', '', $final);
        abort_unless(strlen($final) === 4, 422, 'Digite os 4 últimos números do celular.');
        $linhas = DB::select('
            select s.codatendimentosenha, s.fila, s.numero, p.nome, p.valor, p.indicadorwhatsapp
            from tblatendimentosenha s
            inner join tblatendimentopedido p on p.codatendimentosenha = s.codatendimentosenha
            where s.codsetor = :codsetor
            and s.pronto is not null
            and s.atendida is null
            and s.cancelada is null
            and p.cancelado is null
            and p.celular like :final
            and not exists (
                select 1 from tblatendimentosenha r
                where r.codatendimentosenhaorigem = s.codatendimentosenha
                and r.atendida is null
                and r.cancelada is null
            )
            order by s.pronto
            limit 10
        ', ['codsetor' => $pdv->codsetor, 'final' => '%' . $final]);
        return array_map(fn($l) => [
            'codatendimentosenha' => (int) $l->codatendimentosenha,
            'nome' => static::nomeAbreviado($l->nome),
            // o do WhatsApp nao tem valor: os arquivos foram por la'
            'valor' => $l->indicadorwhatsapp ? null : (float) $l->valor,
        ], $linhas);
    }

    /** O nome que o totem mostra: o primeiro e a inicial do último ("Fabio M."). */
    public static function nomeAbreviado(?string $nome): string
    {
        $partes = preg_split('/\s+/', trim((string) $nome), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($partes)) {
            return 'Sem nome';
        }
        $primeiro = mb_convert_case(mb_strtolower($partes[0]), MB_CASE_TITLE);
        if (count($partes) === 1) {
            return $primeiro;
        }
        return $primeiro . ' ' . mb_strtoupper(mb_substr(end($partes), 0, 1)) . '.';
    }

    // ------------------------------------------------------------------
    // A tela da fila e a página pública
    // ------------------------------------------------------------------

    /**
     * As senhas em aberto do setor (de qualquer dia), cada uma com o pedido do celular quando
     * tem: o dela ou, na de retirada, o do serviço pronto que ela vem buscar.
     */
    protected static function abertas(int $codsetor): array
    {
        // a cobranca de cada senha (TASK-331): o negocio que vale (o mais novo aberto ou fechado),
        // o aberto que falta fechar e se tem algum fechado. O cancelado nao conta.
        $cobranca = fn($senha) => '
            left join lateral (
                select
                    max(n.codnegocio) filter (where n.codnegociostatus <> ' . NegocioStatus::CANCELADO . ') as codnegocio,
                    min(n.codnegocio) filter (where n.codnegociostatus = ' . NegocioStatus::ABERTO . ') as codnegocioaberto,
                    coalesce(bool_or(n.codnegociostatus = ' . NegocioStatus::FECHADO . '), false) as temfechado
                from tblatendimentosenhanegocio sn
                inner join tblnegocio n on n.codnegocio = sn.codnegocio
                where sn.codatendimentosenha = ' . $senha . '.codatendimentosenha
            )';
        $senhas = DB::select('
            select
                s.codatendimentosenha, s.fila, s.numero, s.emissao, coalesce(s.retorno, s.emissao) as desde,
                s.retorno, s.chamada, s.pronto, s.codatendimentosenhaorigem,
                ns.codnegocio, ns.codnegocioaberto,
                ns.temfechado and ns.codnegocioaberto is null as negociofechado,
                s.codusuariochamada, uc.usuario as usuariochamada, pc.apelido as pdvchamada,
                up.usuario as usuariopronto, o.fila as origemfila, o.numero as origemnumero,
                nso.codnegocio as codnegocioorigem, nso.codnegocioaberto as codnegocioabertoorigem,
                nso.temfechado and nso.codnegocioaberto is null as negociofechadoorigem
            from tblatendimentosenha s
            left join tblusuario uc on uc.codusuario = s.codusuariochamada
            left join tblpdv pc on pc.codpdv = s.codpdvchamada
            left join tblusuario up on up.codusuario = s.codusuariopronto
            left join tblatendimentosenha o on o.codatendimentosenha = s.codatendimentosenhaorigem
            ' . $cobranca('s') . ' ns on true
            ' . $cobranca('o') . ' nso on true
            where s.codsetor = :codsetor
            and s.atendida is null
            and s.cancelada is null
        ', ['codsetor' => $codsetor]);

        $codigos = [];
        foreach ($senhas as $s) {
            $codigos[] = (int) ($s->codatendimentosenhaorigem ?: $s->codatendimentosenha);
        }
        $pedidos = [];
        if (!empty($codigos)) {
            $lista = AtendimentoPedido::whereIn('codatendimentosenha', array_unique($codigos))
                ->with(['AtendimentoPedidoArquivoS', 'AtendimentoSenha'])
                ->get();
            foreach ($lista as $pedido) {
                $pedidos[$pedido->codatendimentosenha] = AtendimentoPedidoService::paraAtendente($pedido);
            }
        }
        // a retirada que o cliente ja' tirou para buscar o pronto
        $retiradas = [];
        foreach ($senhas as $s) {
            if ($s->codatendimentosenhaorigem) {
                $retiradas[(int) $s->codatendimentosenhaorigem] = static::rotulo($s->fila, (int) $s->numero);
            }
        }
        foreach ($senhas as $s) {
            $s->pedido = $pedidos[(int) ($s->codatendimentosenhaorigem ?: $s->codatendimentosenha)] ?? null;
            $s->retirada = $retiradas[(int) $s->codatendimentosenha] ?? null;
        }
        return $senhas;
    }

    /** Uma senha na tela da fila. */
    protected static function linha(object $s): array
    {
        $data = fn($v) => $v ? Carbon::parse($v)->format('Y-m-d H:i:s') : null;
        return [
            'tipo' => 'senha',
            'codatendimentosenha' => (int) $s->codatendimentosenha,
            'senha' => static::rotulo($s->fila, (int) $s->numero),
            'fila' => $s->fila,
            'descricao' => AtendimentoSenha::FILAS[$s->fila],
            'emissao' => $data($s->emissao),
            'retorno' => $data($s->retorno),
            // a conta da ordem (so' de quem espera): segundos, a meta da fila e espera ÷ meta
            'espera' => $s->espera ?? null,
            'meta' => $s->meta ?? null,
            'indice' => $s->indice ?? null,
            'chamada' => $data($s->chamada),
            'codusuariochamada' => $s->codusuariochamada ? (int) $s->codusuariochamada : null,
            'usuariochamada' => $s->usuariochamada,
            'pdvchamada' => $s->pdvchamada,
            'pronto' => $data($s->pronto),
            'usuariopronto' => $s->usuariopronto,
            // o negocio que vale (o cancelado nao conta) e o aberto que falta fechar (TASK-331)
            'codnegocio' => $s->codnegocio ? (int) $s->codnegocio : null,
            'codnegocioaberto' => $s->codnegocioaberto ? (int) $s->codnegocioaberto : null,
            // a retirada de um pronto que ja' gerou negocio: o card leva a ele, sem gerar outro
            'codnegocioorigem' => $s->codnegocioorigem ? (int) $s->codnegocioorigem : null,
            'codnegocioabertoorigem' => $s->codnegocioabertoorigem ? (int) $s->codnegocioabertoorigem : null,
            // a cobranca, para a linha do tempo explicar por que o Entregue ainda nao vale
            'negociofechado' => (bool) ($s->negociofechado ?? false),
            'negociofechadoorigem' => (bool) ($s->negociofechadoorigem ?? false),
            // a senha de retirada: a do servico pronto que ela vem buscar
            'origem' => $s->codatendimentosenhaorigem ? static::rotulo($s->origemfila, (int) $s->origemnumero) : null,
            'codatendimentosenhaorigem' => $s->codatendimentosenhaorigem ? (int) $s->codatendimentosenhaorigem : null,
            // o pronto cujo cliente ja' tirou a senha de retirada
            'retirada' => $s->retirada,
            'pedido' => $s->pedido,
        ];
    }

    /**
     * As Últimas da tela da fila: os cinco atendimentos que o setor encerrou por último (a senha
     * atendida ou cancelada e o pedido cancelado antes de o cliente chegar), com o Reabrir e o
     * Desfazer cancelamento a um clique.
     */
    protected static function ultimas(int $codsetor): array
    {
        $senhas = DB::select('
            select
                s.codatendimentosenha, s.fila, s.numero, p.codatendimentopedido, p.nome, p.celular,
                p.indicadorwhatsapp, coalesce(s.cancelada, s.atendida) as fim,
                s.cancelada is not null as cancelado
            from tblatendimentosenha s
            -- a retirada mostra o pedido do servico pronto que ela veio buscar
            left join tblatendimentopedido p
                on p.codatendimentosenha = coalesce(s.codatendimentosenhaorigem, s.codatendimentosenha)
            where s.codsetor = :codsetor
            and (s.atendida is not null or s.cancelada is not null)
            order by coalesce(s.cancelada, s.atendida) desc, s.codatendimentosenha desc
            limit 5
        ', ['codsetor' => $codsetor]);
        $pedidos = DB::select('
            select p.codatendimentopedido, p.nome, p.celular, p.indicadorwhatsapp, p.cancelado as fim
            from tblatendimentopedido p
            where p.codsetor = :codsetor
            and p.cancelado is not null
            and p.codatendimentosenha is null
            order by p.cancelado desc, p.codatendimentopedido desc
            limit 5
        ', ['codsetor' => $codsetor]);

        // as paginas de cada pedido, em P&B, coloridas e outros papeis (TASK-333)
        $codigos = array_filter(array_merge(
            array_column($senhas, 'codatendimentopedido'),
            array_column($pedidos, 'codatendimentopedido')
        ));
        $arquivos = empty($codigos) ? collect() : AtendimentoPedidoArquivo::whereIn('codatendimentopedido', $codigos)
            ->get()
            ->groupBy('codatendimentopedido');
        $impressoes = fn($codigo) => $codigo
            ? AtendimentoPedidoService::impressoesPorTipo($arquivos->get($codigo, []))
            : null;

        $data = fn($v) => Carbon::parse($v)->format('Y-m-d H:i:s');
        $ultimas = [];
        foreach ($senhas as $s) {
            $ultimas[] = [
                'tipo' => 'senha',
                'codatendimentosenha' => (int) $s->codatendimentosenha,
                'codatendimentopedido' => $s->codatendimentopedido ? (int) $s->codatendimentopedido : null,
                'senha' => static::rotulo($s->fila, (int) $s->numero),
                'fila' => $s->fila,
                'nome' => $s->nome,
                'celular' => $s->celular,
                'impressoes' => $impressoes($s->codatendimentopedido),
                'whatsapp' => (bool) $s->indicadorwhatsapp,
                'situacao' => $s->cancelado ? 'cancelado' : 'atendido',
                'fim' => $data($s->fim),
            ];
        }
        foreach ($pedidos as $p) {
            $ultimas[] = [
                'tipo' => 'pedido',
                'codatendimentosenha' => null,
                'codatendimentopedido' => (int) $p->codatendimentopedido,
                'senha' => null,
                'fila' => null,
                'nome' => $p->nome,
                'celular' => $p->celular,
                'impressoes' => $impressoes($p->codatendimentopedido),
                'whatsapp' => (bool) $p->indicadorwhatsapp,
                'situacao' => 'cancelado',
                'fim' => $data($p->fim),
            ];
        }
        usort($ultimas, fn($a, $b) => $b['fim'] <=> $a['fim']);
        return array_slice($ultimas, 0, 5);
    }

    /**
     * Os números do dia na tela da fila (TASK-333). Os tempos são a mediana, em minutos (o pronto
     * marcado em lote puxa a média): espera da emissão à chamada, de todas as senhas chamadas
     * hoje, e quantas ficaram dentro da meta da fila; atendimento da chamada ao pronto (ou à
     * entrega, sem pronto); retirada do pronto à entrega. A senha de retirada só entra na espera:
     * as contagens, o atendimento e a retirada são do serviço (como o Entregues hoje). As páginas
     * são as dos pedidos entregues hoje, página × cópias.
     */
    protected static function indicadores(int $codsetor): array
    {
        $metas = static::metas();
        $minutos = fn($fim, $inicio) => "extract(epoch from ({$fim} - {$inicio})) / 60";
        $r = DB::selectOne('
            select
                count(*) filter (where s.emissao >= :hoje1 and s.codatendimentosenhaorigem is null) as emitidas,
                count(*) filter (where s.cancelada >= :hoje2 and s.codatendimentosenhaorigem is null) as canceladas,
                count(*) filter (where s.chamada >= :hoje3) as chamadas,
                count(*) filter (where s.chamada >= :hoje4 and ' . $minutos('s.chamada', 's.emissao') . ' <= case s.fila
                    when \'preferencial\' then cast(:mp as integer) when \'rapido\' then cast(:mr as integer)
                    when \'normal\' then cast(:mn as integer) else cast(:mt as integer) end
                ) as dentrodameta,
                percentile_cont(0.5) within group (order by ' . $minutos('s.chamada', 's.emissao') . ')
                    filter (where s.chamada >= :hoje5) as espera,
                percentile_cont(0.5) within group (order by ' . $minutos('coalesce(s.pronto, s.atendida)', 's.chamada') . ')
                    filter (where coalesce(s.pronto, s.atendida) >= :hoje6 and s.cancelada is null
                        and s.codatendimentosenhaorigem is null) as atendimento,
                percentile_cont(0.5) within group (order by ' . $minutos('s.atendida', 's.pronto') . ')
                    filter (where s.atendida >= :hoje7 and s.pronto is not null
                        and s.codatendimentosenhaorigem is null) as retirada
            from tblatendimentosenha s
            where s.codsetor = :codsetor
            and (s.emissao >= :hoje8 or s.chamada >= :hoje9 or s.pronto >= :hoje10
                or coalesce(s.atendida, s.cancelada) >= :hoje11)
        ', array_merge(
            ['codsetor' => $codsetor],
            array_fill_keys(array_map(fn($i) => "hoje{$i}", range(1, 11)), Carbon::today()),
            [
                'mp' => $metas[AtendimentoSenha::FILA_PREFERENCIAL],
                'mr' => $metas[AtendimentoSenha::FILA_RAPIDO],
                'mn' => $metas[AtendimentoSenha::FILA_NORMAL],
                'mt' => $metas[AtendimentoSenha::FILA_RETIRADA],
            ]
        ));

        $arquivos = DB::select('
            select a.papel, a.cor, a.paginascor, a.paginas, a.copias
            from tblatendimentosenha s
            inner join tblatendimentopedido p on p.codatendimentosenha = s.codatendimentosenha
            inner join tblatendimentopedidoarquivo a on a.codatendimentopedido = p.codatendimentopedido
            where s.codsetor = :codsetor
            and s.atendida >= :hoje
            and s.codatendimentosenhaorigem is null
        ', ['codsetor' => $codsetor, 'hoje' => Carbon::today()]);

        $mediana = fn($v) => $v === null ? null : (int) round($v);
        return [
            'emitidas' => (int) $r->emitidas,
            'canceladas' => (int) $r->canceladas,
            'chamadas' => (int) $r->chamadas,
            'dentrodameta' => (int) $r->dentrodameta,
            'espera' => $mediana($r->espera),
            'atendimento' => $mediana($r->atendimento),
            'retirada' => $mediana($r->retirada),
            'impressoes' => AtendimentoPedidoService::impressoesPorTipo($arquivos),
        ];
    }

    /**
     * A tela da fila no PDV, em grupos: Eu atendo (as que o usuário chamou e não ficaram
     * prontas), Outros atendem, a Fila (as que esperam e os pedidos de quem ainda está fora da
     * loja, juntos na ordem do peso), os Prontos (esperando o cliente buscar, de qualquer dia),
     * as Últimas encerradas e os indicadores do dia.
     */
    public static function fila(Pdv $pdv, ?Usuario $usuario): array
    {
        abort_unless($pdv->codsetor, 422, 'O PDV não tem setor no cadastro do dispositivo.');
        $agora = Carbon::now();
        $metas = static::metas();
        $abertas = static::abertas($pdv->codsetor);

        $esperando = array_values(array_filter($abertas, fn($s) => !$s->chamada));
        $esperando = static::ordenar($esperando, $agora);

        $resumo = [];
        foreach (AtendimentoSenha::FILAS as $fila => $descricao) {
            $resumo[$fila] = [
                'fila' => $fila,
                'descricao' => $descricao,
                'meta' => $metas[$fila],
                'quantidade' => 0,
            ];
        }
        foreach ($esperando as $s) {
            $resumo[$s->fila]['quantidade']++;
        }

        $eu = [];
        $outros = [];
        $prontos = [];
        foreach ($abertas as $s) {
            if (!$s->chamada) {
                continue;
            }
            if ($s->pronto) {
                $prontos[] = $s;
            } elseif ($usuario && (int) $s->codusuariochamada === (int) $usuario->codusuario) {
                $eu[] = $s;
            } else {
                $outros[] = $s;
            }
        }
        usort($eu, fn($a, $b) => [$a->chamada, $a->codatendimentosenha] <=> [$b->chamada, $b->codatendimentosenha]);
        usort($outros, fn($a, $b) => [$a->chamada, $a->codatendimentosenha] <=> [$b->chamada, $b->codatendimentosenha]);
        usort($prontos, fn($a, $b) => [$a->pronto, $a->codatendimentosenha] <=> [$b->pronto, $b->codatendimentosenha]);

        // a fila numa lista so' (TASK-333): as senhas e os pedidos de quem ainda esta' fora da
        // loja, pelo peso (espera ÷ meta). O pedido conta a espera do envio e a meta da fila que
        // teria; quem decide a proxima e' a tela, que so' da' o selo a uma senha
        $fila = [];
        foreach ($esperando as $s) {
            $fila[] = ['desde' => $s->desde ?? $s->emissao, 'linha' => static::linha($s)];
        }
        foreach (AtendimentoPedidoService::abertos($pdv->codsetor) as $pedido) {
            $espera = max(0, (int) floor(Carbon::parse($pedido['criacao'])->diffInSeconds($agora)));
            $meta = $metas[$pedido['fila']];
            $fila[] = ['desde' => $pedido['criacao'], 'linha' => [
                'tipo' => 'pedido',
                'fila' => $pedido['fila'],
                'espera' => $espera,
                'meta' => $meta,
                'indice' => round($espera / ($meta * 60), 4),
                'pedido' => $pedido,
            ]];
        }
        usort($fila, fn($a, $b) => [$b['linha']['indice'], $a['desde']] <=> [$a['linha']['indice'], $b['desde']]);
        $fila = array_column($fila, 'linha');

        // o numero do resumo da tela (nao corta a fila: so' conta o dia)
        $atendidas = (int) DB::selectOne('
            select count(*) as quantidade
            from tblatendimentosenha
            where codsetor = :codsetor
            and atendida >= :hoje
            and codatendimentosenhaorigem is null
        ', ['codsetor' => $pdv->codsetor, 'hoje' => Carbon::today()])->quantidade;

        return [
            'codsetor' => $pdv->codsetor,
            'setor' => $pdv->Setor?->setor,
            'agora' => $agora->format('Y-m-d H:i:s'),
            'atendidas' => $atendidas,
            'indicadores' => static::indicadores($pdv->codsetor),
            'filas' => array_values($resumo),
            'eu' => array_map(fn($s) => static::linha($s), $eu),
            'outros' => array_map(fn($s) => static::linha($s), $outros),
            'fila' => $fila,
            'prontos' => array_map(fn($s) => static::linha($s), $prontos),
            'ultimas' => static::ultimas($pdv->codsetor),
        ];
    }

    /** O atendimento no card do negócio do PDV (TASK-324): de qual senha e pedido ele saiu. */
    public static function paraNegocio(AtendimentoSenha $senha): array
    {
        $pedido = $senha->AtendimentoPedido;
        return [
            'codatendimentosenha' => $senha->codatendimentosenha,
            'senha' => $senha->senha,
            'fila' => $senha->fila,
            'descricao' => AtendimentoSenha::FILAS[$senha->fila],
            'situacao' => static::situacao($senha),
            'codatendimentopedido' => $pedido?->codatendimentopedido,
            'nome' => $pedido?->nome,
            'whatsapp' => (bool) $pedido?->indicadorwhatsapp,
        ];
    }

    /** As senhas que geraram o negócio (normalmente uma). */
    public static function doNegocio(?int $codnegocio): array
    {
        if (!$codnegocio) {
            return [];
        }
        return AtendimentoSenha::whereIn(
            'codatendimentosenha',
            AtendimentoSenhaNegocio::where('codnegocio', $codnegocio)->select('codatendimentosenha')
        )
            ->with('AtendimentoPedido')
            ->orderBy('codatendimentosenha')
            ->get()
            ->map(fn($s) => static::paraNegocio($s))
            ->all();
    }

    /** O que a senha devolve a quem emitiu: o totem mostra a senha e o QR. */
    public static function emitida(AtendimentoSenha $senha, ?string $erroImpressao): array
    {
        return [
            'codatendimentosenha' => $senha->codatendimentosenha,
            'senha' => $senha->senha,
            'fila' => $senha->fila,
            'descricao' => AtendimentoSenha::FILAS[$senha->fila],
            'emissao' => $senha->emissao->format('Y-m-d H:i:s'),
            'url' => static::urlPublica($senha),
            'impressao' => $erroImpressao === null,
            'erroimpressao' => $erroImpressao,
        ];
    }

    /** A situação da senha para o cliente. */
    public static function situacao(AtendimentoSenha $senha): string
    {
        if ($senha->cancelada) {
            return 'cancelada';
        }
        if ($senha->atendida) {
            return 'atendida';
        }
        if ($senha->pronto) {
            return 'pronta';
        }
        return $senha->chamada ? 'chamada' : 'aguardando';
    }

    /**
     * A página pública da senha (o QR do papel): a vez dela. Quem está na frente é a posição
     * na ordem do peso de agora; muda quando chega preferencial ou quando o tempo passa. Sem
     * pedido, o cliente manda os arquivos por ela, e o pedido fica nesta senha (TASK-324).
     */
    public static function publico(string $token): array
    {
        $senha = AtendimentoSenha::where('token', $token)->firstOrFail();
        $situacao = static::situacao($senha);
        $frente = null;
        if ($situacao === 'aguardando') {
            $ordem = static::ordenar(static::aguardando($senha->codsetor), Carbon::now());
            foreach ($ordem as $i => $s) {
                if ($s->codatendimentosenha == $senha->codatendimentosenha) {
                    $frente = $i;
                    break;
                }
            }
        }
        $pedido = $senha->AtendimentoPedido;
        // o pedido vazio que o balcao abriu (so' o nome) espera os arquivos do cliente (TASK-330)
        if (AtendimentoPedidoService::pedidoVazio($pedido)) {
            $pedido = null;
        }
        $unidade = SetorService::unidade($senha->codsetor);
        return [
            'senha' => $senha->senha,
            'fila' => $senha->fila,
            'descricao' => AtendimentoSenha::FILAS[$senha->fila],
            'codsetor' => $senha->codsetor,
            'setor' => $senha->Setor?->setor,
            'unidade' => $unidade?->descricao,
            'situacao' => $situacao,
            'frente' => $frente,
            'emissao' => $senha->emissao->format('Y-m-d H:i:s'),
            'chamada' => $senha->chamada?->format('Y-m-d H:i:s'),
            'pronto' => $senha->pronto?->format('Y-m-d H:i:s'),
            'atendida' => $senha->atendida?->format('Y-m-d H:i:s'),
            // a linha do tempo, so' para ler: sem quem fez e sem o numero do negocio (TASK-331)
            'linha' => AtendimentoEventoService::linha($senha, $senha->AtendimentoPedido, true),
            // a retirada: a senha do servico que ela veio buscar
            'origem' => $senha->AtendimentoSenhaOrigem?->senha,
            // quem tem o papel na mao e' o dono da senha: o pedido dela abre pela pagina da senha
            'pedido' => $pedido ? $pedido->token : null,
            // o "Mandar os arquivos": a senha do totem sem pedido, que ainda nao saiu da fila
            'mandararquivos' => !$pedido
                && $senha->fila !== AtendimentoSenha::FILA_RETIRADA
                && in_array($situacao, ['aguardando', 'chamada'], true),
        ];
    }
}
