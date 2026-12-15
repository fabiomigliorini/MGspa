<?php

namespace Mg\Atendimento;

use Illuminate\Console\Command;

/**
 * Agendado todo dia (TASK-324): apaga do disco os arquivos dos pedidos do xerox pelo celular
 * atendidos ou cancelados há mais de ATENDIMENTO_DIAS_ARQUIVO dias, e os que subiram e não
 * viraram pedido. O pedido em aberto mantém o arquivo; o pedido continua no histórico.
 */
class AtendimentoArquivoApagarCommand extends Command
{
    protected $signature = 'atendimento:apagar-arquivos';

    protected $description = 'Apaga os arquivos dos pedidos do xerox atendidos ou cancelados há mais de N dias';

    public function handle(): int
    {
        $this->info('Arquivos apagados: ' . AtendimentoPedidoService::apagarArquivos());
        return self::SUCCESS;
    }
}
