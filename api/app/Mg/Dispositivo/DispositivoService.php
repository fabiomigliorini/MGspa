<?php

namespace Mg\Dispositivo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mg\Estoque\EstoqueLocal;
use Mg\Filial\Setor;
use Mg\Filial\SetorService;
use Mg\Ocorrencia\OcorrenciaService;
use Mg\Pagamento\PagamentoService;
use Mg\Portador\Portador;

/**
 * O dispositivo (o computador, com as funcoes e a configuracao) e os perfis do Chrome dele
 * (TASK-401). So' entra o perfil ativo de um dispositivo ativo: inativar o perfil corta so' ele,
 * inativar o dispositivo corta todos, e ativar o dispositivo nao ativa o perfil que estava inativo.
 * Quem confere o acesso em cada rota e' o PdvService::autoriza.
 */
class DispositivoService
{
    // o que so' Administrador ou Gerente da filial altera (TASK-46). A filial nao vem da tela:
    // e' a do local de estoque
    const CAMPOS_CADASTRO = [
        'apelido',
        'codsetor',
        'codportador',
        'monitoramento',
        'minutosesquecido',
        'observacoes',
    ];

    // o que o proprio dispositivo tambem altera: os padroes dos negocios dele
    const CAMPOS_CONFIGURACAO = [
        'codestoquelocal',
        'codnaturezaoperacao',
        'codimpressora',
        'codmaquineta',
        'codportadorpix',
    ];

    // o que so' o Administrador altera: as funcoes do dispositivo (TASK-400). Somam-se: vende (pdv),
    // consulta precos e faz orcamento, sem pagamento nem fechamento (quiosque), bate o ponto
    // (TASK-313), tira as senhas do atendimento no Chrome (totem, TASK-323) ou no app do POS
    // (totempos, o MGpos no Gertec, TASK-332) e abre o patio do Agro sem login (TASK-383)
    const FUNCOES = [
        'pdv' => 'PDV',
        'quiosque' => 'Consulta de Preços',
        'ponto' => 'Bater o Ponto',
        'totem' => 'Senhas da Fila (PWA)',
        'totempos' => 'Senhas da Fila (POS)',
        'patio' => 'Pátio do Agro',
    ];

    // sem estes o dispositivo nao e' ativado
    const OBRIGATORIOS_ATIVAR = [
        'apelido' => 'Apelido',
        'codsetor' => 'Setor',
    ];

    // so' quem faz negocio usa: PDV e quiosque
    const OBRIGATORIOS_ATIVAR_NEGOCIO = [
        'codestoquelocal' => 'Local de Estoque',
        'codnaturezaoperacao' => 'Natureza de Operação',
    ];

    // ---- o perfil ----

    // o perfil deste uuid, ativo ou nao; com uuid repetido, vale o ativo
    public static function perfil(?string $uuid): ?DispositivoPerfil
    {
        if (!Str::isUuid((string) $uuid)) {
            return null;
        }
        return DispositivoPerfil::where('uuid', $uuid)
            ->orderByRaw('(inativo is null) desc, coddispositivoperfil desc')
            ->first();
    }

    // Os perfis do dispositivo, para o filtro das listas. Vai a lista de codigos, e nao uma
    // subquery, para o banco usar o indice (coddispositivoperfil, data) de cada tabela
    public static function codperfis(int $coddispositivo): array
    {
        return DispositivoPerfil::where('coddispositivo', $coddispositivo)
            ->pluck('coddispositivoperfil')
            ->map(fn ($cod) => (int) $cod)
            ->all();
    }

    // Cadastrar (TASK-401): o perfil do Chrome entra na lista dos que aguardam, sem dispositivo e
    // sem acesso, ate' o Administrador liberar. Clicar duas vezes devolve o mesmo perfil.
    public static function cadastrar(
        $uuid,
        $ip,
        $latitude,
        $longitude,
        $precisao,
        $desktop,
        $navegador,
        $versaonavegador,
        $plataforma
    ): DispositivoPerfil {
        $perfil = static::perfil($uuid);
        if ($perfil) {
            return $perfil;
        }
        $perfil = DispositivoPerfil::create([
            'uuid' => $uuid,
            'desktop' => $desktop,
            'navegador' => $navegador,
            'versaonavegador' => $versaonavegador,
            'plataforma' => $plataforma,
        ]);
        static::registrarLocalizacao($perfil, $ip, $latitude, $longitude, $precisao);
        return $perfil->fresh();
    }

    // Sincronizacao: atualiza o que o Chrome sabe de si; nao cadastra (isso e' o cadastrar)
    public static function atualizarPerfil(
        $uuid,
        $ip,
        $latitude,
        $longitude,
        $precisao,
        $desktop,
        $navegador,
        $versaonavegador,
        $plataforma
    ): DispositivoPerfil {
        $perfil = static::perfil($uuid);
        if (!$perfil) {
            abort(404, 'Perfil não cadastrado! Abra o Meu Dispositivo e clique em Cadastrar.');
        }
        $perfil->desktop = $desktop;
        $perfil->navegador = $navegador;
        $perfil->versaonavegador = $versaonavegador;
        $perfil->plataforma = $plataforma;
        $perfil->save();
        static::registrarLocalizacao($perfil, $ip, $latitude, $longitude, $precisao);
        return $perfil;
    }

    // Historico (TASK-46): uma linha por periodo no mesmo lugar. Com o mesmo IP e a mesma posicao
    // da ultima linha, so' conta mais uma sincronizacao nela (a alteracao vira a da ultima);
    // mudou qualquer um, linha nova
    public static function registrarLocalizacao(DispositivoPerfil $perfil, $ip, $latitude, $longitude, $precisao)
    {
        $latitude = is_null($latitude) ? null : (float) $latitude;
        $longitude = is_null($longitude) ? null : (float) $longitude;
        $ultima = $perfil->UltimaLocalizacao()->first();
        if (
            $ultima
            && $ultima->ip === $ip
            && $ultima->latitude === $latitude
            && $ultima->longitude === $longitude
        ) {
            $ultima->sincronizacoes++;
            $ultima->save();
            return $ultima;
        }
        return DispositivoPerfilLocalizacao::create([
            'coddispositivoperfil' => $perfil->coddispositivoperfil,
            'ip' => $ip,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'precisao' => $precisao,
        ]);
    }

    // O perfil avisa no fim da sincronizacao a data da completa: a mais antiga entre as de cada
    // cadastro baixado (pessoas, produtos, pranchetas...), a mesma que o botao Sincronizar mostra
    public static function sincronizacaoCompleta(DispositivoPerfil $perfil, $completa): DispositivoPerfil
    {
        $perfil->sincronizacaocompleta = $completa;
        $perfil->save();
        return $perfil;
    }

    // Liberar (TASK-401): o perfil passa a ser de um dispositivo, que ja' existe ou nasce agora,
    // inativo e so' com apelido e setor. Os outros perfis do dispositivo ficam como estao
    public static function liberar(DispositivoPerfil $perfil, array $dados): DispositivoPerfil
    {
        if (!empty($perfil->coddispositivo)) {
            abort(422, "O perfil já é do dispositivo {$perfil->Dispositivo->apelido}.");
        }
        $coddispositivo = $dados['coddispositivo'] ?? null;
        if (empty($coddispositivo)) {
            $coddispositivo = Dispositivo::create([
                'apelido' => $dados['apelido'],
                'codsetor' => $dados['codsetor'],
                'inativo' => Carbon::now(),
            ])->coddispositivo;
        }
        $perfil->update([
            'coddispositivo' => $coddispositivo,
            'apelido' => $dados['apelidoperfil'] ?? null,
            'inativo' => null,
        ]);
        return $perfil->fresh();
    }

    public static function alterarPerfil(DispositivoPerfil $perfil, ?string $apelido): DispositivoPerfil
    {
        $perfil->update(['apelido' => $apelido]);
        return $perfil;
    }

    // o perfil liberado no dispositivo errado; o que ele ja' fez vai junto, porque e' dele
    public static function moverPerfil(DispositivoPerfil $perfil, int $coddispositivo): DispositivoPerfil
    {
        if (empty($perfil->coddispositivo)) {
            abort(422, 'O perfil ainda não foi liberado.');
        }
        $perfil->update(['coddispositivo' => $coddispositivo]);
        return $perfil->fresh();
    }

    public static function ativarPerfil(DispositivoPerfil $perfil): DispositivoPerfil
    {
        if (empty($perfil->coddispositivo)) {
            abort(422, 'O perfil não é de nenhum dispositivo: use Liberar.');
        }
        $perfil->update(['inativo' => null]);
        return $perfil;
    }

    public static function inativarPerfil(DispositivoPerfil $perfil): DispositivoPerfil
    {
        $perfil->update(['inativo' => Carbon::now()]);
        return $perfil;
    }

    // ---- o dispositivo ----

    // Filial gerencial do dispositivo (TASK-292): a da unidade de negocio do setor, por onde se
    // confere quem manda nele. Sem setor, a fiscal (a do local de estoque, TASK-257)
    public static function filialGerencial(Dispositivo $dispositivo): ?int
    {
        return SetorService::filial($dispositivo->codsetor)
            ?? EstoqueLocal::whereKey($dispositivo->codestoquelocal)->value('codfilial');
    }

    // cada funcao exige so' o que usa (TASK-400)
    public static function exigirParaAtivar(Dispositivo $dispositivo): void
    {
        $marcadas = array_filter(array_keys(static::FUNCOES), fn ($funcao) => $dispositivo->$funcao);
        if (empty($marcadas)) {
            abort(422, 'O dispositivo ativo precisa de pelo menos uma função: '
                . implode(', ', static::FUNCOES) . '.');
        }
        $obrigatorios = static::OBRIGATORIOS_ATIVAR
            + ($dispositivo->fazNegocio() ? static::OBRIGATORIOS_ATIVAR_NEGOCIO : []);
        $faltam = array_filter($obrigatorios, fn ($campo) => blank($dispositivo->$campo), ARRAY_FILTER_USE_KEY);
        if (!empty($faltam)) {
            abort(422, 'Para o dispositivo ficar ativo, preencha: ' . implode(', ', $faltam) . '.');
        }
        // a fila e' do setor: em setor sem fila o totem nao emite
        if ($dispositivo->tiraSenha()) {
            $setor = Setor::find($dispositivo->codsetor);
            abort_unless($setor?->indicadorfila, 422,
                "O setor {$setor?->setor} não tem fila de senhas. Troque o setor ou desmarque Senhas da Fila.");
        }
    }

    // ativar e' autorizar: os perfis ativos passam a fazer o que as funcoes dele dizem (TASK-46)
    public static function ativar(Dispositivo $dispositivo): Dispositivo
    {
        static::exigirParaAtivar($dispositivo);
        $dispositivo->update(['inativo' => null]);
        return $dispositivo;
    }

    public static function inativar(Dispositivo $dispositivo): Dispositivo
    {
        $dispositivo->update(['inativo' => Carbon::now()]);
        return $dispositivo;
    }

    // grava so' os campos que vieram: quem nao altera o cadastro nem manda (o controller recusa)
    public static function update(Dispositivo $dispositivo, array $data): Dispositivo
    {
        $data = array_intersect_key(
            $data,
            array_flip(array_merge(
                static::CAMPOS_CADASTRO,
                static::CAMPOS_CONFIGURACAO,
                array_keys(static::FUNCOES)
            ))
        );
        foreach (['monitoramento', 'minutosesquecido'] as $campo) {
            if (array_key_exists($campo, $data) && $data[$campo] === '') {
                $data[$campo] = null;
            }
        }
        $dispositivo->fill($data);
        if ($dispositivo->minutosesquecido === null) {
            $dispositivo->minutosesquecido = 120;
        }
        if ($dispositivo->minutosesquecido < 10) {
            abort(422, 'O tempo para considerar o negócio esquecido precisa ser de pelo menos 10 minutos!');
        }
        if (!empty($dispositivo->codportador)) {
            $portador = Portador::findOrFail($dispositivo->codportador);
            if ($portador->tipo !== Portador::TIPO_ESPECIE) {
                abort(422, "O portador {$portador->portador} não é em espécie!");
            }
            // gaveta de outra filial e' permitida (TASK-292): o xerox da Centro vende pela FDF e o
            // dinheiro entra no caixa da loja. O cadastro avisa que a gaveta e' de outra filial
        }
        // trocar a funcao do que ja' esta' ativo pede o mesmo que ativar (TASK-400)
        if (!$dispositivo->inativo && $dispositivo->isDirty(array_keys(static::FUNCOES))) {
            static::exigirParaAtivar($dispositivo);
        }
        $dispositivo->save();
        return $dispositivo;
    }

    // Os 20 registros mais recentes do dispositivo, somando os perfis dele, para a pagina dele. O
    // lateral pega os 20 de cada perfil pelos indices (coddispositivoperfil, data) e so' depois
    // junta: com um "in" o Postgres leria tudo dos perfis para ordenar
    public static function registros(int $coddispositivo): array
    {
        $params = ['coddispositivo' => $coddispositivo];

        $negocios = DB::select('
            select
                n.codnegocio, n.lancamento, n.valortotal, n.codnegociostatus,
                ns.negociostatus, nat.naturezaoperacao, p.fantasia, u.usuario
            from tbldispositivoperfil dp
            cross join lateral (
                select * from tblnegocio x
                where x.coddispositivoperfil = dp.coddispositivoperfil
                order by x.lancamento desc
                limit 20
            ) n
            inner join tblnegociostatus ns on (ns.codnegociostatus = n.codnegociostatus)
            inner join tblnaturezaoperacao nat on (nat.codnaturezaoperacao = n.codnaturezaoperacao)
            left join tblpessoa p on (p.codpessoa = n.codpessoa)
            left join tblusuario u on (u.codusuario = n.codusuario)
            where dp.coddispositivo = :coddispositivo
            order by n.lancamento desc, n.codnegocio desc
            limit 20
        ', $params);

        $pagamentos = DB::select('
            select
                pg.codpagamento, pg.transacao, pg.meio, pg.estado, abs(pg.total) as total, pg.valortroco,
                pg.parcelas, pg.codpixcob, pg.codnegocio, p.fantasia
            from tbldispositivoperfil dp
            cross join lateral (
                select * from tblpagamento x
                where x.coddispositivoperfil = dp.coddispositivoperfil
                order by x.transacao desc
                limit 20
            ) pg
            left join tblpessoa p on (p.codpessoa = pg.codpessoa)
            where dp.coddispositivo = :coddispositivo
            order by pg.transacao desc, pg.codpagamento desc
            limit 20
        ', $params);
        foreach ($pagamentos as $pag) {
            $pag->estadodescricao = PagamentoService::ESTADOS[$pag->estado] ?? $pag->estado;
        }

        $ocorrencias = OcorrenciaService::listar(
            'o.coddispositivoperfil in (
                select x.coddispositivoperfil from tbldispositivoperfil x where x.coddispositivo = :coddispositivo
            )',
            $params,
            'o.criacao desc, o.codocorrencia desc',
            20
        );

        $localizacoes = DB::select('
            select
                l.coddispositivoperfillocalizacao, l.criacao, l.alteracao, l.sincronizacoes, host(l.ip) as ip,
                l.latitude, l.longitude, l.precisao, dp.coddispositivoperfil, dp.apelido as perfil
            from tbldispositivoperfil dp
            inner join tbldispositivoperfillocalizacao l on (l.coddispositivoperfil = dp.coddispositivoperfil)
            where dp.coddispositivo = :coddispositivo
            order by l.alteracao desc nulls last, l.coddispositivoperfillocalizacao desc
            limit 20
        ', $params);

        return [
            'negocios' => $negocios,
            'pagamentos' => $pagamentos,
            'ocorrencias' => $ocorrencias,
            'localizacoes' => $localizacoes,
        ];
    }
}
