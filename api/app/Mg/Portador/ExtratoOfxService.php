<?php

namespace Mg\Portador;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use OfxParser\Entities\BankAccount;
use OfxParser\Entities\Transaction;
use OfxParser\Parser;

/**
 * Leitura do extrato do banco pelo OFX (TASK-301).
 *
 * A mesma linha do extrato chega em varios arquivos (o mes inteiro outra vez, um pedaco dele,
 * o arquivo repetido) e tem que cair sempre no mesmo registro. A chave e' portador + data +
 * valor + documento + sequencia (a sequencia separa as linhas iguais do mesmo dia). O FITID
 * fica gravado, mas nao serve de chave: o do BB numera os iguais do dia pela ordem do arquivo
 * e o do Bradesco e' a posicao da linha no arquivo, que se repete no arquivo seguinte.
 *
 * O arquivo manda no periodo que cobre (DTSTART a DTEND, e o dia de alguma linha que caia fora):
 * a linha gravada nesse periodo que nao veio no arquivo e' removida (o banco mudou a data ou o
 * valor dela), desfazendo o casamento se estava conciliada. Depois roda o casamento automatico
 * da conciliacao (a pedido do Fabio).
 */
class ExtratoOfxService
{
    // o banco escreve a hora de Brasilia; aqui tudo e' gravado na hora de Cuiaba
    private const FUSO_BANCO = 'America/Sao_Paulo';

    public static function importar(string $conteudo): array
    {
        try {
            $ofx = (new Parser())->loadFromString($conteudo);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            report($e);
            abort(422, 'Não foi possível ler o arquivo OFX.');
        }

        if (empty($ofx->bankAccounts)) {
            abort(422, 'O arquivo OFX não tem extrato de conta.');
        }

        $ret = [];
        foreach ($ofx->bankAccounts as $conta) {
            $portador = static::buscarPortador((string) $conta->routingNumber, (string) $conta->accountNumber);
            [$novos, $gravadas] = static::salvarLinhas($portador, $conta->statement->transactions);
            $removidas = static::removerSumidas($portador, $conta, $gravadas);
            static::salvarSaldos($portador, $conta);
            $conciliadas = ConciliacaoService::automatico($portador);
            $ret[] = [
                'codportador' => $portador->codportador,
                'portador' => $portador->portador,
                'registros' => count($conta->statement->transactions),
                'novos' => $novos,
                'removidos' => $removidas,
                'conciliados' => $conciliadas,
                'falhas' => 0,
            ];
        }
        return $ret;
    }

    /**
     * Portador da conta do arquivo. Os cartoes sao cadastrados com a conta em que sao debitados e
     * alguns estao como tipo Banco: a conta e' o primeiro portador cadastrado, ativo de preferencia.
     */
    private static function buscarPortador(string $numerobanco, string $numeroconta): Portador
    {
        // Bradesco: 953/195 (agencia/conta). BB: 13387-6. Outros: so' a conta, com ou sem o digito
        $agencia = null;
        $conta = $numeroconta;
        if (strpos($conta, '/') !== false) {
            [$agencia, $conta] = explode('/', $conta, 2);
        }
        $numero = ltrim(numeroLimpo($conta), '0');

        $sql = "
            select p.codportador
            from tblportador p
            inner join tblbanco b on (b.codbanco = p.codbanco)
            where b.numerobanco = :numerobanco
            and p.tipo = :tipo
            and (p.conta::text = :conta or p.conta::text || coalesce(p.contadigito::text, '') = :contadigito)
            and (:agencia::bigint is null or p.agencia = :agencia)
            order by (p.inativo is not null), (p.conta::text = :conta) desc, p.codportador
            limit 1
        ";
        $achado = DB::selectOne($sql, [
            'numerobanco' => (int) $numerobanco,
            'tipo' => 'B',
            'conta' => $numero,
            'contadigito' => $numero,
            'agencia' => $agencia === null ? null : (int) numeroLimpo($agencia),
        ]);

        if (!$achado) {
            abort(422, "Nenhum portador do tipo Banco com a conta '{$numeroconta}' do banco '{$numerobanco}'.");
        }
        return Portador::findOrFail($achado->codportador);
    }

    // [novas, codextratobancario das linhas do arquivo]
    private static function salvarLinhas(Portador $portador, array $transacoes): array
    {
        $novos = 0;
        $gravadas = [];
        $iguais = [];
        $tipos = [];
        foreach ($transacoes as $transacao) {
            $chave = [
                'codportador' => $portador->codportador,
                'transacao' => $transacao->date->format('Y-m-d H:i:s'),
                'valor' => number_format($transacao->amount, 2, '.', ''),
                'numero' => static::texto($transacao->checkNumber),
            ];
            $grupo = implode('|', $chave);
            $iguais[$grupo] = ($iguais[$grupo] ?? 0) + 1;
            $chave['sequencia'] = $iguais[$grupo];

            $trntype = (string) $transacao->type;
            $tipos[$trntype] ??= static::codTipoMovimento($trntype);

            $memo = static::texto($transacao->memo);
            $linha = ExtratoBancario::firstOrNew($chave);
            $linha->codextratobancariotipomovimento = $tipos[$trntype];
            $linha->fitid = static::texto($transacao->uniqueId);
            $linha->textodescricaohistorico = static::texto($transacao->name);
            $linha->observacoes = $memo;
            $linha->movimento = static::movimento($transacao, $memo);
            $linha->numerocpfcnpjcontrapartida = static::cpfCnpj($memo);
            if (!$linha->exists) {
                $novos++;
            }
            $linha->save();
            $gravadas[] = $linha->codextratobancario;
        }
        return [$novos, $gravadas];
    }

    // a linha do periodo do arquivo que nao veio nele; sem o DTSTART nao se
    // sabe o periodo e nada sai
    private static function removerSumidas(Portador $portador, BankAccount $conta, array $gravadas): int
    {
        $statement = $conta->statement;
        if (!$statement->startDate || !$statement->endDate) {
            return 0;
        }
        $de = $statement->startDate->format('Y-m-d');
        $ate = $statement->endDate->format('Y-m-d');
        foreach ($statement->transactions as $transacao) {
            $dia = $transacao->date->format('Y-m-d');
            $de = min($de, $dia);
            $ate = max($ate, $dia);
        }
        $sumidas = ExtratoBancario::where('codportador', $portador->codportador)
            ->whereRaw('transacao::date between ? and ?', [$de, $ate])
            ->whereNotIn('codextratobancario', $gravadas ?: [0])
            ->get();
        foreach ($sumidas as $linha) {
            ConciliacaoService::desfazerPorCodigo($linha->codconciliacao);
            $linha->delete();
        }
        return $sumidas->count();
    }

    private static function codTipoMovimento(string $trntype): int
    {
        $tipo = ExtratoBancarioTipoMovimento::firstOrCreate(
            ['trntype' => $trntype],
            ['tipo' => $trntype, 'sigla' => substr($trntype, 0, 3)]
        );
        return $tipo->codextratobancariotipomovimento;
    }

    /**
     * Saldo do fim de cada dia, voltando a partir do saldo do arquivo. So' da' para voltar quando
     * o saldo e' de um dia do periodo do arquivo: se for de depois, faltam as linhas do meio.
     */
    private static function salvarSaldos(Portador $portador, BankAccount $conta): void
    {
        if ($conta->balance === null || !$conta->balanceDate) {
            return;
        }
        $diaSaldo = $conta->balanceDate->format('Y-m-d');
        if ($diaSaldo > $conta->statement->endDate->format('Y-m-d')) {
            return;
        }

        $porDia = [];
        foreach ($conta->statement->transactions as $transacao) {
            $dia = $transacao->date->format('Y-m-d');
            if ($dia <= $diaSaldo) {
                $porDia[$dia] = ($porDia[$dia] ?? 0) + $transacao->amount;
            }
        }
        krsort($porDia);

        $saldo = $conta->balance;
        foreach ($porDia as $dia => $valor) {
            $registro = PortadorSaldo::firstOrNew([
                'codportador' => $portador->codportador,
                'dia' => $dia,
            ]);
            $registro->saldobancario = round($saldo, 2);
            $registro->save();
            $saldo -= $valor;
        }
    }

    /**
     * Quando o dinheiro andou de verdade. O transacao e' o dia em que o banco contabilizou (o PIX de
     * sabado entra na segunda). Vem do DTUSER ou, no BB, do comeco do MEMO: "28/11 15:35 ...".
     */
    private static function movimento(Transaction $transacao, ?string $memo): ?Carbon
    {
        if ($transacao->userInitiatedDate) {
            return Carbon::instance($transacao->userInitiatedDate);
        }
        if (!preg_match('#^(\d{2})/(\d{2}) ([01]\d|2[0-3]):([0-5]\d)( |$)#', (string) $memo, $m)) {
            return null;
        }
        // o MEMO nao traz o ano: e' o da contabilizacao, ou o anterior na virada do ano
        $contabil = Carbon::instance($transacao->date);
        $ano = $contabil->year;
        if ((int) $m[2] - $contabil->month > 6) {
            $ano--;
        }
        if (!checkdate((int) $m[2], (int) $m[1], $ano)) {
            return null;
        }
        return Carbon::create($ano, $m[2], $m[1], $m[3], $m[4], 0, self::FUSO_BANCO)
            ->setTimezone(config('app.timezone'));
    }

    /**
     * CPF ou CNPJ da outra ponta, do MEMO do BB: "28/11 15:35 07882951102 ANA" (PIX) ou
     * "341 0364 12950372000168 FULANO" (TED). O CPF as vezes vem com zeros ate' 14.
     */
    private static function cpfCnpj(?string $memo): ?string
    {
        $padrao = '#^(?:\d{2}/\d{2} \d{2}:\d{2}|\d{3} \d{4}) ([0-9A-Z]{9,12}\d{2})( |$)#';
        if (!preg_match($padrao, (string) $memo, $m)) {
            return null;
        }
        $documento = $m[1];
        $cpf = preg_replace('/^000(\d{11})$/', '$1', $documento);
        $ehCpf = strlen($cpf) == 11 && ctype_digit($cpf) && cpfValido($cpf);
        $ehCnpj = strlen($documento) == 14 && cnpjValido($documento);

        // 00000789949261 vale como os dois: e' CNPJ so' quando a filial (9 a 12) e' das baixas, 00xx
        if ($ehCpf && (!$ehCnpj || substr($documento, 8, 2) !== '00')) {
            return $cpf;
        }
        return $ehCnpj ? $documento : null;
    }

    private static function texto($valor): ?string
    {
        $valor = trim((string) $valor);
        return $valor === '' ? null : $valor;
    }
}
