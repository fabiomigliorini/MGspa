<?php

namespace Mg\Dispositivo;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Estoque\EstoqueLocal;
use Mg\Filial\SetorService;
use Mg\Pdv\PdvService;
use Mg\Usuario\Autorizador;

/**
 * Os dispositivos e os perfis do Chrome deles (TASK-401), em v1/pdv/dispositivo. O cadastro e a
 * sincronizacao sao do perfil que esta' chamando; o MGpos (Gertec) e o Agro usam os dois.
 */
class DispositivoController
{
    const RELACOES = [
        'EstoqueLocal.Filial',
        'Setor.UnidadeNegocio.Filial',
        'Portador.Filial',
        'NaturezaOperacao',
        'Maquineta',
        'PortadorPix',
        'Impressora',
        'DispositivoPerfilS',
        'DispositivoPerfilS.UltimaLocalizacao',
        'DispositivoPerfilS.UsuarioCriacao:codusuario,usuario',
    ];

    // ---- o perfil que esta' chamando ----

    private function validarPerfil(Request $request): void
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'desktop' => 'required|boolean',
            'navegador' => 'required',
            'versaonavegador' => 'required',
            'plataforma' => 'required',
        ]);
    }

    public function cadastrar(Request $request)
    {
        $this->validarPerfil($request);
        // o perfil e a 1a linha do historico de localizacao juntos
        $perfil = DB::transaction(fn () => DispositivoService::cadastrar(
            $request->uuid,
            $request->ip(),
            $request->latitude,
            $request->longitude,
            $request->precisao,
            $request->desktop,
            $request->navegador,
            $request->versaonavegador,
            $request->plataforma
        ));
        $ret = (new MeuPerfilResource($perfil))->resolve($request);
        // o app MGpos instalado no Gertec le' o codigo por este nome, de antes da TASK-401
        $ret['codpdv'] = $perfil->coddispositivoperfil;
        return ['data' => $ret];
    }

    public function sincronizar(Request $request)
    {
        $this->validarPerfil($request);
        $perfil = DB::transaction(fn () => DispositivoService::atualizarPerfil(
            $request->uuid,
            $request->ip(),
            $request->latitude,
            $request->longitude,
            $request->precisao,
            $request->desktop,
            $request->navegador,
            $request->versaonavegador,
            $request->plataforma
        ));
        return new MeuPerfilResource($perfil);
    }

    // fim da sincronizacao: sem usuario (quiosque), autoriza pelo perfil (middleware `pdv`)
    public function sincronizacaoCompleta(Request $request)
    {
        $request->validate(['completa' => 'required|date']);
        $perfil = $request->attributes->get('pdv');
        return new MeuPerfilResource(DispositivoService::sincronizacaoCompleta($perfil, $request->completa));
    }

    // ---- os dispositivos ----

    public function index(Request $request)
    {
        // Administrador ve todos; Gerente, os da filial dele: a da unidade de negocio do setor
        // (TASK-292), nao a fiscal do local de estoque. O xerox da Centro na FDF e' da Centro
        $filiais = DispositivoAutorizador::filiais();
        if ($filiais === []) {
            abort(403, 'Só Administrador ou Gerente!');
        }
        $query = Dispositivo::with(static::RELACOES)->orderBy('apelido')->orderBy('coddispositivo');
        if ($filiais !== null) {
            $query->whereHas('Setor.UnidadeNegocio', fn ($q) => $q->whereIn('codfilial', $filiais));
        }
        // o do dispositivo ou o de um perfil dele
        if ($request->apelido) {
            $query->where(fn ($q) => $q
                ->where('apelido', 'ilike', "%{$request->apelido}%")
                ->orWhereHas('DispositivoPerfilS', fn ($p) => $p->where('apelido', 'ilike', "%{$request->apelido}%")));
        }
        if ($request->codfilial) {
            // a mesma do Dispositivo::filialDispositivo: a do local em quem faz negocio, a do setor nos
            // outros (TASK-400)
            $daFilial = fn ($q) => $q->where('codfilial', $request->codfilial);
            $query->where(fn ($q) => $q
                ->where(fn ($p) => $p->whereRaw('(pdv or quiosque)')->whereHas('EstoqueLocal', $daFilial))
                ->orWhere(fn ($p) => $p->whereRaw('not (pdv or quiosque)')
                    ->whereHas('Setor.UnidadeNegocio', $daFilial)));
        }
        // sem status, so' os ativos
        match ($request->status) {
            'inativo' => $query->whereNotNull('inativo'),
            'todos' => null,
            default => $query->whereNull('inativo'),
        };
        // no historico: acha tambem quem ja usou o IP
        if ($request->ip) {
            $query->whereHas('DispositivoPerfilS.DispositivoPerfilLocalizacaoS',
                fn ($q) => $q->whereRaw('host(ip) ilike ?', ["%{$request->ip}%"]));
        }
        // o codigo que aparece na tela e' o do perfil. O uuid nao sai na lista nem filtra: e' a
        // senha dele (TASK-197)
        if ($request->coddispositivoperfil) {
            $query->whereHas('DispositivoPerfilS',
                fn ($q) => $q->where('coddispositivoperfil', (int) $request->coddispositivoperfil));
        }
        if ($request->codsetor) {
            $query->where('codsetor', $request->codsetor);
        }
        return DispositivoResource::collection($query->get());
    }

    public function show(Request $request, $coddispositivo)
    {
        $dispositivo = Dispositivo::with(static::RELACOES)->findOrFail($coddispositivo);
        $uuid = PdvService::uuid($request);
        DispositivoAutorizador::autorizarVer($dispositivo, $uuid);
        // a tela so' mostra os botoes; quem garante e' cada rota. Sem login (quiosque) a
        // pagina so' mostra: toda acao exige usuario
        $logado = !empty(Auth::user() ?? Auth::guard('api')->user());
        $gestor = $logado && DispositivoAutorizador::pode(DispositivoService::filialGerencial($dispositivo));
        return (new DispositivoResource($dispositivo))->additional(['pode' => [
            'editar' => $gestor || ($logado && DispositivoAutorizador::proprio($dispositivo, $uuid)),
            'cadastro' => $gestor,
            'ativar' => $logado && DispositivoAutorizador::administrador(),
        ]]);
    }

    public function registros(Request $request, $coddispositivo)
    {
        $dispositivo = Dispositivo::findOrFail($coddispositivo);
        DispositivoAutorizador::autorizarVer($dispositivo, PdvService::uuid($request));
        return response()->json(DispositivoService::registros($dispositivo->coddispositivo));
    }

    // Editar o dispositivo (TASK-46): Administrador ou Gerente da filial alteram tudo; o
    // proprio dispositivo, so' a configuracao (os padroes dos negocios dele)
    public function update(DispositivoRequest $request, $coddispositivo)
    {
        $dispositivo = Dispositivo::findOrFail($coddispositivo);
        $dados = $request->validated();
        // a filial fiscal do dispositivo e' a do local de estoque (TASK-257): trocar o local pode
        // trocar a filial. Sem carregar a relacao, que ficaria com o local antigo na resposta
        $atual = EstoqueLocal::find($dispositivo->codestoquelocal)?->codfilial;
        // o que nao faz negocio pode nao ter local (TASK-400)
        $codfilial = EstoqueLocal::find($dados['codestoquelocal'] ?? null)?->codfilial;
        // quem manda e' o gerente da filial da unidade do setor (TASK-292): o xerox da Centro vai
        // para a FDF (local) e continua com o gerente da Centro
        $gerencialAtual = DispositivoService::filialGerencial($dispositivo);
        $gerencialNova = SetorService::filial($dados['codsetor'] ?? $dispositivo->codsetor) ?? $codfilial;
        if (DispositivoAutorizador::pode($gerencialAtual)) {
            // Gerente nao manda o dispositivo para filial onde nao e' gerente
            if ($gerencialNova != $gerencialAtual) {
                DispositivoAutorizador::autorizar($gerencialNova);
            }
        } elseif (DispositivoAutorizador::proprio($dispositivo, PdvService::uuid($request))) {
            if ($request->hasAny(DispositivoService::CAMPOS_CADASTRO)) {
                abort(403, 'Só Administrador ou Gerente da filial altera o cadastro do dispositivo!');
            }
            if ($codfilial != $atual) {
                abort(403, 'Local de estoque de outra filial muda a filial do dispositivo: só Administrador ou Gerente!');
            }
        } else {
            abort(403, 'Só Administrador, Gerente da filial ou o próprio dispositivo!');
        }
        // as funcoes (TASK-400): so' Administrador; mandar o valor que ja' tem passa
        foreach (DispositivoService::FUNCOES as $funcao => $nome) {
            if (
                array_key_exists($funcao, $dados)
                && (bool) $dados[$funcao] !== (bool) $dispositivo->$funcao
                && !Autorizador::pode([])
            ) {
                abort(403, "Só Administrador altera a função {$nome} do dispositivo!");
            }
        }
        DB::transaction(fn () => DispositivoService::update($dispositivo, $dados));
        return static::resposta($dispositivo->coddispositivo);
    }

    public function ativar($coddispositivo)
    {
        DispositivoAutorizador::autorizarAdministrador('Só Administrador ativa ou inativa o dispositivo!');
        DB::transaction(fn () => DispositivoService::ativar(Dispositivo::findOrFail($coddispositivo)));
        return static::resposta($coddispositivo);
    }

    public function inativar($coddispositivo)
    {
        DispositivoAutorizador::autorizarAdministrador('Só Administrador ativa ou inativa o dispositivo!');
        DB::transaction(fn () => DispositivoService::inativar(Dispositivo::findOrFail($coddispositivo)));
        return static::resposta($coddispositivo);
    }

    // ---- os perfis: as acoes devolvem o dispositivo, com os perfis em dia ----

    // Os perfis que ainda nao sao de nenhum dispositivo (TASK-401). Os ativos aguardam a liberacao;
    // os inativos foram dispensados, ou sao cadastros antigos que nao tinham apelido
    public function perfis(Request $request)
    {
        DispositivoAutorizador::autorizarAdministrador('Só Administrador libera o perfil!');
        $query = DispositivoPerfil::with(DispositivoPerfilResource::RELACOES)
            ->whereNull('coddispositivo')
            ->orderByDesc('criacao')
            ->orderByDesc('coddispositivoperfil');
        match ($request->status) {
            'inativo' => $query->whereNotNull('inativo'),
            'todos' => null,
            default => $query->whereNull('inativo'),
        };
        return DispositivoPerfilResource::collection($query->get());
    }

    public function liberarPerfil(DispositivoPerfilLiberarRequest $request, $coddispositivoperfil)
    {
        DispositivoAutorizador::autorizarAdministrador('Só Administrador libera o perfil!');
        $perfil = DB::transaction(fn () => DispositivoService::liberar(
            DispositivoPerfil::lockForUpdate()->findOrFail($coddispositivoperfil),
            $request->validated()
        ));
        return static::resposta($perfil->coddispositivo);
    }

    public function updatePerfil(Request $request, $coddispositivoperfil)
    {
        $dados = $request->validate(
            ['apelido' => 'nullable|string|max:100'],
            ['apelido.max' => 'O apelido do perfil tem no máximo 100 caracteres.']
        );
        $perfil = static::perfilLiberado($coddispositivoperfil);
        DispositivoAutorizador::autorizar(DispositivoService::filialGerencial($perfil->Dispositivo));
        DB::transaction(fn () => DispositivoService::alterarPerfil($perfil, $dados['apelido'] ?? null));
        return static::resposta($perfil->coddispositivo);
    }

    // devolve o dispositivo de onde o perfil saiu, que e' a pagina aberta
    public function moverPerfil(Request $request, $coddispositivoperfil)
    {
        DispositivoAutorizador::autorizarAdministrador('Só Administrador move o perfil!');
        $dados = $request->validate(
            ['coddispositivo' => 'required|integer|exists:tbldispositivo,coddispositivo'],
            ['coddispositivo.required' => 'Escolha o dispositivo.', 'coddispositivo.exists' => 'Dispositivo não encontrado.']
        );
        $perfil = static::perfilLiberado($coddispositivoperfil);
        $origem = $perfil->coddispositivo;
        DB::transaction(fn () => DispositivoService::moverPerfil($perfil, (int) $dados['coddispositivo']));
        return static::resposta($origem);
    }

    public function ativarPerfil($coddispositivoperfil)
    {
        DispositivoAutorizador::autorizarAdministrador('Só Administrador ativa ou inativa o perfil!');
        $perfil = static::perfilLiberado($coddispositivoperfil);
        DB::transaction(fn () => DispositivoService::ativarPerfil($perfil));
        return static::resposta($perfil->coddispositivo);
    }

    // o que aguarda liberacao tambem: dispensa o cadastro feito por engano
    public function inativarPerfil($coddispositivoperfil)
    {
        DispositivoAutorizador::autorizarAdministrador('Só Administrador ativa ou inativa o perfil!');
        $perfil = DispositivoPerfil::findOrFail($coddispositivoperfil);
        DB::transaction(fn () => DispositivoService::inativarPerfil($perfil));
        return $perfil->coddispositivo
            ? static::resposta($perfil->coddispositivo)
            : new DispositivoPerfilResource($perfil);
    }

    private static function perfilLiberado($coddispositivoperfil): DispositivoPerfil
    {
        $perfil = DispositivoPerfil::findOrFail($coddispositivoperfil);
        abort_unless($perfil->coddispositivo, 422, 'O perfil ainda não foi liberado.');
        return $perfil;
    }

    private static function resposta($coddispositivo): DispositivoResource
    {
        return new DispositivoResource(Dispositivo::with(static::RELACOES)->findOrFail($coddispositivo));
    }
}
