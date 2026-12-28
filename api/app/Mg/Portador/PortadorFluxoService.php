<?php

namespace Mg\Portador;

use Illuminate\Support\Facades\DB;
use Mg\Usuario\Autorizador;

/**
 * O fluxo do dinheiro entre os portadores (TASK-276). Cada portador em
 * especie tem a lista dos destinos para onde pode mandar dinheiro (com
 * sentido). A transferencia que sai de um portador em especie so' vai para um
 * destino da lista, no negocios, no contas e na conciliacao bancaria, e o
 * destino da lista nao pede o papel de depositante; quem manda continua
 * precisando de operador na origem, menos na gaveta do PDV (livre) e no
 * reforco que o PDV recebe de um portador que tem a gaveta na lista. A
 * transferencia que sai de banco segue o papel: operador na origem,
 * depositante no destino. A lista e' do Financeiro.
 */
class PortadorFluxoService
{
    public static function podeManter(Portador $portador): bool
    {
        return $portador->ehCaixa() && Autorizador::pode(['Financeiro']);
    }

    private static function autorizarManter(Portador $portador): void
    {
        if (!$portador->ehCaixa()) {
            abort(422, 'Só portador em espécie tem a lista de destinos.');
        }
        if (!static::podeManter($portador)) {
            abort(403, 'Os destinos do dinheiro só o Financeiro altera.');
        }
    }

    public static function permite(int $codorigem, int $coddestino): bool
    {
        return PortadorFluxo::where('codportador', $codorigem)
            ->where('codportadordestino', $coddestino)
            ->exists();
    }

    // quem pode lancar a transferencia de $origem para $destino; recusa com o
    // motivo. $livre = a gaveta do PDV que esta' lancando
    public static function autorizarTransferencia(Portador $origem, Portador $destino, ?int $livre): void
    {
        if ($origem->ehCaixa() && !static::permite($origem->codportador, $destino->codportador)) {
            abort(422, "{$origem->portador} não manda dinheiro para {$destino->portador}. "
                . 'Os destinos de cada caixa ficam no cadastro do portador, com o Financeiro.');
        }
        // o PDV recebe o reforco de quem tem a gaveta dele na lista
        $reforcoNoPdv = $livre && $destino->codportador == $livre && $origem->ehCaixa();
        if ($origem->codportador != $livre && !$reforcoNoPdv) {
            PortadorAutorizador::autorizar($origem, PortadorUsuario::PAPEL_OPERADOR, 'Transferir saindo');
        }
        if (!$origem->ehCaixa() && $destino->codportador != $livre) {
            PortadorAutorizador::autorizar($destino, PortadorUsuario::PAPEL_DEPOSITANTE, 'Transferir chegando');
        }
    }

    private static function linha(object $r): array
    {
        return [
            'codportador' => (int) $r->codportador,
            'portador' => $r->portador,
            'tipo' => $r->tipo,
            'codfilial' => $r->codfilial ? (int) $r->codfilial : null,
            'filial' => $r->filial,
            'codbanco' => $r->codbanco ? (int) $r->codbanco : null,
            'banco' => $r->banco,
            'inativo' => $r->inativo,
        ];
    }

    private const CAMPOS = '
        p.codportador, p.portador, p.tipo, p.codfilial, f.filial, p.codbanco, b.banco, p.inativo
    ';

    private const JUNTAS = '
        left join tblfilial f on (f.codfilial = p.codfilial)
        left join tblbanco b on (b.codbanco = p.codbanco)
    ';

    // a lista do portador (a janela do Financeiro), na ordem da filial
    public static function destinos(Portador $portador): array
    {
        static::autorizarManter($portador);
        $linhas = DB::select('
            select ' . static::CAMPOS . '
              from tblportadorfluxo pf
              join tblportador p on (p.codportador = pf.codportadordestino)
            ' . static::JUNTAS . '
             where pf.codportador = :codportador
             order by p.codfilial nulls last, position(p.tipo in \'EB\'), p.portador collate "pt-BR-x-icu"
        ', ['codportador' => $portador->codportador]);
        return array_map(fn ($r) => static::linha($r), $linhas);
    }

    // a lista inteira de uma vez (o Salvar da janela): sai quem saiu, entra
    // quem entrou
    public static function salvar(Portador $portador, array $codportadores): array
    {
        static::autorizarManter($portador);
        $codportadores = array_values(array_unique(array_map('intval', $codportadores)));
        if (in_array($portador->codportador, $codportadores)) {
            abort(422, 'O portador não é destino dele mesmo.');
        }
        PortadorFluxo::where('codportador', $portador->codportador)
            ->whereNotIn('codportadordestino', $codportadores ?: [0])
            ->get()
            ->each->delete();
        $ja = PortadorFluxo::where('codportador', $portador->codportador)->pluck('codportadordestino')->all();
        foreach (array_diff($codportadores, $ja) as $coddestino) {
            PortadorFluxo::create([
                'codportador' => $portador->codportador,
                'codportadordestino' => $coddestino,
            ]);
        }
        return static::destinos($portador);
    }

    // a janela da transferencia (TransferirCaixaDialog), com um lado sendo
    // $este: de onde pode sair dinheiro para ele (origens) e para onde ele
    // pode mandar (destinos), para quem esta' lancando. Ativos, em especie
    // ou banco
    public static function opcoes(Portador $este, ?int $livre): array
    {
        $cod = $este->codportador;
        $pode = fn (int $c, string $papel) => $c == $livre || PortadorAutorizador::pode($c, $papel);
        $podeSair = $pode($cod, PortadorUsuario::PAPEL_OPERADOR);
        $recebe = $pode($cod, PortadorUsuario::PAPEL_DEPOSITANTE);

        $candidatos = DB::select('
            select ' . static::CAMPOS . ',
                   exists (select 1 from tblportadorfluxo pf
                            where pf.codportador = p.codportador and pf.codportadordestino = :cod1) as mandaparaeste,
                   exists (select 1 from tblportadorfluxo pf
                            where pf.codportador = :cod2 and pf.codportadordestino = p.codportador) as destinodeste
              from tblportador p
            ' . static::JUNTAS . '
             where p.inativo is null
               and p.tipo in (\'E\', \'B\')
               and p.codportador <> :cod3
             order by p.portador collate "pt-BR-x-icu", p.codportador
        ', ['cod1' => $cod, 'cod2' => $cod, 'cod3' => $cod]);

        $origens = [];
        $destinos = [];
        foreach ($candidatos as $r) {
            $outro = (int) $r->codportador;
            $emEspecie = $r->tipo === Portador::TIPO_ESPECIE;
            // sai do outro, entra neste
            $origem = $emEspecie
                ? $r->mandaparaeste && ($cod == $livre || $pode($outro, PortadorUsuario::PAPEL_OPERADOR))
                : $recebe && $pode($outro, PortadorUsuario::PAPEL_OPERADOR);
            if ($origem) {
                $origens[] = static::linha($r);
            }
            // sai deste, entra no outro
            if ($podeSair) {
                $destino = $este->ehCaixa()
                    ? (bool) $r->destinodeste
                    : $pode($outro, PortadorUsuario::PAPEL_DEPOSITANTE);
                if ($destino) {
                    $destinos[] = static::linha($r);
                }
            }
        }
        return [
            'podeSair' => $podeSair,
            'origens' => $origens,
            'destinos' => $destinos,
        ];
    }
}
