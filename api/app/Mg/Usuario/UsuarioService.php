<?php

namespace Mg\Usuario;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mg\MgService;
use Mg\Pessoa\Pessoa;

class UsuarioService extends MgService
{
    public static function detalhes($id): Usuario
    {
        return Usuario::findOrFail($id);
    }

    public static function pesquisar(?array $filter = null, ?array $sort = null, ?array $fields = null)
    {
        $qry = Usuario::query();

        if (!empty($filter['inativo'])) {
            if ($filter['inativo'] == 1) {
                $qry->whereNull('tblusuario.inativo');
            } elseif ($filter['inativo'] == 2) {
                $qry->whereNotNull('tblusuario.inativo');
            }
        }

        if (!empty($filter['usuario'])) {
            foreach (explode(' ', trim($filter['usuario'])) as $palavra) {
                if (!empty($palavra)) {
                    $qry->where('usuario', 'ilike', "%$palavra%");
                }
            }
        }

        if (!empty($filter['grupo'])) {
            $qry->whereIn('codusuario', function ($qry2) use ($filter) {
                $qry2->select('codusuario')
                    ->from('tblgrupousuariousuario')
                    ->where('codgrupousuario', $filter['grupo']);
            });
        }

        $qry = self::qryOrdem($qry, $sort);
        $qry = self::qryColunas($qry, $fields);
        return $qry;
    }

    public static function buscaGrupoPermissoes(int $codusuario): array
    {
        $sql = '
            select guu.codgrupousuariousuario, gu.grupousuario, gu.codgrupousuario, fi.filial, guu.codfilial
            from tblgrupousuariousuario guu
            inner join tblgrupousuario gu on (gu.codgrupousuario = guu.codgrupousuario)
            inner join tblfilial fi on (fi.codfilial = guu.codfilial)
            where guu.codusuario = :codusuario
        ';
        return DB::select($sql, ['codusuario' => $codusuario]);
    }

    public static function gruposDoUsuario(int $codusuario): array
    {
        static $cache = [];
        if (isset($cache[$codusuario])) {
            return $cache[$codusuario];
        }
        $rows = DB::select(
            'select distinct gu.grupousuario
               from tblgrupousuariousuario guu
               inner join tblgrupousuario gu on gu.codgrupousuario = guu.codgrupousuario
              where guu.codusuario = :codusuario',
            ['codusuario' => $codusuario]
        );
        return $cache[$codusuario] = array_map(fn ($r) => $r->grupousuario, $rows);
    }

    public static function temGrupo(int $codusuario, string $grupo): bool
    {
        return in_array($grupo, self::gruposDoUsuario($codusuario), true);
    }

    public static function filiaisDoUsuarioNoGrupo(int $codusuario, string $grupo): array
    {
        $rows = DB::select(
            'select guu.codfilial
               from tblgrupousuariousuario guu
               inner join tblgrupousuario gu on gu.codgrupousuario = guu.codgrupousuario
              where guu.codusuario = :codusuario
                and gu.grupousuario = :grupo
                and guu.codfilial is not null',
            ['codusuario' => $codusuario, 'grupo' => $grupo]
        );
        return array_map(fn ($r) => (int) $r->codfilial, $rows);
    }

    /**
     * @return bool Se alguma permissão foi de fato adicionada ou removida.
     */
    public static function atualizaPermissoes(Usuario $usuario, array $permissoes): bool
    {
        $houveMudanca = false;
        foreach ($permissoes as $codgrupousuario => $filiais) {
            foreach ($filiais as $codfilial => $value) {
                $existe = $usuario->GrupoUsuarioUsuarioS()
                    ->where('codgrupousuario', $codgrupousuario)
                    ->where('codfilial', $codfilial)
                    ->count();
                if ((!$value && $existe) || ($value && !$existe)) {
                    static::confereGrupoAdministrador((int) $codgrupousuario);
                }
                if (!$value && $existe) {
                    $usuario->GrupoUsuarioUsuarioS()
                        ->where('codgrupousuario', $codgrupousuario)
                        ->where('codfilial', $codfilial)
                        ->delete();
                    $houveMudanca = true;
                } elseif ($value && !$existe) {
                    GrupoUsuarioUsuario::create([
                        'codusuario' => $usuario->codusuario,
                        'codgrupousuario' => $codgrupousuario,
                        'codfilial' => $codfilial,
                    ]);
                    $houveMudanca = true;
                }
            }
        }
        return $houveMudanca;
    }

    /**
     * As filiais do usuário num grupo, de uma vez (a janela do grupo no detalhe do usuário,
     * TASK-99): as que vierem ficam, as outras saem; sem nenhuma, o usuário sai do grupo.
     */
    public static function definirFiliaisDoGrupo(Usuario $usuario, int $codgrupousuario, array $filiais): Usuario
    {
        $permissoes = [];
        $atuais = $usuario->GrupoUsuarioUsuarioS()
            ->where('codgrupousuario', $codgrupousuario)
            ->pluck('codfilial');
        foreach ($atuais as $codfilial) {
            $permissoes[$codfilial] = false;
        }
        foreach ($filiais as $codfilial) {
            $permissoes[(int) $codfilial] = true;
        }
        if (static::atualizaPermissoes($usuario, [$codgrupousuario => $permissoes])) {
            $usuario->touch();
        }
        return $usuario;
    }

    /**
     * Colaborador desligado (todas as rescisões até hoje) ou pessoa com o cadastro inativo
     * (TASK-99): o usuário dela que continua ativo vira aviso no detalhe do usuário e no da
     * pessoa. Só avisa; quem inativa é o Inativar do usuário. Null quando não é o caso.
     */
    public static function desligamento(Pessoa $pessoa): ?array
    {
        $hoje = now()->toDateString();
        $colaboradores = $pessoa->ColaboradorS()->get(['rescisao']);
        $desligado = $colaboradores->isNotEmpty() && $colaboradores->every(
            fn ($c) => $c->rescisao && $c->rescisao->toDateString() <= $hoje
        );
        if (!$desligado && !$pessoa->inativo) {
            return null;
        }
        return [
            'rescisao' => $desligado ? $colaboradores->max('rescisao')->format('Y-m-d') : null,
            'pessoainativo' => $pessoa->inativo?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * O destino fica com os mesmos grupos, filiais e papéis nos portadores da origem,
     * substituindo o que tinha (o copiar permissões do detalhe do usuário, TASK-99). Valem as
     * mesmas travas de sempre: o grupo Administrador só um Administrador dá ou tira, e o papel
     * no portador só o gestor dele altera. O que ficou como estava por isso volta como aviso.
     */
    public static function copiarPermissoes(Usuario $origem, Usuario $destino): array
    {
        $avisos = [];
        $codadmin = static::codgrupoAdministrador();

        $permissoes = [];
        foreach ($destino->GrupoUsuarioUsuarioS()->get() as $guu) {
            $permissoes[$guu->codgrupousuario][$guu->codfilial] = false;
        }
        foreach ($origem->GrupoUsuarioUsuarioS()->get() as $guu) {
            $permissoes[$guu->codgrupousuario][$guu->codfilial] = true;
        }

        if (isset($permissoes[$codadmin]) && !Autorizador::pode([])) {
            $atuais = $destino->GrupoUsuarioUsuarioS()->where('codgrupousuario', $codadmin)->count();
            $marcadas = count(array_filter($permissoes[$codadmin]));
            if ($atuais !== $marcadas || in_array(false, $permissoes[$codadmin], true)) {
                $avisos[] = 'O grupo Administrador ficou como estava: só um Administrador dá ou tira.';
            }
            unset($permissoes[$codadmin]);
        }

        if (static::atualizaPermissoes($destino, $permissoes)) {
            $destino->touch();
        }

        $pulados = \Mg\Portador\PortadorUsuarioService::copiar($origem->codusuario, $destino->codusuario);
        if ($pulados) {
            $avisos[] = 'Ficaram como estavam, porque só o gestor altera: ' . implode(', ', $pulados) . '.';
        }

        return $avisos;
    }

    public static function codgrupoAdministrador(): ?int
    {
        static $cod = null;
        return $cod ??= GrupoUsuario::where('grupousuario', 'Administrador')->value('codgrupousuario');
    }

    /**
     * Usuário e grupos são do Administrador e do RH, mas o grupo Administrador só um
     * Administrador dá ou tira (TASK-99).
     */
    public static function confereGrupoAdministrador(int $codgrupousuario): void
    {
        if ($codgrupousuario === static::codgrupoAdministrador() && !Autorizador::pode([])) {
            abort(403, 'Só um Administrador dá ou tira o grupo Administrador.');
        }
    }

    /**
     * A senha de um Administrador só outro Administrador troca; o RH troca a dos outros.
     */
    public static function confereTrocaDeSenha(Usuario $usuario): void
    {
        if (static::temGrupo($usuario->codusuario, 'Administrador') && !Autorizador::pode([])) {
            abort(403, 'A senha de um Administrador só outro Administrador troca.');
        }
    }

    public static function updateUsuario(Usuario $usuario, array $data): Usuario
    {
        $usuario->fill($data);
        $usuario->save();
        // As permissões vivem em tblgrupousuariousuario. Se só elas mudarem, o
        // model do usuário não fica dirty, o Eloquent nem chega a gravar e o
        // audit trail (alteracao/codusuarioalteracao) ficaria pra trás.
        if (static::atualizaPermissoes($usuario, $data['permissoes'] ?? [])) {
            $usuario->touch();
        }
        return $usuario;
    }

    /**
     * Único ponto que grava a senha (sempre com hash). O CRUD de usuário
     * (store/update) nunca toca na senha — ela só muda por aqui, via os
     * endpoints dedicados de alteração de senha (próprio usuário / admin).
     */
    public static function definirSenha(Usuario $usuario, string $senha): Usuario
    {
        $usuario->senha = bcrypt($senha);
        $usuario->save();
        return $usuario;
    }

    public static function create(array $data): Usuario
    {
        $usuario = new Usuario($data);
        if (!empty($data['senha'])) {
            $usuario->senha = bcrypt($data['senha']);
        }
        $usuario->save();
        static::atualizaPermissoes($usuario, $data['permissoes'] ?? []);
        return $usuario;
    }

    /**
     * Usuário gerado pelo RH na tela da pessoa física (TASK-99): o RH cadastra a pessoa e
     * já gera o login dela. Nasce sem grupo, porque Meu Painel, Minha Escala, Meus
     * documentos e o ponto já abrem para qualquer login; o que faltar se ajusta depois no
     * cadastro do usuário. Quem já tem usuário, mesmo inativo, não ganha outro: reativa.
     */
    public static function confereGerarDaPessoa(Pessoa $pessoa): void
    {
        if (!$pessoa->fisica) {
            abort(422, 'Só pessoa física tem o usuário gerado pela tela da pessoa.');
        }
        $existente = Usuario::where('codpessoa', $pessoa->codpessoa)->orderBy('codusuario')->first();
        if ($existente) {
            abort(422, "{$pessoa->fantasia} já tem o usuário {$existente->usuario}"
                . ($existente->inativo ? ', inativo: reative pelo cadastro do usuário.' : '.'));
        }
        // gerar aqui criaria na hora o usuário ativo de desligado que o aviso aponta
        $desligamento = static::desligamento($pessoa);
        if ($desligamento) {
            abort(422, $desligamento['rescisao']
                ? "{$pessoa->fantasia} foi desligado(a): não se gera usuário."
                : "Cadastro de {$pessoa->fantasia} inativo: reative a pessoa para gerar o usuário.");
        }
    }

    public static function sugestaoDaPessoa(Pessoa $pessoa): array
    {
        static::confereGerarDaPessoa($pessoa);
        return [
            'usuario' => static::sugereUsuario($pessoa->pessoa),
            'senhas' => static::sugereSenhas($pessoa),
        ];
    }

    public static function geraDaPessoa(Pessoa $pessoa, string $usuario, string $senha): Usuario
    {
        static::confereGerarDaPessoa($pessoa);
        return static::create([
            'usuario' => $usuario,
            'senha' => $senha,
            'codpessoa' => $pessoa->codpessoa,
        ]);
    }

    /**
     * O primeiro nome; se já existe ou não cabe entre 4 e 20 letras (o cadastro do usuário),
     * nome.sobrenome, do último sobrenome para o primeiro; se nenhum serve, o primeiro nome
     * com um número.
     */
    public static function sugereUsuario(string $nome): string
    {
        $palavras = static::palavrasDoNome($nome);
        if (empty($palavras)) {
            return '';
        }
        $primeiro = array_shift($palavras);
        $candidatos = [$primeiro];
        // Junior, Filho, Neto e Sobrinho não são sobrenome: joao.goncalves, e não joao.junior
        $sufixos = ['junior', 'jr', 'filho', 'neto', 'sobrinho'];
        $sobrenomes = array_filter($palavras, fn ($p) => !in_array($p, $sufixos, true));
        foreach (array_reverse($sobrenomes) as $sobrenome) {
            $candidatos[] = "{$primeiro}.{$sobrenome}";
        }
        foreach ($candidatos as $candidato) {
            $tamanho = strlen($candidato);
            if ($tamanho >= 4 && $tamanho <= 20 && !static::usuarioExiste($candidato)) {
                return $candidato;
            }
        }
        $base = substr($primeiro, 0, 17);
        $i = 2;
        while (static::usuarioExiste("{$base}{$i}")) {
            $i++;
        }
        return "{$base}{$i}";
    }

    /**
     * Senhas de 8 caracteres com pedaços sorteados que a pessoa reconhece: o começo de um
     * nome dela ou da mãe, e o dia, o mês ou o ano do nascimento ou um trecho do CPF.
     * Sorteados, e não fórmula fixa, porque CPF, nascimento e filiação aparecem na tela da
     * pessoa para muita gente.
     */
    public static function sugereSenhas(Pessoa $pessoa, int $quantas = 3): array
    {
        $letras = array_values(array_unique(array_merge(
            static::palavrasDoNome($pessoa->pessoa),
            static::palavrasDoNome($pessoa->mae ?? '')
        )));

        $numeros = [];
        if ($pessoa->nascimento) {
            $numeros[] = $pessoa->nascimento->format('d');
            $numeros[] = $pessoa->nascimento->format('m');
            $numeros[] = $pessoa->nascimento->format('Y');
            $numeros[] = $pessoa->nascimento->format('y');
        }
        $cpf = preg_replace('/\D/', '', $pessoa->cnpj ?? '');
        for ($i = 0; $i + 4 <= strlen($cpf); $i++) {
            $numeros[] = substr($cpf, $i, 2);
            $numeros[] = substr($cpf, $i, 4);
        }

        $senhas = [];
        for ($tentativa = 0; count($senhas) < $quantas && $tentativa < 100; $tentativa++) {
            $senhas[static::montaSenha($letras, $numeros)] = true;
        }
        return array_keys($senhas);
    }

    /**
     * Alterna pedaço de letras e de números, começando por um ou outro, até dar 8. Os dois
     * primeiros pedaços têm no máximo 4 cada, então sempre entra letra e número.
     */
    private static function montaSenha(array $letras, array $numeros): string
    {
        $senha = '';
        $vezDaLetra = random_int(0, 1) === 1;
        while (strlen($senha) < 8) {
            if ($vezDaLetra) {
                $senha .= empty($letras)
                    ? chr(random_int(97, 122)) . chr(random_int(97, 122))
                    : substr($letras[random_int(0, count($letras) - 1)], 0, random_int(2, 4));
            } else {
                $senha .= empty($numeros)
                    ? (string) random_int(10, 99)
                    : $numeros[random_int(0, count($numeros) - 1)];
            }
            $vezDaLetra = !$vezDaLetra;
        }
        return substr($senha, 0, 8);
    }

    /**
     * As palavras do nome em minúsculas, sem acento, sem os de/da/dos.
     */
    private static function palavrasDoNome(string $nome): array
    {
        $ligacoes = ['de', 'da', 'do', 'das', 'dos', 'e', 'di', 'du', 'del'];
        $palavras = preg_split('/[^a-z]+/', strtolower(Str::ascii($nome)), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_filter(
            $palavras,
            fn ($p) => strlen($p) >= 2 && !in_array($p, $ligacoes, true)
        ));
    }

    private static function usuarioExiste(string $usuario): bool
    {
        return Usuario::whereRaw('lower(usuario) = ?', [strtolower($usuario)])->exists();
    }
}
