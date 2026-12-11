<?php

namespace Mg\Escala;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mg\Usuario\UsuarioService;

/**
 * Escala de folgas (doc-10): cria o usuário de cada colaborador ativo que ainda
 * não tem, para ele ver a escala e dar o ciente no Meu Painel (Minha escala).
 * Meu Painel é de qualquer usuário autenticado: não precisa de grupo.
 *
 * Login: o primeiro nome, minúsculo e sem acento ("ingrid"). Se já existe ou se
 * repete no lote, primeiro.último ("ingrid.ferreira"); se ainda assim repete,
 * com o codpessoa no fim.
 *
 * Senha inicial: as duas primeiras letras do primeiro nome, minúsculas e sem
 * acento, mais os 6 primeiros dígitos do CPF. O colaborador troca no perfil.
 * Quem já tem usuário não é tocado.
 */
class EscalaUsuariosCommand extends Command
{
    protected $signature = 'escala:usuarios {--simular : Só lista quem ganharia usuário, sem gravar}';

    protected $description = 'Cria o usuário dos colaboradores ativos que ainda não têm, com a senha inicial (doc-10)';

    public function handle(): int
    {
        $cols = DB::select("
            SELECT DISTINCT ON (c.codpessoa) c.codpessoa, c.codfilial, p.pessoa, p.cnpj
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE c.contratacao <= current_date
              AND (c.rescisao IS NULL OR c.rescisao >= current_date)
              AND NOT EXISTS (SELECT 1 FROM tblusuario u WHERE u.codpessoa = c.codpessoa)
            ORDER BY c.codpessoa, c.contratacao DESC
        ");

        $existentes = array_flip(array_map(
            fn($u) => mb_strtolower($u->usuario),
            DB::select('SELECT usuario FROM tblusuario')
        ));

        $criar = [];
        $semSenha = [];
        foreach ($cols as $c) {
            $senha = static::senhaInicial($c->pessoa, $c->cnpj);
            if (!$senha) {
                $semSenha[] = [$c->codpessoa, $c->pessoa];
                continue;
            }
            $palavras = static::palavras($c->pessoa);
            $c->primeiro = $palavras[0] ?? '';
            $c->ultimo = end($palavras) ?: '';
            $c->senha = $senha;
            $criar[] = $c;
        }

        // primeiro → primeiro.último → com o codpessoa, quando já existe ou repete no lote
        $quantos = array_count_values(array_map(fn($c) => $c->primeiro, $criar));
        foreach ($criar as $c) {
            $c->login = isset($existentes[$c->primeiro]) || $quantos[$c->primeiro] > 1
                ? "{$c->primeiro}.{$c->ultimo}"
                : $c->primeiro;
        }
        $quantos = array_count_values(array_map(fn($c) => $c->login, $criar));
        foreach ($criar as $c) {
            if (isset($existentes[$c->login]) || $quantos[$c->login] > 1) {
                $c->login .= $c->codpessoa;
            }
        }
        usort($criar, fn($a, $b) => strcmp($a->login, $b->login));

        if (!$this->option('simular')) {
            DB::transaction(function () use ($criar) {
                foreach ($criar as $c) {
                    UsuarioService::create([
                        'usuario' => $c->login,
                        'codpessoa' => (int) $c->codpessoa,
                        'codfilial' => (int) $c->codfilial,
                        'senha' => $c->senha,
                    ]);
                }
            });
        }

        $this->table(['Usuário', 'Colaborador'], array_map(fn($c) => [$c->login, $c->pessoa], $criar));
        $this->info(($this->option('simular') ? 'Seriam criados: ' : 'Criados: ') . count($criar));
        if ($semSenha) {
            $this->warn('Sem CPF ou nome para a senha inicial, ficaram de fora:');
            $this->table(['codpessoa', 'Colaborador'], $semSenha);
        }
        return 0;
    }

    /** As duas primeiras letras do primeiro nome + os 6 primeiros dígitos do CPF; null se faltar. */
    public static function senhaInicial(string $nome, ?string $cpf): ?string
    {
        $letras = substr(static::palavras($nome)[0] ?? '', 0, 2);
        $digitos = preg_replace('/\D/', '', (string) $cpf);
        if (strlen($letras) < 2 || $digitos === '' || strlen($digitos) > 11 || (int) $digitos === 0) {
            return null;
        }
        return $letras . substr(str_pad($digitos, 11, '0', STR_PAD_LEFT), 0, 6);
    }

    /** Palavras do nome, minúsculas, sem acento e só com letras. */
    private static function palavras(string $nome): array
    {
        $ret = [];
        foreach (preg_split('/\s+/', trim($nome)) as $p) {
            $p = preg_replace('/[^a-z]/', '', strtolower(Str::ascii($p)));
            if ($p !== '') {
                $ret[] = $p;
            }
        }
        return $ret;
    }
}
