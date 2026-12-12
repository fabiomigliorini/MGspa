<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Mg\Midia\MidiaService;

// Lixeira da midia (TASK-82): apaga de vez (arquivos e linha) o que foi
// excluido ha mais de 30 dias
class MidiaEsvaziarLixeiraCommand extends Command
{
    protected $signature = 'midia:esvaziar-lixeira';

    protected $description = 'Apaga de vez as imagens que estão na lixeira há mais de 30 dias';

    public function handle()
    {
        $qtd = MidiaService::esvaziarLixeira();
        $this->info("{$qtd} imagem(ns) apagada(s) da lixeira.");
        return Command::SUCCESS;
    }
}
