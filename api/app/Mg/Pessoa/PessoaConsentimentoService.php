<?php

namespace Mg\Pessoa;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;

/**
 * Termo da LGPD do rosto (TASK-82), decidido com o Fabio em 12/12/2026:
 *  - a pessoa assina com o dedo na tela de quem cadastra (RH ou Financeiro,
 *    logado), sem precisar de usuario; so pessoa fisica;
 *  - guarda o texto daquela versao como foi assinado, a assinatura em SVG, a
 *    data e o usuario; o PDF e' gerado quando precisar;
 *  - {empresa} e' a razao social da filial do colaborador e, para quem nao e'
 *    colaborador, a da filial de quem esta cadastrando;
 *  - retirar so tira a marca de rosto e apaga a assinatura do rosto de todas
 *    as fotos: elas continuam na galeria como fotos comuns.
 * Quem assina ou retira segue a regra da galeria (PessoaMidiaService::autoriza).
 *
 * Versao 2 (TASK-320, 14/12/2026): entra no lugar da 1, sem prazo de transicao.
 * So a versao em vigor (VERSAO) vale: quem so tem a 1 assina a 2 com o RH e,
 * ate la, bate o ponto com usuario e senha. As fotos ja marcadas continuam
 * marcadas e voltam a valer com a 2. A 1 fica guardada como foi assinada.
 */
class PessoaConsentimentoService
{
    const VERSAO = 2;

    // versao 1: texto aprovado pelo Fabio em 12/12/2026; a 2, em 14/12/2026 (TASK-320).
    // A primeira linha e' o titulo.
    const TEXTO = [
        1 => <<<'TEXTO'
Termo de consentimento — uso da imagem do rosto

Eu, {nome}, CPF {cpf}, autorizo {empresa} a usar as fotos do meu rosto tiradas neste cadastro para:

1. Confirmar a minha identidade quando eu bater o ponto ou, se eu for autorizado a comprar em nome de um cliente, quando eu comprar. Para isso, o sistema transforma a foto numa assinatura numérica do rosto (dado biométrico) e compara com o rosto que aparece na câmera naquela hora.

2. Me identificar no sistema, mostrando a foto no meu cadastro para quem me atende.

As fotos e a assinatura do rosto ficam no sistema da empresa. Só usuários logados podem vê-las, e elas não são repassadas a ninguém de fora.

Posso retirar este consentimento quando quiser, pedindo ao RH ou ao Financeiro. A partir daí, a assinatura do meu rosto é apagada e as fotos deixam de confirmar a minha identidade, mas podem continuar no meu cadastro para me identificar. Se eu for colaborador, passo a bater o ponto com usuário e senha.

As fotos tiradas na batida do ponto não dependem deste consentimento. Quando o meu rosto é reconhecido, a foto serve só para isso e é descartada. Quando bato o ponto com usuário e senha, a foto fica guardada até 60 dias depois de o RH conferir a batida.

Sinop, {data}
TEXTO,
        2 => <<<'TEXTO'
Termo de consentimento — uso da imagem do rosto

Eu, {nome}, CPF {cpf}, autorizo {empresa} a usar as fotos do meu rosto tiradas neste cadastro para:

1. Confirmar a minha identidade:
- se eu for cliente, quando eu comprar ou autorizar uma compra no meu nome, ou quando comprar no nome de um cliente que me autorizou;
- se eu for colaborador, quando eu bater o ponto, der ciente da minha escala de folgas ou do espelho do meu ponto, cancelar uma venda ou estornar um pagamento no sistema.

Para isso, o sistema transforma a foto numa assinatura numérica do rosto (dado biométrico) e compara com o rosto que aparece na câmera naquela hora. Para mostrar que é uma pessoa de verdade, e não uma foto, o sistema pode pedir que eu faça alguns gestos na frente da câmera, como piscar ou virar o rosto.

2. Me identificar no sistema, mostrando a foto no meu cadastro para quem me atende.

As fotos e a assinatura do rosto ficam no sistema da empresa. Só usuários logados podem vê-las, e elas não são repassadas a ninguém de fora. Quando confirmo a minha identidade pela câmera, a imagem não é guardada: fica registrado só que confirmei, quando, para qual operação e o quanto o rosto conferiu.

Posso retirar este consentimento quando quiser, pedindo ao RH ou ao Financeiro. A partir daí, a assinatura do meu rosto é apagada e as fotos deixam de confirmar a minha identidade, mas podem continuar no meu cadastro para me identificar. Se eu for cliente, a loja passa a confirmar a minha identidade nas compras de outra forma. Se eu for colaborador, passo a bater o ponto com usuário e senha e a dar o ciente só com a assinatura desenhada.

Se eu for colaborador, as fotos tiradas na batida do ponto não dependem deste consentimento. Quando o meu rosto é reconhecido, a foto serve só para isso e é descartada. Quando bato o ponto com usuário e senha, a foto fica guardada até 60 dias depois de o RH conferir a batida.

Este termo substitui o que eu tiver assinado antes sobre o uso do meu rosto.

Sinop, {data}
TEXTO,
    ];

    /**
     * O termo assinado que vale agora (o da versao em vigor, nao retirado), ou nulo.
     */
    public static function ativo(Pessoa $pessoa): ?PessoaConsentimento
    {
        return PessoaConsentimento::where('codpessoa', $pessoa->codpessoa)
            ->where('versao', static::VERSAO)
            ->whereNull('retirada')
            ->first();
    }

    /**
     * O termo de uma versao antiga que a pessoa assinou e nao retirou: ele nao
     * vale mais, e a tela avisa que falta assinar a versao em vigor.
     */
    public static function anterior(Pessoa $pessoa): ?PessoaConsentimento
    {
        return PessoaConsentimento::where('codpessoa', $pessoa->codpessoa)
            ->where('versao', '<', static::VERSAO)
            ->whereNull('retirada')
            ->orderByDesc('versao')
            ->first();
    }

    /**
     * A filial da empresa do termo: a do colaborador ativo (o contrato mais
     * recente); para quem nao e' colaborador, a do usuario que cadastra.
     */
    public static function codfilial(Pessoa $pessoa): int
    {
        $colaborador = $pessoa->ColaboradorS()
            ->where(fn ($q) => $q->whereNull('rescisao')->orWhere('rescisao', '>=', Carbon::today()))
            ->orderByDesc('contratacao')
            ->first();
        if ($colaborador) {
            return $colaborador->codfilial;
        }
        $codfilial = Auth::user()->codfilial ?? null;
        if (!$codfilial) {
            abort(422, 'Seu usuário não tem filial: não sei qual empresa vai no termo.');
        }
        return $codfilial;
    }

    /**
     * O texto do termo preenchido, como a pessoa vai assinar.
     */
    public static function texto(Pessoa $pessoa, int $codfilial, Carbon $data): string
    {
        $empresa = DB::selectOne('
            SELECT p.pessoa
            FROM tblfilial f
            JOIN tblpessoa p ON p.codpessoa = f.codpessoa
            WHERE f.codfilial = :codfilial
        ', ['codfilial' => $codfilial]);
        return strtr(static::TEXTO[static::VERSAO], [
            '{nome}' => $pessoa->pessoa,
            '{cpf}' => formataCpf(str_pad((string) $pessoa->cnpj, 11, '0', STR_PAD_LEFT)),
            '{empresa}' => $empresa->pessoa ?? '',
            '{data}' => $data->translatedFormat('j \d\e F \d\e Y'),
        ]);
    }

    /**
     * Recusa o que impede o termo: pessoa juridica ou pessoa fisica sem CPF.
     */
    public static function confere(Pessoa $pessoa): void
    {
        if (!$pessoa->fisica) {
            abort(422, 'O termo do rosto é só para pessoa física.');
        }
        if (empty($pessoa->cnpj)) {
            abort(422, 'Cadastre o CPF da pessoa antes do termo.');
        }
    }

    /**
     * O termo para assinar, ja preenchido (a tela mostra antes da assinatura).
     */
    public static function previa(Pessoa $pessoa): array
    {
        static::confere($pessoa);
        return [
            'versao' => static::VERSAO,
            'texto' => static::texto($pessoa, static::codfilial($pessoa), Carbon::today()),
        ];
    }

    public static function assinar(Pessoa $pessoa, string $assinatura): PessoaConsentimento
    {
        static::confere($pessoa);
        if (static::ativo($pessoa)) {
            abort(409, 'A pessoa já assinou o termo.');
        }
        if (!str_starts_with(trim($assinatura), '<svg') || strlen($assinatura) < 80) {
            abort(422, 'Assine no quadro antes de confirmar.');
        }
        $codfilial = static::codfilial($pessoa);
        return PessoaConsentimento::create([
            'codpessoa' => $pessoa->codpessoa,
            'versao' => static::VERSAO,
            'codfilial' => $codfilial,
            'texto' => static::texto($pessoa, $codfilial, Carbon::today()),
            'assinatura' => $assinatura,
        ]);
    }

    /**
     * Retirar o consentimento: o termo fica guardado como retirado, junto com o
     * de versao antiga que ainda estivesse ativo, e nenhuma foto da pessoa (nem
     * as da lixeira) continua como rosto.
     */
    public static function retirar(PessoaConsentimento $consentimento): void
    {
        if ($consentimento->retirada) {
            abort(409, 'Este termo já foi retirado.');
        }
        PessoaConsentimento::where('codpessoa', $consentimento->codpessoa)
            ->whereNull('retirada')
            ->get()
            ->each(fn ($c) => $c->update([
                'retirada' => Carbon::now(),
                'codusuarioretirada' => Auth::user()->codusuario ?? null,
            ]));
        PessoaMidia::where('codpessoa', $consentimento->codpessoa)
            ->whereNotNull('assinaturarosto')
            ->update(['assinaturarosto' => null, 'modelorosto' => null]);
    }

    public static function pdf(PessoaConsentimento $consentimento): string
    {
        $tempDir = storage_path('app/mpdf');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 20,
            'margin_right' => 20,
            'margin_top' => 20,
            'margin_bottom' => 20,
            'default_font' => 'dejavusans',
            'tempDir' => $tempDir,
        ]);
        $linhas = explode("\n", $consentimento->texto, 2);
        $mpdf->SetTitle($linhas[0]);
        $mpdf->WriteHTML(view('pessoa.consentimento', [
            'consentimento' => $consentimento,
            'titulo' => $linhas[0],
            'corpo' => trim($linhas[1] ?? ''),
        ])->render());
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }
}
