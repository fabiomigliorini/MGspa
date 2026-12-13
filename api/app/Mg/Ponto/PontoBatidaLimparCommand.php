<?php

namespace Mg\Ponto;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Mg\Midia\Midia;
use Mg\Midia\MidiaService;
use Mg\Ocorrencia\OcorrenciaService;

/**
 * Agendado todo dia (TASK-313), para as batidas do aparelho da loja:
 * - a foto da batida com senha sai 60 dias depois de o RH conferir a ocorrência;
 * - a localização sai depois de 5 anos (o prazo para reclamar na Justiça do Trabalho);
 * - quem saiu da empresa sai do REP-P: registro 5 "E" no ARP.
 * A batida continua.
 */
class PontoBatidaLimparCommand extends Command
{
    protected $signature = 'ponto:limpar-batidas';

    protected $description = 'Apaga a foto e a localização vencidas das batidas do dispositivo e tira do REP-P quem saiu';

    const ANOS_LOCALIZACAO = 5;

    public function handle(): int
    {
        $this->info('Fotos apagadas: ' . $this->fotos());
        $this->info('Localizações apagadas: ' . $this->localizacoes());
        $this->info('Saídas no REP-P: ' . $this->saidas());
        return self::SUCCESS;
    }

    private function fotos(): int
    {
        $regs = DB::select('
            SELECT b.codbatida, b.codmidia
            FROM tblbatida b
            JOIN tblocorrencia o ON o.tabela = \'tblbatida\' AND o.codigo = b.codbatida
                AND o.tipo IN (' . implode(',', OcorrenciaService::TIPOS_PONTO) . ')
            WHERE b.codmidia IS NOT NULL
              AND o.conferencia < now() - make_interval(days => :dias)
        ', ['dias' => PontoOcorrenciaService::DIAS_FOTO]);
        foreach ($regs as $r) {
            DB::transaction(function () use ($r) {
                DB::update('UPDATE tblbatida SET codmidia = NULL WHERE codbatida = :cod', ['cod' => $r->codbatida]);
                if ($midia = Midia::find($r->codmidia)) {
                    MidiaService::apagar($midia);
                }
            });
        }
        return count($regs);
    }

    private function localizacoes(): int
    {
        return DB::update('
            UPDATE tblbatida SET latitude = NULL, longitude = NULL, precisao = NULL
            WHERE origem = \'P\'
              AND batida < now() - make_interval(years => :anos)
              AND (latitude IS NOT NULL OR longitude IS NOT NULL OR precisao IS NOT NULL)
        ', ['anos' => static::ANOS_LOCALIZACAO]);
    }

    /** O empregado do REP-P (último registro 5 não é "E") sem contrato hoje que bata ponto na filial. */
    private function saidas(): int
    {
        $regs = DB::select("
            SELECT u.codfilial, u.cpf, u.nome, (
                SELECT COALESCE(c.codusuarioalteracao, c.codusuariocriacao)
                FROM tblcolaborador c JOIN tblpessoa p ON p.codpessoa = c.codpessoa
                WHERE c.codfilial = u.codfilial
                  AND lpad(regexp_replace(p.cnpj, '\\D', '', 'g'), 12, '0') = u.cpf
                ORDER BY c.codcolaborador DESC LIMIT 1
            ) AS codusuario
            FROM (
                SELECT DISTINCT ON (r.codfilial, substr(r.linha, 36, 12))
                    r.codfilial, substr(r.linha, 36, 12) AS cpf, substr(r.linha, 35, 1) AS operacao,
                    trim(substr(r.linha, 48, 52)) AS nome
                FROM tblpontoregistro r
                WHERE r.tipo = 5
                ORDER BY r.codfilial, substr(r.linha, 36, 12), r.nsr DESC
            ) u
            WHERE u.operacao <> 'E'
              AND NOT EXISTS (
                SELECT 1 FROM tblcolaborador c JOIN tblpessoa p ON p.codpessoa = c.codpessoa
                WHERE c.codfilial = u.codfilial
                  AND lpad(regexp_replace(p.cnpj, '\\D', '', 'g'), 12, '0') = u.cpf
                  AND c.bateponto
                  AND c.contratacao <= current_date
                  AND (c.rescisao IS NULL OR c.rescisao >= current_date)
              )
        ");
        foreach ($regs as $r) {
            DB::transaction(fn() => PontoRepService::excluirEmpregado((int) $r->codfilial, $r->cpf, $r->nome,
                $r->codusuario ? (int) $r->codusuario : null));
        }
        return count($regs);
    }
}
