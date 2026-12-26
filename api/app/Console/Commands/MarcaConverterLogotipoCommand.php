<?php

namespace App\Console\Commands;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Mg\Midia\MidiaService;
use Mg\Midia\MidiaTipo;

// Logotipo da marca (TASK-348): copia a imagem antiga da tblimagem
// (tblmarca.codimagem) para a midia (tblmarca.codmidia). So a marca que ainda
// nao tem logotipo na midia; pode rodar de novo. A tblimagem e a codimagem
// ficam como estao: o quiosque do MGLara ainda le.
// O nome do arquivo e' a tblimagem.arquivo ou, nas gravadas pelo MGLara, a
// tblimagem.observacoes.
class MarcaConverterLogotipoCommand extends Command
{
    protected $signature = 'marca:converter-logotipo
        {--pasta= : pasta das imagens antigas (padrao: public/imagens da api)}';

    protected $description = 'Copia o logotipo antigo das marcas (tblimagem) para a midia';

    public function handle()
    {
        $pasta = rtrim($this->option('pasta') ?: public_path('imagens'), '/');

        $marcas = DB::select("
            select m.codmarca, m.marca, coalesce(i.arquivo, i.observacoes) as arquivo
            from tblmarca m
            inner join tblimagem i on (i.codimagem = m.codimagem)
            where m.codmidia is null
            order by m.codmarca
        ");

        $convertidas = 0;
        $falhas = 0;
        foreach ($marcas as $m) {
            $arquivo = "{$pasta}/{$m->arquivo}";
            if (empty($m->arquivo) || !is_file($arquivo)) {
                $this->warn("#{$m->codmarca} {$m->marca}: arquivo não encontrado ({$arquivo})");
                $falhas++;
                continue;
            }
            try {
                // direto na tabela: a conversao nao e' alteracao da marca (nao mexe
                // no alterado em / por)
                DB::transaction(function () use ($m, $arquivo) {
                    $midia = MidiaService::criar($arquivo, MidiaTipo::MARCA);
                    DB::update('update tblmarca set codmidia = ? where codmarca = ?', [
                        $midia->codmidia,
                        $m->codmarca,
                    ]);
                });
                $this->line("#{$m->codmarca} {$m->marca}: convertida");
                $convertidas++;
            } catch (Exception $e) {
                $this->warn("#{$m->codmarca} {$m->marca}: {$e->getMessage()}");
                $falhas++;
            }
        }

        $this->info("{$convertidas} convertida(s), {$falhas} com problema, de " . count($marcas) . '.');
        return $falhas ? Command::FAILURE : Command::SUCCESS;
    }
}
