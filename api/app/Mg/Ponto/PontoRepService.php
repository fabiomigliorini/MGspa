<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;

/**
 * O REP-P (TASK-313, Portaria 671 art. 78 e Anexo IX): o aparelho da loja é o
 * coletor, o servidor é o REP-P. Cada registro vai para o ARP (tblpontoregistro) já
 * na linha do AFD, com o NSR do empregador (Anexo IX, obs. do item 6), e nunca muda.
 *
 * Leiaute do AFD versão 004 (gov.br, 31/07/2026): 1 cabeçalho, 2 empresa, 5 empregado,
 * 7 marcação do REP-P, 9 trailer e a linha da assinatura (o .p7s vai à parte).
 * O 2 e o 5 se gravam na batida: o 2 na primeira do empregador ou quando os dados
 * dele mudaram; o 5 na primeira do empregado ("I"), quando o nome mudou ("A") e no
 * dia seguinte à rescisão ("E", pelo comando ponto:limpar-batidas).
 *
 * O que o leiaute não diz e ficou decidido aqui: o CRC-16/KERMIT sai sobre os bytes
 * da linha antes do campo do CRC, em hexadecimal maiúsculo; o hash SHA-256 da
 * marcação sai sobre os campos 1 a 7 como estão na linha, emendados com o hash da
 * marcação anterior do mesmo empregador, em hexadecimal minúsculo.
 */
class PontoRepService
{
    const VERSAO_LEIAUTE = '004';
    /** Coletor "02": navegador (o aparelho da loja abre a página do Negócios). */
    const COLETOR = '02';

    /** Número do registro no INPI, só os algarismos (TASK-315). */
    public static function inpi(): string
    {
        return preg_replace('/\D/', '', (string) config('mg.repp_inpi'));
    }

    // ------------------------------------------------------------------
    // Gravação
    // ------------------------------------------------------------------

    /**
     * Grava a marcação (registro 7) e, antes dela, o 2 e o 5 se faltarem. Roda na
     * transação de quem chama: a trava do empregador segura o NSR até o commit.
     * Devolve [nsr, hash].
     */
    public static function marcar(int $codfilial, object $empregado, Carbon $batida, ?int $codusuarioEmpresa): array
    {
        DB::select('SELECT pg_advisory_xact_lock(313, :f)', ['f' => $codfilial]);
        $gravacao = Carbon::now();
        static::garantirEmpresa($codfilial, $gravacao, $codusuarioEmpresa);
        static::garantirEmpregado($codfilial, $empregado, $gravacao);

        $nsr = static::proximoNsr($codfilial);
        $campos = static::num($nsr, 9) . '7' . static::dh($batida) . static::num($empregado->cpf, 12)
            . static::dh($gravacao) . static::COLETOR . '0';
        $anterior = DB::selectOne('
            SELECT substr(linha, 74, 64) AS hash FROM tblpontoregistro
            WHERE codfilial = :f AND tipo = 7 ORDER BY nsr DESC LIMIT 1
        ', ['f' => $codfilial])->hash ?? '';
        $hash = hash('sha256', $campos . $anterior);
        static::gravar($codfilial, $nsr, 7, $gravacao, $campos . $hash);
        return [$nsr, $hash];
    }

    /** O registro 2, se o empregador ainda não tem ou se os dados dele mudaram. */
    private static function garantirEmpresa(int $codfilial, Carbon $gravacao, ?int $codusuario): void
    {
        $emp = static::empregador($codfilial);
        $dados = $emp->tipo . static::alfa($emp->documento, 14) . static::alfa('', 14)
            . static::alfa($emp->razao, 150) . static::alfa($emp->local, 100);
        $ultima = DB::selectOne('
            SELECT substr(linha, 49, 279) AS dados FROM tblpontoregistro
            WHERE codfilial = :f AND tipo = 2 ORDER BY nsr DESC LIMIT 1
        ', ['f' => $codfilial]);
        if ($ultima && $ultima->dados === $dados) {
            return;
        }
        $nsr = static::proximoNsr($codfilial);
        $linha = static::num($nsr, 9) . '2' . static::dh($gravacao)
            . static::num(static::cpfDoUsuario($codusuario), 14) . $dados;
        static::gravar($codfilial, $nsr, 2, $gravacao, $linha . static::crc($linha));
    }

    /** O registro 5: inclusão na primeira batida, alteração quando o nome mudou. */
    private static function garantirEmpregado(int $codfilial, object $empregado, Carbon $gravacao): void
    {
        $ultima = static::ultimoEmpregado($codfilial, $empregado->cpf);
        $nome = static::alfa($empregado->nome, 52);
        if ($ultima && $ultima->operacao !== 'E' && $ultima->nome === $nome) {
            return;
        }
        $operacao = ($ultima && $ultima->operacao !== 'E') ? 'A' : 'I';
        static::gravarEmpregado($codfilial, $operacao, $empregado->cpf, $empregado->nome,
            $empregado->codusuarioresponsavel, $gravacao);
    }

    /** O registro 5 "E" de quem saiu: a rescisão tirou o empregado do REP. */
    public static function excluirEmpregado(int $codfilial, string $cpf, string $nome, ?int $codusuario): void
    {
        DB::select('SELECT pg_advisory_xact_lock(313, :f)', ['f' => $codfilial]);
        $ultima = static::ultimoEmpregado($codfilial, $cpf);
        if (!$ultima || $ultima->operacao === 'E') {
            return;
        }
        static::gravarEmpregado($codfilial, 'E', $cpf, $nome, $codusuario, Carbon::now());
    }

    private static function ultimoEmpregado(int $codfilial, string $cpf): ?object
    {
        return DB::selectOne('
            SELECT substr(linha, 35, 1) AS operacao, substr(linha, 48, 52) AS nome
            FROM tblpontoregistro
            WHERE codfilial = :f AND tipo = 5 AND substr(linha, 36, 12) = :cpf
            ORDER BY nsr DESC LIMIT 1
        ', ['f' => $codfilial, 'cpf' => static::num($cpf, 12)]);
    }

    private static function gravarEmpregado(int $codfilial, string $operacao, string $cpf, string $nome,
        ?int $codusuario, Carbon $gravacao): void
    {
        $nsr = static::proximoNsr($codfilial);
        $linha = static::num($nsr, 9) . '5' . static::dh($gravacao) . $operacao . static::num($cpf, 12)
            . static::alfa($nome, 52) . static::alfa('', 4) . static::num(static::cpfDoUsuario($codusuario), 11);
        static::gravar($codfilial, $nsr, 5, $gravacao, $linha . static::crc($linha));
    }

    private static function proximoNsr(int $codfilial): int
    {
        return (int) DB::selectOne('SELECT COALESCE(MAX(nsr), 0) + 1 AS nsr FROM tblpontoregistro WHERE codfilial = :f',
            ['f' => $codfilial])->nsr;
    }

    private static function gravar(int $codfilial, int $nsr, int $tipo, Carbon $gravacao, string $linha): void
    {
        DB::table('tblpontoregistro')->insert([
            'codfilial' => $codfilial,
            'nsr' => $nsr,
            'tipo' => $tipo,
            'gravacao' => $gravacao->format('Y-m-d H:i:s'),
            'linha' => $linha,
            'codusuariocriacao' => Auth::id(),
        ]);
    }

    // ------------------------------------------------------------------
    // AFD
    // ------------------------------------------------------------------

    /** O zip com o AFD do empregador no período e o .p7s: [nome, conteúdo]. */
    public static function afd(int $codfilial, Carbon $ini, Carbon $fim): array
    {
        abort_unless(E::ehRh(), 403, 'Só o RH gera o AFD.');
        abort_if($fim->lt($ini), 422, 'O fim do período é antes do início.');
        $emp = static::empregador($codfilial);
        $regs = DB::select('
            SELECT tipo, linha FROM tblpontoregistro
            WHERE codfilial = :f AND gravacao >= :ini AND gravacao < :fim
            ORDER BY nsr
        ', ['f' => $codfilial, 'ini' => $ini->copy()->startOfDay(), 'fim' => $fim->copy()->addDay()->startOfDay()]);
        abort_unless($regs, 422, 'O aparelho da loja não registrou nada desta filial no período.');

        $dev = static::empregador(PontoAejService::FILIAL_DESENVOLVEDORA);
        $cab = '000000000' . '1' . $emp->tipo . static::alfa($emp->documento, 14) . static::alfa('', 14)
            . static::alfa($emp->razao, 150) . static::alfa(static::inpi(), 17)
            . $ini->format('Y-m-d') . $fim->format('Y-m-d') . static::dh(Carbon::now())
            . static::VERSAO_LEIAUTE . $dev->tipo . static::alfa($dev->documento, 14) . static::alfa('', 30);
        $linhas = [$cab . static::crc($cab)];
        $qtd = [2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0];
        foreach ($regs as $r) {
            $linhas[] = $r->linha;
            $qtd[(int) $r->tipo]++;
        }
        $linhas[] = '999999999' . implode('', array_map(fn($q) => static::num($q, 9), $qtd)) . '9';
        $linhas[] = static::alfa('ASSINATURA_DIGITAL_EM_ARQUIVO_P7S', 100);
        $txt = mb_convert_encoding(implode("\r\n", $linhas) . "\r\n", 'ISO-8859-1', 'UTF-8');

        $nome = 'AFD' . static::inpi() . $emp->documento . 'REP_P.txt';
        $zipFile = tempnam(sys_get_temp_dir(), 'afd');
        $zip = new \ZipArchive();
        $zip->open($zipFile, \ZipArchive::OVERWRITE);
        $zip->addFromString($nome, $txt);
        $zip->addFromString("{$nome}.p7s", PontoAssinaturaService::cades($txt));
        $zip->close();
        $conteudo = file_get_contents($zipFile);
        @unlink($zipFile);
        return ['AFD_' . $emp->documento . '_' . $ini->format('Ymd') . '_' . $fim->format('Ymd') . '.zip', $conteudo];
    }

    // ------------------------------------------------------------------
    // Dados
    // ------------------------------------------------------------------

    /** O empregador: tipo (1 CNPJ, 2 CPF), documento, razão social e o endereço. */
    public static function empregador(int $codfilial): object
    {
        $f = DB::selectOne("
            SELECT p.pessoa AS razao, p.cnpj, p.fisica,
                concat_ws(', ', p.endereco, p.numero, p.complemento, p.bairro,
                    c.cidade || '/' || e.sigla, 'CEP ' || p.cep) AS local
            FROM tblfilial f
            JOIN tblpessoa p ON p.codpessoa = f.codpessoa
            LEFT JOIN tblcidade c ON c.codcidade = p.codcidade
            LEFT JOIN tblestado e ON e.codestado = c.codestado
            WHERE f.codfilial = :f
        ", ['f' => $codfilial]);
        abort_unless($f, 404, 'Filial não encontrada.');
        // o cnpj da tblpessoa é numérico: perde os zeros da esquerda
        $fisica = (bool) $f->fisica;
        $doc = preg_replace('/\D/', '', (string) $f->cnpj);
        abort_unless($doc !== '' && strlen($doc) <= ($fisica ? 11 : 14), 422,
            'A filial está sem CNPJ ou CPF no cadastro.');
        $doc = str_pad($doc, $fisica ? 11 : 14, '0', STR_PAD_LEFT);
        return (object) [
            'tipo' => $fisica ? '2' : '1',
            'documento' => $doc,
            'razao' => $f->razao,
            'local' => $f->local,
        ];
    }

    /** O CPF de quem fez a alteração, pelo usuário; sem usuário, zeros. */
    private static function cpfDoUsuario(?int $codusuario): string
    {
        if (!$codusuario) {
            return '0';
        }
        $cpf = DB::selectOne('
            SELECT p.cnpj FROM tblusuario u JOIN tblpessoa p ON p.codpessoa = u.codpessoa
            WHERE u.codusuario = :u AND p.fisica
        ', ['u' => $codusuario])->cnpj ?? null;
        return $cpf ? preg_replace('/\D/', '', (string) $cpf) : '0';
    }

    // ------------------------------------------------------------------
    // Campos
    // ------------------------------------------------------------------

    /** Data e hora do AFD: AAAA-MM-ddThh:mm:00-0400 (os segundos são sempre 00). */
    public static function dh(Carbon $t): string
    {
        return $t->format('Y-m-d\TH:i:00O');
    }

    /** Numérico: zeros à esquerda. */
    private static function num($valor, int $tamanho): string
    {
        return str_pad(substr(preg_replace('/\D/', '', (string) $valor), -$tamanho), $tamanho, '0', STR_PAD_LEFT);
    }

    /** Alfanumérico: da esquerda, espaços à direita, sem quebra de linha. */
    private static function alfa(?string $valor, int $tamanho): string
    {
        $valor = trim(preg_replace('/\s+/', ' ', (string) $valor));
        return mb_str_pad(mb_substr($valor, 0, $tamanho), $tamanho, ' ');
    }

    /** CRC-16/KERMIT ("123456789" dá 2189) sobre os bytes ISO-8859-1 da linha. */
    public static function crc(string $linha): string
    {
        $bytes = mb_convert_encoding($linha, 'ISO-8859-1', 'UTF-8');
        $crc = 0;
        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $crc ^= ord($bytes[$i]);
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 1) ? (($crc >> 1) ^ 0x8408) : ($crc >> 1);
            }
        }
        return sprintf('%04X', $crc);
    }
}
