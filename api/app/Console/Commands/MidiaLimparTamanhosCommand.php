<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Mg\Midia\MidiaService;

// Tamanhos da midia (TASK-82): apaga os gerados (thumb, card, detalhe, full)
// que ninguem pediu nos ultimos 30 dias. O original fica; o tamanho nasce de
// novo no proximo pedido.
class MidiaLimparTamanhosCommand extends Command
{
    protected $signature = 'midia:limpar-tamanhos';

    protected $description = 'Apaga os tamanhos gerados das imagens sem uso há mais de 30 dias';

    public function handle()
    {
        $qtd = MidiaService::limparTamanhos();
        $this->info("{$qtd} arquivo(s) de tamanho apagado(s).");
        return Command::SUCCESS;
    }
}
