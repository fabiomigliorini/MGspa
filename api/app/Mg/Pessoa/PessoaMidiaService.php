<?php

namespace Mg\Pessoa;

use Mg\Documento\DocumentoIntegracaoService;
use Mg\Midia\Midia;
use Mg\Midia\MidiaService;
use Mg\Midia\MidiaTamanho;
use Mg\Midia\MidiaTipo;
use Mg\Usuario\Autorizador;

/**
 * Galeria de fotos da pessoa (TASK-82). Regras decididas com o Fabio em
 * 12/12/2026:
 *  - ver: qualquer usuario logado;
 *  - mexer (incluir, ordenar, principal, girar ou cortar, excluir): se a pessoa
 *    tem colaborador vinculado, o grupo Recursos Humanos; senao, o Financeiro;
 *  - a primeira foto de quem nao tem avatar vira a principal;
 *  - a principal excluida passa para a primeira da ordem;
 *  - girar ou cortar grava uma imagem nova no lugar da velha, que vai para a
 *    lixeira;
 *  - excluir a pessoa nunca e' impedido pelas fotos: elas vao para a lixeira;
 *  - rosto (so pessoa fisica): uma foto so, a impressa no termo de adesao, que
 *    vira rosto quando o papel assinado e' anexado, com a assinatura do rosto
 *    que a Human gerou no navegador (TASK-337, doc-11). A galeria nao marca
 *    rosto. Enquanto o termo vale (pendente ou assinado), a foto dele nao se
 *    exclui, gira nem corta; cancelado o termo, o rosto sai.
 */
class PessoaMidiaService
{
    public static function grupos(Pessoa $pessoa): array
    {
        return $pessoa->ColaboradorS()->exists() ? ['Recursos Humanos'] : ['Financeiro'];
    }

    public static function pode(Pessoa $pessoa): bool
    {
        return Autorizador::pode(static::grupos($pessoa));
    }

    public static function autoriza(Pessoa $pessoa): void
    {
        Autorizador::autoriza(static::grupos($pessoa));
    }

    /**
     * Pessoa fisica tem foto (privada); juridica, logotipo (publico).
     */
    public static function tipo(Pessoa $pessoa): MidiaTipo
    {
        return $pessoa->fisica ? MidiaTipo::PESSOA : MidiaTipo::LOGOTIPO;
    }

    /**
     * As fotos que estao na galeria (fora da lixeira), na ordem.
     */
    public static function galeria(Pessoa $pessoa)
    {
        return PessoaMidia::with('Midia')
            ->where('codpessoa', $pessoa->codpessoa)
            ->whereHas('Midia', fn ($q) => $q->whereNull('inativo'))
            ->orderBy('ordem')
            ->orderBy('codpessoamidia')
            ->get();
    }

    public static function incluir(Pessoa $pessoa, string $arquivo): PessoaMidia
    {
        $midia = MidiaService::criar($arquivo, static::tipo($pessoa));
        $ultima = static::galeria($pessoa)->last();
        $pm = PessoaMidia::create([
            'codpessoa' => $pessoa->codpessoa,
            'codmidia' => $midia->codmidia,
            // entra no fim da ordem
            'ordem' => $ultima ? $ultima->ordem + 1 : 1,
        ]);
        if (empty($pessoa->codpessoamidia)) {
            static::principal($pessoa, $pm);
        }
        return $pm;
    }

    /**
     * A foto impressa no termo de adesao que vale nao se exclui, gira nem corta: a
     * do papel ficaria diferente da galeria. Para trocar, cancela o termo.
     */
    public static function recusaFotoDoTermo(PessoaMidia $pm): void
    {
        abort_if(
            DocumentoIntegracaoService::fotoDoTermo($pm->codpessoa) === $pm->codpessoamidia,
            422,
            static::FOTO_DO_TERMO
        );
    }

    const FOTO_DO_TERMO = 'É a foto impressa no termo de adesão: para trocar, cancele o termo e emita outro com a foto nova.';

    /**
     * Girar ou cortar: a imagem salva nunca muda, entao a editada e' uma
     * imagem nova, na posicao da velha. A velha vai para a lixeira.
     */
    public static function substituir(PessoaMidia $velha, string $arquivo): PessoaMidia
    {
        static::recusaFotoDoTermo($velha);
        $pessoa = $velha->Pessoa;
        $midia = MidiaService::criar($arquivo, static::tipo($pessoa));
        $nova = PessoaMidia::create([
            'codpessoa' => $pessoa->codpessoa,
            'codmidia' => $midia->codmidia,
            'ordem' => $velha->ordem,
        ]);
        if ($pessoa->codpessoamidia == $velha->codpessoamidia) {
            static::principal($pessoa, $nova);
        }
        MidiaService::excluir($velha->Midia);
        return $nova;
    }

    /**
     * A assinatura do rosto no formato do real[] do Postgres. Recusa a que
     * nao veio da Human: 1024 numeros de norma 1. Tambem a da confirmacao com
     * selfie (RostoConfirmacaoService).
     */
    public static function assinaturaPg(array $assinatura, string $modelo): string
    {
        $soma = 0;
        foreach ($assinatura as $v) {
            if (!is_numeric($v) || !is_finite((float) $v)) {
                abort(422, 'Assinatura do rosto inválida.');
            }
            $soma += $v * $v;
        }
        if (count($assinatura) !== 1024 || abs(sqrt($soma) - 1) > 0.01 || $modelo === '' || strlen($modelo) > 30) {
            abort(422, 'Assinatura do rosto inválida.');
        }
        return '{' . implode(',', array_map(fn ($v) => (string) (float) $v, $assinatura)) . '}';
    }

    /**
     * Marca a foto como rosto, ao anexar o papel do termo de adesao (DocumentoIntegracaoService::
     * rostoDoTermo): so pessoa fisica, com o termo assinado (o uso do rosto esta nele, doc-11). O
     * rosto e' uma foto so: sai das outras antes (o indice unico tambem garante).
     */
    public static function marcarRosto(PessoaMidia $pm, array $assinatura, string $modelo): void
    {
        $pessoa = $pm->Pessoa;
        if (!$pessoa->fisica) {
            abort(422, 'Rosto é só para pessoa física.');
        }
        if (!DocumentoIntegracaoService::temTermo($pessoa->codpessoa)) {
            abort(422, 'Sem o termo de adesão assinado, a foto não vira rosto. Emita o termo no card Documentos.');
        }
        $vetor = static::assinaturaPg($assinatura, $modelo);
        static::tirarRostos($pessoa->codpessoa);
        $pm->update([
            'assinaturarosto' => $vetor,
            'modelorosto' => $modelo,
        ]);
    }

    /**
     * Sem o termo de adesao: nenhuma foto da pessoa (nem as da lixeira) continua como rosto.
     * As fotos ficam na galeria, como fotos comuns.
     */
    public static function tirarRostos(int $codpessoa): void
    {
        PessoaMidia::where('codpessoa', $codpessoa)
            ->whereNotNull('assinaturarosto')
            ->update(['assinaturarosto' => null, 'modelorosto' => null]);
    }

    public static function principal(Pessoa $pessoa, ?PessoaMidia $pm): Pessoa
    {
        $pessoa->forceFill(['codpessoamidia' => $pm?->codpessoamidia])->save();
        return $pessoa;
    }

    /**
     * Excluir = lixeira. Se era a principal, o avatar passa para a primeira
     * da ordem (ou a pessoa fica sem avatar, se a galeria esvaziou).
     */
    public static function excluir(PessoaMidia $pm): void
    {
        static::recusaFotoDoTermo($pm);
        $pessoa = $pm->Pessoa;
        MidiaService::excluir($pm->Midia);
        if ($pessoa->codpessoamidia == $pm->codpessoamidia) {
            static::principal($pessoa, static::galeria($pessoa)->first());
        }
    }

    /**
     * Restaurar da lixeira (so o Administrador, na tela da lixeira). Volta
     * para a posicao que tinha; se a pessoa esta sem avatar, vira a principal.
     */
    public static function restaurar(Midia $midia): void
    {
        $pm = $midia->PessoaMidia;
        if (!$pm) {
            abort(409, 'A pessoa desta foto foi excluída.');
        }
        MidiaService::restaurar($midia);
        $pessoa = $pm->Pessoa;
        if (empty($pessoa->codpessoamidia)) {
            static::principal($pessoa, $pm);
        }
    }

    /**
     * Nova ordem: a lista dos codpessoamidia na ordem da tela.
     */
    public static function ordenar(Pessoa $pessoa, array $codpessoamidias): void
    {
        $ordem = 1;
        foreach ($codpessoamidias as $cod) {
            PessoaMidia::where('codpessoa', $pessoa->codpessoa)
                ->where('codpessoamidia', $cod)
                ->update(['ordem' => $ordem++]);
        }
    }

    /**
     * Antes de excluir a pessoa: as fotos ativas vao para a lixeira e a
     * ligacao sai. A midia fica na lixeira sem dono ate ser apagada.
     */
    public static function desligar(Pessoa $pessoa): void
    {
        static::principal($pessoa, null);
        $pms = PessoaMidia::with('Midia')->where('codpessoa', $pessoa->codpessoa)->get();
        foreach ($pms as $pm) {
            MidiaService::excluir($pm->Midia);
            $pm->delete();
        }
    }

    /** A foto principal da galeria, se está ativa (fora da lixeira). */
    public static function fotoPrincipal(int $codpessoa): ?PessoaMidia
    {
        $pessoa = Pessoa::find($codpessoa);
        if (empty($pessoa?->codpessoamidia)) {
            return null;
        }
        $pm = PessoaMidia::with('Midia')->find($pessoa->codpessoamidia);
        return $pm && $pm->Midia && empty($pm->Midia->inativo) ? $pm : null;
    }

    /**
     * A foto e' 3:4, de pe' (como a 3x4 de documento), com 1% de folga para o
     * arredondamento dos pixels: a de pessoa fisica e' sempre assim, e o termo
     * de adesao so' sai com a principal assim.
     */
    public static function retrato(Midia $midia): bool
    {
        return $midia->largura > 0 && $midia->altura > 0
            && abs($midia->largura / $midia->altura - 3 / 4) <= 0.01;
    }

    /**
     * O avatar, para o MgAvatarPessoa: as URLs prontas (ou nulas, sem foto),
     * a fantasia para a inicial e se e' fisica, para o icone.
     */
    public static function avatar(Pessoa $pessoa): array
    {
        $url = null;
        if (!empty($pessoa->codpessoamidia)) {
            $pm = PessoaMidia::with('Midia')->find($pessoa->codpessoamidia);
            if ($pm && $pm->Midia && empty($pm->Midia->inativo)) {
                $url = [
                    MidiaTamanho::THUMB->value => MidiaService::url($pm->Midia, MidiaTamanho::THUMB),
                    MidiaTamanho::CARD->value => MidiaService::url($pm->Midia, MidiaTamanho::CARD),
                ];
            }
        }
        return [
            'codpessoa' => $pessoa->codpessoa,
            'fantasia' => $pessoa->fantasia,
            'fisica' => (bool) $pessoa->fisica,
            'url' => $url,
            // o MgAvatarPessoa guarda em cache ate aqui
            'expira' => MidiaService::expiracao()->toIso8601String(),
        ];
    }
}
