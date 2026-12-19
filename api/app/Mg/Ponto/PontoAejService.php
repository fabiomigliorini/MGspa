<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Escala\EscalaService as E;
use Mg\Filial\CertificadoService;
use Mg\Filial\Filial;

/**
 * AEJ, o Arquivo Eletrônico de Jornada da Portaria 671 (art. 83, I), no leiaute 002
 * publicado no gov.br (o Anexo VI foi revogado pela Portaria 1.486/2022), TASK-312
 * e TASK-316: um arquivo por filial (o empregador) e por período do ponto, com o
 * código da filial no nome; no período fechado, só do gravado. Assinado num .p7s à parte
 * com o certificado A1 da filial empregadora, o mesmo da NF-e (decidido em 11/12).
 *
 * Registros: 01 cabeçalho; 02 os relógios (REP-C, com o número de fabricação lido da
 * página do relógio na importação); 03 os colaboradores; 04 os horários contratuais (o escalado do
 * dia; sem escala, o padrão); 05 as marcações (O do relógio, I incluída, D
 * desconsiderada, com o motivo); 07 DSR, falta, banco de horas e folga compensatória
 * de feriado; 08 o programa e a desenvolvedora (FDF); 99 a contagem.
 */
class PontoAejService
{
    const VERSAO_LEIAUTE = '002';
    const PROGRAMA = 'MGspa';
    const VERSAO_PROGRAMA = '1.0';
    /** A desenvolvedora do programa: FDF Serviços Administrativos (doc-10) */
    const FILIAL_DESENVOLVEDORA = 201;

    /** O zip com o AEJ e a assinatura: [nome do arquivo, conteúdo]. */
    public static function gerar(int $codperiodo, int $codfilial): array
    {
        PontoService::autorizaRh();
        $p = PontoService::periodoDoPonto($codperiodo);
        [$ini, $fim] = PontoService::limites($p);
        // o período corrente vai até ontem: o dia de hoje ainda não acabou
        $ontem = Carbon::yesterday();
        abort_if($ini->gt($ontem), 422, 'O período do ponto ainda não começou.');
        if ($fim->gt($ontem)) {
            $fim = $ontem;
        }
        $emp = PontoRelatorioService::filial($codfilial);
        $cnpj = static::documento($emp->cnpj);
        abort_unless(in_array(strlen($cnpj), [11, 14], true), 422, 'A filial não tem CNPJ nem CPF.');

        $txt = static::texto($p, $ini, $fim, $codfilial, $emp, $cnpj);
        $p7s = static::assinar($txt, Filial::findOrFail($codfilial));

        // o código da filial no nome: duas filiais com o mesmo CNPJ raiz não se confundem
        $base = "AEJ_{$cnpj}_filial{$codfilial}_{$ini->format('Ymd')}_{$fim->format('Ymd')}";
        $zipFile = tempnam(sys_get_temp_dir(), 'aej');
        $zip = new \ZipArchive();
        $zip->open($zipFile, \ZipArchive::OVERWRITE);
        $zip->addFromString("{$base}.txt", $txt);
        $zip->addFromString("{$base}.txt.p7s", $p7s);
        $zip->close();
        $conteudo = file_get_contents($zipFile);
        @unlink($zipFile);
        return ["{$base}.zip", $conteudo];
    }

    /** O AEJ em ISO-8859-1, uma linha por registro, com CRLF. */
    public static function texto(object $p, Carbon $ini, Carbon $fim, int $codfilial, object $emp, string $cnpj): string
    {
        // no período fechado, quem estava no fechamento, na filial de quando fechou
        if ($p->pontofechado) {
            $cods = array_keys(array_filter(PontoFechamentoService::colaboradoresGravados((int) $p->codperiodo),
                fn($lot) => (int) ($lot['codfilial'] ?? 0) === $codfilial));
        } else {
            $cods = array_values(array_map(fn($c) => (int) $c->codcolaborador, array_filter(
                PontoService::colaboradores($ini, $fim),
                fn($c) => (int) $c->codfilial === $codfilial
            )));
        }
        $ap = PontoService::apuracoes($cods, $ini, $fim);
        $padroes = E::horariosPadrao($cods);
        $relogios = [];
        foreach (DB::select('SELECT codrelogioponto, relogioponto, numerofabricacao, modelo FROM tblrelogioponto') as $r) {
            $relogios[(int) $r->codrelogioponto] = $r;
        }
        $compensatorias = static::folgasCompensatorias($cods, $ini, $fim);

        $reps = [];          // codrelogioponto (ou 'P', o aparelho da loja) => idRepAej
        $horarios = [];      // chave => [codigo, linha]
        $r03 = [];
        $r05 = [];
        $r07 = [];
        $semHorario = [];
        $semCpf = [];
        $semNumero = [];

        foreach ($cods as $cod) {
            $ctx = $ap[$cod]['ctx'] ?? null;
            // sem PIS fica fora da apuração e do AEJ (TASK-316)
            if (!$ctx || !$ctx['colaborador']->bateponto || !$ctx['colaborador']->pispasep) {
                continue;
            }
            $col = $ctx['colaborador'];
            $nome = static::limpa($col->pessoa, 150);
            $cpf = preg_replace('/\D/', '', (string) $col->cpf);
            if ($cpf === '' || strlen($cpf) > 11) {
                $semCpf[] = $col->fantasia ?: $col->pessoa;
                continue;
            }
            $dias = $ap[$cod]['apuracao']['dias'];
            $dias = array_values(array_filter($dias, fn($d) => $d['situacao'] !== 'fora'
                && $d['data'] <= $fim->toDateString()));
            if (!$dias) {
                continue;
            }
            $r03[] = ['03', $cod, str_pad($cpf, 11, '0', STR_PAD_LEFT), $nome];

            // o horário contratual de cada dia; no domingo ou na folga trabalhados, o do
            // dia com horário mais perto antes (ou, no começo do mês, o primeiro depois)
            $doDia = array_map(fn($d) => static::horarioDoDia($d, $padroes[$cod] ?? []), $dias);
            $ultimo = null;
            foreach ($doDia as $h) {
                if ($h) {
                    $ultimo = $h;
                    break;
                }
            }

            foreach ($dias as $i => $d) {
                $ultimo = $doDia[$i] ?: $ultimo;
                $validas = array_filter($d['batidas'], fn($b) => $b['tipo'] !== 'D');
                $par = 1;
                foreach ($d['batidas'] as $b) {
                    if ($b['tipo'] !== 'D') {
                        $par = (int) $b['par'];
                    }
                    $codHor = '';
                    if ($b['tipo'] === 'E' && (int) $b['par'] === 1) {
                        if (!$ultimo) {
                            $semHorario[$cod] = $col->fantasia ?: $col->pessoa;
                            continue;
                        }
                        $codHor = static::codigoHorario($horarios, $ultimo);
                    }
                    $idRep = '';
                    if ($b['origem'] === 'O') {
                        $rel = $relogios[$b['codrelogioponto']] ?? null;
                        if (!$rel || !preg_match('/^\d{17}$/', (string) $rel->numerofabricacao)) {
                            // o lido por arquivo (Secullum, TASK-86) não tem de onde ler o número
                            $semNumero[$b['relogio']] = $rel && RelogioPontoService::porArquivo($rel->modelo);
                            continue;
                        }
                        $idRep = $reps[$b['codrelogioponto']] ??= count($reps) + 1;
                    } elseif ($b['origem'] === 'P') {
                        // os aparelhos da loja são um REP só, o REP-P, pelo número do INPI (TASK-313)
                        $idRep = $reps['P'] ??= count($reps) + 1;
                    }
                    $motivo = '';
                    if ($b['repetida'] ?? false) {
                        $motivo = 'Batida repetida em menos de ' . PontoApuracaoService::REPETIDA . ' minutos';
                    } elseif ($b['tipo'] === 'D' || $b['origem'] === 'I') {
                        // o leiaute exige o motivo na desconsiderada e na incluída
                        $motivo = trim((string) $b['motivo']) ?: ($b['tipo'] === 'D' ? 'Batida desconsiderada' : 'Batida incluída');
                    }
                    $r05[] = [
                        '05',
                        $cod,
                        static::dh(Carbon::parse($b['batida'])),
                        $idRep,
                        $b['tipo'],
                        str_pad((string) $par, 3, '0', STR_PAD_LEFT),
                        $b['origem'] === 'I' ? 'I' : 'O',
                        $codHor,
                        static::limpa($motivo, 150),
                    ];
                }

                // 07: o descanso sem batida (DSR ou a folga que compensa o feriado),
                // a falta sem justificativa e o banco do dia
                $descanso = in_array($d['situacao'], ['folga', 'domingo'], true) && !$validas;
                if ($descanso) {
                    $comp = isset($compensatorias[$d['escala']['codescaladia'] ?? 0]);
                    $r07[] = ['07', $cod, $comp ? 4 : 1, $d['data'], '', ''];
                }
                if ($d['falta']) {
                    $r07[] = ['07', $cod, 2, $d['data'], '', ''];
                }
                if ((int) $d['banco'] !== 0) {
                    $r07[] = ['07', $cod, 3, $d['data'], abs((int) $d['banco']), $d['banco'] > 0 ? 1 : 2];
                }
            }
        }

        if ($porArquivo = array_keys(array_filter($semNumero))) {
            abort(422, 'O AEJ leva o número de fabricação do relógio, e o relógio importado por arquivo do '
                . 'Secullum não tem: ' . implode(', ', $porArquivo) . '.');
        }
        if ($semNumero) {
            abort(422, 'O AEJ leva o número de fabricação do relógio, lido na importação, e ele '
                . 'ainda não veio de: ' . implode(', ', array_keys($semNumero))
                . '. Importe as batidas desse relógio de novo.');
        }
        if ($semHorario) {
            abort(422, 'Sem horário contratual no mês (nem escala com horário, nem horário padrão): '
                . static::nomes($semHorario) . '. Cadastre o horário padrão na tela da pessoa.');
        }
        if ($semCpf) {
            abort(422, 'Sem CPF no cadastro: ' . static::nomes($semCpf) . '.');
        }

        $dev = DB::selectOne('
            SELECT p.pessoa, p.cnpj, p.email
            FROM tblfilial f JOIN tblpessoa p ON p.codpessoa = f.codpessoa
            WHERE f.codfilial = :cod
        ', ['cod' => static::FILIAL_DESENVOLVEDORA]);

        $linhas = [];
        $linhas[] = ['01', strlen($cnpj) === 11 ? 2 : 1, $cnpj, '', '', static::limpa($emp->razao ?? $emp->filial, 150),
            $ini->toDateString(), $fim->toDateString(), static::dh(Carbon::now()), static::VERSAO_LEIAUTE];
        foreach ($reps as $cod => $id) {
            // tipo do REP: 1 é o REP-C (o relógio), 3 é o REP-P (o aparelho da loja). O número
            // do REP-P é o registro no INPI; até sair (TASK-318), vai em branco (decidido em 12/12/2026)
            $linhas[] = $cod === 'P'
                ? ['02', $id, 3, PontoRepService::inpi()]
                : ['02', $id, 1, $relogios[$cod]->numerofabricacao];
        }
        array_push($linhas, ...$r03);
        foreach ($horarios as $h) {
            $linhas[] = $h['linha'];
        }
        array_push($linhas, ...$r05);
        array_push($linhas, ...$r07);
        $linhas[] = ['08', static::PROGRAMA, static::VERSAO_PROGRAMA, 1, static::documento($dev->cnpj),
            static::limpa($dev->pessoa, 150), static::limpa(strtolower((string) $dev->email), 50)];

        $conta = array_fill_keys(['01', '02', '03', '04', '05', '06', '07', '08'], 0);
        foreach ($linhas as $l) {
            $conta[$l[0]]++;
        }
        $linhas[] = array_merge(['99'], array_values($conta));
        $linhas[] = [str_pad('ASSINATURA_DIGITAL_EM_ARQUIVO_P7S', 100)];

        $txt = implode("\r\n", array_map(fn($l) => implode('|', $l), $linhas)) . "\r\n";
        return mb_convert_encoding($txt, 'ISO-8859-1', 'UTF-8');
    }

    /** Assinatura destacada (CMS, DER) com o A1 da filial. */
    public static function assinar(string $conteudo, Filial $filial): string
    {
        $certs = [];
        try {
            CertificadoService::validarValidade($filial);
            $lido = openssl_pkcs12_read(CertificadoService::pfxConteudo($filial), $certs, CertificadoService::pfxSenha($filial));
        } catch (\Exception $e) {
            abort(422, 'O AEJ é assinado com o certificado da filial: ' . $e->getMessage());
        }
        abort_unless($lido, 422, 'Não foi possível ler o certificado da filial.');
        $entrada = tempnam(sys_get_temp_dir(), 'aej');
        $saida = tempnam(sys_get_temp_dir(), 'p7s');
        $cadeia = null;
        file_put_contents($entrada, $conteudo);
        if (!empty($certs['extracerts'])) {
            $cadeia = tempnam(sys_get_temp_dir(), 'crt');
            file_put_contents($cadeia, implode("\n", $certs['extracerts']));
        }
        $ok = openssl_cms_sign($entrada, $saida, $certs['cert'], $certs['pkey'], null,
            OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER, $cadeia);
        $p7s = $ok ? file_get_contents($saida) : null;
        @unlink($entrada);
        @unlink($saida);
        if ($cadeia) {
            @unlink($cadeia);
        }
        abort_unless($p7s, 422, 'Não foi possível assinar o AEJ com o certificado da filial.');
        return $p7s;
    }

    /** [[ini, fim], ...] do dia: o escalado; sem escala, o padrão do dia da semana. */
    private static function horarioDoDia(array $d, array $padrao): ?array
    {
        if ($d['situacao'] === 'trabalho') {
            $h = $d['escala']['horario'] ?? null;
            $h = is_string($h) ? json_decode($h, true) : $h;
            if ($h) {
                return $h;
            }
        }
        if (in_array($d['situacao'], ['trabalho', 'semescala'], true)) {
            return ($padrao[$d['diasemana']] ?? []) ?: null;
        }
        return null;
    }

    /** O código do horário no registro 04, criado na primeira vez que aparece. */
    private static function codigoHorario(array &$horarios, array $trechos): string
    {
        $chave = implode('-', array_map(fn($t) => "{$t[0]}{$t[1]}", $trechos));
        if (!isset($horarios[$chave])) {
            $codigo = (string) (count($horarios) + 1);
            $real = 0;
            $noturnoReal = 0;
            $linha = ['04', $codigo, 0];
            foreach ($trechos as [$e, $s]) {
                $a = E::hm($e);
                $b = E::hm($s);
                if ($b <= $a) {
                    $b += 1440;
                }
                $real += $b - $a;
                $noturnoReal += PontoApuracaoService::sobreposicao($a, $b, 22 * 60, 29 * 60);
                array_push($linha, str_replace(':', '', $e), str_replace(':', '', $s));
            }
            // o leiaute tem sempre o segundo par: no horário de um par só, vazio
            if (count($trechos) === 1) {
                array_push($linha, '', '');
            }
            // a jornada noturna com a hora reduzida (52min30s valem 1 h)
            $linha[2] = $real + (int) round($noturnoReal * 60 / 52.5) - $noturnoReal;
            $horarios[$chave] = ['codigo' => $codigo, 'linha' => $linha];
        }
        return $horarios[$chave]['codigo'];
    }

    /** As folgas que compensam domingo ou feriado trabalhado: [codescaladia => true]. */
    private static function folgasCompensatorias(array $cods, Carbon $ini, Carbon $fim): array
    {
        if (!$cods) {
            return [];
        }
        $in = implode(',', $cods);
        $ret = [];
        foreach (DB::select("
            SELECT codescaladia FROM tblescaladia
            WHERE codcolaborador IN ({$in}) AND data BETWEEN :ini AND :fim
              AND codescaladiacompensada IS NOT NULL
        ", ['ini' => $ini->toDateString(), 'fim' => $fim->toDateString()]) as $l) {
            $ret[(int) $l->codescaladia] = true;
        }
        return $ret;
    }

    /** CNPJ ou CPF sem a pontuação; no leiaute 002 o CNPJ pode ter letras. */
    private static function documento(?string $doc): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $doc));
    }

    /** Data e hora no formato do AEJ: 2026-12-01T07:46:00-0400. */
    private static function dh(Carbon $t): string
    {
        return $t->format('Y-m-d\TH:i:00O');
    }

    /** Sem a barra do separador nem quebra de linha, no tamanho do campo. */
    private static function limpa(?string $texto, int $tamanho): string
    {
        $texto = trim(preg_replace('/\s+/', ' ', str_replace('|', ' ', (string) $texto)));
        return mb_substr($texto, 0, $tamanho);
    }

    private static function nomes(array $nomes): string
    {
        $nomes = array_values($nomes);
        $texto = implode(', ', array_slice($nomes, 0, 10));
        return count($nomes) > 10 ? $texto . ' e mais ' . (count($nomes) - 10) : $texto;
    }
}
