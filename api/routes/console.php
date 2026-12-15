<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Schedule (porta do antigo app/Console/Kernel.php schedule())
|--------------------------------------------------------------------------
| Em L13 slim, schedule fica aqui. Cada item pode ser desativado
| comentando enquanto o command correspondente não estiver estável.
*/

// UPF-MT: a SEFAZ publica o valor no início do mês — tenta importar dias 1, 2 e 3.
Schedule::command('upf-mt:importar')->cron('0 6 1-3 * *')->withoutOverlapping();

Schedule::command('nota-fiscal:transferencia-entrada')->hourly();
Schedule::command('nfe-php:resolver-pendentes')->everyTenMinutes();

// Retencao de 2 anos dos XMLs de conversa com a SEFAZ. So mexe em conversas/ — as arvores
// de documento fiscal ficam para sempre.
Schedule::command('nfe-php:limpar-conversas')->dailyAt('03:20');
Schedule::command('nfe-php:dist-dfe')->everyThirtyMinutes();
// Motor de imagens midia (TASK-82): a lixeira apaga de vez depois de 30 dias e os
// tamanhos gerados sem uso ha 30 dias saem do disco
Schedule::command('midia:esvaziar-lixeira')->dailyAt('03:40')->withoutOverlapping();
Schedule::command('midia:limpar-tamanhos')->dailyAt('03:50')->withoutOverlapping();
// Caixa de DF-e da NFS-e no ADN (TASK-279)
Schedule::command('nfse:dist-dfe')->everyThirtyMinutes();
Schedule::command('estoque:calcular-minimo-maximo --enviar-mail-faltando')->dailyAt('00:01');
Schedule::command('boleto-bb:consultar-liquidados')->twiceDaily(4, 13);
Schedule::command('pix:consultar --horas=36')->everyTenMinutes();
// Livro de ocorrencias (TASK-205): negocio aberto parado alem do tempo do PDV
Schedule::command('ocorrencia:negocio-esquecido')->everyTenMinutes()->withoutOverlapping();
// Catálogo do PDV (TASK-197): json e diff de produtos e pessoas a cada rodada, sempre
Schedule::command('pdv:catalogo')->everyFifteenMinutes()->withoutOverlapping();
// Relógios de ponto (TASK-309): batidas desde a última leitura e folga sem batida confirmada
Schedule::command('relogio-ponto:importar')->everyFifteenMinutes()->withoutOverlapping();
// Batidas do aparelho da loja (TASK-313): foto 60 dias depois de conferida, localizacao
// depois de 5 anos, e quem saiu sai do REP-P
Schedule::command('ponto:limpar-batidas')->dailyAt('03:30')->withoutOverlapping();
// Pedido do xerox pelo celular (TASK-324): o arquivo do pedido atendido ou cancelado sai N dias
// depois; o que subiu e nao virou pedido, no dia seguinte
Schedule::command('atendimento:apagar-arquivos')->dailyAt('03:35')->withoutOverlapping();
Schedule::command('aniversariantes:individual')->dailyAt('08:00');
Schedule::command('aniversariantes:geral')->dailyAt('08:00');
Schedule::command('ranking-produto:refresh')
    ->dailyAt('05:00')
    ->runInBackground()
    ->withoutOverlapping();
