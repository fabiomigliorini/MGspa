<?php

namespace Mg\Pdv;

use Mg\Dispositivo\DispositivoService;
use Mg\Negocio\NegocioService;
use Mg\Pagamento\PagamentoService;

/**
 * Filtros da listagem de negocios do PDV, os mesmos na tela e no relatorio
 * em PDF (TASK-189)
 */
class PdvNegocioListagemService
{
    public static function filtrar($qry, array $filtros)
    {
        foreach ($filtros as $filtro => $valor) {
            if (empty($valor)) {
                continue;
            }
            switch ($filtro) {
                case 'valor_de':
                    $qry->where('valortotal', '>=', $valor);
                    break;
                case 'valor_ate':
                    $qry->where('valortotal', '<=', $valor);
                    break;
                case 'lancamento_de':
                    $qry->where('lancamento', '>=', $valor);
                    break;
                case 'lancamento_ate':
                    $qry->where('lancamento', '<=', $valor);
                    break;
                case 'codnegocio':
                    $qry->where('codnegocio', $valor);
                    break;
                case 'codestoquelocal':
                    $qry->where('codestoquelocal', $valor);
                    break;
                case 'codnegociostatus':
                    // R: a venda reaberta, aberta de novo (TASK-30)
                    if ($valor === 'R') {
                        $qry->where('codnegociostatus', NegocioService::STATUS_ABERTO)->whereNotNull('reabertura');
                        break;
                    }
                    $qry->where('codnegociostatus', $valor);
                    break;
                case 'codnaturezaoperacao':
                    $qry->where('codnaturezaoperacao', $valor);
                    break;
                case 'codpessoa':
                    $qry->where('codpessoa', $valor);
                    break;
                case 'codpessoavendedor':
                    $qry->where('codpessoavendedor', $valor);
                    break;
                case 'codpessoatransportador':
                    $qry->where('codpessoatransportador', $valor);
                    break;
                case 'coddispositivo':
                    // todos os perfis do dispositivo (TASK-401)
                    $qry->whereIn('coddispositivoperfil', DispositivoService::codperfis((int) $valor));
                    break;
                case 'coddispositivoperfil':
                    $qry->where('coddispositivoperfil', $valor);
                    break;
                case 'codusuario':
                    $qry->where('codusuario', $valor);
                    break;
                case 'codmaquineta':
                    // negocio com algum pagamento na maquineta. O primeiro exists e' so' para o
                    // banco partir do indice da maquineta: o segundo sozinho, sem periodo, lia
                    // a tblnegocio inteira (24 s no dev)
                    $qry->whereExists(function ($query) use ($valor) {
                        $query->selectRaw('1')->from('tblpagamento')
                            ->whereColumn('tblpagamento.codnegocio', 'tblnegocio.codnegocio')
                            ->where('codmaquineta', $valor);
                    });
                    $qry->whereExists(function ($query) use ($valor) {
                        PdvNegocioPagamentoService::pagamentoDoNegocio($query);
                        $query->where('codmaquineta', $valor);
                    });
                    break;
                case 'forma':
                    static::filtrarForma($qry, (array) $valor);
                    break;
                case 'integracao':
                    $valor = (array) $valor;
                    if (sizeof($valor) == 2) {
                        // se todos nao precisa fazer nenhum filtro
                        break;
                    }
                    PdvNegocioPagamentoService::filtroIntegracao($qry, $valor[0] != 'Manual');
                    break;
                case 'pdv':
                    break;
                default:
                    break;
            }
        }
    }

    // a tela pede a continuacao a partir do ultimo negocio que ja mostrou, e nao pelo numero da
    // pagina: venda nova durante a rolagem empurraria a pagina e repetiria negocio (TASK-398)
    public static function continuar($qry, array $filtros): void
    {
        if (empty($filtros['apos_lancamento']) || empty($filtros['apos_codnegocio'])) {
            return;
        }
        $qry->whereRaw('(lancamento, codnegocio) < (?, ?)', [
            $filtros['apos_lancamento'],
            $filtros['apos_codnegocio'],
        ]);
    }

    // avista/aprazo como no MGsis (valoravista/valoraprazo > 0), m<meio> do
    // pagamento e c<condicao> da parcela; negocio com qualquer um deles
    private static function filtrarForma($qry, array $formas): void
    {
        $avista = in_array('avista', $formas);
        $aprazo = in_array('aprazo', $formas);
        $especificas = array_values(array_diff($formas, ['avista', 'aprazo']));
        $qry->where(function ($w) use ($avista, $aprazo, $especificas) {
            if ($avista) {
                $w->orWhere('valoravista', '>', 0);
            }
            if ($aprazo) {
                $w->orWhere('valoraprazo', '>', 0);
            }
            if (!empty($especificas)) {
                PdvNegocioPagamentoService::filtroForma($w, $especificas);
            }
        });
    }
}
