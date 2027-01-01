<?php

namespace Mg\Negocio;

use Illuminate\Support\Str;
use Mg\Impressora\ImpressoraService;

use JasperPHP\core\Instructions;
use JasperPHP\elements\Report;
use JasperPHP\processors\PdfProcessor;
use Mg\Filial\SetorService;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Pessoa\Pessoa;

class NegocioComandaService
{
    public static function pdf(Negocio $negocio)
    {
        $data = [new NegocioComanda($negocio)];
        $report = new Report(
            app_path('/Mg/Negocio/comanda.jrxml'),
            [],
            null,
            false,
            ['type' => 'array', 'data' => $data],
        );
        Instructions::prepare($report);
        $report->generate();
        $report->out();
        $pdfProcessor = PdfProcessor::get();
        $pdf = $pdfProcessor->Output('comanda.pdf', 'S');
        return $pdf;
    }

    public static function imprimir(Negocio $negocio, $impressora)
    {
        $url = \URL::temporarySignedRoute('negocio.comanda', now()->addMinutes(10), ['codnegocio' => $negocio->codnegocio]);
        ImpressoraService::publicar(ImpressoraService::resolver($impressora), $url, ['fit-to-page'], 1);
    }

    public static function unificar(Negocio $negocio, Negocio $negocioComanda, DispositivoPerfil $pdv = null, array $escolhas = [])
    {
        // verifica se nao está tentando unificar a comanda nela mesma
        if ($negocioComanda->codnegocio == $negocio->codnegocio) {
            throw new \Exception("Negócio e Comanda são o mesmo código!", 1);
        }

        // verifica se a comanda está aberta
        if ($negocioComanda->codnegociostatus != 1) {
            throw new \Exception("Comanda não está mais aberta!", 1);
        }

        // verifica se o negocio "destino" está aberto
        if ($negocio->codnegociostatus != 1) {
            throw new \Exception("Negócio não está aberto!", 1);
        }

        // mesma unidade de negocio (TASK-292): a comanda vai para a filial e o local de quem le
        static::validarUnidade($negocio, $negocioComanda);

        // verifica se tem item ou vale compras pra "puxar" (o excluido continua na tabela, inativo)
        $vales = $negocioComanda->NegocioValeS()->whereNull('inativo')->get();
        if ($vales->isEmpty() && $negocioComanda->NegocioProdutoBarras()->whereNull('inativo')->count() == 0) {
            throw new \Exception("Comanda não tem nenhum item!", 1);
        }

        // novo PDV ao qual o negocio sera associado
        $coddispositivoperfil = $pdv->coddispositivoperfil ?? null;

        // resolve cliente, vendedor e observacoes divergentes entre os dois
        $merge = static::resolverMerge($negocio, $negocioComanda, $escolhas);

        // se o negocio "destino" não tem nenhum item nem vale, "inverte" os papeis
        // a "comanda" vira o negocio "destino"
        if ($negocio->NegocioProdutoBarras()->count() == 0 && $negocio->NegocioValeS()->count() == 0) {
            // puxa pro usuario, e para o local e a filial de quem le (TASK-292): o caixa recebe no
            // dinheiro, na maquineta e no PIX dele. O setor fica o da comanda
            $negocioComanda->update(array_merge($merge, [
                'codusuario' => $negocio->codusuario,
                'coddispositivoperfil' => $coddispositivoperfil,
                'codestoquelocal' => $negocio->codestoquelocal,
                'codfilial' => $negocio->codfilial,
            ]));
            return $negocioComanda->fresh();
        }

        // o vale vira titulo de credito no fechamento: so' em natureza com financeiro, e so' o PDV
        // soma o vale no total (TASK-400)
        if ($vales->isNotEmpty() && ($coddispositivoperfil == null || !$negocio->NaturezaOperacao->financeiro)) {
            throw new \Exception($coddispositivoperfil == null
                ? "Comanda com vale compras só pode ser lida no PDV!"
                : "A comanda tem vale compras e a natureza deste negócio não gera financeiro!", 1);
        }

        // aplica no destino o cliente, vendedor e observacoes resolvidos
        $negocio->fill($merge);

        // duplica os itens da comanda pro destino
        foreach ($negocioComanda->NegocioProdutoBarras as $pbComanda) {
            if (!empty($pbComanda->inativo)) {
                continue;
            }
            $pb = $pbComanda->replicate();
            $pb->codnegocio = $negocio->codnegocio;
            $pb->uuid = Str::uuid();
            $pb->save();
            if ($coddispositivoperfil != null) {
                $negocio->valorprodutos += $pbComanda->valorprodutos;
                $negocio->valordesconto += $pbComanda->valordesconto;
                $negocio->valorfrete += $pbComanda->valorfrete;
                $negocio->valorseguro += $pbComanda->valorseguro;
                $negocio->valoroutras += $pbComanda->valoroutras;
                $negocio->valortotal += $pbComanda->valortotal;
            }
        }
        // duplica os vales da comanda pro destino, com os itens de cada um (TASK-400)
        foreach ($vales as $valeComanda) {
            $vale = $valeComanda->replicate(['codtitulo']);
            $vale->codnegocio = $negocio->codnegocio;
            $vale->uuid = Str::uuid();
            $vale->save();
            foreach ($valeComanda->NegocioValeProdutoBarraS()->whereNull('inativo')->get() as $itemComanda) {
                $item = $itemComanda->replicate();
                $item->codnegociovale = $vale->codnegociovale;
                $item->uuid = Str::uuid();
                $item->save();
            }
            $negocio->valorvales += $valeComanda->valorvale;
            $negocio->valordesconto += $valeComanda->valordesconto;
        }
        $negocio->save();
        if ($coddispositivoperfil != null) {
            NegocioService::recalcularTotal($negocio);
        }

        // monta observacoes
        $observacoes = [];
        if (!empty($negocioComanda->observacoes)) {
            $observacoes[] = $negocioComanda->observacoes;
        }
        $observacoes[] = 'Unificado no negócio #' . $negocio->codnegocio;
        $observacoes = implode(" - ", $observacoes);

        // marca a comanda como cancelada
        $negocioComanda->update([
            'codnegociostatus' => 3,
            'observacoes' => $observacoes
        ]);

        // Codigo Legado da Versao antiga Yii
        // pode deixar de fazer depois que for desativado
        // na versao nova desconto e frete já estão nos itens
        if ($coddispositivoperfil == null) {
            // junta desconto
            if (!empty($negocioComanda->valordesconto)) {
                $negocio->update([
                    'valordesconto' => $negocio->valordesconto + $negocioComanda->valordesconto
                ]);
            }
            // junta frete
            if (!empty($negocioComanda->valorfrete)) {
                $negocio->update([
                    'valorfrete' => $negocio->valorfrete + $negocioComanda->valorfrete
                ]);
            }
        }

        return $negocio->fresh();
    }

    /**
     * A comanda so' passa entre negocios da mesma unidade de negocio (TASK-292): a do xerox (FDF)
     * e' lida no caixa da loja (Migliorini) da mesma unidade. Sem setor em algum dos dois (negocio
     * de fora do PDV), a regra de antes: mesma filial e mesmo local.
     */
    private static function validarUnidade(Negocio $negocio, Negocio $negocioComanda)
    {
        if (empty($negocio->codsetor) || empty($negocioComanda->codsetor)) {
            if ($negocioComanda->codfilial != $negocio->codfilial) {
                throw new \Exception("Negócio e Comanda são de Filiais diferentes!", 1);
            }
            if ($negocioComanda->codestoquelocal != $negocio->codestoquelocal) {
                throw new \Exception("Negócio e Comanda são de Estoques diferentes!", 1);
            }
            return;
        }
        $unidade = SetorService::unidade($negocio->codsetor);
        $unidadeComanda = SetorService::unidade($negocioComanda->codsetor);
        if ($unidade?->codunidadenegocio != $unidadeComanda?->codunidadenegocio) {
            throw new \Exception("A comanda é da unidade {$unidadeComanda?->descricao} e este negócio é da unidade {$unidade?->descricao}!", 1);
        }
    }

    /**
     * Decide o cliente, o vendedor e as observacoes que ficam depois de unificar.
     * Quando o campo vem em $escolhas, quem manda é o usuário (tela de conflito).
     */
    private static function resolverMerge(Negocio $negocio, Negocio $negocioComanda, array $escolhas)
    {
        // vendedor: traz o da comanda quando o negocio não tem vendedor
        $codpessoavendedor = $negocio->codpessoavendedor;
        if (array_key_exists('codpessoavendedor', $escolhas)) {
            $codpessoavendedor = $escolhas['codpessoavendedor'];
        } elseif (empty($negocio->codpessoavendedor)) {
            $codpessoavendedor = $negocioComanda->codpessoavendedor;
        }

        // cliente: traz o da comanda quando o negocio ainda está no Consumidor
        $codpessoa = $negocio->codpessoa;
        if (array_key_exists('codpessoa', $escolhas)) {
            $codpessoa = $escolhas['codpessoa'];
        } elseif (empty($negocio->codpessoa) || $negocio->codpessoa == Pessoa::CONSUMIDOR) {
            $codpessoa = $negocioComanda->codpessoa;
        }

        // observacoes: concatena sempre, sem repetir
        $observacoes = [];
        foreach ([$negocio->observacoes, $negocioComanda->observacoes] as $obs) {
            $obs = trim($obs ?? '');
            if (empty($obs) || in_array($obs, $observacoes)) {
                continue;
            }
            $observacoes[] = $obs;
        }
        $observacoes = implode(' - ', $observacoes) ?: null;

        return compact('codpessoa', 'codpessoavendedor', 'observacoes');
    }
}
