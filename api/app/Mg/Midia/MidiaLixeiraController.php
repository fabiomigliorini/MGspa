<?php

namespace Mg\Midia;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mg\MgController;
use Mg\Pessoa\PessoaMidiaService;
use Mg\Usuario\Autorizador;

/**
 * Lixeira da midia (TASK-82), no app Pessoas: so o Administrador ve e
 * restaura. A imagem fica 30 dias e o agendamento midia:esvaziar-lixeira
 * apaga de vez.
 */
class MidiaLixeiraController extends MgController
{
    const POR_PAGINA = 48;

    public function index(Request $request)
    {
        Autorizador::autoriza([]);

        $params = [];
        $where = '';
        if (!empty($request->tipo)) {
            $where .= ' and m.tipo = :tipo';
            $params['tipo'] = $request->tipo;
        }
        if (!empty($request->busca)) {
            $where .= ' and (p.fantasia ilike :busca or p.pessoa ilike :busca)';
            $params['busca'] = '%' . str_replace(' ', '%', trim($request->busca)) . '%';
        }
        $pagina = max(1, (int) $request->get('page', 1));
        $params['limite'] = self::POR_PAGINA + 1;
        $params['inicio'] = ($pagina - 1) * self::POR_PAGINA;

        $sql = "
            select
                m.codmidia,
                m.tipo,
                m.largura,
                m.altura,
                m.bytes,
                m.inativo,
                m.criacao,
                uc.usuario as usuariocriacao,
                m.inativo + interval '" . MidiaService::DIAS_LIXEIRA . " days' as apagaem,
                u.usuario as usuarioexclusao,
                pm.codpessoa,
                p.fantasia
            from tblmidia m
            left join tblpessoamidia pm on (pm.codmidia = m.codmidia)
            left join tblpessoa p on (p.codpessoa = pm.codpessoa)
            left join tblusuario u on (u.codusuario = m.codusuarioalteracao)
            left join tblusuario uc on (uc.codusuario = m.codusuariocriacao)
            where m.inativo is not null
            {$where}
            order by m.inativo desc, m.codmidia desc
            limit :limite offset :inicio
        ";
        $linhas = DB::select($sql, $params);
        $mais = count($linhas) > self::POR_PAGINA;
        $linhas = array_slice($linhas, 0, self::POR_PAGINA);

        $data = array_map(function ($l) {
            $restaura = static::podeRestaurar($l);
            $l->podeRestaurar = $restaura === true;
            $l->motivo = $restaura === true ? null : $restaura;
            return $l;
        }, $linhas);

        return response()->json(['data' => $data, 'mais' => $mais]);
    }

    /**
     * true, ou o motivo de nao poder restaurar.
     */
    private static function podeRestaurar(object $linha): bool|string
    {
        $tipo = MidiaTipo::from($linha->tipo);
        if (in_array($tipo, [MidiaTipo::PESSOA, MidiaTipo::LOGOTIPO]) && empty($linha->codpessoa)) {
            return 'A pessoa desta foto foi excluída.';
        }
        if ($tipo === MidiaTipo::BATIDA) {
            return 'Foto de batida não se restaura.';
        }
        // o grupo guarda so o avatar atual: a imagem trocada ou tirada perde o dono (TASK-317)
        if ($tipo === MidiaTipo::GRUPOECONOMICO) {
            return 'Avatar de grupo econômico não se restaura: inclua de novo na tela do grupo.';
        }
        // a marca tambem guarda so o logotipo atual (TASK-348)
        if ($tipo === MidiaTipo::MARCA) {
            return 'Logotipo de marca não se restaura: inclua de novo na tela da marca.';
        }
        return true;
    }

    /**
     * A excluida, para a tela da lixeira: card na grade, detalhe na janela (o
     * front abre pelo blobUrlFromApi, com o token).
     */
    public function imagem(Request $request, $codmidia, $tamanho)
    {
        Autorizador::autoriza([]);
        $tamanho = MidiaTamanho::tryFrom($tamanho) ?? abort(404);
        $midia = Midia::whereNotNull('inativo')->findOrFail($codmidia);
        return response(MidiaService::tamanhoLixeira($midia, $tamanho), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Eliminar: apaga de vez, sem esperar os 30 dias (original, tamanhos e a
     * linha; a ligacao com a pessoa sai junto).
     */
    public function apagar(Request $request, $codmidia)
    {
        Autorizador::autoriza([]);
        $midia = Midia::whereNotNull('inativo')->findOrFail($codmidia);
        DB::transaction(function () use ($midia) {
            MidiaService::apagar($midia);
        });
        return response()->json(['codmidia' => (int) $codmidia, 'apagada' => true]);
    }

    /**
     * Restaurar: tira da lixeira e devolve para o dono.
     */
    public function restaurar(Request $request, $codmidia)
    {
        Autorizador::autoriza([]);
        $midia = Midia::whereNotNull('inativo')->findOrFail($codmidia);
        DB::transaction(function () use ($midia) {
            match ($midia->tipo) {
                MidiaTipo::PESSOA, MidiaTipo::LOGOTIPO => PessoaMidiaService::restaurar($midia),
                MidiaTipo::BATIDA => abort(409, 'Foto de batida não se restaura.'),
                MidiaTipo::GRUPOECONOMICO => abort(
                    409,
                    'Avatar de grupo econômico não se restaura: inclua de novo na tela do grupo.'
                ),
                MidiaTipo::MARCA => abort(
                    409,
                    'Logotipo de marca não se restaura: inclua de novo na tela da marca.'
                ),
            };
        });
        return response()->json(['codmidia' => $midia->codmidia, 'restaurada' => true]);
    }
}
