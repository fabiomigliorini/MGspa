<?php

namespace Mg\Documento\Mail;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Mg\Documento\Documento;
use Mg\Documento\DocumentoService;
use Mg\Pessoa\Pessoa;

/**
 * O documento concluído vai, com o arquivo assinado em anexo, para quem assinou (TASK-337):
 * o PDF lacrado com o A1 ou, à mão, o papel digitalizado. O anexo se lê no worker.
 */
class DocumentoAssinadoMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public int $coddocumento, public int $codpessoa)
    {
    }

    public function build()
    {
        $documento = Documento::findOrFail($this->coddocumento);
        $empresa = DB::selectOne('
            SELECT p.pessoa
            FROM tblfilial f JOIN tblpessoa p ON p.codpessoa = f.codpessoa
            WHERE f.codfilial = :codfilial
        ', ['codfilial' => $documento->codfilial]);
        return $this
            ->subject("Documento assinado: {$documento->titulo}")
            ->attachData(
                DocumentoService::pdf($documento),
                DocumentoService::nomeArquivo($documento),
                ['mime' => DocumentoService::mime($documento)]
            )
            ->view('documento.assinado-mail')
            ->with([
                'documento' => $documento,
                'concluido' => Carbon::parse($documento->concluido),
                'pessoa' => Pessoa::findOrFail($this->codpessoa)->pessoa,
                'empresa' => $empresa->pessoa ?? null,
            ]);
    }
}
