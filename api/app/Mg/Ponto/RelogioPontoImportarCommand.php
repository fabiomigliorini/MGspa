<?php

namespace Mg\Ponto;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mg\Escala\EscalaDiaService;

/**
 * Importação agendada dos relógios de ponto (TASK-309): lê cada relógio ativo
 * do NSR seguinte ao último gravado e confirma como tirada a folga que passou
 * sem batida. Antes, confere o número de fabricação: aparelho trocado vira
 * relógio novo (RelogioPontoService::aparelho).
 * Um relógio que não responde não segura os outros; enquanto ele não for lido,
 * a confirmação não avança (ou o RH inativa o relógio).
 * O relógio lido por arquivo (TASK-86) fica de fora: o RH sobe o arquivo, e até
 * lá ele também segura a confirmação.
 */
class RelogioPontoImportarCommand extends Command
{
    protected $signature = 'relogio-ponto:importar';

    protected $description = 'Importa as batidas dos relógios de ponto e confirma as folgas sem batida';

    public function handle(): int
    {
        $erros = 0;
        $relogios = RelogioPonto::ativo()
            ->whereNotIn('modelo', RelogioPontoService::POR_ARQUIVO)
            ->orderBy('codrelogioponto')
            ->get();
        foreach ($relogios as $relogio) {
            try {
                $numero = RelogioPontoService::driver($relogio)->numeroFabricacao();
                $antes = $relogio->codrelogioponto;
                $relogio = DB::transaction(fn() => RelogioPontoService::aparelho($relogio, $numero));
                if ($relogio->codrelogioponto !== $antes) {
                    $this->warn("{$relogio->relogioponto}: outro aparelho ({$numero}); o relógio {$antes} ficou "
                        . "inativo e o novo é o {$relogio->codrelogioponto}");
                }
                $nsr = RelogioPontoService::nsrDaLeitura($relogio);
                $afd = RelogioPontoService::baixarNovos($relogio, $nsr);
                $r = DB::transaction(fn() => RelogioPontoService::gravar($relogio, $afd));
                $this->info("{$relogio->relogioponto}: do NSR {$nsr}, {$r['lidas']} batidas lidas, "
                    . "{$r['novas']} novas, {$r['empregados']} empregados");
            } catch (\Throwable $e) {
                $erros++;
                Log::warning("Relógio de ponto {$relogio->relogioponto}: {$e->getMessage()}");
                $this->error("{$relogio->relogioponto}: {$e->getMessage()}");
            }
        }

        $confirmadas = DB::transaction(fn() => EscalaDiaService::confirmarPeloRelogio());
        $this->info("Folgas confirmadas pelo relógio: {$confirmadas}");

        return $erros ? self::FAILURE : self::SUCCESS;
    }
}
