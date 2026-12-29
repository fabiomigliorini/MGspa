<?php

namespace Mg\Titulo;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

use Mg\NFePHP\NFePHPService;
use Mg\NFePHP\NFePHPPathService;
use Mg\NotaFiscalServico\NfseService;
use Mg\Negocio\NegocioAnexoService;
use Mg\Pdv\RomaneioService;
use Mg\Titulo\BoletoBb\BoletoBbService;
use Dompdf\Dompdf;

class TituloAgrupamentoMail extends Mailable
{
    use Queueable, SerializesModels;

    public $ta;
    public $nfs;
    public $negs;
    public $bols;
    public $baixas;
    public $nfses;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(TituloAgrupamento $ta, $nfs, $negs, $bols, $baixas, $nfses = [])
    {
        $this->nfses = $nfses;
        $this->ta = $ta;
        $this->nfs = $nfs;
        $this->negs = $negs;
        $this->bols = $bols;
        $this->baixas = $baixas;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {

        // Formata Titulo
        $cod = formataCodigo($this->ta->codtituloagrupamento);
        $this->subject("Agrupamento {$cod}");
        $this->replyTo('cobranca@mgpapelaria.com.br', 'MG Papelaria - Cobrança');


        // Renderiza View
        $this->view('titulo-agrupamento.mail')->with([
            'ta' => $this->ta,
            'baixas' => $this->baixas
        ]);


        // Anexa Boleto
        foreach ($this->bols as $bol) {
            $pdf = BoletoBbService::pdf($bol);
            $this->attachData($pdf, "Boleto{$bol->codtituloboleto}.pdf", [
                'mime' => 'application/pdf',
            ]);
        }

        // Anexa Notas Fiscais
        foreach ($this->nfs as $nf) {
            $path = NFePHPPathService::pathDanfe($nf);
            if (!file_exists($path)) {
                NFePHPService::danfe($nf);
            }
            if (file_exists($path)) {
                $this->attach($path);
            }
            $path = NFePHPPathService::pathNFeAutorizada($nf);
            if (file_exists($path)) {
                $this->attach($path);
            }
        }

        // Anexa Notas de Servico (TASK-384): o DANFSe e' gerado na hora, como no e-mail da NFS-e
        foreach ($this->nfses as $nfse) {
            $this->attach(NfseService::danfse($nfse));
            $path = NFePHPPathService::pathNfseAutorizada($nfse);
            if (file_exists($path)) {
                $this->attach($path);
            }
        }

        // Anexa Romaneios
        foreach ($this->negs as $neg) {
            $pdf = RomaneioService::pdf($neg, false);
            $this->attachData($pdf, "Negocio{$neg->codnegocio}.pdf", [
                'mime' => 'application/pdf',
            ]);
            $listagem = NegocioAnexoService::listagem($neg->codnegocio);
            $dir = NegocioAnexoService::diretorio($neg->codnegocio);
            $iAnexo = 1;
            foreach ($listagem as $pasta => $anexos) {
                foreach ($anexos as $anexo) {
                    switch ($pasta) {
                        case 'pdf':
                            $data = Storage::disk('negocio-anexo')->get("{$dir}/{$pasta}/{$anexo}");
                            $this->attachData($data, "Negocio{$neg->codnegocio}-Anexo-{$iAnexo}.pdf", [
                                'mime' => 'application/pdf',
                            ]);
                            break;
                        case 'lixeira':
                        case 'confissao':
                        case 'imagem':
                        default:
                            break;
                    }
                }
                $iAnexo++;
            }
        }

        return $this;
    }
}
