<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

use Carbon\Carbon;

use Mg\Portador\Portador;
use Mg\Pix\PixService;

class PixConsultar extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pix:consultar {--codportador=} {--inicio=} {--fim=} {--pagina=} {--horas=96}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Consulta via API pix recebidos';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        Log::info("Consultando PIX Recebidos");
        // sem --inicio, cada portador comeca de onde a ultima consulta
        // completa dele chegou; sem nenhuma ainda, as ultimas --horas (TASK-328)
        $inicio = $this->option('inicio') ?? null;
        if (!empty($inicio)) {
            $inicio = Carbon::parse($inicio);
        }
        $horas = intval($this->option('horas') ?? 96);
        $fim = $this->option('fim') ?? null;
        if (!empty($fim)) {
            $fim = Carbon::parse($fim);
        } else {
            $fim = Carbon::now();
        }
        if ($fim->gt(Carbon::now())) {
            $fim = Carbon::now();
        }
        $umaPagina = $this->option('pagina') !== null;
        $pagina = intval($this->option('pagina') ?? 0);

        $qry = Portador::ativo()->whereNotNull('pixdict')->orderBy('codportador');
        if ($codportador = $this->option('codportador')) {
            $qry->where('codportador', $codportador);
        }
        $portadores = $qry->get();
        foreach ($portadores as $portador) {
            try {
                $inicioPortador = $inicio ?? PixService::inicioConsulta($portador, $horas);
                Log::info("Consultando PIX Recebidos Portador {$portador->codportador} ({$portador->portador}) desde {$inicioPortador->format('Y-m-d H:i:s')}");
                $processados = 0;
                $paginaAtual = $pagina;
                do {
                    $ret = PixService::consultarPix(
                        $portador,
                        $inicioPortador,
                        $fim,
                        $paginaAtual
                    );
                    $continuar = false;
                    if (!$umaPagina) {
                        // o BB sem nenhum PIX na janela volta sem paginacao
                        $pag = $ret['parametros']['paginacao'] ?? null;
                        $continuar = $pag && ($pag['paginaAtual'] < ($pag['quantidadeDePaginas'] - 1));
                        if ($continuar) {
                            $paginaAtual = $pag['paginaAtual'] + 1;
                        }
                    }
                    $processados += count($ret['processados']);
                } while ($continuar);
                // todas as paginas vieram: a proxima consulta comeca dali
                if (!$umaPagina) {
                    PixService::consultaCompleta($portador, $fim);
                }
                Log::info("Processados {$processados} PIX Recebidos do Portador {$portador->codportador} ({$portador->portador})");
            } catch (\Exception $e) {
                Log::warning("Erro ao consultar PIX do Portador {$portador->codportador} ({$portador->portador}): {$e->getMessage()}");
            }
        }
    }
}
