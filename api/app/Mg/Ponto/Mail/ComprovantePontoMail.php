<?php

namespace Mg\Ponto\Mail;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Mg\Ponto\PontoComprovanteService;

/**
 * O comprovante da batida do aparelho por e-mail (TASK-313): o PDF assinado se gera
 * no worker, depois do commit da batida.
 */
class ComprovantePontoMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public int $codbatida)
    {
    }

    public function build()
    {
        $b = PontoComprovanteService::dados($this->codbatida);
        $batida = Carbon::parse($b->batida);
        return $this
            ->subject('Comprovante do ponto ' . $batida->format('d/m/Y H:i'))
            ->attachData(PontoComprovanteService::pdf($this->codbatida),
                'comprovante-ponto-' . $batida->format('Ymd-Hi') . '.pdf', ['mime' => 'application/pdf'])
            ->view('ponto.comprovante-mail')
            ->with(['b' => $b, 'batida' => $batida]);
    }
}
