<?php

namespace Mg\Ponto;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Roda uma vez, depois do pontodia.sql (TASK-339): as decisões gravadas no jeito
 * antigo viram a correção do dia do ponto, e depois a conta de todos os dias
 * abertos é gravada.
 * - tblpontodia.compensacao: P paga (carga zero), F folga a mais (carga do cargo);
 * - tbldiaria.ponto: D as horas com a diária, P no ponto;
 * - tblpontodsr: o totalizador dsr no domingo da semana.
 * Os dias de período fechado e os já corrigidos ficam como estão. As colunas e a
 * tabela antigas saem no pontodia_limpeza.sql (TASK-342).
 */
class PontoConverterDecisoesCommand extends Command
{
    protected $signature = 'ponto:converter-decisoes';

    protected $description = 'Converte Paga ou Folga, diária e DSR do jeito antigo em correção do dia do ponto (TASK-339)';

    private int $ok = 0;
    private array $erros = [];

    public function handle(): int
    {
        $desde = max(PontoService::inicio(), (string) (PontoService::ultimoDiaFechado()
            ? \Carbon\Carbon::parse(PontoService::ultimoDiaFechado())->addDay()->toDateString() : ''));

        if ($this->temColuna('tblpontodia', 'compensacao')) {
            foreach (DB::select("
                SELECT * FROM tblpontodia
                WHERE compensacao IS NOT NULL AND correcao IS NULL AND data >= :desde
                ORDER BY data
            ", ['desde' => $desde]) as $d) {
                $this->tenta("Paga ou Folga {$d->codcolaborador} {$d->data}", function () use ($d) {
                    $carga = $d->compensacao === 'P' ? 0 : PontoDiaService::cargaDoCargo((int) $d->codcolaborador, $d->data);
                    PontoDecisaoService::corrigirComOpcoes($d, ['carga' => $carga]);
                });
            }
        }

        if ($this->temColuna('tbldiaria', 'ponto')) {
            foreach (DB::select("
                SELECT d.* FROM tbldiaria d
                WHERE d.ponto IS NOT NULL AND d.codcolaborador IS NOT NULL AND d.data >= :desde
                ORDER BY d.data
            ", ['desde' => $desde]) as $di) {
                $this->tenta("Diária {$di->codcolaborador} {$di->data}", function () use ($di) {
                    $cod = PontoDiaService::codpontodia((int) $di->codcolaborador, $di->data);
                    abort_unless($cod, 422, 'o dia não está na escala');
                    $d = DB::selectOne('SELECT * FROM tblpontodia WHERE codpontodia = :cod', ['cod' => $cod]);
                    if (!$d->correcao) {
                        PontoDecisaoService::corrigirComOpcoes($d, $di->ponto === 'D' ? ['diaria' => true] : []);
                    }
                });
            }
        }

        if ($this->temTabela('tblpontodsr')) {
            foreach (DB::select("
                SELECT * FROM tblpontodsr WHERE semana + 6 >= :desde ORDER BY semana
            ", ['desde' => $desde]) as $s) {
                $dom = \Carbon\Carbon::parse($s->semana)->addDays(6)->toDateString();
                $this->tenta("DSR {$s->codcolaborador} {$dom}", function () use ($s, $dom) {
                    $cod = (int) $s->codcolaborador;
                    $ap = PontoService::apuracoes([$cod], \Carbon\Carbon::parse($s->semana), \Carbon\Carbon::parse($dom))[$cod] ?? null;
                    $semana = $ap['apuracao']['semanas'][0] ?? null;
                    abort_unless($semana, 422, 'colaborador não encontrado');
                    // a decisão de quando as faltas e os atrasos eram outros já não valia
                    abort_if((int) $semana['faltas'] !== (int) $s->faltas || (int) $semana['atrasos'] !== (int) $s->atrasos,
                        422, 'as faltas ou os atrasos mudaram depois da decisão: fica a sugestão do ponto');
                    PontoDecisaoService::gravarDsr($cod, $dom, (bool) $s->desconta, (int) $semana['carga']);
                });
            }
        }

        $this->info("Decisões convertidas: {$this->ok}");
        foreach ($this->erros as $e) {
            $this->warn($e);
        }

        // a conta de todos os dias abertos, gravada
        $cods = array_map(fn($l) => (int) $l->codcolaborador, DB::select('
            SELECT DISTINCT codcolaborador FROM tblpontodia WHERE data >= :desde
        ', ['desde' => $desde]));
        $ate = \Carbon\Carbon::yesterday()->toDateString();
        $n = $ate >= $desde ? PontoDiaService::regravar($cods, $desde, $ate) : 0;
        $this->info("Dias com a conta gravada: {$n}");
        return self::SUCCESS;
    }

    private function tenta(string $oque, callable $fn): void
    {
        try {
            DB::transaction($fn);
            $this->ok++;
        } catch (HttpException $e) {
            $this->erros[] = "{$oque}: {$e->getMessage()}";
        }
    }

    private function temColuna(string $tabela, string $coluna): bool
    {
        return (bool) DB::selectOne('
            SELECT 1 FROM information_schema.columns
            WHERE table_schema = current_schema() AND table_name = :t AND column_name = :c
        ', ['t' => $tabela, 'c' => $coluna]);
    }

    private function temTabela(string $tabela): bool
    {
        return (bool) DB::selectOne('
            SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = :t
        ', ['t' => $tabela]);
    }
}
