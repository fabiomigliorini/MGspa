<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Exceptions\HttpResponseException;
use Mg\Pessoa\PessoaMidia;
use Mg\Pessoa\PessoaMidiaService;
use Mg\Rosto\InsightFaceService;

// Reconhecimento facial (TASK-396): assina de novo, pelo InsightFace Server, as fotos marcadas
// como rosto que ainda têm a assinatura de outro modelo. Serve à troca de modelo (do faceres da
// Human para o w600k_r50, e na próxima troca). A foto continua a mesma; muda só a assinatura.
// A foto em que o Server não acha o rosto fica como estava (com o modelo antigo ela não entra
// no reconhecimento) e sai na lista do fim: o RH marca outra foto para essa pessoa.
class RostoAssinarCommand extends Command
{
    protected $signature = 'rosto:assinar';

    protected $description = 'Assina de novo, com o modelo atual do reconhecimento facial, as fotos de rosto de outro modelo';

    public function handle()
    {
        $fotos = PessoaMidia::with(['Pessoa:codpessoa,pessoa', 'Midia'])
            ->whereNotNull('assinaturarosto')
            ->where(fn ($q) => $q->whereNull('modelorosto')->orWhere('modelorosto', '<>', InsightFaceService::MODELO))
            ->orderBy('codpessoamidia')
            ->get();
        $this->info("{$fotos->count()} foto(s) de rosto para assinar com " . InsightFaceService::MODELO . '.');

        $falhas = [];
        foreach ($fotos as $pm) {
            try {
                $vetor = InsightFaceService::vetor(PessoaMidiaService::assinaturaRosto($pm));
                // só a assinatura: o termo e o rosto único já valiam quando a foto foi marcada
                $pm->update(['assinaturarosto' => $vetor, 'modelorosto' => InsightFaceService::MODELO]);
                $this->line("ok    {$pm->codpessoamidia} {$pm->Pessoa?->pessoa}");
            } catch (HttpResponseException $e) {
                $dados = $e->getResponse()->getData(true);
                // sem o Server (ou com outro modelo), não adianta seguir
                if (($dados['motivo'] ?? null) !== 'semrosto') {
                    $this->error($dados['message'] ?? 'O reconhecimento facial não respondeu.');
                    return Command::FAILURE;
                }
                $falhas[] = $pm;
                $this->warn("falha {$pm->codpessoamidia} {$pm->Pessoa?->pessoa}: {$dados['message']}");
            }
        }

        if ($falhas) {
            $this->warn(count($falhas) . ' foto(s) sem rosto para o reconhecimento: o RH marca outra foto para essas pessoas.');
        }
        $this->info(($fotos->count() - count($falhas)) . ' foto(s) assinada(s).');
        return Command::SUCCESS;
    }
}
