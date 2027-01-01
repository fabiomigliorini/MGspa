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
use Mg\Dispositivo\DispositivoPerfil;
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
 * um evento na história (TASK-331); o atendimento pode ter mais de um negócio (o cancelado, o
 * duplicado), na tblatendimentonegocio. A senha e o pedido são a mesma linha, o atendimento
 * (TASK-343): o pedido de quem ainda está fora da loja não tem número e não está na fila.
 */
class AtendimentoSenhaService
{
    // chave do pg_advisory_xact_lock da fila de cada setor (o numero da task)
    const TRAVA = 323;

    /** Meta de espera de cada fila, em minutos (nunca menos de 1). */
    public static function metas(): array
    {
        $metas = [];
        foreach (array_keys(Atendimento::FILAS) as $fila) {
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

    /** Só o dispositivo que o Administrador habilitou emite senha (tbldispositivo.totem, no Chrome; tbldispositivo.totempos, no POS). */
    public static function exigirTotem(DispositivoPerfil $pdv): void
    {
        abort_unless(
            $pdv->Dispositivo->tiraSenha(),
            403,
            'Este dispositivo não está habilitado como totem de senhas. Peça ao Administrador.'
        );
        abort_unless($pdv->Dispositivo->codsetor, 422, 'O totem não tem setor no cadastro do dispositivo.');
        // a fila e' do setor: o totem so' abre em setor com fila (tblsetor.indicadorfila)
        abort_unless(
            $pdv->Dispositivo->Setor?->indicadorfila,
            422,
            "O setor {$pdv->Dispositivo->Setor?->setor} não tem fila de senhas. Peça ao Administrador para trocar o setor no cadastro do dispositivo."
        );
    }

    /** O que a tela do totem mostra: o nome do xerox e as filas que ele emite. */
    public static function totem(DispositivoPerfil $pdv): array
    {
        $unidade = SetorService::unidade($pdv->Dispositivo->codsetor);
        return [
            'coddispositivoperfil' => $pdv->coddispositivoperfil,
            'apelido' => $pdv->nome(),
            'setor' => $pdv->Dispositivo->Setor?->setor,
            'unidade' => $unidade?->descricao,
            // desligado, a tela avisa e nao mostra os botoes
            'totem' => $pdv->Dispositivo->tiraSenha(),
            // a tela do Chrome so' abre com a funcao dela; a do POS e' a do MGpos (TASK-400)
            'pwa' => (bool) $pdv->Dispositivo->totem,
            // setor sem fila: a tela tambem avisa e nao mostra os botoes
            'fila' => (bool) $pdv->Dispositivo->Setor?->indicadorfila,
            'impressora' => $pdv->Dispositivo->Impressora?->descricao,
            'filas' => array_map(fn($f) => [
                'fila' => $f,
                'descricao' => Atendimento::FILAS[$f],
            ], Atendimento::FILAS_TOTEM),
        ];
    }

    /**
     * A senha do totem. A de retirada pode já sair ligada ao serviço pronto que o cliente achou
     * pelo final do celular (TASK-331); sem ele, nasce solta e o atendente liga ao chamar.
     */
    public static function emitir(DispositivoPerfil $pdv, string $fila, ?int $codorigem = null): Atendimento
    {
        static::exigirTotem($pdv);
        abort_unless(in_array($fila, Atendimento::FILAS_TOTEM, true), 422, 'Fila inválida!');
        $origem = null;
        if ($codorigem) {
            abort_unless($fila === Atendimento::FILA_RETIRADA, 422, 'Só a senha de retirada busca um serviço.');
            static::travar($pdv->Dispositivo->codsetor);
            $origem = Atendimento::find($codorigem);
            static::exigirOrigem($origem, $pdv->Dispositivo->codsetor, null);
        }
        $atendimento = static::criar($pdv->Dispositivo->codsetor, $fila, $pdv->coddispositivoperfil);
        if ($origem) {
            $atendimento->update(['codatendimentoorigem' => $origem->codatendimento]);
            AtendimentoEventoService::registrar(AtendimentoEvento::RETIRADA, $atendimento, null, $pdv->coddispositivoperfil);
        }
        return $atendimento;
    }

    /**
     * O serviço que a senha de retirada vem buscar: do setor, pronto, ainda não entregue e sem
     * outra retirada esperando por ele.
     */
    protected static function exigirOrigem(?Atendimento $origem, int $codsetor, ?Atendimento $retirada): void
    {
        abort_unless($origem && $origem->codsetor == $codsetor, 422, 'Serviço não encontrado neste setor.');
        abort_if($origem->fila === Atendimento::FILA_RETIRADA, 422, 'Escolha a senha do serviço, não a de retirada.');
        abort_if($origem->cancelada, 422, "A senha {$origem->senha} foi cancelada.");
        abort_if($origem->atendida, 422, "A senha {$origem->senha} já foi entregue.");
        abort_unless($origem->pronto, 422, "A senha {$origem->senha} ainda não está pronta.");
        $outra = Atendimento::where('codatendimentoorigem', $origem->codatendimento)
            ->whereNull('atendida')
            ->whereNull('cancelada')
            ->when($retirada, fn($q) => $q->where('codatendimento', '<>', $retirada->codatendimento))
            ->first();
        abort_if($outra, 422, "A senha {$origem->senha} já está sendo buscada pela {$outra?->senha}.");
    }

    /**
     * O número da senha: entra na fila do setor com a espera contando da emissão. Segue o
     * contador da fila (tblatendimentonumero), que fica na filanumero (a letra da senha), e não
     * reaproveita o que ficou para trás: o adiantado desfeito larga o número dele. A senha que
     * passa para outra fila depois não é numerada de novo: continua com o número do papel
     * (TASK-386). Depois do contador zerado no PDV o número volta, pulando o que ainda está em
     * aberto. Quem chama grava o evento.
     */
    public static function numerar(Atendimento $atendimento, Carbon $emissao): void
    {
        static::travar($atendimento->codsetor);
        // a fila que ainda nao tem contador comeca depois da maior senha dela
        do {
            $numero = (int) DB::selectOne('
                insert into tblatendimentonumero (codsetor, fila, numero)
                values (:codsetor, :fila, (
                    select coalesce(max(numero), 0) + 1
                    from tblatendimento
                    where codsetor = :codsetor2
                    and filanumero = :fila2
                ))
                on conflict (codsetor, fila) do update set numero = tblatendimentonumero.numero + 1
                returning numero
            ', [
                'codsetor' => $atendimento->codsetor,
                'fila' => $atendimento->fila,
                'codsetor2' => $atendimento->codsetor,
                'fila2' => $atendimento->fila,
            ])->numero;
        } while (static::numeroEmUso($atendimento->codsetor, $atendimento->fila, $numero, $atendimento->codatendimento));
        $atendimento->update([
            'numero' => $numero,
            'filanumero' => $atendimento->fila,
            'emissao' => $emissao,
        ]);
    }

    /** O número que outra senha em aberto da fila ainda tem (o contador foi zerado com ela lá). */
    protected static function numeroEmUso(int $codsetor, string $fila, int $numero, ?int $exceto = null): bool
    {
        return Atendimento::where('codsetor', $codsetor)
            ->where('filanumero', $fila)
            ->where('numero', $numero)
            ->whereNull('atendida')
            ->whereNull('cancelada')
            ->when($exceto, fn($q) => $q->where('codatendimento', '<>', $exceto))
            ->exists();
    }

    /**
     * O atendimento encerrado que volta a valer (Reabrir, Desfazer cancelamento) recusa quando o
     * número dele já saiu de novo para outro cliente, depois do contador zerado.
     */
    protected static function exigirNumeroLivre(Atendimento $atendimento): void
    {
        if ($atendimento->numero === null) {
            return;
        }
        abort_if(
            static::numeroEmUso($atendimento->codsetor, $atendimento->filanumero, $atendimento->numero, $atendimento->codatendimento),
            422,
            "A senha {$atendimento->senha} já foi dada a outro cliente depois que o contador foi zerado."
        );
    }

    /**
     * Os contadores das filas do setor do PDV, para o "Zerar contador": a última senha de cada
     * fila (null quando a fila ainda não deu nenhuma ou foi zerada).
     */
    public static function contadores(DispositivoPerfil $pdv): array
    {
        abort_unless($pdv->Dispositivo->codsetor, 422, 'Este dispositivo não atende fila de setor.');
        $numeros = DB::table('tblatendimentonumero')
            ->where('codsetor', $pdv->Dispositivo->codsetor)
            ->pluck('numero', 'fila');
        $ret = [];
        foreach (Atendimento::FILAS as $fila => $descricao) {
            $numero = (int) ($numeros[$fila] ?? 0);
            $ret[] = [
                'fila' => $fila,
                'descricao' => $descricao,
                'ultima' => $numero ? static::rotulo($fila, $numero) : null,
                // a senha que sai depois de zerar: a 001, ou o primeiro número que ninguém na fila tem
                'primeira' => static::rotulo($fila, static::primeiroLivre($pdv->Dispositivo->codsetor, $fila)),
            ];
        }
        return $ret;
    }

    /** O menor número que nenhuma senha em aberto da fila tem: o que sai depois de zerar. */
    protected static function primeiroLivre(int $codsetor, string $fila): int
    {
        return (int) DB::selectOne('
            select min(n) as numero
            from generate_series(1, (
                select count(*) + 1
                from tblatendimento
                where codsetor = :codsetor
                and filanumero = :fila
                and numero is not null
                and atendida is null
                and cancelada is null
            )) n
            where not exists (
                select 1
                from tblatendimento a
                where a.codsetor = :codsetor2
                and a.filanumero = :fila2
                and a.numero = n
                and a.atendida is null
                and a.cancelada is null
            )
        ', ['codsetor' => $codsetor, 'fila' => $fila, 'codsetor2' => $codsetor, 'fila2' => $fila])->numero;
    }

    /**
     * O "Zerar contador" de uma fila do setor do PDV: a próxima senha dela volta para 001. Só o
     * contador: as senhas que esperam ficam como estão, e o número delas é pulado.
     */
    public static function zerar(DispositivoPerfil $pdv, string $fila): void
    {
        abort_unless($pdv->Dispositivo->codsetor, 422, 'Este dispositivo não atende fila de setor.');
        abort_unless(array_key_exists($fila, Atendimento::FILAS), 422, 'Fila inválida!');
        static::travar($pdv->Dispositivo->codsetor);
        DB::statement('
            insert into tblatendimentonumero (codsetor, fila, numero)
            values (:codsetor, :fila, 0)
            on conflict (codsetor, fila) do update set numero = 0
        ', ['codsetor' => $pdv->Dispositivo->codsetor, 'fila' => $fila]);
    }

    /**
     * O atendimento novo que já nasce com a senha, na loja: o do totem (com o PDV), o "Atender
     * sem senha" e a retirada do "Já estou na loja".
     */
    public static function criar(int $codsetor, string $fila, ?int $coddispositivoperfil): Atendimento
    {
        abort_unless(array_key_exists($fila, Atendimento::FILAS), 422, 'Fila inválida!');
        $agora = Carbon::now();
        $atendimento = Atendimento::create([
            'codsetor' => $codsetor,
            'fila' => $fila,
            'coddispositivoperfil' => $coddispositivoperfil,
            'chegada' => $agora,
            // o endereco publico (o QR) ja' sai na resposta do totem
            'token' => (string) Str::uuid(),
        ]);
        static::numerar($atendimento, $agora);
        AtendimentoEventoService::registrar(AtendimentoEvento::SENHA, $atendimento, null, $coddispositivoperfil);
        return $atendimento;
    }

    /**
     * Manda o papel para a térmica do totem pelo MGprint. Fora da transação e sem derrubar a
     * senha: o MGprint não confirma a impressão, então o totem sempre mostra a senha e o QR na
     * tela. Devolve o motivo quando nem chegou a mandar.
     */
    public static function imprimir(Atendimento $atendimento, DispositivoPerfil $pdv): ?string
    {
        // o POS imprime na bobina dele, pelo app (TASK-332)
        if ($pdv->Dispositivo->totempos && !$pdv->Dispositivo->totem) {
            return null;
        }
        $impressora = $pdv->Dispositivo->codimpressora ? Impressora::find($pdv->Dispositivo->codimpressora) : null;
        if (!$impressora) {
            return 'O totem não tem impressora no cadastro do dispositivo.';
        }
        // a senha e' bobina de 80 mm: em etiqueta ou A5 sairia cortada
        if ($impressora->tipo !== Impressora::TIPO_TERMICA) {
            return "A impressora {$impressora->descricao} não é térmica: escolha a térmica do totem.";
        }
        $url = URL::temporarySignedRoute(
            'atendimento.termica',
            now()->addMinutes(10),
            ['codatendimento' => $atendimento->codatendimento]
        );
        try {
            ImpressoraService::publicar($impressora, $url, [], 1);
        } catch (\Throwable $e) {
            return 'Não consegui mandar a senha para a impressora.';
        }
        return null;
    }

    /**
     * O endereço público do atendimento no app loja: o que o QR do papel abre e o link que o
     * cliente guarda no celular.
     */
    public static function urlPublica(Atendimento $atendimento): string
    {
        return rtrim((string) config('mg.apps.loja'), '/') . '/copias/atendimento/' . $atendimento->token;
    }

    /** O QR do endereço público, em SVG (o Dompdf desenha; o servidor não tem Imagick). */
    public static function qrSvg(string $texto, int $tamanho = 180): string
    {
        $renderer = new ImageRenderer(new RendererStyle($tamanho, 1), new SvgImageBackEnd());
        return (new Writer($renderer))->writeString($texto);
    }

    /** O papel da senha: bobina de 80 mm. */
    public static function pdf(Atendimento $atendimento): string
    {
        $atendimento->loadMissing('Setor');
        $qr = 'data:image/svg+xml;base64,' . base64_encode(static::qrSvg(static::urlPublica($atendimento)));
        $html = view('atendimento.senha-termica', [
            'senha' => $atendimento,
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

    /** A senha impressa (N005) a partir da fila do contador (a filanumero) e do número. */
    public static function rotulo(string $fila, int $numero): string
    {
        return (Atendimento::PREFIXOS[$fila] ?? '?') . str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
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
            return [$a->desde ?? $a->emissao, $a->codatendimento] <=> [$b->desde ?? $b->emissao, $b->codatendimento];
        });
        return $senhas;
    }

    /** As senhas do setor que esperam ser chamadas, de qualquer dia. */
    protected static function aguardando(int $codsetor): array
    {
        return DB::select('
            select a.codatendimento, a.fila, a.numero, a.emissao, coalesce(a.retorno, a.emissao) as desde
            from tblatendimento a
            where a.codsetor = :codsetor
            and a.numero is not null
            and a.chamada is null
            and a.atendida is null
            and a.cancelada is null
        ', ['codsetor' => $codsetor]);
    }

    // ------------------------------------------------------------------
    // O atendente (o PDV do setor, logado)
    // ------------------------------------------------------------------

    /** O atendimento é do setor do PDV e não foi cancelado. */
    protected static function exigirDoSetor(Atendimento $atendimento, DispositivoPerfil $pdv): void
    {
        abort_unless($atendimento->codsetor == $pdv->Dispositivo->codsetor, 403, 'Este atendimento é de outro setor.');
        abort_if($atendimento->cancelada, 422, static::nome($atendimento) . ' foi ' . static::concorda($atendimento, 'cancelado') . '.');
    }

    /** Trava a fila do setor e relê o atendimento: dois atendentes tocando nele ao mesmo tempo. */
    protected static function relida(Atendimento $atendimento, DispositivoPerfil $pdv): Atendimento
    {
        static::travar($atendimento->codsetor);
        $atendimento->refresh();
        static::exigirDoSetor($atendimento, $pdv);
        return $atendimento;
    }

    /** O atendimento nas mensagens: a senha, ou o código do pedido de quem está fora da loja. */
    public static function nome(Atendimento $atendimento): string
    {
        return $atendimento->senha
            ? "A senha {$atendimento->senha}"
            : 'O atendimento #' . str_pad((string) $atendimento->codatendimento, 8, '0', STR_PAD_LEFT);
    }

    /** O particípio que concorda com o nome: a senha "cancelada", o atendimento "cancelado". */
    public static function concorda(Atendimento $atendimento, string $masculino): string
    {
        return $atendimento->senha ? mb_substr($masculino, 0, -1) . 'a' : $masculino;
    }

    protected static function quemChamou(Atendimento $atendimento): string
    {
        return $atendimento->UsuarioChamada?->usuario ?? 'outro atendente';
    }

    /** O pedido adiantado: o atendente pegou e o cliente ainda não chegou na loja. */
    public static function adiantado(Atendimento $atendimento): bool
    {
        return !$atendimento->chegada && !$atendimento->indicadorwhatsapp;
    }

    /** O atendente tocou na senha da fila: chama aquela. */
    public static function chamar(Atendimento $atendimento, DispositivoPerfil $pdv, ?Usuario $usuario): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->numero, 422, 'O cliente ainda não chegou na loja: adiante o pedido.');
        abort_if($atendimento->atendida, 422, "A senha {$atendimento->senha} já foi entregue.");
        abort_if(
            $atendimento->chamada,
            422,
            "A senha {$atendimento->senha} acabou de ser chamada por " . static::quemChamou($atendimento) . '.'
        );
        $atendimento->update([
            'chamada' => Carbon::now(),
            'codusuariochamada' => $usuario?->codusuario,
            'coddispositivoperfilchamada' => $pdv->coddispositivoperfil,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::CHAMADA, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /** O "Não veio": a senha chamada volta para a fila, na mesma fila, com a espera de agora. */
    public static function devolver(Atendimento $atendimento, DispositivoPerfil $pdv): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->chamada, 422, "A senha {$atendimento->senha} não está chamada.");
        abort_if($atendimento->atendida, 422, "A senha {$atendimento->senha} já foi entregue.");
        abort_if($atendimento->pronto, 422, "A senha {$atendimento->senha} já está pronta.");
        // o pedido adiantado: o cliente nem foi chamado, nao tem como nao ter vindo
        abort_if(
            static::adiantado($atendimento),
            422,
            'O cliente deste pedido ainda não chegou: marque Pronto quando terminar.'
        );
        $atendimento->update([
            'chamada' => null,
            'codusuariochamada' => null,
            'coddispositivoperfilchamada' => null,
            'retorno' => Carbon::now(),
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::NAO_VEIO, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /**
     * O "Devolver à fila": desfaz a chamada e a senha volta para o mesmo lugar, com a espera de
     * antes (chamou errado, ou vai atender depois). O "Não veio" é outro: a espera conta de agora.
     * No pedido adiantado, desfaz o Adiantar: o pedido volta para fora da loja, sem a senha.
     */
    public static function desfazerChamada(Atendimento $atendimento, DispositivoPerfil $pdv): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->chamada, 422, "A senha {$atendimento->senha} não está chamada.");
        abort_if($atendimento->atendida, 422, "A senha {$atendimento->senha} já foi entregue.");
        abort_if($atendimento->pronto, 422, "A senha {$atendimento->senha} já está pronta.");
        // o pedido adiantado: sem o cliente na loja, a senha nao tem lugar na fila. Desfaz o
        // Adiantar: o pedido volta para fora da loja, sem numero (o proximo Adiantar tira outro).
        // Com negocio gerado, recusa.
        if (static::adiantado($atendimento)) {
            $ativo = static::negocioAtivo($atendimento->codatendimento);
            abort_if(
                $ativo,
                422,
                "A senha {$atendimento->senha} já gerou o negócio " . static::numeroNegocio($ativo) . ': cancele o negócio antes.'
            );
            $atendimento->update([
                'numero' => null,
                'filanumero' => null,
                'emissao' => null,
                'retorno' => null,
                'chamada' => null,
                'codusuariochamada' => null,
                'coddispositivoperfilchamada' => null,
            ]);
            AtendimentoEventoService::registrar(AtendimentoEvento::DEVOLVIDA, $atendimento, null, $pdv->coddispositivoperfil);
            return $atendimento;
        }
        $atendimento->update([
            'chamada' => null,
            'codusuariochamada' => null,
            'coddispositivoperfilchamada' => null,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::DEVOLVIDA, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /** O botão "Assumir": o atendimento do colega passa para quem tocou. */
    public static function assumir(Atendimento $atendimento, DispositivoPerfil $pdv, ?Usuario $usuario): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->chamada, 422, "A senha {$atendimento->senha} não está chamada.");
        abort_if($atendimento->atendida, 422, "A senha {$atendimento->senha} já foi entregue.");
        $atendimento->update([
            'codusuariochamada' => $usuario?->codusuario,
            'coddispositivoperfilchamada' => $pdv->coddispositivoperfil,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::ASSUMIDA, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /** O botão "Pronto": o serviço está feito e espera o cliente buscar (grupo Prontos). */
    public static function aprontar(Atendimento $atendimento, DispositivoPerfil $pdv, ?Usuario $usuario): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->chamada, 422, "A senha {$atendimento->senha} não está chamada.");
        abort_if($atendimento->atendida, 422, "A senha {$atendimento->senha} já foi entregue.");
        abort_if($atendimento->pronto, 422, "A senha {$atendimento->senha} já está pronta.");
        abort_if(
            $atendimento->fila === Atendimento::FILA_RETIRADA,
            422,
            'A senha de retirada não fica pronta: dê Entregue quando entregar.'
        );
        $atendimento->update([
            'pronto' => Carbon::now(),
            'codusuariopronto' => $usuario?->codusuario,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::PRONTO, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /**
     * O "Desfazer pronto": o Pronto que foi clicado errado (ou o serviço que precisa refazer). A
     * senha volta para o "Eu atendo" de quem desfez. Com o cliente já na loja pela senha de
     * retirada, recusa: a retirada se cancela antes.
     */
    public static function desfazerPronto(Atendimento $atendimento, DispositivoPerfil $pdv, ?Usuario $usuario): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->pronto, 422, "A senha {$atendimento->senha} não está pronta.");
        abort_if($atendimento->atendida, 422, "A senha {$atendimento->senha} já foi entregue.");
        $retirada = Atendimento::where('codatendimentoorigem', $atendimento->codatendimento)
            ->whereNull('atendida')
            ->whereNull('cancelada')
            ->first();
        abort_if(
            $retirada,
            422,
            "O cliente já pegou a senha de retirada {$retirada?->senha}: cancele a retirada antes."
        );
        $atendimento->update([
            'pronto' => null,
            'codusuariopronto' => null,
            'codusuariochamada' => $usuario?->codusuario,
            'coddispositivoperfilchamada' => $pdv->coddispositivoperfil,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::PRONTO_DESFEITO, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /**
     * O "Entregue" (a coluna atendida). A senha de retirada entrega também o serviço pronto que
     * ela veio buscar; o pronto entregue direto no balcão encerra a retirada que o cliente tirou.
     */
    public static function atender(Atendimento $atendimento, DispositivoPerfil $pdv, ?Usuario $usuario): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->chamada, 422, 'A senha ainda não foi chamada.');
        abort_if($atendimento->atendida, 422, "A senha {$atendimento->senha} já foi entregue.");
        // a cobranca: o atendimento so' encerra com o negocio fechado. A senha de retirada nao
        // tem negocio; a que encerra junto o servico pronto exige o negocio dele.
        if ($atendimento->fila !== Atendimento::FILA_RETIRADA) {
            static::exigirCobrada($atendimento);
        } elseif ($atendimento->codatendimentoorigem) {
            $origem = Atendimento::find($atendimento->codatendimentoorigem);
            if ($origem && !$origem->atendida && !$origem->cancelada) {
                static::exigirCobrada($origem);
            }
        }
        $agora = Carbon::now();
        $dados = [
            'atendida' => $agora,
            'codusuarioatendida' => $usuario?->codusuario,
        ];
        $atendimento->update($dados);
        AtendimentoEventoService::registrar(AtendimentoEvento::ENTREGUE, $atendimento, null, $pdv->coddispositivoperfil);
        $ligadas = [];
        if ($atendimento->codatendimentoorigem) {
            $ligadas[] = $atendimento->codatendimentoorigem;
        }
        foreach (Atendimento::where('codatendimentoorigem', $atendimento->codatendimento)->pluck('codatendimento') as $cod) {
            $ligadas[] = $cod;
        }
        foreach ($ligadas as $cod) {
            $outra = Atendimento::find($cod);
            if ($outra && !$outra->atendida && !$outra->cancelada) {
                // a retirada que ninguem chamou: o pronto foi entregue direto no balcao
                $outra->update($dados + ['chamada' => $outra->chamada ?? $agora]);
                AtendimentoEventoService::registrar(AtendimentoEvento::ENTREGUE, $outra, null, $pdv->coddispositivoperfil);
            }
        }
        return $atendimento;
    }

    /**
     * O atendimento cobrado: pelo menos um negócio fechado e nenhum aberto (o cancelado não
     * conta).
     */
    protected static function exigirCobrada(Atendimento $atendimento): void
    {
        $negocios = static::negocios($atendimento->codatendimento);
        foreach ($negocios as $n) {
            abort_if(
                $n['situacao'] === 'aberto',
                422,
                'Feche ou cancele o negócio ' . static::numeroNegocio($n['codnegocio'])
                    . " da senha {$atendimento->senha} antes de entregar."
            );
        }
        foreach ($negocios as $n) {
            if ($n['situacao'] === 'fechado') {
                return;
            }
        }
        abort(422, "Gere o negócio da senha {$atendimento->senha} e feche antes de entregar.");
    }

    /** O negócio como o atendente fala: #00012345. */
    public static function numeroNegocio(?int $codnegocio): string
    {
        return '#' . str_pad((string) $codnegocio, 8, '0', STR_PAD_LEFT);
    }

    /**
     * Os negócios do atendimento, do mais antigo ao mais novo, com a situação de cada um: aberto,
     * fechado ou cancelado (TASK-331).
     */
    public static function negocios(int $codatendimento): array
    {
        $linhas = DB::select('
            select n.codnegocio, n.codnegociostatus
            from tblatendimentonegocio an
            inner join tblnegocio n on n.codnegocio = an.codnegocio
            where an.codatendimento = :codatendimento
            order by an.criacao, an.codatendimentonegocio
        ', ['codatendimento' => $codatendimento]);
        return array_map(fn($n) => [
            'codnegocio' => (int) $n->codnegocio,
            'situacao' => AtendimentoEventoService::situacaoNegocio((int) $n->codnegociostatus),
        ], $linhas);
    }

    /** O negócio que ainda vale (aberto ou fechado), o mais novo; null quando não tem. */
    public static function negocioAtivo(int $codatendimento): ?int
    {
        $ativo = null;
        foreach (static::negocios($codatendimento) as $n) {
            if ($n['situacao'] !== 'cancelado') {
                $ativo = $n['codnegocio'];
            }
        }
        return $ativo;
    }

    /** O "Reabrir": a entregue volta para "Eu atendo" de quem reabriu. */
    public static function reabrir(Atendimento $atendimento, DispositivoPerfil $pdv, ?Usuario $usuario): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->atendida, 422, "A senha {$atendimento->senha} não foi entregue.");
        static::exigirNumeroLivre($atendimento);
        $atendimento->update([
            'atendida' => null,
            'codusuarioatendida' => null,
            'pronto' => null,
            'codusuariopronto' => null,
            'codusuariochamada' => $usuario?->codusuario,
            'coddispositivoperfilchamada' => $pdv->coddispositivoperfil,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::REABERTA, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /**
     * O "Cancelar": o atendente (o PDV do setor confere antes) ou o cliente, pela página dele (sem
     * usuário). A senha sai da fila; o entregue não cancela.
     */
    public static function cancelar(Atendimento $atendimento, ?Usuario $usuario, ?int $coddispositivoperfil = null): Atendimento
    {
        static::travar($atendimento->codsetor);
        $atendimento->refresh();
        abort_if($atendimento->cancelada, 422, static::nome($atendimento) . ' já foi ' . static::concorda($atendimento, 'cancelado') . '.');
        abort_if($atendimento->atendida, 422, static::nome($atendimento) . ' já foi entregue.');
        $atendimento->update([
            'cancelada' => Carbon::now(),
            'codusuariocancelada' => $usuario?->codusuario,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::CANCELADA, $atendimento, null, $coddispositivoperfil);
        return $atendimento;
    }

    /** O "Desfazer cancelamento" da listagem: o atendimento volta para onde estava. */
    public static function descancelar(Atendimento $atendimento, DispositivoPerfil $pdv): Atendimento
    {
        static::travar($atendimento->codsetor);
        $atendimento->refresh();
        abort_unless($atendimento->codsetor == $pdv->Dispositivo->codsetor, 403, 'Este atendimento é de outro setor.');
        abort_unless($atendimento->cancelada, 422, static::nome($atendimento) . ' não está ' . static::concorda($atendimento, 'cancelado') . '.');
        static::exigirNumeroLivre($atendimento);
        $atendimento->update(['cancelada' => null, 'codusuariocancelada' => null]);
        AtendimentoEventoService::registrar(AtendimentoEvento::DESCANCELADA, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /**
     * O "Gerar negócio": amarra ao atendimento o negócio que o PDV acabou de abrir para ele. O
     * atendimento que já tem negócio valendo (aberto ou fechado) não gera outro; o cancelado
     * libera. O negócio duplicado de um que já é do atendimento (codnegocioorigem) entra junto,
     * mesmo com o outro valendo (TASK-331).
     */
    public static function ligarNegocio(
        Atendimento $atendimento,
        DispositivoPerfil $pdv,
        int $codnegocio,
        ?int $codnegocioorigem = null
    ): Atendimento {
        // a trava do setor e o atendimento relido: dois PDVs gerando o negocio do mesmo
        static::relida($atendimento, $pdv);
        abort_unless($atendimento->chamada, 422, 'A senha ainda não foi chamada.');
        abort_if(
            $atendimento->fila === Atendimento::FILA_RETIRADA,
            422,
            'A senha de retirada não tem negócio: gere no serviço pronto que ela veio buscar.'
        );
        $negocio = Negocio::findOrFail($codnegocio);
        abort_unless($negocio->coddispositivoperfil == $pdv->coddispositivoperfil, 422, 'O negócio não é deste perfil.');
        $ligado = AtendimentoNegocio::where('codatendimento', $atendimento->codatendimento)
            ->where('codnegocio', $codnegocio)
            ->exists();
        if ($ligado) {
            return $atendimento;
        }
        if ($codnegocioorigem) {
            abort_unless(
                AtendimentoNegocio::where('codatendimento', $atendimento->codatendimento)
                    ->where('codnegocio', $codnegocioorigem)
                    ->exists(),
                422,
                'O negócio duplicado não é da senha ' . $atendimento->senha . '.'
            );
        } else {
            $ativo = static::negocioAtivo($atendimento->codatendimento);
            abort_if(
                $ativo,
                422,
                "A senha {$atendimento->senha} já gerou o negócio " . static::numeroNegocio($ativo) . '.'
            );
        }
        // o PDV reaproveita o negocio vazio (o de um atendimento cujo cliente desistiu): o negocio
        // gerado e' de um atendimento so', o ultimo que o gerou
        if (!$codnegocioorigem) {
            DB::delete('
                delete from tblatendimentonegocio an
                using tblatendimento a
                where a.codatendimento = an.codatendimento
                and an.codnegocio = :codnegocio
                and a.codsetor = :codsetor
            ', ['codnegocio' => $codnegocio, 'codsetor' => $atendimento->codsetor]);
        }
        AtendimentoNegocio::create([
            'codatendimento' => $atendimento->codatendimento,
            'codnegocio' => $codnegocio,
        ]);
        AtendimentoEventoService::registrar(AtendimentoEvento::NEGOCIO_GERADO, $atendimento, $codnegocio, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /**
     * O "Veio buscar" da senha de retirada que nasceu solta (ou ligada ao serviço errado): o
     * atendente escolhe o serviço pronto do setor que o cliente veio buscar (TASK-331).
     */
    public static function ligarOrigem(Atendimento $atendimento, DispositivoPerfil $pdv, int $codorigem): Atendimento
    {
        static::relida($atendimento, $pdv);
        abort_unless(
            $atendimento->fila === Atendimento::FILA_RETIRADA,
            422,
            'Só a senha de retirada busca um serviço pronto.'
        );
        abort_if($atendimento->atendida, 422, "A senha {$atendimento->senha} já foi entregue.");
        if ($atendimento->codatendimentoorigem == $codorigem) {
            return $atendimento;
        }
        static::exigirOrigem(Atendimento::find($codorigem), $atendimento->codsetor, $atendimento);
        $atendimento->update(['codatendimentoorigem' => $codorigem]);
        AtendimentoEventoService::registrar(AtendimentoEvento::RETIRADA, $atendimento, null, $pdv->coddispositivoperfil);
        return $atendimento;
    }

    /**
     * O "Vim buscar" do totem: os serviços prontos do setor cujo celular termina nos dígitos que
     * o cliente digitou, com o nome abreviado e o valor para ele escolher o dele. O que já tem
     * retirada esperando não aparece.
     */
    public static function prontosPeloCelular(DispositivoPerfil $pdv, string $final): array
    {
        static::exigirTotem($pdv);
        $final = preg_replace('/\D/', '', $final);
        abort_unless(strlen($final) === 4, 422, 'Digite os 4 últimos números do celular.');
        $linhas = DB::select('
            select a.codatendimento, a.nome, a.valor, a.indicadorwhatsapp
            from tblatendimento a
            where a.codsetor = :codsetor
            and a.pronto is not null
            and a.atendida is null
            and a.cancelada is null
            and a.celular like :final
            and not exists (
                select 1 from tblatendimento r
                where r.codatendimentoorigem = a.codatendimento
                and r.atendida is null
                and r.cancelada is null
            )
            order by a.pronto
            limit 10
        ', ['codsetor' => $pdv->Dispositivo->codsetor, 'final' => '%' . $final]);
        return array_map(fn($l) => [
            'codatendimento' => (int) $l->codatendimento,
            'nome' => static::nomeAbreviado($l->nome),
            // o do WhatsApp nao tem valor: os arquivos foram por la'
            'valor' => $l->indicadorwhatsapp || $l->valor === null ? null : (float) $l->valor,
            'whatsapp' => (bool) $l->indicadorwhatsapp,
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
     * Os atendimentos em aberto do setor (de qualquer dia): os que têm senha e, com $fora, os
     * pedidos de quem ainda está fora da loja. Cada um com o pedido (o cliente, os arquivos): o
     * dele ou, na de retirada, o do serviço pronto que ela vem buscar.
     */
    protected static function abertas(int $codsetor, bool $fora = false): array
    {
        // a cobranca de cada atendimento (TASK-331): o negocio que vale (o mais novo aberto ou
        // fechado), o aberto que falta fechar e se tem algum fechado. O cancelado nao conta.
        $cobranca = fn($tabela) => '
            left join lateral (
                select
                    max(n.codnegocio) filter (where n.codnegociostatus <> ' . NegocioStatus::CANCELADO . ') as codnegocio,
                    min(n.codnegocio) filter (where n.codnegociostatus = ' . NegocioStatus::ABERTO . ') as codnegocioaberto,
                    coalesce(bool_or(n.codnegociostatus = ' . NegocioStatus::FECHADO . '), false) as temfechado
                from tblatendimentonegocio an
                inner join tblnegocio n on n.codnegocio = an.codnegocio
                where an.codatendimento = ' . $tabela . '.codatendimento
            )';
        $linhas = DB::select('
            select
                a.codatendimento, a.fila, a.filanumero, a.numero, a.emissao,
                coalesce(a.retorno, a.emissao) as desde,
                a.retorno, a.chamada, a.pronto, a.codatendimentoorigem, a.criacao,
                na.codnegocio, na.codnegocioaberto,
                na.temfechado and na.codnegocioaberto is null as negociofechado,
                a.codusuariochamada, uc.usuario as usuariochamada, ' . DispositivoPerfil::SQL_NOME . ' as pdvchamada,
                up.usuario as usuariopronto, o.filanumero as origemfilanumero, o.numero as origemnumero,
                nao.codnegocio as codnegocioorigem, nao.codnegocioaberto as codnegocioabertoorigem,
                nao.temfechado and nao.codnegocioaberto is null as negociofechadoorigem
            from tblatendimento a
            left join tblusuario uc on uc.codusuario = a.codusuariochamada
            ' . DispositivoPerfil::sqlJoin('a.coddispositivoperfilchamada') . '
            left join tblusuario up on up.codusuario = a.codusuariopronto
            left join tblatendimento o on o.codatendimento = a.codatendimentoorigem
            ' . $cobranca('a') . ' na on true
            ' . $cobranca('o') . ' nao on true
            where a.codsetor = :codsetor
            and a.atendida is null
            and a.cancelada is null
            and (a.numero is not null' . ($fora ? ' or true' : '') . ')
        ', ['codsetor' => $codsetor]);

        // o pedido: o do proprio atendimento ou, na retirada, o do servico que ela vem buscar
        $codigos = [];
        foreach ($linhas as $l) {
            if ($l->fila !== Atendimento::FILA_RETIRADA) {
                $codigos[] = (int) $l->codatendimento;
            } elseif ($l->codatendimentoorigem) {
                $codigos[] = (int) $l->codatendimentoorigem;
            }
        }
        $pedidos = [];
        if (!empty($codigos)) {
            $codigos = array_values(array_unique($codigos));
            $lista = Atendimento::whereIn('codatendimento', $codigos)->with('AtendimentoArquivoS')->get();
            $pelocelular = AtendimentoPedidoService::pelocelular($codigos);
            foreach ($lista as $atendimento) {
                $pedidos[$atendimento->codatendimento] = AtendimentoPedidoService::paraAtendente(
                    $atendimento,
                    in_array($atendimento->codatendimento, $pelocelular, true)
                );
            }
        }
        // a retirada que o cliente ja' tirou para buscar o pronto
        $retiradas = [];
        foreach ($linhas as $l) {
            if ($l->codatendimentoorigem) {
                $retiradas[(int) $l->codatendimentoorigem] = static::rotulo($l->filanumero, (int) $l->numero);
            }
        }
        foreach ($linhas as $l) {
            $cod = $l->fila === Atendimento::FILA_RETIRADA ? $l->codatendimentoorigem : $l->codatendimento;
            $l->pedido = $cod ? ($pedidos[(int) $cod] ?? null) : null;
            $l->retirada = $retiradas[(int) $l->codatendimento] ?? null;
        }
        return $linhas;
    }

    /** Um atendimento na tela da fila. O pedido de quem está fora da loja não tem senha. */
    protected static function linha(object $s): array
    {
        $data = fn($v) => $v ? Carbon::parse($v)->format('Y-m-d H:i:s') : null;
        return [
            'codatendimento' => (int) $s->codatendimento,
            'senha' => $s->numero !== null ? static::rotulo($s->filanumero, (int) $s->numero) : null,
            'fila' => $s->fila,
            'descricao' => Atendimento::FILAS[$s->fila],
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
            'origem' => $s->codatendimentoorigem ? static::rotulo($s->origemfilanumero, (int) $s->origemnumero) : null,
            'codatendimentoorigem' => $s->codatendimentoorigem ? (int) $s->codatendimentoorigem : null,
            // o pronto cujo cliente ja' tirou a senha de retirada
            'retirada' => $s->retirada,
            'pedido' => $s->pedido,
        ];
    }

    /**
     * As Últimas da tela da fila: os cinco atendimentos que o setor encerrou por último (entregues
     * ou cancelados, inclusive o pedido cancelado antes de o cliente chegar), com o Reabrir e o
     * Desfazer cancelamento a um clique.
     */
    protected static function ultimas(int $codsetor): array
    {
        $linhas = DB::select('
            select
                a.codatendimento, a.fila, a.filanumero, a.numero, d.codatendimento as codpedido, d.nome,
                d.celular, d.indicadorwhatsapp, coalesce(a.cancelada, a.atendida) as fim,
                a.cancelada is not null as cancelado
            from tblatendimento a
            -- a retirada mostra o cliente do servico pronto que ela veio buscar
            left join tblatendimento d on d.codatendimento = coalesce(a.codatendimentoorigem, a.codatendimento)
            where a.codsetor = :codsetor
            and (a.atendida is not null or a.cancelada is not null)
            order by coalesce(a.cancelada, a.atendida) desc, a.codatendimento desc
            limit 5
        ', ['codsetor' => $codsetor]);

        // as paginas de cada atendimento, em P&B, coloridas e outros papeis (TASK-333)
        $codigos = array_values(array_filter(array_column($linhas, 'codpedido')));
        $arquivos = empty($codigos) ? collect() : AtendimentoArquivo::whereIn('codatendimento', $codigos)
            ->get()
            ->groupBy('codatendimento');

        $data = fn($v) => Carbon::parse($v)->format('Y-m-d H:i:s');
        return array_map(fn($l) => [
            'codatendimento' => (int) $l->codatendimento,
            'senha' => $l->numero !== null ? static::rotulo($l->filanumero, (int) $l->numero) : null,
            'fila' => $l->fila,
            'nome' => $l->nome,
            'celular' => $l->celular,
            'impressoes' => $l->codpedido
                ? AtendimentoPedidoService::impressoesPorTipo($arquivos->get($l->codpedido, []))
                : null,
            'whatsapp' => (bool) $l->indicadorwhatsapp,
            'situacao' => $l->cancelado ? 'cancelado' : 'atendido',
            'fim' => $data($l->fim),
        ], $linhas);
    }

    /**
     * Os números do dia na tela da fila (TASK-333). Os tempos são a mediana, em minutos (o pronto
     * marcado em lote puxa a média): espera da emissão à chamada, de todas as senhas chamadas
     * hoje, e quantas ficaram dentro da meta da fila; atendimento da chamada ao pronto (ou à
     * entrega, sem pronto); retirada do pronto à entrega. A senha de retirada só entra na espera:
     * as contagens, o atendimento e a retirada são do serviço (como o Entregues hoje). O pedido
     * cancelado antes de o cliente chegar não tem senha e não conta. As páginas são as dos
     * atendimentos entregues hoje, página × cópias.
     */
    protected static function indicadores(int $codsetor): array
    {
        $metas = static::metas();
        $minutos = fn($fim, $inicio) => "extract(epoch from ({$fim} - {$inicio})) / 60";
        $r = DB::selectOne('
            select
                count(*) filter (where a.emissao >= :hoje1 and a.codatendimentoorigem is null) as emitidas,
                count(*) filter (where a.cancelada >= :hoje2 and a.codatendimentoorigem is null
                    and a.numero is not null) as canceladas,
                count(*) filter (where a.chamada >= :hoje3) as chamadas,
                count(*) filter (where a.chamada >= :hoje4 and ' . $minutos('a.chamada', 'a.emissao') . ' <= case a.fila
                    when \'preferencial\' then cast(:mp as integer) when \'rapido\' then cast(:mr as integer)
                    when \'normal\' then cast(:mn as integer) else cast(:mt as integer) end
                ) as dentrodameta,
                percentile_cont(0.5) within group (order by ' . $minutos('a.chamada', 'a.emissao') . ')
                    filter (where a.chamada >= :hoje5) as espera,
                percentile_cont(0.5) within group (order by ' . $minutos('coalesce(a.pronto, a.atendida)', 'a.chamada') . ')
                    filter (where coalesce(a.pronto, a.atendida) >= :hoje6 and a.cancelada is null
                        and a.codatendimentoorigem is null) as atendimento,
                percentile_cont(0.5) within group (order by ' . $minutos('a.atendida', 'a.pronto') . ')
                    filter (where a.atendida >= :hoje7 and a.pronto is not null
                        and a.codatendimentoorigem is null) as retirada
            from tblatendimento a
            where a.codsetor = :codsetor
            and (a.emissao >= :hoje8 or a.chamada >= :hoje9 or a.pronto >= :hoje10
                or coalesce(a.atendida, a.cancelada) >= :hoje11)
        ', array_merge(
            ['codsetor' => $codsetor],
            array_fill_keys(array_map(fn($i) => "hoje{$i}", range(1, 11)), Carbon::today()),
            [
                'mp' => $metas[Atendimento::FILA_PREFERENCIAL],
                'mr' => $metas[Atendimento::FILA_RAPIDO],
                'mn' => $metas[Atendimento::FILA_NORMAL],
                'mt' => $metas[Atendimento::FILA_RETIRADA],
            ]
        ));

        $arquivos = DB::select('
            select x.papel, x.cor, x.paginascor, x.paginas, x.copias
            from tblatendimento a
            inner join tblatendimentoarquivo x on x.codatendimento = a.codatendimento
            where a.codsetor = :codsetor
            and a.atendida >= :hoje
            and a.codatendimentoorigem is null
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
    public static function fila(DispositivoPerfil $pdv, ?Usuario $usuario): array
    {
        abort_unless($pdv->Dispositivo->codsetor, 422, 'O dispositivo não tem setor no cadastro do dispositivo.');
        $agora = Carbon::now();
        $metas = static::metas();
        $abertas = static::abertas($pdv->Dispositivo->codsetor, true);

        $comSenha = array_values(array_filter($abertas, fn($s) => $s->numero !== null));
        $fora = array_values(array_filter($abertas, fn($s) => $s->numero === null));
        $esperando = array_values(array_filter($comSenha, fn($s) => !$s->chamada));
        $esperando = static::ordenar($esperando, $agora);

        $resumo = [];
        foreach (Atendimento::FILAS as $fila => $descricao) {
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
        foreach ($comSenha as $s) {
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
        usort($eu, fn($a, $b) => [$a->chamada, $a->codatendimento] <=> [$b->chamada, $b->codatendimento]);
        usort($outros, fn($a, $b) => [$a->chamada, $a->codatendimento] <=> [$b->chamada, $b->codatendimento]);
        usort($prontos, fn($a, $b) => [$a->pronto, $a->codatendimento] <=> [$b->pronto, $b->codatendimento]);

        // a fila numa lista so' (TASK-333): as senhas e os pedidos de quem ainda esta' fora da
        // loja, pelo peso (espera ÷ meta). O pedido conta a espera do envio e a meta da fila
        // gravada nele; quem decide a proxima e' a tela, que so' da' o selo a uma senha
        foreach ($fora as $s) {
            $s->espera = max(0, (int) floor(Carbon::parse($s->criacao)->diffInSeconds($agora)));
            $s->meta = $metas[$s->fila];
            $s->indice = round($s->espera / ($s->meta * 60), 4);
        }
        $fila = [];
        foreach ($esperando as $s) {
            $fila[] = ['desde' => $s->desde ?? $s->emissao, 'linha' => static::linha($s)];
        }
        foreach ($fora as $s) {
            $fila[] = ['desde' => $s->criacao, 'linha' => static::linha($s)];
        }
        usort($fila, fn($a, $b) => [$b['linha']['indice'], $a['desde']] <=> [$a['linha']['indice'], $b['desde']]);
        $fila = array_column($fila, 'linha');

        // o numero do resumo da tela (nao corta a fila: so' conta o dia)
        $atendidas = (int) DB::selectOne('
            select count(*) as quantidade
            from tblatendimento
            where codsetor = :codsetor
            and atendida >= :hoje
            and codatendimentoorigem is null
        ', ['codsetor' => $pdv->Dispositivo->codsetor, 'hoje' => Carbon::today()])->quantidade;

        return [
            'codsetor' => $pdv->Dispositivo->codsetor,
            'setor' => $pdv->Dispositivo->Setor?->setor,
            'agora' => $agora->format('Y-m-d H:i:s'),
            'atendidas' => $atendidas,
            'indicadores' => static::indicadores($pdv->Dispositivo->codsetor),
            'filas' => array_values($resumo),
            'eu' => array_map(fn($s) => static::linha($s), $eu),
            'outros' => array_map(fn($s) => static::linha($s), $outros),
            'fila' => $fila,
            'prontos' => array_map(fn($s) => static::linha($s), $prontos),
            'ultimas' => static::ultimas($pdv->Dispositivo->codsetor),
        ];
    }

    /** O atendimento no card do negócio do PDV (TASK-324): de qual atendimento ele saiu. */
    public static function paraNegocio(Atendimento $atendimento): array
    {
        return [
            'codatendimento' => $atendimento->codatendimento,
            'senha' => $atendimento->senha,
            'fila' => $atendimento->fila,
            'descricao' => Atendimento::FILAS[$atendimento->fila],
            'situacao' => static::situacao($atendimento),
            'nome' => $atendimento->nome,
            'whatsapp' => (bool) $atendimento->indicadorwhatsapp,
        ];
    }

    /** Os atendimentos que geraram o negócio (normalmente um). */
    public static function doNegocio(?int $codnegocio): array
    {
        if (!$codnegocio) {
            return [];
        }
        return Atendimento::whereIn(
            'codatendimento',
            AtendimentoNegocio::where('codnegocio', $codnegocio)->select('codatendimento')
        )
            ->orderBy('codatendimento')
            ->get()
            ->map(fn($a) => static::paraNegocio($a))
            ->all();
    }

    /** O que a senha devolve a quem emitiu: o totem mostra a senha e o QR. */
    public static function emitida(Atendimento $atendimento, ?string $erroImpressao): array
    {
        return [
            'codatendimento' => $atendimento->codatendimento,
            'senha' => $atendimento->senha,
            'fila' => $atendimento->fila,
            'descricao' => Atendimento::FILAS[$atendimento->fila],
            'emissao' => $atendimento->emissao->format('Y-m-d H:i:s'),
            'url' => static::urlPublica($atendimento),
            'impressao' => $erroImpressao === null,
            'erroimpressao' => $erroImpressao,
        ];
    }

    /** A situação da senha, como a vez dela mostra ao cliente. */
    public static function situacao(Atendimento $atendimento): string
    {
        if ($atendimento->cancelada) {
            return 'cancelada';
        }
        if ($atendimento->atendida) {
            return 'atendida';
        }
        if ($atendimento->pronto) {
            return 'pronta';
        }
        return $atendimento->chamada ? 'chamada' : 'aguardando';
    }

    /**
     * A vez da senha na página do cliente. Quem está na frente é a posição na ordem do peso de
     * agora; muda quando chega preferencial ou quando o tempo passa.
     */
    public static function vez(Atendimento $atendimento): array
    {
        $situacao = static::situacao($atendimento);
        $frente = null;
        if ($situacao === 'aguardando') {
            $ordem = static::ordenar(static::aguardando($atendimento->codsetor), Carbon::now());
            foreach ($ordem as $i => $s) {
                if ($s->codatendimento == $atendimento->codatendimento) {
                    $frente = $i;
                    break;
                }
            }
        }
        return [
            'senha' => $atendimento->senha,
            'fila' => $atendimento->fila,
            'descricao' => Atendimento::FILAS[$atendimento->fila],
            'situacao' => $situacao,
            'frente' => $frente,
            'emissao' => $atendimento->emissao?->format('Y-m-d H:i:s'),
            'chamada' => $atendimento->chamada?->format('Y-m-d H:i:s'),
            'pronto' => $atendimento->pronto?->format('Y-m-d H:i:s'),
            'atendida' => $atendimento->atendida?->format('Y-m-d H:i:s'),
            // a retirada: a senha do servico que ela veio buscar
            'origem' => $atendimento->AtendimentoOrigem?->senha,
        ];
    }
}
