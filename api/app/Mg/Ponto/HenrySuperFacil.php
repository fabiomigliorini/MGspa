<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Exception;

/**
 * Driver do relógio Henry SuperFácil, pela página web antiga do relógio ("REP Server"):
 * entra com usuário e senha, baixa o AFD (Portaria 1510) filtrado por data ou por NSR e sai.
 * Também cadastra o colaborador novo (TASK-358), que antes ia pelo Secullum.
 * O número de fabricação sai da página de Configurações: o AFD filtrado vem sem o
 * cabeçalho, e só o inteiro (3 MB, quase 1 minuto) traz o número.
 *
 * A sessão do relógio é pelo IP de quem entrou, sem cookie. O download volta em
 * HTTP/0.9 (sem cabeçalho nenhum), que o cliente HTTP do Laravel não aceita; por
 * isso a conversa é por socket.
 */
class HenrySuperFacil
{
    const TIMEOUT_CONEXAO = 5;
    const TIMEOUT_LEITURA = 180;

    public function __construct(private RelogioPonto $relogio)
    {
    }

    /**
     * Texto do AFD com os registros de $desde a $ate (minuto a minuto).
     * Cuidado: se não houver registro nenhum no intervalo, o relógio ignora o
     * filtro e devolve o AFD inteiro (visto em 11/12/2026: 3 MB, quase 1 minuto).
     */
    public function baixar(Carbon $desde, Carbon $ate): string
    {
        return $this->download([
            'lblId' => 2,
            'lblNsrI' => '000000001',
            'lblNsrF' => '',
            'lblDataI' => $desde->format('d/m/y H:i'),
            'lblDataF' => $ate->format('d/m/y H:i'),
        ]);
    }

    /**
     * Texto do AFD do NSR $nsr em diante. O fim tem que ir preenchido: em branco,
     * o relógio devolve tudo. Sem registro novo, ele devolve só o último.
     */
    public function baixarDesdeNsr(int $nsr): string
    {
        return $this->download([
            'lblId' => 1,
            'lblNsrI' => sprintf('%09d', $nsr),
            'lblNsrF' => '999999999',
            'lblDataI' => '',
            'lblDataF' => '',
        ]);
    }

    /** O número de fabricação do relógio (17 dígitos), da página de Configurações. */
    public function numeroFabricacao(): string
    {
        $html = $this->sessao(fn() => $this->get(['pgCode' => 4, 'opType' => 0, 'lblId' => 0]));
        if (!preg_match('/mero do REP\s*<\/td>\s*<td>\s*(\d{17})\s*<\/td>/i', $html, $m) || (int) $m[1] === 0) {
            throw new Exception('O relógio não mostrou o número de fabricação na página de Configurações.');
        }
        return $m[1];
    }

    /**
     * Cadastra o colaborador na tela Colaborador do relógio (TASK-358), como o Secullum
     * fazia: nome, PIS, uma Referência e a verificação de digital habilitada. A digital
     * se cadastra no próprio relógio. O relógio responde "Sucesso" também quando o PIS
     * já existe, sem gravar nada (visto em 21/12/2026); por isso a lista é lida antes,
     * para dizer que já estava, e depois, para confirmar que entrou.
     * O relógio não troca o PIS de uma ficha: com PIS novo e a mesma Referência recusa
     * ("Matrícula já cadastrada"), e com outra Referência cria uma segunda ficha. O
     * Excluir vai pela posição na lista, que muda: nunca chamar.
     *
     * @return array ['situacao' => 'incluido'|'ja_estava', 'nome' => ..., 'referencia' => ...]
     */
    public function incluirColaborador(string $nome, string $pis, string $referencia): array
    {
        $pis = static::semZeros($pis);
        $referencia = static::semZeros($referencia);
        return $this->sessao(function () use ($nome, $pis, $referencia) {
            $lista = $this->lerColaboradores();
            if (isset($lista[$pis])) {
                return ['situacao' => 'ja_estava'] + $lista[$pis];
            }
            foreach ($lista as $outro) {
                if ($outro['referencia'] === $referencia) {
                    throw new Exception("A Referência {$referencia} já é de {$outro['nome']} neste relógio.");
                }
            }

            $nome = mb_substr(trim(preg_replace('/\s+/', ' ', $nome)), 0, 52);
            // a máscara da página: 000.00000.00/0, ou 0000.00000.00/0 com 12 dígitos
            $digitos = str_pad($pis, 11, '0', STR_PAD_LEFT);
            $pisFormatado = sprintf(
                '%s.%s.%s/%s',
                substr($digitos, 0, -8),
                substr($digitos, -8, 5),
                substr($digitos, -3, 2),
                substr($digitos, -1)
            );
            $resposta = $this->pedido(
                'pgCode=6&opType=1&lblId=-1'
                . '&lblName=' . static::codifica(iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $nome))
                . '&lblPis=' . static::codifica($pisFormatado)
                . '&lblRegistration1=' . $referencia
                . '&lblRegistration2=&cbxVerDig=1'
            );
            if (stripos($resposta, 'Sucesso') === false) {
                $motivo = preg_match('/class="destaque">(.*?)</s', $resposta, $m) ? trim(strip_tags($m[1])) : '';
                throw new Exception('O relógio não aceitou o cadastro' . ($motivo ? ": {$motivo}" : '.'));
            }

            $lista = $this->lerColaboradores();
            if (!isset($lista[$pis])) {
                throw new Exception('O relógio respondeu que gravou, mas o colaborador não apareceu na lista dele.');
            }
            return ['situacao' => 'incluido'] + $lista[$pis];
        });
    }

    /**
     * Quem está cadastrado no relógio (TASK-358): PIS sem os zeros da frente => nome e
     * a primeira Referência, também sem os zeros. Uns 300 leem em 2 a 3 segundos.
     */
    public function colaboradores(): array
    {
        return $this->sessao(fn() => $this->lerColaboradores());
    }

    /**
     * A tela Colaborador do relógio, página a página (15 por página). Recusa a lista
     * que não veio inteira, para não dizer que alguém não está lá sem ter lido tudo.
     */
    private function lerColaboradores(): array
    {
        $html = $this->get(['pgCode' => 3, 'opType' => 0, 'lblId' => 0]);
        $total = preg_match('/Exibindo \d+ de (\d+)/', $html, $m) ? (int) $m[1] : 0;
        for ($pagina = 2; $pagina <= (int) ceil($total / 15); $pagina++) {
            $html .= $this->get(['pgCode' => 3, 'opType' => 3, 'lblId' => $pagina]);
        }
        $html = mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
        preg_match_all(
            '/<tr><td><a href="#" onclick="subComp\(3, 6, \d+\);">([^<]*)<\/a><\/td><td>([^<]*)<\/td><td>([^<]*)<\/td>/',
            $html,
            $linhas,
            PREG_SET_ORDER
        );
        $lista = [];
        $texto = fn($s) => trim(html_entity_decode(str_replace('&nbsp;', ' ', strip_tags($s)), ENT_QUOTES, 'UTF-8'));
        foreach ($linhas as $l) {
            $lista[static::semZeros($texto($l[2]))] = [
                'nome' => $texto($l[1]),
                'referencia' => static::semZeros($texto($l[3])),
            ];
        }
        if (count($linhas) !== $total) {
            throw new Exception("O relógio mostrou {$total} colaboradores, mas só " . count($linhas) . ' foram lidos.');
        }
        return $lista;
    }

    /** Número sem os zeros da frente, como texto ('0' se só tinha zero). */
    private static function semZeros(string $numero): string
    {
        return ltrim(preg_replace('/\D/', '', $numero), '0') ?: '0';
    }

    /** Como o url_encode do scripts.js do relógio: fora letra, número, _ - e ponto, vira %XX. */
    private static function codifica(string $texto): string
    {
        return preg_replace_callback('/[^a-zA-Z0-9_\-.]/', fn($c) => sprintf('%%%02X', ord($c[0])), $texto);
    }

    /** Entra, baixa o AFD com o filtro e sai. */
    private function download(array $filtro): string
    {
        $afd = $this->sessao(fn() => $this->get([
            'pgCode' => 8,
            'opType' => 5,
            'visibleDiv' => 'communication',
        ] + $filtro));
        if (stripos($afd, '<html') !== false) {
            throw new Exception('O relógio respondeu uma página em vez do arquivo de batidas.');
        }
        // todo arquivo do relógio termina em quebra de linha; sem ela, a conexão caiu no meio
        if ($afd === '' || !str_ends_with($afd, "\n")) {
            throw new Exception('O arquivo de batidas veio cortado. A próxima leitura tenta de novo.');
        }
        return $afd;
    }

    /** Entra com usuário e senha, faz o pedido e sai. */
    private function sessao(callable $pedido): mixed
    {
        $login = $this->get([
            'pgCode' => 7,
            'opType' => 1,
            'lblId' => 0,
            'lblLogin' => $this->relogio->usuario,
            'lblPass' => $this->relogio->senha,
        ]);
        if (stripos($login, 'Download') === false) {
            throw new Exception('O relógio recusou o usuário e a senha.');
        }
        try {
            return $pedido();
        } finally {
            try {
                $this->get(['pgCode' => 7, 'opType' => 2, 'lblId' => 0]);
            } catch (\Throwable $e) {
                // sair é cortesia; a sessão do relógio expira sozinha
            }
        }
    }

    private function get(array $params): string
    {
        return $this->pedido(http_build_query($params));
    }

    /** GET em rep.html com a query já montada. */
    private function pedido(string $query): string
    {
        $endereco = trim($this->relogio->endereco);
        $host = parse_url("http://{$endereco}", PHP_URL_HOST) ?: $endereco;
        $porta = parse_url("http://{$endereco}", PHP_URL_PORT) ?: 80;

        $fp = @fsockopen($host, $porta, $errno, $errstr, static::TIMEOUT_CONEXAO);
        if (!$fp) {
            throw new Exception("Não conectou no relógio em {$endereco}: {$errstr}");
        }
        stream_set_timeout($fp, static::TIMEOUT_LEITURA);
        $caminho = '/rep.html?' . $query;
        fwrite($fp, "GET {$caminho} HTTP/1.0\r\nHost: {$host}\r\nConnection: close\r\n\r\n");
        $resposta = stream_get_contents($fp);
        $meta = stream_get_meta_data($fp);
        fclose($fp);

        if ($meta['timed_out']) {
            throw new Exception('O relógio demorou demais para responder.');
        }
        if ($resposta === false) {
            throw new Exception('O relógio não respondeu.');
        }
        // Página com cabeçalho HTTP: tira o cabeçalho. Download em HTTP/0.9 vem sem.
        if (str_starts_with($resposta, 'HTTP/')) {
            $fim = strpos($resposta, "\r\n\r\n");
            $resposta = $fim === false ? '' : substr($resposta, $fim + 4);
        }
        return $resposta;
    }
}
