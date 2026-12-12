<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Exception;

/**
 * Driver do relógio Henry SuperFácil, pela página web antiga do relógio ("REP Server"):
 * entra com usuário e senha, baixa o AFD (Portaria 1510) filtrado por data ou por NSR e sai.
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
    private function sessao(callable $pedido): string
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
        $endereco = trim($this->relogio->endereco);
        $host = parse_url("http://{$endereco}", PHP_URL_HOST) ?: $endereco;
        $porta = parse_url("http://{$endereco}", PHP_URL_PORT) ?: 80;

        $fp = @fsockopen($host, $porta, $errno, $errstr, static::TIMEOUT_CONEXAO);
        if (!$fp) {
            throw new Exception("Não conectou no relógio em {$endereco}: {$errstr}");
        }
        stream_set_timeout($fp, static::TIMEOUT_LEITURA);
        $caminho = '/rep.html?' . http_build_query($params);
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
