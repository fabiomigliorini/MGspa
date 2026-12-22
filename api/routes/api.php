<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas de Auth/OAuth/OIDC
|--------------------------------------------------------------------------
| Vivem em routes/web.php sob paths raiz spec-compliant:
|   /oauth/token, /oauth/revoke, /oauth/introspect (RFC 6749/7009/7662)
|   /oauth/authorize × 3 (consent + approve + deny — RFC 6749)
|   /userinfo (OIDC Core 1.0 §5.3)
|   /login (HTML page com fetch JS pra /oauth/token)
|
| Aqui em routes/api.php só ficam as rotas de domínio (v1/...).
*/

/*
|--------------------------------------------------------------------------
| Rotas migradas do MGspa/laravel (Marcos 3+)
|--------------------------------------------------------------------------
| À medida que controllers são migradas, registrar aqui com os MESMOS
| paths que tinham no legacy — assim, quando o cutover for feito, os
| frontends não precisam mudar nada.
*/

Route::middleware(['auth:api'])->prefix('v1')->group(function () {
    // Tabela IBPT - tributos aproximados da Lei 12.741 (08/08/2026)
    // A importacao e um request por UF: o dedup do axios no front usa o corpo da
    // requisicao como chave e, com FormData, dois POSTs para a mesma URL colidem.
    Route::get('ibpt', [\Mg\Ibpt\IbptController::class, 'index']);
    Route::post('ibpt/{uf}', [\Mg\Ibpt\IbptController::class, 'importar'])->where('uf', '[A-Za-z]{2}');

    // Feriado (migrado em 23/05/2026)
    Route::get('feriado/', [\Mg\Feriado\FeriadoController::class, 'index']);
    Route::get('feriado/{codferiado}', [\Mg\Feriado\FeriadoController::class, 'show'])->whereNumber('codferiado');
    Route::post('feriado/', [\Mg\Feriado\FeriadoController::class, 'store']);
    Route::put('feriado/{codferiado}', [\Mg\Feriado\FeriadoController::class, 'update']);
    Route::delete('feriado/{codferiado}', [\Mg\Feriado\FeriadoController::class, 'destroy']);
    Route::post('feriado/{codferiado}/inativo', [\Mg\Feriado\FeriadoController::class, 'inativar']);
    Route::delete('feriado/{codferiado}/inativo', [\Mg\Feriado\FeriadoController::class, 'ativar']);
    Route::post('feriado/gerar-ano', [\Mg\Feriado\FeriadoController::class, 'gerarAno']);

    // TipoSetor (migrado em 23/05/2026)
    Route::get('tipo-setor/', [\Mg\Filial\TipoSetorController::class, 'index']);
    Route::get('tipo-setor/{codtiposetor}', [\Mg\Filial\TipoSetorController::class, 'show'])->whereNumber('codtiposetor');
    Route::post('tipo-setor/', [\Mg\Filial\TipoSetorController::class, 'store']);
    Route::put('tipo-setor/{codtiposetor}', [\Mg\Filial\TipoSetorController::class, 'update']);
    Route::delete('tipo-setor/{codtiposetor}', [\Mg\Filial\TipoSetorController::class, 'destroy']);
    Route::post('tipo-setor/{codtiposetor}/inativo', [\Mg\Filial\TipoSetorController::class, 'inativar']);
    Route::delete('tipo-setor/{codtiposetor}/inativo', [\Mg\Filial\TipoSetorController::class, 'ativar']);

    // Setor (migrado em 23/05/2026)
    Route::get('setor/', [\Mg\Filial\SetorController::class, 'index']);
    Route::post('setor/', [\Mg\Filial\SetorController::class, 'store']);
    Route::put('setor/{codsetor}', [\Mg\Filial\SetorController::class, 'update']);
    Route::delete('setor/{codsetor}', [\Mg\Filial\SetorController::class, 'destroy']);
    Route::post('setor/{codsetor}/inativo', [\Mg\Filial\SetorController::class, 'inativar']);
    Route::delete('setor/{codsetor}/inativo', [\Mg\Filial\SetorController::class, 'ativar']);

    // UnidadeNegocio (migrado em 23/05/2026)
    Route::get('unidade-negocio/', [\Mg\Filial\UnidadeNegocioController::class, 'index']);
    Route::post('unidade-negocio/', [\Mg\Filial\UnidadeNegocioController::class, 'store']);
    Route::get('unidade-negocio/{codunidadenegocio}', [\Mg\Filial\UnidadeNegocioController::class, 'show']);
    Route::put('unidade-negocio/{codunidadenegocio}', [\Mg\Filial\UnidadeNegocioController::class, 'update']);
    Route::delete('unidade-negocio/{codunidadenegocio}', [\Mg\Filial\UnidadeNegocioController::class, 'destroy']);
    Route::post('unidade-negocio/{codunidadenegocio}/inativo', [\Mg\Filial\UnidadeNegocioController::class, 'inativar']);
    Route::delete('unidade-negocio/{codunidadenegocio}/inativo', [\Mg\Filial\UnidadeNegocioController::class, 'ativar']);

    // Etnia (migrado em 23/05/2026)
    Route::get('etnia/', [\Mg\Pessoa\EtniaController::class, 'index']);
    Route::post('etnia/', [\Mg\Pessoa\EtniaController::class, 'store']);
    Route::get('etnia/{codetnia}', [\Mg\Pessoa\EtniaController::class, 'show']);
    Route::put('etnia/{codetnia}', [\Mg\Pessoa\EtniaController::class, 'update']);
    Route::delete('etnia/{codetnia}', [\Mg\Pessoa\EtniaController::class, 'destroy']);
    Route::post('etnia/{codetnia}/inativo', [\Mg\Pessoa\EtniaController::class, 'inativar']);
    Route::delete('etnia/{codetnia}/inativo', [\Mg\Pessoa\EtniaController::class, 'ativar']);

    // EstadoCivil (migrado em 23/05/2026)
    Route::get('estado-civil/', [\Mg\Pessoa\EstadoCivilController::class, 'index']);
    Route::post('estado-civil/', [\Mg\Pessoa\EstadoCivilController::class, 'store']);
    Route::get('estado-civil/{codestadocivil}', [\Mg\Pessoa\EstadoCivilController::class, 'show']);
    Route::put('estado-civil/{codestadocivil}', [\Mg\Pessoa\EstadoCivilController::class, 'update']);
    Route::delete('estado-civil/{codestadocivil}', [\Mg\Pessoa\EstadoCivilController::class, 'destroy']);
    Route::post('estado-civil/{codestadocivil}/inativo', [\Mg\Pessoa\EstadoCivilController::class, 'inativar']);
    Route::delete('estado-civil/{codestadocivil}/inativo', [\Mg\Pessoa\EstadoCivilController::class, 'ativar']);

    // GrauInstrucao (migrado em 23/05/2026)
    Route::get('grau-instrucao/', [\Mg\Pessoa\GrauInstrucaoController::class, 'index']);
    Route::post('grau-instrucao/', [\Mg\Pessoa\GrauInstrucaoController::class, 'store']);
    Route::get('grau-instrucao/{codgrauinstrucao}', [\Mg\Pessoa\GrauInstrucaoController::class, 'show']);
    Route::put('grau-instrucao/{codgrauinstrucao}', [\Mg\Pessoa\GrauInstrucaoController::class, 'update']);
    Route::delete('grau-instrucao/{codgrauinstrucao}', [\Mg\Pessoa\GrauInstrucaoController::class, 'destroy']);
    Route::post('grau-instrucao/{codgrauinstrucao}/inativo', [\Mg\Pessoa\GrauInstrucaoController::class, 'inativar']);
    Route::delete('grau-instrucao/{codgrauinstrucao}/inativo', [\Mg\Pessoa\GrauInstrucaoController::class, 'ativar']);

    // Cargo (migrado em 23/05/2026)
    Route::get('cargo/', [\Mg\Colaborador\CargoController::class, 'index']);
    Route::post('cargo/', [\Mg\Colaborador\CargoController::class, 'create']);
    Route::get('cargo/{codcargo}/', [\Mg\Colaborador\CargoController::class, 'show']);
    Route::put('cargo/{codcargo}/', [\Mg\Colaborador\CargoController::class, 'update']);
    Route::delete('cargo/{codcargo}/', [\Mg\Colaborador\CargoController::class, 'delete']);
    Route::post('cargo/{codcargo}/inativo', [\Mg\Colaborador\CargoController::class, 'inativar']);
    Route::delete('cargo/{codcargo}/inativo', [\Mg\Colaborador\CargoController::class, 'ativar']);
    Route::get('cargo/pessoas-cargo/{codcargo}', [\Mg\Colaborador\CargoController::class, 'pessoasDoCargo']);

    // GrupoCliente (migrado em 23/05/2026)
    Route::get('grupocliente/', [\Mg\Pessoa\GrupoClienteController::class, 'index']); // legacy alias
    Route::get('grupo-cliente', [\Mg\Pessoa\GrupoClienteController::class, 'index']);
    Route::get('grupo-cliente/{codgrupocliente}', [\Mg\Pessoa\GrupoClienteController::class, 'show']);
    Route::post('grupo-cliente', [\Mg\Pessoa\GrupoClienteController::class, 'store']);
    Route::put('grupo-cliente/{codgrupocliente}', [\Mg\Pessoa\GrupoClienteController::class, 'update']);
    Route::post('grupo-cliente/{codgrupocliente}/inativo', [\Mg\Pessoa\GrupoClienteController::class, 'inativar']);
    Route::delete('grupo-cliente/{codgrupocliente}/inativo', [\Mg\Pessoa\GrupoClienteController::class, 'ativar']);
    Route::delete('grupo-cliente/{codgrupocliente}', [\Mg\Pessoa\GrupoClienteController::class, 'destroy']);

    // Empresa (migrado em 23/05/2026)
    Route::get('empresa/', [\Mg\Filial\EmpresaController::class, 'index']);
    Route::post('empresa/', [\Mg\Filial\EmpresaController::class, 'store']);
    Route::get('empresa/{codempresa}', [\Mg\Filial\EmpresaController::class, 'show']);
    Route::put('empresa/{codempresa}', [\Mg\Filial\EmpresaController::class, 'update']);
    Route::delete('empresa/{codempresa}', [\Mg\Filial\EmpresaController::class, 'destroy']);
    Route::post('empresa/{codempresa}/contingencia', [\Mg\Filial\EmpresaController::class, 'contingenciaEntrar']);
    Route::delete('empresa/{codempresa}/contingencia', [\Mg\Filial\EmpresaController::class, 'contingenciaSair']);
    Route::post('empresa/{codempresa}/inativo', [\Mg\Filial\EmpresaController::class, 'inativar']);
    Route::delete('empresa/{codempresa}/inativo', [\Mg\Filial\EmpresaController::class, 'ativar']);

    // CertidaoEmissor (migrado em 23/05/2026)
    Route::get('certidao-emissor/', [\Mg\Certidao\CertidaoEmissorController::class, 'index']);
    Route::get('certidao-emissor/{codcertidaoemissor}', [\Mg\Certidao\CertidaoEmissorController::class, 'show'])->whereNumber('codcertidaoemissor');
    Route::post('certidao-emissor/', [\Mg\Certidao\CertidaoEmissorController::class, 'store']);
    Route::put('certidao-emissor/{codcertidaoemissor}', [\Mg\Certidao\CertidaoEmissorController::class, 'update']);
    Route::delete('certidao-emissor/{codcertidaoemissor}', [\Mg\Certidao\CertidaoEmissorController::class, 'destroy']);
    Route::post('certidao-emissor/{codcertidaoemissor}/inativo', [\Mg\Certidao\CertidaoEmissorController::class, 'inativar']);
    Route::delete('certidao-emissor/{codcertidaoemissor}/inativo', [\Mg\Certidao\CertidaoEmissorController::class, 'ativar']);

    // EstoqueLocal (migrado em 23/05/2026) — só leitura
    Route::get('estoque-local', [\Mg\Estoque\EstoqueLocalController::class, 'index']);
    Route::get('estoque-local/{id}', [\Mg\Estoque\EstoqueLocalController::class, 'show']);
    Route::post('estoque-local', [\Mg\Estoque\EstoqueLocalController::class, 'store']);
    Route::get('estoque-local/{id}/indicadores', [\Mg\Estoque\EstoqueLocalController::class, 'indicadores'])->whereNumber('id');
    Route::put('estoque-local/{id}', [\Mg\Estoque\EstoqueLocalController::class, 'update'])->whereNumber('id');
    Route::post('estoque-local/{id}/inativo', [\Mg\Estoque\EstoqueLocalController::class, 'inativar'])->whereNumber('id');
    Route::delete('estoque-local/{id}/inativo', [\Mg\Estoque\EstoqueLocalController::class, 'ativar'])->whereNumber('id');

    // Veiculo (migrado em 23/05/2026)
    Route::get('veiculo', [\Mg\Veiculo\VeiculoController::class, 'index']);
    Route::get('veiculo/{id}', [\Mg\Veiculo\VeiculoController::class, 'show']);
    Route::put('veiculo/{id}', [\Mg\Veiculo\VeiculoController::class, 'update']);
    Route::post('veiculo', [\Mg\Veiculo\VeiculoController::class, 'store']);
    Route::post('veiculo/{id}/inativo', [\Mg\Veiculo\VeiculoController::class, 'inativar']);
    Route::delete('veiculo/{id}/inativo', [\Mg\Veiculo\VeiculoController::class, 'ativar']);
    Route::delete('veiculo/{id}', [\Mg\Veiculo\VeiculoController::class, 'delete']);

    // VeiculoTipo (migrado em 23/05/2026)
    Route::get('veiculo-tipo', [\Mg\Veiculo\VeiculoTipoController::class, 'index']);
    Route::get('veiculo-tipo/{id}', [\Mg\Veiculo\VeiculoTipoController::class, 'show']);
    Route::put('veiculo-tipo/{id}', [\Mg\Veiculo\VeiculoTipoController::class, 'update']);
    Route::post('veiculo-tipo', [\Mg\Veiculo\VeiculoTipoController::class, 'store']);
    Route::post('veiculo-tipo/{id}/inativo', [\Mg\Veiculo\VeiculoTipoController::class, 'inativar']);
    Route::delete('veiculo-tipo/{id}/inativo', [\Mg\Veiculo\VeiculoTipoController::class, 'ativar']);
    Route::delete('veiculo-tipo/{id}', [\Mg\Veiculo\VeiculoTipoController::class, 'delete']);

    // VeiculoConjunto (migrado em 23/05/2026)
    Route::get('veiculo-conjunto', [\Mg\Veiculo\VeiculoConjuntoController::class, 'index']);
    Route::get('veiculo-conjunto/{id}', [\Mg\Veiculo\VeiculoConjuntoController::class, 'show']);
    Route::put('veiculo-conjunto/{id}', [\Mg\Veiculo\VeiculoConjuntoController::class, 'update']);
    Route::post('veiculo-conjunto', [\Mg\Veiculo\VeiculoConjuntoController::class, 'store']);
    Route::post('veiculo-conjunto/{id}/inativo', [\Mg\Veiculo\VeiculoConjuntoController::class, 'inativar']);
    Route::delete('veiculo-conjunto/{id}/inativo', [\Mg\Veiculo\VeiculoConjuntoController::class, 'ativar']);
    Route::delete('veiculo-conjunto/{id}', [\Mg\Veiculo\VeiculoConjuntoController::class, 'delete']);

    // Selects (migrados em 23/05/2026) — todos GET com index estático
    Route::get('select/pessoa', [\Mg\Select\SelectPessoaController::class, 'index']);
    Route::get('select/cidade', [\Mg\Select\SelectCidadeController::class, 'index']);
    Route::get('select/impressora', [\Mg\Select\SelectImpressoraController::class, 'index']);
    Route::get('select/filial', [\Mg\Select\SelectFilialController::class, 'index']);
    Route::get('select/estoque-local', [\Mg\Select\SelectEstoqueLocalController::class, 'index']);
    Route::get('select/estado', [\Mg\Select\SelectEstadoController::class, 'index']);
    Route::get('select/veiculo-tipo', [\Mg\Select\SelectVeiculoTipoController::class, 'index']);
    Route::get('select/veiculo', [\Mg\Select\SelectVeiculoController::class, 'index']);
    Route::get('select/produto-barra', [\Mg\Select\SelectProdutoBarraController::class, 'index']);
    Route::get('select/usuario', [\Mg\Select\SelectUsuarioController::class, 'index']);
    Route::get('select/portador', [\Mg\Select\SelectPortadorController::class, 'index']);
    Route::get('select/natureza-operacao', [\Mg\Select\SelectNaturezaOperacaoController::class, 'index']);
    Route::get('select/grupo-economico', [\Mg\Select\SelectGrupoEconomicoController::class, 'index']);
    Route::get('select/tipo-produto', [\Mg\Select\SelectTipoProdutoController::class, 'index']);
    Route::get('select/tributo', [\Mg\Select\SelectTributoController::class, 'index']);
    Route::get('select/tipo-titulo', [\Mg\Select\SelectTipoTituloController::class, 'index']);
    Route::get('select/conta-contabil', [\Mg\Select\SelectContaContabilController::class, 'index']);
    Route::get('select/banco', [\Mg\Select\SelectBancoController::class, 'index']);
    Route::get('select/estoque-movimento-tipo', [\Mg\Select\SelectEstoqueMovimentoTipoController::class, 'index']);
    Route::get('select/tributacao', [\Mg\Select\SelectTributacaoController::class, 'index']);
    Route::get('select/moeda', [\Mg\Select\SelectMoedaController::class, 'index']);
    Route::get('select/vale-modelo', [\Mg\Select\SelectValeModeloController::class, 'index']);
    Route::get('select/maquineta', [\Mg\Select\SelectMaquinetaController::class, 'index']);
    Route::get('select/pdv', [\Mg\Select\SelectPdvController::class, 'index']);
    Route::get('select/tributacao-nacional', [\Mg\Select\SelectTributacaoNacionalController::class, 'index']);
    Route::get('select/nbs', [\Mg\Select\SelectNbsController::class, 'index']);

    // Selects: resolução por id (objeto único ou 404) — padrão GET select/{ent}/{id}
    Route::get('select/pessoa/{id}', [\Mg\Select\SelectPessoaController::class, 'show'])->whereNumber('id');
    Route::get('select/cidade/{id}', [\Mg\Select\SelectCidadeController::class, 'show'])->whereNumber('id');
    Route::get('select/impressora/{id}', [\Mg\Select\SelectImpressoraController::class, 'show']);
    Route::get('select/filial/{id}', [\Mg\Select\SelectFilialController::class, 'show'])->whereNumber('id');
    Route::get('select/estoque-local/{id}', [\Mg\Select\SelectEstoqueLocalController::class, 'show'])->whereNumber('id');
    Route::get('select/estado/{id}', [\Mg\Select\SelectEstadoController::class, 'show'])->whereNumber('id');
    Route::get('select/veiculo-tipo/{id}', [\Mg\Select\SelectVeiculoTipoController::class, 'show'])->whereNumber('id');
    Route::get('select/veiculo/{id}', [\Mg\Select\SelectVeiculoController::class, 'show'])->whereNumber('id');
    Route::get('select/produto-barra/{id}', [\Mg\Select\SelectProdutoBarraController::class, 'show'])->whereNumber('id');
    Route::get('select/usuario/{id}', [\Mg\Select\SelectUsuarioController::class, 'show'])->whereNumber('id');
    Route::get('select/portador/{id}', [\Mg\Select\SelectPortadorController::class, 'show'])->whereNumber('id');
    Route::get('select/natureza-operacao/{id}', [\Mg\Select\SelectNaturezaOperacaoController::class, 'show'])->whereNumber('id');
    Route::get('select/grupo-economico/{id}', [\Mg\Select\SelectGrupoEconomicoController::class, 'show'])->whereNumber('id');
    Route::get('select/vale-modelo/{id}', [\Mg\Select\SelectValeModeloController::class, 'show'])->whereNumber('id');
    Route::get('select/tipo-produto/{id}', [\Mg\Select\SelectTipoProdutoController::class, 'show'])->whereNumber('id');
    Route::get('select/tributo/{id}', [\Mg\Select\SelectTributoController::class, 'show'])->whereNumber('id');
    Route::get('select/tipo-titulo/{id}', [\Mg\Select\SelectTipoTituloController::class, 'show'])->whereNumber('id');
    Route::get('select/conta-contabil/{id}', [\Mg\Select\SelectContaContabilController::class, 'show'])->whereNumber('id');
    Route::get('select/banco/{id}', [\Mg\Select\SelectBancoController::class, 'show'])->whereNumber('id');
    Route::get('select/estoque-movimento-tipo/{id}', [\Mg\Select\SelectEstoqueMovimentoTipoController::class, 'show'])->whereNumber('id');
    Route::get('select/tributacao/{id}', [\Mg\Select\SelectTributacaoController::class, 'show'])->whereNumber('id');
    Route::get('select/moeda/{id}', [\Mg\Select\SelectMoedaController::class, 'show']);
    Route::get('select/maquineta/{id}', [\Mg\Select\SelectMaquinetaController::class, 'show'])->whereNumber('id');
    Route::get('select/pdv/{id}', [\Mg\Select\SelectPdvController::class, 'show'])->whereNumber('id');
    Route::get('select/tributacao-nacional/{id}', [\Mg\Select\SelectTributacaoNacionalController::class, 'show'])->whereNumber('id');
    Route::get('select/nbs/{id}', [\Mg\Select\SelectNbsController::class, 'show'])->whereNumber('id');

    // Selects novos (entidades LOCAL pequenas, padrão index + show)
    Route::get('select/forma-pagamento', [\Mg\Select\SelectFormaPagamentoController::class, 'index']);
    Route::get('select/forma-pagamento/{id}', [\Mg\Select\SelectFormaPagamentoController::class, 'show'])->whereNumber('id');
    Route::get('select/grupo-cliente', [\Mg\Select\SelectGrupoClienteController::class, 'index']);
    Route::get('select/grupo-cliente/{id}', [\Mg\Select\SelectGrupoClienteController::class, 'show'])->whereNumber('id');
    Route::get('select/tipo-movimento-titulo', [\Mg\Select\SelectTipoMovimentoTituloController::class, 'index']);
    Route::get('select/tipo-movimento-titulo/{id}', [\Mg\Select\SelectTipoMovimentoTituloController::class, 'show'])->whereNumber('id');
    Route::get('select/setor', [\Mg\Select\SelectSetorController::class, 'index']);
    Route::get('select/setor/{id}', [\Mg\Select\SelectSetorController::class, 'show'])->whereNumber('id');
    Route::get('select/tipo-setor', [\Mg\Select\SelectTipoSetorController::class, 'index']);
    Route::get('select/tipo-setor/{id}', [\Mg\Select\SelectTipoSetorController::class, 'show'])->whereNumber('id');
    Route::get('select/unidade-negocio', [\Mg\Select\SelectUnidadeNegocioController::class, 'index']);
    Route::get('select/unidade-negocio/{id}', [\Mg\Select\SelectUnidadeNegocioController::class, 'show'])->whereNumber('id');
    Route::get('select/relogio-ponto', [\Mg\Select\SelectRelogioPontoController::class, 'index']);
    Route::get('select/relogio-ponto/{id}', [\Mg\Select\SelectRelogioPontoController::class, 'show'])->whereNumber('id');
    Route::get('select/cheque-motivo-devolucao', [\Mg\Select\SelectChequeMotivoDevolucaoController::class, 'index']);
    Route::get('select/cheque-motivo-devolucao/{id}', [\Mg\Select\SelectChequeMotivoDevolucaoController::class, 'show'])->whereNumber('id');
    Route::get('select/cargo', [\Mg\Select\SelectCargoController::class, 'index']);
    Route::get('select/cargo/{id}', [\Mg\Select\SelectCargoController::class, 'show'])->whereNumber('id');
    Route::get('select/estado-civil', [\Mg\Select\SelectEstadoCivilController::class, 'index']);
    Route::get('select/estado-civil/{id}', [\Mg\Select\SelectEstadoCivilController::class, 'show'])->whereNumber('id');
    Route::get('select/etnia', [\Mg\Select\SelectEtniaController::class, 'index']);
    Route::get('select/etnia/{id}', [\Mg\Select\SelectEtniaController::class, 'show'])->whereNumber('id');
    Route::get('select/grau-instrucao', [\Mg\Select\SelectGrauInstrucaoController::class, 'index']);
    Route::get('select/grau-instrucao/{id}', [\Mg\Select\SelectGrauInstrucaoController::class, 'show'])->whereNumber('id');
    Route::get('select/cfop', [\Mg\Select\SelectCfopController::class, 'index']);
    Route::get('select/cfop/{id}', [\Mg\Select\SelectCfopController::class, 'show'])->whereNumber('id');
    Route::get('select/certidao-emissor', [\Mg\Select\SelectCertidaoEmissorController::class, 'index']);
    Route::get('select/certidao-emissor/{id}', [\Mg\Select\SelectCertidaoEmissorController::class, 'show'])->whereNumber('id');
    Route::get('select/certidao-tipo', [\Mg\Select\SelectCertidaoTipoController::class, 'index']);
    Route::get('select/certidao-tipo/{id}', [\Mg\Select\SelectCertidaoTipoController::class, 'show'])->whereNumber('id');
    Route::get('select/rubrica', [\Mg\Select\SelectRubricaController::class, 'index']);
    Route::get('select/rubrica/{id}', [\Mg\Select\SelectRubricaController::class, 'show'])->whereNumber('id');

    // Banco (migrado em 23/05/2026)
    Route::get('banco', [\Mg\Banco\BancoController::class, 'index']);
    Route::get('banco/{codbanco}', [\Mg\Banco\BancoController::class, 'show']);
    Route::post('banco', [\Mg\Banco\BancoController::class, 'store']);
    Route::put('banco/{codbanco}', [\Mg\Banco\BancoController::class, 'update']);
    Route::delete('banco/{codbanco}', [\Mg\Banco\BancoController::class, 'destroy']);
    Route::post('banco/{codbanco}/inativo', [\Mg\Banco\BancoController::class, 'inativar']);
    Route::delete('banco/{codbanco}/inativo', [\Mg\Banco\BancoController::class, 'ativar']);

    // ContaContabil (migrado em 23/05/2026)
    Route::get('conta-contabil', [\Mg\ContaContabil\ContaContabilController::class, 'index']);
    Route::get('conta-contabil/{codcontacontabil}', [\Mg\ContaContabil\ContaContabilController::class, 'show']);
    Route::post('conta-contabil', [\Mg\ContaContabil\ContaContabilController::class, 'store']);
    Route::put('conta-contabil/{codcontacontabil}', [\Mg\ContaContabil\ContaContabilController::class, 'update']);
    Route::delete('conta-contabil/{codcontacontabil}', [\Mg\ContaContabil\ContaContabilController::class, 'destroy']);
    Route::post('conta-contabil/{codcontacontabil}/inativo', [\Mg\ContaContabil\ContaContabilController::class, 'inativar']);
    Route::delete('conta-contabil/{codcontacontabil}/inativo', [\Mg\ContaContabil\ContaContabilController::class, 'ativar']);

    // FormaPagamento (migrado em 23/05/2026)
    Route::get('forma-pagamento', [\Mg\FormaPagamento\FormaPagamentoController::class, 'index']);
    Route::get('forma-pagamento/{codformapagamento}', [\Mg\FormaPagamento\FormaPagamentoController::class, 'show']);
    Route::post('forma-pagamento', [\Mg\FormaPagamento\FormaPagamentoController::class, 'store']);
    Route::put('forma-pagamento/{codformapagamento}', [\Mg\FormaPagamento\FormaPagamentoController::class, 'update']);
    Route::delete('forma-pagamento/{codformapagamento}', [\Mg\FormaPagamento\FormaPagamentoController::class, 'destroy']);
    Route::post('forma-pagamento/{codformapagamento}/inativo', [\Mg\FormaPagamento\FormaPagamentoController::class, 'inativar']);
    Route::delete('forma-pagamento/{codformapagamento}/inativo', [\Mg\FormaPagamento\FormaPagamentoController::class, 'ativar']);

    // TipoMovimentoTitulo (migrado em 23/05/2026)
    Route::get('tipo-movimento-titulo', [\Mg\Titulo\TipoMovimentoTituloController::class, 'index']);
    Route::get('tipo-movimento-titulo/{codtipomovimentotitulo}', [\Mg\Titulo\TipoMovimentoTituloController::class, 'show']);
    Route::post('tipo-movimento-titulo', [\Mg\Titulo\TipoMovimentoTituloController::class, 'store']);
    Route::put('tipo-movimento-titulo/{codtipomovimentotitulo}', [\Mg\Titulo\TipoMovimentoTituloController::class, 'update']);
    Route::delete('tipo-movimento-titulo/{codtipomovimentotitulo}', [\Mg\Titulo\TipoMovimentoTituloController::class, 'destroy']);
    Route::post('tipo-movimento-titulo/{codtipomovimentotitulo}/inativo', [\Mg\Titulo\TipoMovimentoTituloController::class, 'inativar']);
    Route::delete('tipo-movimento-titulo/{codtipomovimentotitulo}/inativo', [\Mg\Titulo\TipoMovimentoTituloController::class, 'ativar']);

    // TipoTitulo (migrado em 23/05/2026)
    Route::get('tipo-titulo', [\Mg\Titulo\TipoTituloController::class, 'index']);
    Route::get('tipo-titulo/{codtipotitulo}', [\Mg\Titulo\TipoTituloController::class, 'show']);
    Route::post('tipo-titulo', [\Mg\Titulo\TipoTituloController::class, 'store']);
    Route::put('tipo-titulo/{codtipotitulo}', [\Mg\Titulo\TipoTituloController::class, 'update']);
    Route::delete('tipo-titulo/{codtipotitulo}', [\Mg\Titulo\TipoTituloController::class, 'destroy']);
    Route::post('tipo-titulo/{codtipotitulo}/inativo', [\Mg\Titulo\TipoTituloController::class, 'inativar']);
    Route::delete('tipo-titulo/{codtipotitulo}/inativo', [\Mg\Titulo\TipoTituloController::class, 'ativar']);

    // Cheque + Motivo de Devolução + Repasse (migrado de MGLara em 31/05/2026)
    Route::get('cheque-motivo-devolucao/autocompletar', [\Mg\Cheque\ChequeMotivoDevolucaoController::class, 'autocompletar']);
    Route::get('cheque-motivo-devolucao', [\Mg\Cheque\ChequeMotivoDevolucaoController::class, 'index']);
    Route::get('cheque-motivo-devolucao/{codchequemotivodevolucao}', [\Mg\Cheque\ChequeMotivoDevolucaoController::class, 'show']);
    Route::post('cheque-motivo-devolucao', [\Mg\Cheque\ChequeMotivoDevolucaoController::class, 'store']);
    Route::put('cheque-motivo-devolucao/{codchequemotivodevolucao}', [\Mg\Cheque\ChequeMotivoDevolucaoController::class, 'update']);
    Route::delete('cheque-motivo-devolucao/{codchequemotivodevolucao}', [\Mg\Cheque\ChequeMotivoDevolucaoController::class, 'destroy']);

    Route::get('cheque-repasse/cheques-para-repassar', [\Mg\Cheque\ChequeRepasseController::class, 'chequesParaRepassar']);
    Route::get('cheque-repasse/{codchequerepasse}/pdf', [\Mg\Cheque\ChequeRepasseController::class, 'borderoPdf']);
    Route::get('cheque-repasse', [\Mg\Cheque\ChequeRepasseController::class, 'index']);
    Route::get('cheque-repasse/{codchequerepasse}', [\Mg\Cheque\ChequeRepasseController::class, 'show']);
    Route::post('cheque-repasse', [\Mg\Cheque\ChequeRepasseController::class, 'store']);
    Route::post('cheque-repasse/{codchequerepasse}/inativo', [\Mg\Cheque\ChequeRepasseController::class, 'inativar']);
    Route::delete('cheque-repasse/{codchequerepasse}/inativo', [\Mg\Cheque\ChequeRepasseController::class, 'ativar']);
    Route::post('cheque-repasse/{codchequerepasse}/cheque/{codchequerepassecheque}/devolver', [\Mg\Cheque\ChequeRepasseController::class, 'devolverCheque']);

    Route::get('cheque/consulta-cmc7/{cmc7}', [\Mg\Cheque\ChequeController::class, 'consultaCmc7']);
    Route::get('cheque/consulta-emitente/{cnpj}', [\Mg\Cheque\ChequeController::class, 'consultaEmitente']);
    Route::get('cheque', [\Mg\Cheque\ChequeController::class, 'index']);
    Route::get('cheque/{codcheque}', [\Mg\Cheque\ChequeController::class, 'show']);
    Route::post('cheque', [\Mg\Cheque\ChequeController::class, 'store']);
    Route::put('cheque/{codcheque}', [\Mg\Cheque\ChequeController::class, 'update']);

    // CobrancaHistorico (nested em pessoa, migrado em 23/05/2026)
    Route::get('pessoa/{codpessoa}/cobrancahistorico/', [\Mg\Cobranca\CobrancaHistoricoController::class, 'index']);
    Route::post('pessoa/{codpessoa}/cobrancahistorico/', [\Mg\Cobranca\CobrancaHistoricoController::class, 'create']);
    Route::get('pessoa/{codpessoa}/cobrancahistorico/{codcobrancahistorico}/', [\Mg\Cobranca\CobrancaHistoricoController::class, 'show']);
    Route::put('pessoa/{codpessoa}/cobrancahistorico/{codcobrancahistorico}/', [\Mg\Cobranca\CobrancaHistoricoController::class, 'update']);
    Route::delete('pessoa/{codpessoa}/cobrancahistorico/{codcobrancahistorico}/', [\Mg\Cobranca\CobrancaHistoricoController::class, 'delete']);

    // RegistroSpc (nested em pessoa, migrado em 23/05/2026)
    Route::get('pessoa/{codpessoa}/registrospc/', [\Mg\Pessoa\RegistroSpcController::class, 'index']);
    Route::post('pessoa/{codpessoa}/registrospc/', [\Mg\Pessoa\RegistroSpcController::class, 'create']);
    Route::get('pessoa/{codpessoa}/registrospc/{codregistrospc}/', [\Mg\Pessoa\RegistroSpcController::class, 'show']);
    Route::put('pessoa/{codpessoa}/registrospc/{codregistrospc}/', [\Mg\Pessoa\RegistroSpcController::class, 'update']);
    Route::delete('pessoa/{codpessoa}/registrospc/{codregistrospc}/', [\Mg\Pessoa\RegistroSpcController::class, 'delete']);

    // PessoaCertidao (migrado em 23/05/2026)
    Route::post('certidao/', [\Mg\Pessoa\PessoaCertidaoController::class, 'create']);
    Route::get('certidao/{codpessoacertidao}/', [\Mg\Pessoa\PessoaCertidaoController::class, 'show']);
    Route::put('certidao/{codpessoacertidao}/', [\Mg\Pessoa\PessoaCertidaoController::class, 'update']);
    Route::delete('certidao/{codpessoacertidao}/', [\Mg\Pessoa\PessoaCertidaoController::class, 'delete']);
    Route::get('select/certidao/emissor', [\Mg\Pessoa\PessoaCertidaoController::class, 'selectCertidaoEmissor']);
    Route::get('select/certidao/tipo', [\Mg\Pessoa\PessoaCertidaoController::class, 'selectCertidaoTipo']);
    Route::post('certidao/{codpessoacertidao}/inativo', [\Mg\Pessoa\PessoaCertidaoController::class, 'inativar']);
    Route::delete('certidao/{codpessoacertidao}/inativo', [\Mg\Pessoa\PessoaCertidaoController::class, 'ativar']);

    // PessoaConta (nested em pessoa, migrado em 23/05/2026)
    Route::get('pessoa/{codpessoa}/conta/', [\Mg\Pessoa\PessoaContaController::class, 'index']);
    Route::post('pessoa/{codpessoa}/conta/', [\Mg\Pessoa\PessoaContaController::class, 'create']);
    Route::get('pessoa/{codpessoa}/conta/{codpessoaconta}/', [\Mg\Pessoa\PessoaContaController::class, 'show']);
    Route::put('pessoa/{codpessoa}/conta/{codpessoaconta}/', [\Mg\Pessoa\PessoaContaController::class, 'update']);
    Route::delete('pessoa/{codpessoa}/conta/{codpessoaconta}/', [\Mg\Pessoa\PessoaContaController::class, 'delete']);
    Route::get('pessoa/conta/banco/select', [\Mg\Pessoa\PessoaContaController::class, 'selectBanco']);
    Route::post('pessoa/conta/{codpessoaconta}/inativo', [\Mg\Pessoa\PessoaContaController::class, 'inativar']);
    Route::delete('pessoa/conta/{codpessoaconta}/inativo', [\Mg\Pessoa\PessoaContaController::class, 'ativar']);

    // PessoaCartao (cartao Beneficio/Corporativo de colaborador ou filial; dados sensiveis, so' RH)
    Route::get('pessoa/{codpessoa}/cartao/', [\Mg\Pessoa\PessoaCartaoController::class, 'index']);
    Route::post('pessoa/{codpessoa}/cartao/', [\Mg\Pessoa\PessoaCartaoController::class, 'create']);
    Route::put('pessoa/{codpessoa}/cartao/{codpessoacartao}/', [\Mg\Pessoa\PessoaCartaoController::class, 'update']);
    Route::post('pessoa/cartao/{codpessoacartao}/inativo', [\Mg\Pessoa\PessoaCartaoController::class, 'inativar']);
    Route::delete('pessoa/cartao/{codpessoacartao}/inativo', [\Mg\Pessoa\PessoaCartaoController::class, 'ativar']);

    // Tributacao + TributacaoRegra + Tributo (migrado em 23/05/2026)
    Route::apiResource('tributacao/tributo', \Mg\Tributacao\TributoController::class)->parameters(['tributo' => 'tributo']);
    Route::apiResource('tributacao/regra', \Mg\Tributacao\TributacaoRegraController::class)->parameters(['regra' => 'regra']);
    Route::apiResource('tributacao', \Mg\Tributacao\TributacaoController::class)->parameters(['tributacao' => 'codtributacao']);

    // NaturezaOperacao trio (migrado em 23/05/2026)
    Route::apiResource('natureza-operacao/cfop', \Mg\NaturezaOperacao\CfopController::class)->parameters(['cfop' => 'codcfop']);
    // ->names() explícito: sem ele o Laravel deriva o nome do último segmento
    // ("tributacao") e colide com o apiResource('tributacao') acima, o que
    // quebra o route:cache.
    Route::apiResource('natureza-operacao/{codnaturezaoperacao}/tributacao', \Mg\NaturezaOperacao\TributacaoNaturezaOperacaoController::class)
        ->parameters(['tributacao' => 'codtributacaonaturezaoperacao'])
        ->names('natureza-operacao.tributacao');
    Route::apiResource('natureza-operacao', \Mg\NaturezaOperacao\NaturezaOperacaoController::class)->parameters(['natureza-operacao' => 'codnaturezaoperacao']);

    // Cidade trio (migrado em 23/05/2026)
    Route::apiResource('pais', \Mg\Cidade\PaisController::class)->parameters(['pais' => 'codpais']);
    Route::apiResource('pais.estado', \Mg\Cidade\EstadoController::class)->parameters(['pais' => 'codpais', 'estado' => 'codestado']);
    Route::apiResource('pais.estado.cidade', \Mg\Cidade\CidadeController::class)->parameters(['pais' => 'codpais', 'estado' => 'codestado', 'cidade' => 'codcidade']);

    // Marca (migrado em 23/05/2026 — planilha-pedido/distribuição ficam proxiadas pro legacy)
    Route::get('marca/autocompletar', [\Mg\Marca\MarcaController::class, 'autocompletar']);
    Route::get('marca/{id}/detalhes', [\Mg\Marca\MarcaController::class, 'detalhes']);
    Route::post('marca/{id}/inativo', [\Mg\Marca\MarcaController::class, 'inativar']);
    Route::delete('marca/{id}/inativo', [\Mg\Marca\MarcaController::class, 'ativar']);
    Route::apiResource('marca', \Mg\Marca\MarcaController::class)->parameters(['marca' => 'id']);

    // Cultura / Variedade (dominio Mg\Cultura) — criado 03/06/2026
    Route::get('cultura/{codcultura}/resumo', [\Mg\Cultura\CulturaController::class, 'resumo'])->whereNumber('codcultura');
    Route::post('cultura/{codcultura}/inativo', [\Mg\Cultura\CulturaController::class, 'inativar']);
    Route::delete('cultura/{codcultura}/inativo', [\Mg\Cultura\CulturaController::class, 'ativar']);
    Route::apiResource('cultura', \Mg\Cultura\CulturaController::class)->parameters(['cultura' => 'codcultura']);

    Route::post('variedade/{codvariedade}/inativo', [\Mg\Cultura\VariedadeController::class, 'inativar']);
    Route::delete('variedade/{codvariedade}/inativo', [\Mg\Cultura\VariedadeController::class, 'ativar']);
    Route::apiResource('variedade', \Mg\Cultura\VariedadeController::class)->parameters(['variedade' => 'codvariedade']);

    // Classificacao de graos: parametros por cultura, com a formula inteira
    // (metodo/reduzbase/ordem/tolerancia/fator/desagio). Rota PLANA de proposito:
    // o app agro sincroniza o cadastro inteiro pro Dexie; filtra com ?codcultura=
    Route::post('parametro-classificacao/{codparametroclassificacao}/inativo', [\Mg\Classificacao\ParametroClassificacaoController::class, 'inativar']);
    Route::delete('parametro-classificacao/{codparametroclassificacao}/inativo', [\Mg\Classificacao\ParametroClassificacaoController::class, 'ativar']);
    Route::apiResource('parametro-classificacao', \Mg\Classificacao\ParametroClassificacaoController::class)->parameters(['parametro-classificacao' => 'codparametroclassificacao']);

    Route::post('cultura-tributo/{codculturatributo}/inativo', [\Mg\Cultura\CulturaTributoController::class, 'inativar']);
    Route::delete('cultura-tributo/{codculturatributo}/inativo', [\Mg\Cultura\CulturaTributoController::class, 'ativar']);
    Route::apiResource('cultura-tributo', \Mg\Cultura\CulturaTributoController::class)->parameters(['cultura-tributo' => 'codculturatributo']);

    // Fazenda / Talhao (dominio Mg\Fazenda) — criado 03/06/2026
    Route::get('fazenda/{codfazenda}/resumo', [\Mg\Fazenda\FazendaController::class, 'resumo']);
    Route::post('fazenda/{codfazenda}/inativo', [\Mg\Fazenda\FazendaController::class, 'inativar']);
    Route::delete('fazenda/{codfazenda}/inativo', [\Mg\Fazenda\FazendaController::class, 'ativar']);
    Route::apiResource('fazenda', \Mg\Fazenda\FazendaController::class)->parameters(['fazenda' => 'codfazenda']);

    Route::get('talhao/mapa', [\Mg\Fazenda\TalhaoController::class, 'mapa']);
    Route::post('talhao/{codtalhao}/inativo', [\Mg\Fazenda\TalhaoController::class, 'inativar']);
    Route::delete('talhao/{codtalhao}/inativo', [\Mg\Fazenda\TalhaoController::class, 'ativar']);
    Route::apiResource('talhao', \Mg\Fazenda\TalhaoController::class)->parameters(['talhao' => 'codtalhao']);

    // Safra (dominio Mg\Safra) — criado 03/06/2026
    Route::post('safra/{codsafra}/inativo', [\Mg\Safra\SafraController::class, 'inativar']);
    Route::delete('safra/{codsafra}/inativo', [\Mg\Safra\SafraController::class, 'ativar']);
    Route::get('safra/{codsafra}/comercial', [\Mg\Safra\SafraController::class, 'comercial']); // KPIs comerciais (contratos)
    Route::apiResource('safra', \Mg\Safra\SafraController::class)->parameters(['safra' => 'codsafra']);

    // Plantio aninhado na safra: safra/{codsafra}/plantio
    Route::post('safra/{codsafra}/plantio/{codplantio}/inativo', [\Mg\Fazenda\PlantioController::class, 'inativar']);
    Route::delete('safra/{codsafra}/plantio/{codplantio}/inativo', [\Mg\Fazenda\PlantioController::class, 'ativar']);
    Route::post('safra/{codsafra}/plantio/{codplantio}/hacolhido', [\Mg\Fazenda\PlantioController::class, 'hacolhido']);
    Route::apiResource('safra.plantio', \Mg\Fazenda\PlantioController::class)->parameters(['safra' => 'codsafra', 'plantio' => 'codplantio']);

    // Carga unificada (recebimento/expedicao/transferencia) — Mg\Grao, offline (uuid).
    // O extrato (tblmovimentograo) e gerado pelo servidor a partir dos pontos.
    Route::get('carga', [\Mg\Grao\CargaController::class, 'index']);
    Route::post('carga/sincronizar', [\Mg\Grao\CargaController::class, 'sincronizar']);
    Route::post('carga/motorista', [\Mg\Grao\CargaController::class, 'cadastrarMotorista']);
    // Consulta do historico (tela /cargas) — rotas estaticas antes do wildcard.
    Route::get('carga/listagem', [\Mg\Grao\CargaController::class, 'listagem']);
    Route::get('carga/relatorio', [\Mg\Grao\CargaController::class, 'relatorio']);
    Route::post('carga/{codcarga}/inativo', [\Mg\Grao\CargaController::class, 'inativar']);
    Route::delete('carga/{codcarga}/inativo', [\Mg\Grao\CargaController::class, 'ativar']);
    Route::get('carga/{codcarga}', [\Mg\Grao\CargaController::class, 'show'])->whereNumber('codcarga');

    // Unidade armazenadora (silo proprio / armazem de terceiro / silo bag) — Mg\Grao
    Route::post('unidade-armazenadora/{codunidadearmazenadora}/inativo', [\Mg\Grao\UnidadeArmazenadoraController::class, 'inativar']);
    Route::delete('unidade-armazenadora/{codunidadearmazenadora}/inativo', [\Mg\Grao\UnidadeArmazenadoraController::class, 'ativar']);
    Route::apiResource('unidade-armazenadora', \Mg\Grao\UnidadeArmazenadoraController::class)
        ->parameters(['unidade-armazenadora' => 'codunidadearmazenadora']);

    // Extrato/razao de grao (movimento) + ajustes manuais comerciais — Mg\Grao
    Route::get('movimento-grao/saldos-unidades', [\Mg\Grao\MovimentoGraoController::class, 'saldosUnidades']);
    Route::get('movimento-grao', [\Mg\Grao\MovimentoGraoController::class, 'index']);
    Route::post('movimento-grao', [\Mg\Grao\MovimentoGraoController::class, 'store']);
    Route::post('movimento-grao/{codmovimentograo}/inativo', [\Mg\Grao\MovimentoGraoController::class, 'inativar']);
    Route::delete('movimento-grao/{codmovimentograo}/inativo', [\Mg\Grao\MovimentoGraoController::class, 'ativar']);

    // Unidade de referência fiscal (UPF-MT, UR municipal) — Mg\UnidadeReferencia
    Route::post('unidade-referencia/importar-upf-mt', [\Mg\UnidadeReferencia\UnidadeReferenciaController::class, 'importarUpfMt']);
    Route::post('unidade-referencia/{id}/valor', [\Mg\UnidadeReferencia\UnidadeReferenciaController::class, 'storeValor'])->whereNumber('id');
    Route::put('unidade-referencia/{id}/valor/{codvalor}', [\Mg\UnidadeReferencia\UnidadeReferenciaController::class, 'updateValor'])->whereNumber('id');
    Route::delete('unidade-referencia/{id}/valor/{codvalor}', [\Mg\UnidadeReferencia\UnidadeReferenciaController::class, 'destroyValor']);
    Route::post('unidade-referencia/{id}/inativo', [\Mg\UnidadeReferencia\UnidadeReferenciaController::class, 'inativar']);
    Route::delete('unidade-referencia/{id}/inativo', [\Mg\UnidadeReferencia\UnidadeReferenciaController::class, 'ativar']);
    Route::apiResource('unidade-referencia', \Mg\UnidadeReferencia\UnidadeReferenciaController::class)->parameters(['unidade-referencia' => 'id']);

    // Contrato de venda — Mg\Contrato (criado 03/06/2026)
    // Preview do preço líquido (deduções) — antes do apiResource p/ não colidir.
    Route::get('contrato/calculo', [\Mg\Contrato\ContratoController::class, 'calculo']);
    Route::get('safra/{codsafra}/proximo-numero-contrato', [\Mg\Contrato\ContratoController::class, 'proximoNumero']); // sugestão de Nº Nosso
    // Plano de NF triangular (preview) desativado (TASK-133): dava 500 e falta o vínculo cultura → produto fiscal.
    // Route::get('contrato/{codcontrato}/carga/{codcarga}/emissao', [\Mg\Contrato\ContratoController::class, 'emissao']);
    Route::post('contrato/{codcontrato}/inativo', [\Mg\Contrato\ContratoController::class, 'inativar']);
    Route::delete('contrato/{codcontrato}/inativo', [\Mg\Contrato\ContratoController::class, 'ativar']);
    Route::post('contrato/{codcontrato}/barter', [\Mg\Contrato\ContratoController::class, 'marcarBarter']); // settlement em insumos
    Route::delete('contrato/{codcontrato}/barter', [\Mg\Contrato\ContratoController::class, 'desmarcarBarter']);
    Route::apiResource('contrato', \Mg\Contrato\ContratoController::class)->parameters(['contrato' => 'codcontrato']);

    // Fixacoes e pagamentos aninhados no contrato
    Route::post('contrato/{codcontrato}/fixacao/{codfixacao}/inativo', [\Mg\Contrato\ContratoFixacaoController::class, 'inativar']);
    Route::delete('contrato/{codcontrato}/fixacao/{codfixacao}/inativo', [\Mg\Contrato\ContratoFixacaoController::class, 'ativar']);
    Route::apiResource('contrato.fixacao', \Mg\Contrato\ContratoFixacaoController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['contrato' => 'codcontrato', 'fixacao' => 'codfixacao']);

    // Quitar/reabrir a fixacao (marca "recebida" mesmo com diferencinha de imposto)
    Route::post('contrato/{codcontrato}/fixacao/{codfixacao}/quitar', [\Mg\Contrato\ContratoFixacaoController::class, 'quitar']);
    Route::delete('contrato/{codcontrato}/fixacao/{codfixacao}/quitar', [\Mg\Contrato\ContratoFixacaoController::class, 'reabrir']);

    // Travas de cambio aninhadas na fixacao
    Route::post('contrato/{codcontrato}/fixacao/{codfixacao}/cambio/{codcambio}/inativo', [\Mg\Contrato\ContratoFixacaoCambioController::class, 'inativar']);
    Route::delete('contrato/{codcontrato}/fixacao/{codfixacao}/cambio/{codcambio}/inativo', [\Mg\Contrato\ContratoFixacaoCambioController::class, 'ativar']);
    Route::apiResource('contrato.fixacao.cambio', \Mg\Contrato\ContratoFixacaoCambioController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['contrato' => 'codcontrato', 'fixacao' => 'codfixacao', 'cambio' => 'codcambio']);

    // Anexos (PDFs) do contrato
    Route::get('contrato/{codcontrato}/anexo', [\Mg\Contrato\ContratoAnexoController::class, 'index']);
    Route::post('contrato/{codcontrato}/anexo', [\Mg\Contrato\ContratoAnexoController::class, 'store']);
    Route::get('contrato/{codcontrato}/anexo/{nome}/download', [\Mg\Contrato\ContratoAnexoController::class, 'download'])->where('nome', '.*');
    Route::delete('contrato/{codcontrato}/anexo/{nome}', [\Mg\Contrato\ContratoAnexoController::class, 'destroy'])->where('nome', '.*');

    // Recebimentos aninhados na fixacao (1 fixacao : N recebimentos)
    Route::post('contrato/{codcontrato}/fixacao/{codfixacao}/pagamento/{codpagamento}/inativo', [\Mg\Contrato\ContratoPagamentoController::class, 'inativar']);
    Route::delete('contrato/{codcontrato}/fixacao/{codfixacao}/pagamento/{codpagamento}/inativo', [\Mg\Contrato\ContratoPagamentoController::class, 'ativar']);
    Route::apiResource('contrato.fixacao.pagamento', \Mg\Contrato\ContratoPagamentoController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['contrato' => 'codcontrato', 'fixacao' => 'codfixacao', 'pagamento' => 'codpagamento']);

    // Plano de emissao de NF (operacao triangular) aninhado no contrato
    Route::post('contrato/{codcontrato}/nota/{codnota}/inativo', [\Mg\Contrato\ContratoNotaController::class, 'inativar']);
    Route::delete('contrato/{codcontrato}/nota/{codnota}/inativo', [\Mg\Contrato\ContratoNotaController::class, 'ativar']);
    Route::apiResource('contrato.nota', \Mg\Contrato\ContratoNotaController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['contrato' => 'codcontrato', 'nota' => 'codnota']);

    // Moeda (cadastro compartilhado; CRUD no app contas)
    Route::post('moeda/{moeda}/inativo', [\Mg\Moeda\MoedaController::class, 'inativar']);
    Route::delete('moeda/{moeda}/inativo', [\Mg\Moeda\MoedaController::class, 'ativar']);
    Route::apiResource('moeda', \Mg\Moeda\MoedaController::class)->parameters(['moeda' => 'moeda']);

    // Conciliacao DIMP: explica a divergencia entre o que a adquirente
    // informou e o que a empresa emitiu em nota (o vale compras e a maior
    // fonte dela, por ser recebimento antecipado)
    Route::get('dimp/conciliacao', [\Mg\Dimp\DimpConciliacaoController::class, 'relatorio']);

    // ValeModelo (catalogo do kit de vale compras; CRUD no app negocios)
    Route::get('vale-modelo/{valeModelo}/relatorio', [\Mg\Vale\ValeModeloController::class, 'relatorio']);
    Route::get('vale-emitido/relatorio', [\Mg\Vale\ValeEmitidoController::class, 'relatorio']);
    Route::get('vale-emitido', [\Mg\Vale\ValeEmitidoController::class, 'index']);
    Route::post('vale-modelo/{valeModelo}/inativo', [\Mg\Vale\ValeModeloController::class, 'inativar']);
    Route::delete('vale-modelo/{valeModelo}/inativo', [\Mg\Vale\ValeModeloController::class, 'ativar']);
    Route::apiResource('vale-modelo', \Mg\Vale\ValeModeloController::class)->parameters(['vale-modelo' => 'valeModelo']);

    // Requisicao entre lojas (TASK-55, doc-6): o dispositivo (X-Pdv) diz de que loja e' quem esta' na tela
    Route::middleware('pdv')->group(function () {
        Route::get('requisicao/painel', [\Mg\Requisicao\RequisicaoController::class, 'painel']);
        Route::get('requisicao', [\Mg\Requisicao\RequisicaoController::class, 'index']);
        // gerador de requisicao (TASK-258): so' consulta
        Route::get('requisicao/gerador/marcas', [\Mg\Requisicao\RequisicaoController::class, 'geradorMarcas']);
        Route::get('requisicao/gerador/produtos', [\Mg\Requisicao\RequisicaoController::class, 'geradorProdutos']);
        Route::get('requisicao/gerador/produto/{codproduto}', [\Mg\Requisicao\RequisicaoController::class, 'geradorProduto'])->whereNumber('codproduto');
        Route::get('requisicao/gerador/situacao', [\Mg\Requisicao\RequisicaoController::class, 'geradorSituacao']);
        Route::get('requisicao/rascunho/negocio/{codnegocio}', [\Mg\Requisicao\RequisicaoController::class, 'rascunhoDoNegocio'])->whereNumber('codnegocio');
        Route::get('requisicao/negocio/{codnegocio}', [\Mg\Requisicao\RequisicaoController::class, 'doNegocio'])->whereNumber('codnegocio');
        Route::post('requisicao', [\Mg\Requisicao\RequisicaoController::class, 'store']);
        Route::get('requisicao/{codrequisicao}', [\Mg\Requisicao\RequisicaoController::class, 'show'])->whereNumber('codrequisicao');
        Route::put('requisicao/{codrequisicao}', [\Mg\Requisicao\RequisicaoController::class, 'update'])->whereNumber('codrequisicao');
        Route::post('requisicao/{codrequisicao}/cancelar', [\Mg\Requisicao\RequisicaoController::class, 'cancelar'])->whereNumber('codrequisicao');
        Route::put('requisicao/{codrequisicao}/prioridade', [\Mg\Requisicao\RequisicaoController::class, 'prioridade'])->whereNumber('codrequisicao');
        Route::post('requisicao/{codrequisicao}/imprimir', [\Mg\Requisicao\RequisicaoController::class, 'imprimir'])->whereNumber('codrequisicao');
        Route::post('requisicao/{codrequisicao}/item', [\Mg\Requisicao\RequisicaoController::class, 'incluirEnviadoAMais'])->whereNumber('codrequisicao');
        Route::put('requisicao-item/{codrequisicaoitem}', [\Mg\Requisicao\RequisicaoController::class, 'justificarItem'])->whereNumber('codrequisicaoitem');
        Route::delete('requisicao-item/{codrequisicaoitem}/justificativa', [\Mg\Requisicao\RequisicaoController::class, 'tirarJustificativa'])->whereNumber('codrequisicaoitem');
        Route::post('requisicao/{codrequisicao}/finalizar', [\Mg\Requisicao\RequisicaoController::class, 'finalizar'])->whereNumber('codrequisicao');
        Route::post('requisicao/{codrequisicao}/reabrir', [\Mg\Requisicao\RequisicaoController::class, 'reabrir'])->whereNumber('codrequisicao');
        Route::post('requisicao/{codrequisicao}/reprocessar', [\Mg\Requisicao\RequisicaoController::class, 'reprocessar'])->whereNumber('codrequisicao');
        Route::post('requisicao/{codrequisicao}/retirar', [\Mg\Requisicao\RequisicaoController::class, 'retirar'])->whereNumber('codrequisicao');
        // conferencia do codigo de retirada: poucas tentativas por minuto
        Route::post('requisicao/{codrequisicao}/entregar', [\Mg\Requisicao\RequisicaoController::class, 'entregar'])
            ->whereNumber('codrequisicao')->middleware('throttle:10,1');
    });
    // PDF das vias: assinado (MGprint) ou logado; a via do cliente confere o dispositivo
    Route::get('requisicao/{codrequisicao}/pdf', [\Mg\Requisicao\RequisicaoController::class, 'pdf'])
        ->whereNumber('codrequisicao')
        ->name('requisicao.pdf')
        ->withoutMiddleware('auth:api')->middleware('auth_or_signed');

    // Comprovante termico da nota de servico (TASK-292): assinado (MGprint) ou logado
    Route::get('nota-fiscal-servico/{codnotafiscalservico}/comprovante', '\Mg\NotaFiscalServico\NotaFiscalServicoController@comprovante')
        ->whereNumber('codnotafiscalservico')
        ->name('nota-servico.comprovante')
        ->withoutMiddleware('auth:api')->middleware('auth_or_signed');

    // Entregas do negocio (TASK-55, doc-6)
    Route::get('negocio/entrega/{lado}', [\Mg\Negocio\NegocioEntregaController::class, 'pendentes'])->whereIn('lado', ['a-fazer', 'a-receber']);
    Route::get('negocio/{codnegocio}/entrega', [\Mg\Negocio\NegocioEntregaController::class, 'index'])->whereNumber('codnegocio');
    Route::post('negocio/{codnegocio}/entrega', [\Mg\Negocio\NegocioEntregaController::class, 'store'])->whereNumber('codnegocio');
    Route::post('negocio-entrega/{codnegocioentrega}/inativo', [\Mg\Negocio\NegocioEntregaController::class, 'inativar'])->whereNumber('codnegocioentrega');

    // UnidadeMedida (migrado em 31/05/2026)
    Route::get('unidade-medida/autocompletar', [\Mg\Produto\UnidadeMedidaController::class, 'autocompletar']);
    Route::post('unidade-medida/{id}/inativo', [\Mg\Produto\UnidadeMedidaController::class, 'inativar']);
    Route::delete('unidade-medida/{id}/inativo', [\Mg\Produto\UnidadeMedidaController::class, 'ativar']);
    Route::apiResource('unidade-medida', \Mg\Produto\UnidadeMedidaController::class)->parameters(['unidade-medida' => 'id']);

    // TipoProduto (migrado em 31/05/2026 — sem inativo, não há coluna)
    Route::get('tipo-produto/autocompletar', [\Mg\Produto\TipoProdutoController::class, 'autocompletar']);
    Route::apiResource('tipo-produto', \Mg\Produto\TipoProdutoController::class)->parameters(['tipo-produto' => 'id']);

    // Hierarquia de Produto — seção/família/grupo/subgrupo (migrado em 31/05/2026)
    Route::get('hierarquia-produto/filhos', [\Mg\Produto\HierarquiaProdutoController::class, 'filhos']);

    Route::get('secao-produto/autocompletar', [\Mg\Produto\SecaoProdutoController::class, 'autocompletar']);
    Route::post('secao-produto/{id}/inativo', [\Mg\Produto\SecaoProdutoController::class, 'inativar']);
    Route::delete('secao-produto/{id}/inativo', [\Mg\Produto\SecaoProdutoController::class, 'ativar']);
    Route::apiResource('secao-produto', \Mg\Produto\SecaoProdutoController::class)->parameters(['secao-produto' => 'id']);

    Route::get('familia-produto/autocompletar', [\Mg\Produto\FamiliaProdutoController::class, 'autocompletar']);
    Route::post('familia-produto/{id}/inativo', [\Mg\Produto\FamiliaProdutoController::class, 'inativar']);
    Route::delete('familia-produto/{id}/inativo', [\Mg\Produto\FamiliaProdutoController::class, 'ativar']);
    Route::apiResource('familia-produto', \Mg\Produto\FamiliaProdutoController::class)->parameters(['familia-produto' => 'id']);

    Route::get('grupo-produto/autocompletar', [\Mg\Produto\GrupoProdutoController::class, 'autocompletar']);
    Route::post('grupo-produto/{id}/inativo', [\Mg\Produto\GrupoProdutoController::class, 'inativar']);
    Route::delete('grupo-produto/{id}/inativo', [\Mg\Produto\GrupoProdutoController::class, 'ativar']);
    Route::apiResource('grupo-produto', \Mg\Produto\GrupoProdutoController::class)->parameters(['grupo-produto' => 'id']);

    Route::get('subgrupo-produto/autocompletar', [\Mg\Produto\SubGrupoProdutoController::class, 'autocompletar']);
    Route::post('subgrupo-produto/{id}/inativo', [\Mg\Produto\SubGrupoProdutoController::class, 'inativar']);
    Route::delete('subgrupo-produto/{id}/inativo', [\Mg\Produto\SubGrupoProdutoController::class, 'ativar']);
    Route::apiResource('subgrupo-produto', \Mg\Produto\SubGrupoProdutoController::class)->parameters(['subgrupo-produto' => 'id']);

    // NCM — árvore pai/filho (migrado em 31/05/2026)
    Route::get('ncm/autocompletar', [\Mg\NaturezaOperacao\NcmController::class, 'autocompletar']);
    Route::get('ncm/arvore', [\Mg\NaturezaOperacao\NcmController::class, 'arvore']);
    Route::post('ncm/{id}/inativo', [\Mg\NaturezaOperacao\NcmController::class, 'inativar']);
    Route::delete('ncm/{id}/inativo', [\Mg\NaturezaOperacao\NcmController::class, 'ativar']);
    Route::apiResource('ncm', \Mg\NaturezaOperacao\NcmController::class)->parameters(['ncm' => 'id']);

    // Usuario + GrupoUsuario (migrado em 23/05/2026)
    Route::get('usuario/todos', [\Mg\Usuario\UsuarioController::class, 'index']);
    Route::get('usuario/{id}/autor', [\Mg\Usuario\UsuarioController::class, 'autor']);
    Route::get('usuario/{id}/grupos', [\Mg\Usuario\UsuarioController::class, 'grupos'])->name('usuario.grupos');
    Route::post('usuario/{id}/grupos', [\Mg\Usuario\UsuarioController::class, 'gruposAdicionar'])->name('usuario.grupos.adicionar');
    Route::delete('usuario/{id}/grupos', [\Mg\Usuario\UsuarioController::class, 'gruposRemover'])->name('usuario.grupos.remover');
    Route::get('usuario/{id}/detalhes', [\Mg\Usuario\UsuarioController::class, 'detalhes'])->name('usuario.detalhes');
    Route::get('usuario/{id}/resumo', [\Mg\Usuario\UsuarioController::class, 'resumo'])->whereNumber('id');
    Route::delete('usuario/{id}/inativo', [\Mg\Usuario\UsuarioController::class, 'ativar'])->name('usuario.ativar');
    Route::delete('usuario/{id}', [\Mg\Usuario\UsuarioController::class, 'destroy']);
    Route::put('usuario/senha', [\Mg\Usuario\UsuarioController::class, 'alterarMinhaSenha']);
    Route::put('usuario/{id}/senha', [\Mg\Usuario\UsuarioController::class, 'alterarSenha']);
    Route::put('usuario/{id}/grupos-usuarios', [\Mg\Usuario\UsuarioController::class, 'gruposAdicionarERemover']);
    Route::post('usuario/criar', [\Mg\Usuario\UsuarioController::class, 'novoUsuario']);
    // detalhe do usuario: a janela do grupo e o card Portadores (TASK-99)
    Route::put('usuario/{id}/grupo/{codgrupousuario}', [\Mg\Usuario\UsuarioController::class, 'grupoFiliais'])
        ->whereNumber(['id', 'codgrupousuario']);
    Route::post('usuario/{id}/permissoes/copia', [\Mg\Usuario\UsuarioController::class, 'copiarPermissoes'])
        ->whereNumber('id');
    Route::get('usuario/{codusuario}/portador', '\Mg\Portador\UsuarioPortadorController@index')
        ->whereNumber('codusuario');
    Route::put('usuario/{codusuario}/portador/{codportador}', '\Mg\Portador\UsuarioPortadorController@update')
        ->whereNumber(['codusuario', 'codportador']);
    Route::delete('usuario/{codusuario}/portador/{codportador}', '\Mg\Portador\UsuarioPortadorController@destroy')
        ->whereNumber(['codusuario', 'codportador']);
    Route::post('usuario/{id}/inativo', [\Mg\Usuario\UsuarioController::class, 'inativar'])->name('usuario.inativar');
    Route::apiResource('usuario', \Mg\Usuario\UsuarioController::class)->parameters(['usuario' => 'id']);

    Route::get('grupo-usuario/todos', [\Mg\Usuario\GrupoUsuarioController::class, 'index']);
    Route::get('grupo-usuario/{id}/autor', [\Mg\Usuario\GrupoUsuarioController::class, 'autor']);
    Route::delete('grupo-usuario/{id}/inativo', [\Mg\Usuario\GrupoUsuarioController::class, 'ativar'])->name('grupo-usuario.ativar');
    Route::post('grupo-usuario/{id}/inativo', [\Mg\Usuario\GrupoUsuarioController::class, 'inativar'])->name('grupo-usuario.inativar');
    Route::apiResource('grupo-usuario', \Mg\Usuario\GrupoUsuarioController::class)->parameters(['grupo-usuario' => 'id']);
    Route::delete('grupo-usuario/{id}', [\Mg\Usuario\GrupoUsuarioController::class, 'destroy']);
    Route::put('grupo-usuario/{id}/alterar', [\Mg\Usuario\GrupoUsuarioController::class, 'update']);

    // Filial (migrado em 23/05/2026)
    Route::get('filial/{id}/autor', [\Mg\Filial\FilialController::class, 'autor']);
    Route::post('filial/{id}/inativo', [\Mg\Filial\FilialController::class, 'inativar'])->whereNumber('id');
    Route::delete('filial/{id}/inativo', [\Mg\Filial\FilialController::class, 'ativar'])->whereNumber('id');
    Route::apiResource('filial', \Mg\Filial\FilialController::class)->parameters(['filial' => 'id']);

    // Percentuais do Simples por mes da filial, para a nota de servico (TASK-280)
    Route::get('filial/{codfilial}/simples', [\Mg\Filial\FilialSimplesController::class, 'index'])->whereNumber('codfilial');
    Route::get('filial/{codfilial}/simples/{competencia}', [\Mg\Filial\FilialSimplesController::class, 'mes'])->whereNumber('codfilial')->where('competencia', '\d{4}-\d{2}-\d{2}');
    Route::post('filial/{codfilial}/simples', [\Mg\Filial\FilialSimplesController::class, 'store'])->whereNumber('codfilial');
    Route::put('filial/{codfilial}/simples/{codfilialsimples}', [\Mg\Filial\FilialSimplesController::class, 'update'])->whereNumber(['codfilial', 'codfilialsimples']);
    Route::delete('filial/{codfilial}/simples/{codfilialsimples}', [\Mg\Filial\FilialSimplesController::class, 'destroy'])->whereNumber(['codfilial', 'codfilialsimples']);

    // GrupoEconomico (migrado em 23/05/2026)
    Route::get('grupoeconomico/', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'index']);
    Route::get('grupoeconomico/select', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'pesquisaGrupoEconomico']);
    Route::post('grupoeconomico/', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'create']);
    Route::delete('pessoa/{codpessoa}/grupoeconomico/{codgrupoeconomico}/removerdogrupo', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'deletaPessoadoGrupo']);
    Route::get('grupo-economico/{codgrupoeconomico}/totais-negocios', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'totaisNegocios']);
    Route::get('grupo-economico/{codgrupoeconomico}/titulos-abertos', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'titulosAbertos']);
    Route::get('grupo-economico/{codgrupoeconomico}/nfe-terceiro', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'nfeTerceiro']);
    Route::get('grupo-economico/{codgrupoeconomico}/negocios', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'negocios']);
    Route::get('grupo-economico/{codgrupoeconomico}/top-produtos', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'topProdutos']);
    // Avatar do grupo economico (motor midia, TASK-317)
    Route::get('grupoeconomico/{codgrupoeconomico}/avatar', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'avatar'])->whereNumber('codgrupoeconomico');
    Route::post('grupoeconomico/{codgrupoeconomico}/avatar', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'incluirAvatar'])->whereNumber('codgrupoeconomico');
    Route::delete('grupoeconomico/{codgrupoeconomico}/avatar', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'tirarAvatar'])->whereNumber('codgrupoeconomico');
    Route::get('grupoeconomico/{codgrupoeconomico}/', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'show']);
    Route::post('grupoeconomico/{codgrupoeconomico}/inativo', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'inativar']);
    Route::delete('grupoeconomico/{codgrupoeconomico}/inativo', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'ativar']);
    Route::put('grupoeconomico/{codgrupoeconomico}/', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'update']);
    Route::delete('grupoeconomico/{codgrupoeconomico}/', [\Mg\GrupoEconomico\GrupoEconomicoController::class, 'delete']);

    // CaixaMercadoria (stub literal do legacy — migrado em 23/05/2026)
    Route::apiResource('caixa-mercadoria', \Mg\CaixaMercadoria\CaixaMercadoriaController::class)->parameters(['caixa-mercadoria' => 'id']);
});

/*
|--------------------------------------------------------------------------
| Bulk-import de rotas legacy (Marco 3+ — sessão 24/05/2026)
|--------------------------------------------------------------------------
| Todas as controllers do MGspa/laravel foram copiadas em massa para
| /opt/www/MGspa/api/app/Mg/ via `cp -rn`. Aqui registramos as rotas com
| FQN literal (mesma sintaxe do legacy). Como o autoload do api novo
| encontra as classes em Mg\\..., os controllers são instanciados aqui.
|
| ORDEM DE PRECEDÊNCIA: o bloco "Rotas migradas" acima define versões
| modernas de alguns endpoints e — por estar registrado ANTES — toma
| precedência sobre as duplicatas deste bloco. Quando uma controller
| for "promovida" no bloco superior, basta deletar a entrada equivalente
| daqui (ou deixar — a primeira sempre vence).
|
| Pontos de atenção pra testes de segunda:
|  - `cors` middleware: removido (CORS é nativo no L13)
|  - PdvNegocioPrazoService::emAberto retorna 0 no PessoaResource
|    (Pdv ainda não foi inteligentemente integrado)
|  - Observers (PessoaObserver, ColaboradorObserver, FeriasObserver,
|    DependenteObserver, NotaFiscalObserver) NÃO estão registrados em
|    bootstrap/app.php — quando precisar do comportamento, registrar
|    via Model::observe(...) em AppServiceProvider ou via boot.
|  - Console/Commands foram copiados pra app/Console/Commands/ —
|    L13 slim auto-descobre. Pode falhar autoload se algum command
|    referenciar service não migrado.
*/
Route::middleware(['auth:api'])->prefix('v1')->group(function () {

    // Permissões
    Route::apiResource('permissao', '\Mg\Permissao\PermissaoController');

    // Pessoa
    Route::get('pessoa/verifica-ie-sefaz', '\Mg\Pessoa\PessoaController@verificaIeSefaz');
    Route::get('pessoa/{codpessoa}/anexo/{status}/{arquivo}', '\Mg\Pessoa\PessoaAnexoController@get');

    // PDV (público)
    Route::group(['prefix' => 'pdv'], function () {
        // cadastrar o navegador como dispositivo exige usuario logado; o que roda sem usuario
        // (sincronizacao, quiosque) fica no bloco PDV mais abaixo
        Route::post('dispositivo', '\Mg\Pdv\PdvController@postDispositivo');
        Route::get('negocio/{codnegocio}/romaneio', '\Mg\Pdv\PdvController@romaneio')
            ->name('pdv.negocio.romaneio')
            ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
        Route::get('negocio/{codnegocio}/vale', '\Mg\Pdv\PdvController@vale')
            ->name('pdv.negocio.vale')
            ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
        Route::get('negocio/{codnegocio}/comanda', '\Mg\Pdv\PdvController@comanda');
        Route::get('pagamento/recibo/{codpagamentos}', '\Mg\Pdv\PdvPagamentoController@recibo')
            ->name('pdv.pagamento.recibo')
            ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
        // bordero do caixa (M9 doc-3)
        Route::get('caixa/{id}/bordero', '\Mg\Caixa\CaixaController@bordero')
            ->whereNumber('id')
            ->name('pdv.caixa.bordero')
            ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
    });

    // Produto
    Route::post('produto/unifica-variacoes', '\Mg\Produto\ProdutoController@unificaVariacoes');
    Route::post('produto/unifica-barras', '\Mg\Produto\ProdutoController@unificaBarras');
    Route::post('produto/embalagem-para-unidade', '\Mg\Produto\ProdutoController@embalagemParaUnidade');

    // Etiqueta
    Route::get('etiqueta/arquivo/{arquivo}', '\Mg\Etiqueta\EtiquetaController@arquivo')
        ->name('etiqueta.arquivo')
        ->withoutMiddleware('auth:api')->middleware('auth_or_signed');

    // NFeTerceiro
    // POSTs ficam em auth:api (MGsis manda Bearer via $.ajaxSetup)
    // GETs de XML/DANFE/guia-st são abertos via <a target=_blank>/iframe — usam
    // auth_or_cookie pra cair no cookie access_token quando o browser navega top-level.
    Route::post('nfe-terceiro/{codnfeterceiro}/manifestacao', '\Mg\NfeTerceiro\NfeTerceiroController@manifestacao');
    Route::post('nfe-terceiro/{codnfeterceiro}/download', '\Mg\NfeTerceiro\NfeTerceiroController@download');
    Route::get('nfe-terceiro/{codnfeterceiro}/xml', '\Mg\NfeTerceiro\NfeTerceiroController@xml')
        ->withoutMiddleware('auth:api')->middleware('auth_or_cookie');
    Route::get('nfe-terceiro/{codnfeterceiro}/danfe', '\Mg\NfeTerceiro\NfeTerceiroController@danfe')
        ->withoutMiddleware('auth:api')->middleware('auth_or_cookie');
    Route::get('nfe-terceiro/{codnfeterceiro}/guia-st/{codtitulonfeterceiro}/pdf', '\Mg\NfeTerceiro\NfeTerceiroController@guiaStPdf')
        ->withoutMiddleware('auth:api')->middleware('auth_or_cookie');

    // NOTA FISCAL
    Route::prefix('nota-fiscal')->group(function () {
        Route::get('lacunas', '\Mg\NotaFiscal\NotaFiscalController@detectarLacunas');
        Route::get('relatorio', '\Mg\NotaFiscal\NotaFiscalController@relatorio');
        // Rotas específicas de Transferencia/Dashboard ANTES do apiResource
        // (caso contrário `nota-fiscal/notas-por-emitir` casa com `nota-fiscal/{codnotafiscal}`)
        Route::get('notas-por-emitir', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@NotasPorEmitir');
        Route::get('notas-nao-autorizadas', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@NotasNaoAutorizadas');
        Route::get('notas-emitidas', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@NotasEmitidas');
        Route::get('notas-lancadas', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@NotasLancadas');
        Route::get('dashboard-transferencia', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@index');
        Route::get('gera-transferencias/{codfilial}', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@GerarNovaTransferencia');
        Route::apiResource('/', '\Mg\NotaFiscal\NotaFiscalController')->parameters(['' => 'codnotafiscal']);
        Route::put('{codnotafiscal}/status', '\Mg\NotaFiscal\NotaFiscalController@updateStatus');
        Route::post('{codnotafiscal}/duplicar', '\Mg\NotaFiscal\NotaFiscalController@duplicar');
        Route::post('{codnotafiscal}/devolucao', '\Mg\NotaFiscal\NotaFiscalController@devolucao');
        Route::get('{codnotafiscal}/unificar', '\Mg\NotaFiscal\NotaFiscalController@listarParaUnificar');
        Route::post('{codnotafiscal}/unificar', '\Mg\NotaFiscal\NotaFiscalController@unificar');
        Route::post('{codnotafiscal}/unificar-itens', '\Mg\NotaFiscal\NotaFiscalController@unificarItens');
        Route::post('{codnotafiscal}/criar', '\Mg\NotaFiscal\NotaFiscalController@criar');
        Route::post('{codnotafiscal}/consultar', '\Mg\NotaFiscal\NotaFiscalController@consultar');
        Route::post('{codnotafiscal}/cancelar', '\Mg\NotaFiscal\NotaFiscalController@cancelar');
        Route::post('{codnotafiscal}/inutilizar', '\Mg\NotaFiscal\NotaFiscalController@inutilizar');
        Route::post('{codnotafiscal}/mail', '\Mg\NotaFiscal\NotaFiscalController@mail');
        Route::get('{codnotafiscal}/danfe', '\Mg\NotaFiscal\NotaFiscalController@danfe')
            ->name('nota-fiscal.danfe')
            ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
        Route::get('{codnotafiscal}/xml', '\Mg\NotaFiscal\NotaFiscalController@xmls');
        Route::get('{codnotafiscal}/xml/{tipo}', '\Mg\NotaFiscal\NotaFiscalController@xml');
        Route::post('{codnotafiscal}/imprimir', '\Mg\NotaFiscal\NotaFiscalController@imprimir');
        Route::post('{codnotafiscal}/incorporar-valores', '\Mg\NotaFiscal\NotaFiscalController@incorporarValores');
        Route::post('{codnotafiscal}/recalcular-tributacao', '\Mg\NotaFiscal\NotaFiscalController@recalcularTributacao');
        Route::post('{codnotafiscal}/carta-correcao', '\Mg\NotaFiscal\NotaFiscalController@cartaCorrecao');
        Route::get('{codnotafiscal}/carta-correcao/pdf', '\Mg\NotaFiscal\NotaFiscalCartaCorrecaoController@pdf');
        Route::get('{codnotafiscal}/espelho', '\Mg\NotaFiscal\NotaFiscalController@espelho');
        // Envio assincrono: POST enfileira, GET devolve o progresso (mesmo path, padrao do RH)
        Route::post('{codnotafiscal}/transmitir', '\Mg\NotaFiscal\NotaFiscalController@transmitir');
        Route::get('{codnotafiscal}/transmitir', '\Mg\NotaFiscal\NotaFiscalController@progressoTransmissao');
        Route::get('{codnotafiscal}/sefaz', '\Mg\NotaFiscal\NotaFiscalController@sefazComunicacoes');
        Route::apiResource('{codnotafiscal}/item', '\Mg\NotaFiscal\NotaFiscalProdutoBarraController')
            ->parameters(['item' => 'codnotafiscalprodutobarra']);
        Route::apiResource('{codnotafiscal}/pagamento', '\Mg\NotaFiscal\NotaFiscalPagamentoController')
            ->parameters(['pagamento' => 'codnotafiscalpagamento']);
        Route::apiResource('{codnotafiscal}/duplicata', '\Mg\NotaFiscal\NotaFiscalDuplicatasController')
            ->parameters(['duplicata' => 'codnotafiscalduplicatas']);
        Route::apiResource('{codnotafiscal}/referenciada', '\Mg\NotaFiscal\NotaFiscalReferenciadaController')
            ->parameters(['referenciada' => 'codnotafiscalreferenciada']);
    });

    // DF-e da NFS-e: caixa de distribuicao do ADN (TASK-279)
    Route::prefix('nfse-dfe')->group(function () {
        Route::get('distribuicao', '\Mg\NotaFiscalServico\NfseDistribuicaoController@index');
        Route::get('filiais-habilitadas', '\Mg\NotaFiscalServico\NfseDistribuicaoController@filiaisHabilitadas');
        Route::post('consultar/{codfilial}/{nsu?}', '\Mg\NotaFiscalServico\NfseDistribuicaoController@consultar')->whereNumber(['codfilial', 'nsu']);
        Route::get('distribuicao/{coddistribuicaonfse}/xml', '\Mg\NotaFiscalServico\NfseDistribuicaoController@xml');
        Route::get('distribuicao/{coddistribuicaonfse}/danfse', '\Mg\NotaFiscalServico\NfseDistribuicaoController@danfse');
        Route::post('distribuicao/{coddistribuicaonfse}/processar', '\Mg\NotaFiscalServico\NfseDistribuicaoController@processar');
        Route::post('distribuicao/{coddistribuicaonfse}/consultar-adn', '\Mg\NotaFiscalServico\NfseDistribuicaoController@consultarNsu');
        Route::post('consultar-eventos/{codfilial}/{chave}', '\Mg\NotaFiscalServico\NfseDistribuicaoController@consultarEventos')->whereNumber('codfilial')->whereAlphaNumeric('chave');
    });

    // NOTA FISCAL DE SERVICO (NFS-e Nacional, TASK-279)
    Route::prefix('nota-fiscal-servico')->group(function () {
        Route::get('filiais', '\Mg\NotaFiscalServico\NotaFiscalServicoController@filiais');
        // Nota de Serviços do Período: notas consolidadas dos negocios de servico (TASK-292)
        Route::get('consolidado', '\Mg\NotaFiscalServico\NotaFiscalServicoController@consolidado');
        Route::post('consolidado', '\Mg\NotaFiscalServico\NotaFiscalServicoController@gerarConsolidado');
        Route::get('/', '\Mg\NotaFiscalServico\NotaFiscalServicoController@index');
        Route::post('/', '\Mg\NotaFiscalServico\NotaFiscalServicoController@store');
        Route::get('{codnotafiscalservico}', '\Mg\NotaFiscalServico\NotaFiscalServicoController@show')->whereNumber('codnotafiscalservico');
        Route::put('{codnotafiscalservico}', '\Mg\NotaFiscalServico\NotaFiscalServicoController@update')->whereNumber('codnotafiscalservico');
        Route::delete('{codnotafiscalservico}', '\Mg\NotaFiscalServico\NotaFiscalServicoController@destroy')->whereNumber('codnotafiscalservico');
        Route::post('{codnotafiscalservico}/duplicar', '\Mg\NotaFiscalServico\NotaFiscalServicoController@duplicar');
        Route::post('{codnotafiscalservico}/substituir', '\Mg\NotaFiscalServico\NotaFiscalServicoController@substituir');
        Route::post('{codnotafiscalservico}/enviar', '\Mg\NotaFiscalServico\NotaFiscalServicoController@enviar');
        Route::post('{codnotafiscalservico}/consultar', '\Mg\NotaFiscalServico\NotaFiscalServicoController@consultar');
        Route::post('{codnotafiscalservico}/cancelar', '\Mg\NotaFiscalServico\NotaFiscalServicoController@cancelar');
        Route::post('{codnotafiscalservico}/mail', '\Mg\NotaFiscalServico\NotaFiscalServicoController@mail');
        Route::get('{codnotafiscalservico}/danfse', '\Mg\NotaFiscalServico\NotaFiscalServicoController@danfse');
        Route::post('{codnotafiscalservico}/comprovante/imprimir', '\Mg\NotaFiscalServico\NotaFiscalServicoController@imprimirComprovante');
        Route::get('{codnotafiscalservico}/xml/{tipo}', '\Mg\NotaFiscalServico\NotaFiscalServicoController@xml');
    });

    // Inutilizacao de numeracao (por FAIXA)
    Route::get('inutilizacao', [\Mg\Inutilizacao\InutilizacaoController::class, 'index']);
    Route::get('inutilizacao/ano', [\Mg\Inutilizacao\InutilizacaoController::class, 'anos']);
    Route::get('inutilizacao/filial', [\Mg\Inutilizacao\InutilizacaoController::class, 'filiais']);
    Route::post('inutilizacao', [\Mg\Inutilizacao\InutilizacaoController::class, 'store']);
    Route::get('inutilizacao/{codinutilizacao}', [\Mg\Inutilizacao\InutilizacaoController::class, 'show'])->whereNumber('codinutilizacao');
    Route::get('inutilizacao/{codinutilizacao}/xml', [\Mg\Inutilizacao\InutilizacaoController::class, 'xml'])->whereNumber('codinutilizacao');

    // Log de comunicacao com a SEFAZ
    Route::get('sefaz-comunicacao/{id}/xml', [\Mg\NFePHP\SefazComunicacaoController::class, 'xml'])->whereNumber('id');

    // Negocio
    Route::get('negocio/{codnegocio}/comanda', '\Mg\Negocio\NegocioController@comanda')
        ->name('negocio.comanda')
        ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
    Route::post('negocio/{codnegocio}/comanda/imprimir', '\Mg\Negocio\NegocioController@comandaImprimir');
    Route::post('negocio/{codnegocio}/unificar/{codnegociocomanda}', '\Mg\Negocio\NegocioController@unificar');
    Route::get('negocio/{codnegocio}/boleto-bb/pdf', '\Mg\Negocio\NegocioController@BoletoBbPdf')
        ->withoutMiddleware('auth:api')->middleware('auth_or_cookie');
    Route::post('negocio/{codnegocio}/boleto-bb/registrar', '\Mg\Negocio\NegocioController@BoletoBbRegistrar');
    Route::post('negocio/{codnegocio}/identificar-vendedor/{codpessoavendedor}', '\Mg\Negocio\NegocioController@identificarVendedor');
    // anexos e confissao do negocio, PDV e contas (M9 doc-3): com `pdv` o dispositivo autoriza
    Route::post('negocio/anexo/sugerir', '\Mg\Negocio\NegocioAnexoController@sugerir');
    Route::post('negocio/anexo/procurar', '\Mg\Negocio\NegocioAnexoController@procurar');
    Route::get('negocio/anexo/faltando/{ano}/{mes}', '\Mg\Negocio\NegocioAnexoController@faltando');
    Route::get('negocio/{codnegocio}/anexo', '\Mg\Negocio\NegocioAnexoController@listagem')->whereNumber('codnegocio');
    Route::post('negocio/{codnegocio}/anexo', '\Mg\Negocio\NegocioAnexoController@upload')->whereNumber('codnegocio');
    Route::get('negocio/{codnegocio}/anexo/{pasta}/{anexo}', '\Mg\Negocio\NegocioAnexoController@show')->whereNumber('codnegocio');
    Route::delete('negocio/{codnegocio}/anexo/{pasta}/{anexo}', '\Mg\Negocio\NegocioAnexoController@excluir')->whereNumber('codnegocio');
    Route::post('negocio/{codnegocio}/ignorar-confissao', '\Mg\Negocio\NegocioAnexoController@ignorarConfissao')->whereNumber('codnegocio');

    // Boleto BB PDF aberto em iframe pelo MGsis — usa auth_or_cookie
    Route::get('titulo/{codtitulo}/boleto-bb/{codtituloboleto}/pdf', '\Mg\Titulo\BoletoBb\BoletoBbController@pdf')
        ->withoutMiddleware('auth:api')->middleware('auth_or_cookie');

    // PagarMe
    // a Stone chama sem login (no laravel antigo era fora do auth; TASK-228)
    Route::post('pagar-me/webhook/', '\Mg\PagarMe\PagarMeController@webhook')
        ->withoutMiddleware('auth:api');
    Route::post('pagar-me/pedido/', '\Mg\PagarMe\PagarMeController@criarPedido');
    Route::post('pagar-me/pedido/{codpagarmepedido}/consultar', '\Mg\PagarMe\PagarMeController@consultarPedido');
    Route::delete('pagar-me/pedido/{codpagarmepdido}', '\Mg\PagarMe\PagarMeController@cancelarPedido');

    // Pix
    // Landing page pública de pagamento PIX (cliente abre o link p/ pagar).
    // TODO segurança: codpixcob é PK sequencial → enumerável. Migrar p/ auth_or_signed
    // (signed URL) como a rota pix.cob.pdf logo abaixo, antes de considerar definitivo.
    Route::get('pix/cob/{codpixcob}/detalhes', '\Mg\Pix\PixController@detalhes')
        ->withoutMiddleware('auth:api');
    Route::post('pix/cob/criar-negocio/{codnegocio}', '\Mg\Pix\PixController@criarPixCobNegocio');
    Route::post('pix/cob/{codpixcob}/transmitir', '\Mg\Pix\PixController@transmitirPixCob');
    Route::post('pix/cob/{codpixcob}/consultar', '\Mg\Pix\PixController@consultarPixCob');
    Route::post('pix/cob/{codpixcob}/cancelar', '\Mg\Pix\PixController@cancelarPixCob');
    Route::get('pix/cob/{codpixcob}/brcode', '\Mg\Pix\PixController@brCodePixCob');
    Route::get('pix/cob/{codpixcob}', '\Mg\Pix\PixController@show');
    Route::post('pix/cob/{codpixcob}/imprimir-qr-code', '\Mg\Pix\PixController@imprimirQrCode');
    Route::get('pix/cob/{codpixcob}/pdf', '\Mg\Pix\PixController@pdf')
        ->name('pix.cob.pdf')
        ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
    Route::match(['POST', 'PUT', 'PATCH'], 'pix/webhook', '\Mg\Pix\PixController@webhook');

    // Pessoa autocomplete + comanda
    Route::get('pessoa/autocomplete', '\Mg\Pessoa\PessoaController@autocomplete');
    Route::get('pessoa/{codpessoa}/comanda-vendedor', '\Mg\Pessoa\PessoaController@comandaVendedor')
        ->name('pessoa.comanda-vendedor')
        ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
    Route::post('pessoa/{codpessoa}/comanda-vendedor/imprimir', '\Mg\Pessoa\PessoaController@comandaVendedorImprimir');

    // NFePHP
    Route::get('nfe-php/{id}/criar', '\Mg\NFePHP\NFePHPController@criar');
    Route::get('nfe-php/{id}/enviar', '\Mg\NFePHP\NFePHPController@enviar');
    Route::get('nfe-php/{id}/enviar-sincrono', '\Mg\NFePHP\NFePHPController@enviarSincrono');
    Route::get('nfe-php/{id}/consultar-recibo', '\Mg\NFePHP\NFePHPController@consultarRecibo');
    Route::get('nfe-php/{id}/consultar', '\Mg\NFePHP\NFePHPController@consultar');
    Route::get('nfe-php/{id}/imprimir', '\Mg\NFePHP\NFePHPController@imprimir');
    Route::get('nfe-php/{id}/cancelar', '\Mg\NFePHP\NFePHPController@cancelar');
    Route::get('nfe-php/{id}/inutilizar', '\Mg\NFePHP\NFePHPController@inutilizar');
    Route::get('nfe-php/{id}/carta-correcao', '\Mg\NFePHP\NFePHPController@cartaCorrecao');
    Route::get('nfe-php/{id}/mail', '\Mg\NFePHP\NFePHPController@mail');
    Route::get('nfe-php/{id}/mail-cancelamento', '\Mg\NFePHP\NFePHPController@mailCancelamento');
    Route::get('nfe-php/{id}/resolver', '\Mg\NFePHP\NFePHPController@resolver');
    Route::get('nfe-php/pendentes', '\Mg\NFePHP\NFePHPController@pendentes');
    Route::get('nfe-php/resolver-pendentes', '\Mg\NFePHP\NFePHPController@resolverPendentes');
    Route::post('nfe-php/dist-dfe/{codfilial}/{nsu?}', '\Mg\NFePHP\NFePHPController@distDfe');
    Route::get('nfe-php/{id}/sefaz-status', '\Mg\NFePHP\NFePHPController@sefazStatus');
    Route::get('nfe-php/{id}/csc-consulta', '\Mg\NFePHP\NFePHPController@cscConsulta');
    Route::get('dfe/distribuicao', '\Mg\Dfe\DfeController@distribuicao');
    Route::get('dfe/distribuicao/{coddistribuicaodfe}/xml', '\Mg\Dfe\DfeController@xml');
    Route::get('dfe/distribuicao/{coddistribuicaodfe}/processar', '\Mg\Dfe\DfeController@processar');
    Route::get('dfe/distribuicao/{coddistribuicaodfe}/consultar-sefaz', '\Mg\Dfe\DfeController@consultarSefaz');
    Route::get('dfe/filiais-habilitadas', '\Mg\Dfe\DfeController@filiaisHabilitadas');

    // Titulo Agrupamento mail + Titulo Relatorio
    Route::post('titulo/agrupamento/{codtituloagrupamento}/mail', '\Mg\Titulo\TituloAgrupamentoController@mail');
    Route::get('titulo/relatorio', '\Mg\Titulo\TituloRelatorioController@relatorio');
    Route::get('titulo/relatorio-pdf', '\Mg\Titulo\TituloRelatorioController@relatorioPdf');

    // ============================================================
    // WOO
    // ============================================================
    Route::group(['prefix' => 'woo'], function () {
        Route::post('produto/{codproduto}/exportar', '\Mg\Woo\WooProdutoController@exportar');
        Route::post('produto/', '\Mg\Woo\WooProdutoController@store');
        Route::put('produto/{codwooproduto}', '\Mg\Woo\WooProdutoController@update');
        Route::delete('produto/{id}/inativo', '\Mg\Woo\WooProdutoController@ativar');
        Route::post('produto/{id}/inativo', '\Mg\Woo\WooProdutoController@inativar');
        Route::get('pedido', '\Mg\Woo\WooPedidoController@index');
        Route::get('pedido/painel', '\Mg\Woo\WooPedidoController@painel');
        Route::post('pedido/buscar-novos', '\Mg\Woo\WooPedidoController@buscarNovos');
        Route::post('pedido/buscar-por-alteracao', '\Mg\Woo\WooPedidoController@buscarPorAlteracao');
        Route::post('pedido/{id}/reprocessar', '\Mg\Woo\WooPedidoController@reprocessar');
        Route::put('pedido/{id}/status', '\Mg\Woo\WooPedidoController@alteraStatus');
    });

    // ============================================================
    // PDV
    // ============================================================
    Route::group(['prefix' => 'pdv'], function () {
        // O dispositivo se identifica pelo uuid no cabecalho X-Pdv (TASK-197): o middleware `pdv`
        // exige o dispositivo ativo e entrega ele ao controller.
        // Sem usuario logado (quiosque e sincronizacao)
        Route::withoutMiddleware('auth:api')->group(function () {
            Route::middleware('pdv')->group(function () {
                // catalogo: versoes e arquivos da sincronizacao incremental, mais o bipe ao vivo
                // que alimenta o mesmo cache
                Route::get('catalogo/{tabela}/versoes', '\Mg\Pdv\PdvCatalogoController@versoes');
                Route::get('catalogo/{tabela}/{versao}.{tipo}', '\Mg\Pdv\PdvCatalogoController@arquivo')
                    ->where(['versao' => '\d{8}-\d{6}', 'tipo' => 'json|diff']);
                Route::get('produto/{barras}', '\Mg\Pdv\PdvCatalogoController@produtoBarras');
                Route::get('produto/{barras}/detalhe', '\Mg\Pdv\PdvController@produtoDetalhe');
                Route::get('natureza-operacao', '\Mg\Pdv\PdvController@naturezaOperacao');
                Route::get('estoque-local', '\Mg\Pdv\PdvController@estoqueLocal');
                Route::get('setor', '\Mg\Pdv\PdvController@setor');
                Route::get('forma-pagamento', '\Mg\Pdv\PdvController@formaPagamento');
                // catalogo de modelos de vale compras para o cache offline do PDV
                Route::get('vale-modelo', '\Mg\Pdv\PdvController@valeModelo');
                Route::get('prancheta', '\Mg\Pdv\PdvController@getPrancheta');
                Route::get('impressora', '\Mg\Pdv\PdvController@impressora');
                Route::put('dispositivo/sincronizacao-completa', '\Mg\Pdv\PdvController@putSincronizacaoCompleta');
            });
            // fora do middleware: a sincronizacao atualiza o que o navegador sabe de si mesmo
            // inativo (para ele saber que esta' inativo); a pagina do dispositivo, o proprio ve
            // mesmo inativo e os outros, so' Administrador ou Gerente
            Route::put('dispositivo', '\Mg\Pdv\PdvController@putDispositivo');
            Route::get('dispositivo/{codpdv}', '\Mg\Pdv\PdvController@showDispositivo')->whereNumber('codpdv');
            Route::get('dispositivo/{codpdv}/registros', '\Mg\Pdv\PdvController@registrosDispositivo')
                ->whereNumber('codpdv');
        });
        // Com usuario logado
        Route::middleware('pdv')->group(function () {
            Route::get('pessoa/cnpj/{cnpj}', '\Mg\Pdv\PdvCatalogoController@pessoaPeloCnpj');
            Route::post('pessoa', '\Mg\Pdv\PdvController@postPessoa');
            Route::put('prancheta', '\Mg\Pdv\PdvController@putPrancheta');
            Route::put('negocio', '\Mg\Pdv\PdvController@putNegocio');
            Route::get('negocio', '\Mg\Pdv\PdvController@getNegocios');
            Route::get('negocio/relatorio', '\Mg\Pdv\PdvController@relatorioNegocios');
            Route::get('negocio/{codnegocio}', '\Mg\Pdv\PdvController@getNegocio');
            Route::delete('negocio/{codnegocio}', '\Mg\Pdv\PdvController@deleteNegocio');
            Route::post('negocio/{codnegocio}/apropriar', '\Mg\Pdv\PdvController@apropriar');
            Route::post('negocio/{codnegocio}/fechar', '\Mg\Pdv\PdvController@fecharNegocio');
            Route::post('negocio/{codnegocio}/reabrir', '\Mg\Pdv\PdvController@reabrirNegocio');
            Route::post('negocio/{codnegocio}/unificar/{codnegociocomanda}', '\Mg\Pdv\PdvController@unificarComanda');
            Route::post('negocio/{codnegocio}/devolucao', '\Mg\Pdv\PdvController@devolucao');
            Route::post('negocio/{codnegocio}/nota-fiscal', '\Mg\Pdv\PdvController@notaFiscal');
            Route::post('negocio/{codnegocio}/nota-servico', '\Mg\Pdv\PdvController@notaServico');
            Route::get('orcamento', '\Mg\Pdv\PdvController@getOrcamentos');
            Route::post('pix/cob', '\Mg\Pdv\PdvController@criarPixCob');
            Route::post('pagar-me/pedido', '\Mg\Pdv\PdvController@criarPagarMePedido');
            Route::post('saurus/pedido', '\Mg\Pdv\PdvController@criarSaurusPedido');
            // consumo de vale por escopo (escola / turma), em FIFO
            Route::get('vale-escopo/favorecido', '\Mg\Pdv\PdvController@valeEscopoFavorecidos');
            Route::get('vale-escopo/favorecido/{codpessoafavorecido}/turma', '\Mg\Pdv\PdvController@valeEscopoTurmas');
            Route::get('vale-escopo/selecionar', '\Mg\Pdv\PdvController@valeEscopoSelecionar');
            // pagamentos do PDV, receber titulo e pagar vale (M6.1 doc-3)
            Route::get('pagamento', '\Mg\Pdv\PdvPagamentoController@index');
            Route::get('pagamento/titulos', '\Mg\Pdv\PdvPagamentoController@titulos');
            Route::get('pagamento/originais', '\Mg\Pdv\PdvPagamentoController@originais');
            Route::get('pagamento/{id}', '\Mg\Pdv\PdvPagamentoController@show')->whereNumber('id');
            Route::post('pagamento', '\Mg\Pdv\PdvPagamentoController@store');
            Route::post('pagamento/{id}/cancelar', '\Mg\Pdv\PdvPagamentoController@cancelar')->whereNumber('id');
            Route::put('pagamento/{id}/referente', '\Mg\Pdv\PdvPagamentoController@referente')->whereNumber('id');
            Route::post('pagamento/recibo/{impressora}', '\Mg\Pdv\PdvPagamentoController@imprimirRecibo');
            // vale colaborador e adiantamentos (M8 doc-3)
            Route::post('titulo', '\Mg\Pdv\PdvTituloController@store');
            // caixa: a gaveta do PDV e se esta' aberta (M9; a tela do caixa usa
            // as rotas v1/caixa desde o M13 doc-3)
            Route::get('caixa', '\Mg\Caixa\CaixaController@status');
        });
        // Com usuario logado, sem exigir o dispositivo
        Route::post('negocio/{codnegocio}/romaneio/{impressora}', '\Mg\Pdv\PdvController@imprimirRomaneio');
        Route::post('negocio/{codnegocio}/vale/{impressora}', '\Mg\Pdv\PdvController@imprimirVale');
        Route::post('negocio/{codnegocio}/comanda/{impressora}', '\Mg\Pdv\PdvController@imprimirComanda');
        Route::post('pagar-me/pedido/{codpagarmepedido}/consultar', '\Mg\Pdv\PdvController@consultarPagarMePedido');
        Route::patch('pagar-me/pedido/pendentes', '\Mg\Pdv\PdvController@importarPagarMePedidosPendentes');
        Route::get('pagar-me/pedido/pendentes', '\Mg\Pdv\PdvController@pagarMePedidosPendentes');
        Route::delete('pagar-me/pedido/{codpagarmepedido}', '\Mg\Pdv\PdvController@cancelarPagarMePedido');
        Route::get('dispositivo', '\Mg\Pdv\PdvController@getDispositivo');
        Route::post('dispositivo/{codpdv}/inativo', '\Mg\Pdv\PdvController@inativar');
        Route::delete('dispositivo/{codpdv}/inativo', '\Mg\Pdv\PdvController@ativar');
        Route::put('dispositivo/{codpdv}', '\Mg\Pdv\PdvController@update')->whereNumber('codpdv');
        Route::get('vale/{codtitulo}', '\Mg\Pdv\PdvController@buscarVale');
        Route::post('titulo/{codtitulo}/vale/{impressora}', '\Mg\Pdv\PdvController@imprimirValeTitulo')->where('codtitulo', '[0-9]+');
        // Saurus
        Route::post('saurus/pedido/{codsauruspedido}/consultar', '\Mg\Pdv\PdvController@consultarSaurusPedido');
        Route::delete('saurus/pedido/{codsauruspedido}', '\Mg\Pdv\PdvController@cancelarSaurusPedido');
        Route::get('saurus/pedido/{codsauruspedido}/reenviar', '\Mg\Pdv\PdvController@reenviarSaurusPedido');
    });

    // METAS
    Route::get('meta/', '\Mg\Meta\MetaController@index');
    Route::post('meta/', '\Mg\Meta\MetaController@store');
    Route::get('meta/{codmeta}', '\Mg\Meta\MetaController@show');
    Route::put('meta/{codmeta}', '\Mg\Meta\MetaController@update');
    Route::delete('meta/{codmeta}', '\Mg\Meta\MetaController@destroy');
    Route::post('meta/{codmeta}/bloquear', '\Mg\Meta\MetaController@bloquear');
    Route::post('meta/{codmeta}/desbloquear', '\Mg\Meta\MetaController@desbloquear');
    Route::post('meta/{codmeta}/reprocessar', '\Mg\Meta\MetaController@reprocessar');
    Route::post('meta/{codmeta}/finalizar', '\Mg\Meta\MetaController@finalizar');
    Route::post('meta/{codmeta}/inativo', '\Mg\Meta\MetaController@inativar');
    Route::delete('meta/{codmeta}/inativo', '\Mg\Meta\MetaController@ativar');
    Route::post('meta/{codmeta}/unidade', '\Mg\Meta\MetaController@storeUnidade');
    Route::put('meta/{codmeta}/unidade/{codunidadenegocio}', '\Mg\Meta\MetaController@updateUnidade');
    Route::delete('meta/{codmeta}/unidade/{codunidadenegocio}', '\Mg\Meta\MetaController@destroyUnidade');
    Route::post('meta/{codmeta}/unidade/{codunidadenegocio}/pessoa', '\Mg\Meta\MetaController@storePessoa');
    Route::put('meta/{codmeta}/pessoa/{id}', '\Mg\Meta\MetaController@updatePessoa');
    Route::delete('meta/{codmeta}/pessoa/{id}', '\Mg\Meta\MetaController@destroyPessoa');
    Route::post('meta/{codmeta}/pessoa/{idPessoa}/fixo', '\Mg\Meta\MetaController@storeFixo');
    Route::put('meta/{codmeta}/fixo/{id}', '\Mg\Meta\MetaController@updateFixo');
    Route::delete('meta/{codmeta}/fixo/{id}', '\Mg\Meta\MetaController@destroyFixo');
    Route::get('meta/{codmeta}/dashboard', '\Mg\Meta\MetaDashboardController@dashboard');
    Route::get('meta/{codmeta}/dashboard/{codpessoa}', '\Mg\Meta\MetaDashboardController@dashboardPessoa');
    Route::get('meta/{codmeta}/dashboard/{codpessoa}/eventos', '\Mg\Meta\MetaDashboardController@dashboardPessoaEventos');

    // Pessoa core
    Route::get('pessoa/aniversario-colaboradores', '\Mg\Pessoa\PessoaController@aniversariosColaboradores');
    Route::get('pessoa/', '\Mg\Pessoa\PessoaController@index');
    Route::get('pessoa/aniversarios/', '\Mg\Pessoa\PessoaController@aniversarios');
    Route::post('pessoa/', '\Mg\Pessoa\PessoaController@create');
    Route::get('pessoa/formadepagamento', '\Mg\Pessoa\PessoaController@formapagamento');
    Route::get('pessoa/{codpessoa}', '\Mg\Pessoa\PessoaController@show');
    Route::put('pessoa/{codpessoa}', '\Mg\Pessoa\PessoaController@update');
    Route::delete('pessoa/{codpessoa}', '\Mg\Pessoa\PessoaController@delete');
    Route::post('pessoa/{codpessoa}/inativo', '\Mg\Pessoa\PessoaController@inativar');
    Route::delete('pessoa/{codpessoa}/inativo', '\Mg\Pessoa\PessoaController@ativar');
    // usuario gerado pelo RH na tela da pessoa fisica (TASK-99)
    Route::get('pessoa/{codpessoa}/usuario/sugestao', '\Mg\Usuario\PessoaUsuarioController@sugestao')
        ->whereNumber('codpessoa');
    Route::post('pessoa/{codpessoa}/usuario', '\Mg\Usuario\PessoaUsuarioController@store')
        ->whereNumber('codpessoa');
    Route::post('pessoa/{codpessoa}/transferir-mercos-id', '\Mg\Pessoa\PessoaController@transferirMercosId');
    Route::post('pessoa/{codpessoa}/anexo', '\Mg\Pessoa\PessoaAnexoController@upload');
    Route::get('pessoa/{codpessoa}/anexo', '\Mg\Pessoa\PessoaAnexoController@index');
    Route::put('pessoa/{codpessoa}/anexo/ativo/{nome}', '\Mg\Pessoa\PessoaAnexoController@update');
    Route::delete('pessoa/{codpessoa}/anexo/ativo/{nome}', '\Mg\Pessoa\PessoaAnexoController@inativar');
    Route::delete('pessoa/{codpessoa}/anexo/inativo/{nome}', '\Mg\Pessoa\PessoaAnexoController@delete');
    Route::patch('pessoa/{codpessoa}/anexo/inativo/{nome}', '\Mg\Pessoa\PessoaAnexoController@ativar');

    // Fotos da pessoa (motor midia, TASK-82)
    Route::get('pessoa/{codpessoa}/avatar', '\Mg\Pessoa\PessoaMidiaController@avatar');
    Route::get('pessoa/{codpessoa}/midia', '\Mg\Pessoa\PessoaMidiaController@index');
    Route::post('pessoa/{codpessoa}/midia', '\Mg\Pessoa\PessoaMidiaController@store');
    Route::put('pessoa/{codpessoa}/midia/ordem', '\Mg\Pessoa\PessoaMidiaController@ordem');
    Route::post('pessoa/{codpessoa}/midia/{codpessoamidia}/principal', '\Mg\Pessoa\PessoaMidiaController@principal');
    Route::post('pessoa/{codpessoa}/midia/{codpessoamidia}/substituir', '\Mg\Pessoa\PessoaMidiaController@substituir');
    Route::post('pessoa/{codpessoa}/midia/{codpessoamidia}/inativo', '\Mg\Pessoa\PessoaMidiaController@inativar');

    // Confirmar com selfie as operações delicadas (TASK-320): pedir e acompanhar, logado;
    // o desafio e a conferência, pelo código do QR code, sem login
    Route::prefix('rosto/confirmacao')->group(function () {
        $c = '\\Mg\\Rosto\\RostoConfirmacaoController';
        Route::post('/', "{$c}@pedir");
        Route::get('{codigo}', "{$c}@situacao")->where('codigo', '[A-Za-z0-9]{40}');
        Route::withoutMiddleware('auth:api')->middleware('throttle:30,1')->group(function () use ($c) {
            Route::get('{codigo}/desafio', "{$c}@desafio")->where('codigo', '[A-Za-z0-9]{40}');
            Route::post('{codigo}/desafio', "{$c}@conferir")->where('codigo', '[A-Za-z0-9]{40}');
        });
    });

    // Documentos com assinatura eletrônica (TASK-337): os modelos e os documentos, no app
    // Pessoas; a página de assinar, no app Atendimento, pelo token do link, sem login
    Route::prefix('documento-modelo')->group(function () {
        $c = '\\Mg\\Documento\\DocumentoModeloController';
        Route::get('/', "{$c}@index");
        Route::post('/', "{$c}@store");
        Route::get('{coddocumentomodelo}', "{$c}@show")->whereNumber('coddocumentomodelo');
        Route::put('{coddocumentomodelo}', "{$c}@update")->whereNumber('coddocumentomodelo');
        Route::post('{coddocumentomodelo}/inativo', "{$c}@inativar")->whereNumber('coddocumentomodelo');
        Route::delete('{coddocumentomodelo}/inativo', "{$c}@ativar")->whereNumber('coddocumentomodelo');
    });
    // o modelo que cada integração usa (o termo de adesão e a autorização do responsável, na
    // tela da pessoa; o acordo 5x2)
    Route::prefix('documento-integracao')->group(function () {
        $c = '\\Mg\\Documento\\DocumentoIntegracaoController';
        Route::get('/', "{$c}@index");
        Route::put('{integracao}', "{$c}@update")->where('integracao', '[a-z0-9-]+');
    });
    Route::prefix('documento')->group(function () {
        $c = '\\Mg\\Documento\\DocumentoController';
        Route::get('/', "{$c}@index");
        Route::post('/', "{$c}@store");
        Route::get('campos', "{$c}@campos");
        Route::get('previa', "{$c}@previa");
        Route::post('termo-adesao', "{$c}@termoAdesao");
        Route::post('autorizacao-responsavel', "{$c}@autorizacaoResponsavel");
        // Meus documentos: qualquer usuário, o que a pessoa dele assina
        Route::get('meus', "{$c}@meus");
        Route::get('meus/{coddocumento}/pdf', "{$c}@meuPdf")->whereNumber('coddocumento');
        // o acordo 5x2: a tela "Acordo 5x2" e o card do colaborador
        $a = '\\Mg\\Documento\\DocumentoAcordoController';
        Route::get('acordo-5x2', "{$a}@index");
        Route::post('acordo-5x2', "{$a}@store");
        Route::get('acordo-5x2/{codcolaborador}', "{$a}@show")->whereNumber('codcolaborador');
        Route::prefix('{coddocumento}')->whereNumber('coddocumento')->group(function () use ($c) {
            Route::get('/', "{$c}@show");
            Route::post('cancelamento', "{$c}@cancelar");
            Route::post('conclusao', "{$c}@concluir");
            Route::post('papel', "{$c}@anexarPapel");
            Route::get('pdf', "{$c}@pdf");
        });
        $p = '\\Mg\\Documento\\DocumentoPublicoController';
        Route::withoutMiddleware('auth:api')->prefix('publico/{token}')->whereUuid('token')
            ->group(function () use ($p) {
                Route::get('/', "{$p}@show")->middleware('throttle:60,1,documento-leitura');
                Route::get('pdf', "{$p}@pdf")->middleware('throttle:60,1,documento-leitura');
                Route::post('selfie', "{$p}@selfie")->middleware('throttle:20,1,documento-escrita');
                Route::post('assinatura', "{$p}@assinar")->middleware('throttle:20,1,documento-escrita');
            });
    });

    // Lixeira da midia (so o Administrador)
    Route::get('midia/lixeira', '\Mg\Midia\MidiaLixeiraController@index');
    Route::get('midia/{codmidia}/lixeira/{tamanho}', '\Mg\Midia\MidiaLixeiraController@imagem')
        ->where('tamanho', 'thumb|card|detalhe|full');
    Route::delete('midia/{codmidia}/inativo', '\Mg\Midia\MidiaLixeiraController@restaurar');
    Route::delete('midia/{codmidia}', '\Mg\Midia\MidiaLixeiraController@apagar');

    // Pessoa Telefone / Email / Endereco
    Route::get('pessoa/{codpessoa}/telefone/', '\Mg\Pessoa\PessoaTelefoneController@index');
    Route::post('pessoa/{codpessoa}/telefone/', '\Mg\Pessoa\PessoaTelefoneController@create');
    Route::get('pessoa/{codpessoa}/telefone/{codpessoatelefone}/', '\Mg\Pessoa\PessoaTelefoneController@show');
    Route::put('pessoa/{codpessoa}/telefone/{codpessoatelefone}/', '\Mg\Pessoa\PessoaTelefoneController@update');
    Route::delete('pessoa/{codpessoa}/telefone/{codpessoatelefone}/', '\Mg\Pessoa\PessoaTelefoneController@delete');
    Route::post('pessoa/{codpessoa}/telefone/{codpessoatelefone}/cima', '\Mg\Pessoa\PessoaTelefoneController@cima');
    Route::post('pessoa/{codpessoa}/telefone/{codpessoatelefone}/baixo', '\Mg\Pessoa\PessoaTelefoneController@baixo');
    Route::post('pessoa/{codpessoa}/telefone/{codpessoatelefone}/inativo', '\Mg\Pessoa\PessoaTelefoneController@inativar');
    Route::delete('pessoa/{codpessoa}/telefone/{codpessoatelefone}/inativo', '\Mg\Pessoa\PessoaTelefoneController@ativar');
    Route::get('pessoa/{codpessoa}/telefone/{codpessoatelefone}/verificar', '\Mg\Pessoa\PessoaTelefoneController@verificar');
    Route::post('pessoa/{codpessoa}/telefone/{codpessoatelefone}/verificar', '\Mg\Pessoa\PessoaTelefoneController@confirmaVerificacao');

    Route::get('pessoa/{codpessoa}/email/', '\Mg\Pessoa\PessoaEmailController@index');
    Route::post('pessoa/{codpessoa}/email/', '\Mg\Pessoa\PessoaEmailController@create');
    Route::get('pessoa/{codpessoa}/email/{codpessoaemail}/', '\Mg\Pessoa\PessoaEmailController@show');
    Route::put('pessoa/{codpessoa}/email/{codpessoaemail}/', '\Mg\Pessoa\PessoaEmailController@update');
    Route::delete('pessoa/{codpessoa}/email/{codpessoaemail}/', '\Mg\Pessoa\PessoaEmailController@delete');
    Route::post('pessoa/{codpessoa}/email/{codpessoaemail}/cima', '\Mg\Pessoa\PessoaEmailController@cima');
    Route::post('pessoa/{codpessoa}/email/{codpessoaemail}/baixo', '\Mg\Pessoa\PessoaEmailController@baixo');
    Route::post('pessoa/{codpessoa}/email/{codpessoaemail}/inativo', '\Mg\Pessoa\PessoaEmailController@inativar');
    Route::delete('pessoa/{codpessoa}/email/{codpessoaemail}/inativo', '\Mg\Pessoa\PessoaEmailController@ativar');
    Route::get('pessoa/{codpessoa}/email/{codpessoaemail}/verificar', '\Mg\Pessoa\PessoaEmailController@verificarEmail');
    Route::post('pessoa/{codpessoa}/email/{codpessoaemail}/verificar', '\Mg\Pessoa\PessoaEmailController@confirmaEmail');

    Route::get('pessoa/{codpessoa}/endereco/', '\Mg\Pessoa\PessoaEnderecoController@index');
    Route::post('pessoa/{codpessoa}/endereco/', '\Mg\Pessoa\PessoaEnderecoController@create');
    Route::get('pessoa/{codpessoa}/endereco/{codpessoaendereco}/', '\Mg\Pessoa\PessoaEnderecoController@show');
    Route::put('pessoa/{codpessoa}/endereco/{codpessoaendereco}/', '\Mg\Pessoa\PessoaEnderecoController@update');
    Route::delete('pessoa/{codpessoa}/endereco/{codpessoaendereco}/', '\Mg\Pessoa\PessoaEnderecoController@delete');
    Route::post('pessoa/{codpessoa}/endereco/{codpessoaendereco}/cima', '\Mg\Pessoa\PessoaEnderecoController@cima');
    Route::post('pessoa/{codpessoa}/endereco/{codpessoaendereco}/baixo', '\Mg\Pessoa\PessoaEnderecoController@baixo');
    Route::post('pessoa/{codpessoa}/endereco/{codpessoaendereco}/inativo', '\Mg\Pessoa\PessoaEnderecoController@inativar');
    Route::delete('pessoa/{codpessoa}/endereco/{codpessoaendereco}/inativo', '\Mg\Pessoa\PessoaEnderecoController@ativar');

    // Certidão (Pessoa Certidão sem prefix pessoa)
    Route::post('certidao/', '\Mg\Pessoa\PessoaCertidaoController@create');
    Route::get('certidao/{codpessoacertidao}/', '\Mg\Pessoa\PessoaCertidaoController@show');
    Route::put('certidao/{codpessoacertidao}/', '\Mg\Pessoa\PessoaCertidaoController@update');
    Route::delete('certidao/{codpessoacertidao}/', '\Mg\Pessoa\PessoaCertidaoController@delete');
    Route::get('select/certidao/emissor', '\Mg\Pessoa\PessoaCertidaoController@selectCertidaoEmissor');
    Route::get('select/certidao/tipo', '\Mg\Pessoa\PessoaCertidaoController@selectCertidaoTipo');
    Route::post('certidao/{codpessoacertidao}/inativo', '\Mg\Pessoa\PessoaCertidaoController@inativar');
    Route::delete('certidao/{codpessoacertidao}/inativo', '\Mg\Pessoa\PessoaCertidaoController@ativar');

    // Colaborador
    Route::post('colaborador/', '\Mg\Colaborador\ColaboradorController@create');
    Route::get('pessoa/{codpessoa}/colaborador/', '\Mg\Colaborador\ColaboradorController@show');
    Route::put('colaborador/{codcolaborador}/', '\Mg\Colaborador\ColaboradorController@update');
    Route::delete('colaborador/{codcolaborador}/', '\Mg\Colaborador\ColaboradorController@delete');
    Route::get('colaborador/{codcolaborador}/ficha', '\Mg\Colaborador\ColaboradorFichaController@ficha');
    Route::post('colaborador/{codcolaborador}/ficha', '\Mg\Colaborador\ColaboradorFichaController@uploadFicha');

    // Colaborador Cargo
    Route::post('colaborador/cargo/', '\Mg\Colaborador\ColaboradorCargoController@create');
    Route::get('colaborador/{codcolaborador}/cargo/{codcolaboradorcargo}/', '\Mg\Colaborador\ColaboradorCargoController@show');
    Route::put('colaborador/{codcolaborador}/cargo/{codcolaboradorcargo}/', '\Mg\Colaborador\ColaboradorCargoController@update');
    Route::delete('colaborador/cargo/{codcolaboradorcargo}/', '\Mg\Colaborador\ColaboradorCargoController@delete');
    Route::get('comissao-caixas', '\Mg\Colaborador\ColaboradorCargoController@comissaoCaixas');

    // Ferias
    Route::post('colaborador/{codcolaborador}/ferias/', '\Mg\Colaborador\FeriasController@create');
    Route::get('colaborador/{codcolaborador}/ferias/{codferias}/', '\Mg\Colaborador\FeriasController@show');
    Route::put('colaborador/{codcolaborador}/ferias/{codferias}/', '\Mg\Colaborador\FeriasController@update');
    Route::put('ferias/atualiza-todas-ferias/', '\Mg\Colaborador\FeriasController@AtualizaTodasFerias');
    Route::delete('colaborador/{codcolaborador}/ferias/{codferias}/', '\Mg\Colaborador\FeriasController@delete');
    Route::get('programacao-ferias/{ano}', '\Mg\Colaborador\FeriasController@programacaoFerias');

    // Pessoa Conta
    Route::get('pessoa/{codpessoa}/conta/', '\Mg\Pessoa\PessoaContaController@index');
    Route::post('pessoa/{codpessoa}/conta/', '\Mg\Pessoa\PessoaContaController@create');
    Route::get('pessoa/{codpessoa}/conta/{codpessoaconta}/', '\Mg\Pessoa\PessoaContaController@show');
    Route::put('pessoa/{codpessoa}/conta/{codpessoaconta}/', '\Mg\Pessoa\PessoaContaController@update');
    Route::delete('pessoa/{codpessoa}/conta/{codpessoaconta}/', '\Mg\Pessoa\PessoaContaController@delete');
    Route::get('pessoa/conta/banco/select', '\Mg\Pessoa\PessoaContaController@selectBanco');
    Route::post('pessoa/conta/{codpessoaconta}/inativo', '\Mg\Pessoa\PessoaContaController@inativar');
    Route::delete('pessoa/conta/{codpessoaconta}/inativo', '\Mg\Pessoa\PessoaContaController@ativar');

    // CertidaoTipo (legacy quebrado — porta literal)
    Route::get('certidao/{codpessoa}/certidaotipo/', '\Mg\Certidao\CertidaoTipoController@index');
    Route::post('certidao/{codpessoa}/certidaotipo/', '\Mg\Certidao\CertidaoTipoController@create');
    Route::get('certidao/{codpessoa}/certidaotipo/{codcertidaotipo}/', '\Mg\Certidao\CertidaoTipoController@show');
    Route::put('certidao/{codpessoa}/certidaotipo/{codcertidaotipo}/', '\Mg\Certidao\CertidaoTipoController@update');
    Route::delete('certidao/{codpessoa}/certidaotipo/{codcertidaotipo}/', '\Mg\Certidao\CertidaoTipoController@delete');

    // RegistroSpc
    Route::get('pessoa/{codpessoa}/registrospc/', '\Mg\Pessoa\RegistroSpcController@index');
    Route::post('pessoa/{codpessoa}/registrospc/', '\Mg\Pessoa\RegistroSpcController@create');
    Route::get('pessoa/{codpessoa}/registrospc/{codregistrospc}/', '\Mg\Pessoa\RegistroSpcController@show');
    Route::put('pessoa/{codpessoa}/registrospc/{codregistrospc}/', '\Mg\Pessoa\RegistroSpcController@update');
    Route::delete('pessoa/{codpessoa}/registrospc/{codregistrospc}/', '\Mg\Pessoa\RegistroSpcController@delete');

    // Cobranca Histórico
    Route::get('pessoa/{codpessoa}/cobrancahistorico/', '\Mg\Cobranca\CobrancaHistoricoController@index');
    Route::post('pessoa/{codpessoa}/cobrancahistorico/', '\Mg\Cobranca\CobrancaHistoricoController@create');
    Route::get('pessoa/{codpessoa}/cobrancahistorico/{codcobrancahistorico}/', '\Mg\Cobranca\CobrancaHistoricoController@show');
    Route::put('pessoa/{codpessoa}/cobrancahistorico/{codcobrancahistorico}/', '\Mg\Cobranca\CobrancaHistoricoController@update');
    Route::delete('pessoa/{codpessoa}/cobrancahistorico/{codcobrancahistorico}/', '\Mg\Cobranca\CobrancaHistoricoController@delete');

    // Dependente
    Route::post('dependente/', '\Mg\Pessoa\DependenteController@create');
    Route::put('dependente/{coddependente}/', '\Mg\Pessoa\DependenteController@update');
    Route::delete('dependente/{coddependente}/', '\Mg\Pessoa\DependenteController@delete');
    Route::post('dependente/{coddependente}/inativo', '\Mg\Pessoa\DependenteController@inativar');
    Route::delete('dependente/{coddependente}/inativo', '\Mg\Pessoa\DependenteController@ativar');

    // Pesquisa de produto em grade, com o filtro do PDV (TASK-173)
    Route::get('produto-barra/pesquisa', '\Mg\Produto\ProdutoBarraController@pesquisa');
    Route::get('produto-barra/barras/{barras}', '\Mg\Produto\ProdutoBarraController@barras');
    Route::get('produto-variacao/{codprodutovariacao}/saldo', '\Mg\Produto\ProdutoVariacaoController@saldo')->whereNumber('codprodutovariacao');

    // Produto (CRUD migrado em 31/05/2026)
    Route::group(['prefix' => 'produto'], function () {
        Route::get('', '\Mg\Produto\ProdutoController@index');
        Route::post('', '\Mg\Produto\ProdutoController@store');
        Route::get('{codproduto}', '\Mg\Produto\ProdutoController@show');
        Route::put('{codproduto}', '\Mg\Produto\ProdutoController@update');
        Route::post('{codproduto}/inativo', '\Mg\Produto\ProdutoController@inativar');
        Route::delete('{codproduto}/inativo', '\Mg\Produto\ProdutoController@ativar');

        // Variações
        Route::post('{codproduto}/variacao', '\Mg\Produto\ProdutoVariacaoController@store');
        Route::put('{codproduto}/variacao/{codprodutovariacao}', '\Mg\Produto\ProdutoVariacaoController@update');
        Route::delete('{codproduto}/variacao/{codprodutovariacao}', '\Mg\Produto\ProdutoVariacaoController@destroy');
        Route::post('{codproduto}/variacao/{codprodutovariacao}/descontinuar', '\Mg\Produto\ProdutoVariacaoController@descontinuar');
        Route::delete('{codproduto}/variacao/{codprodutovariacao}/descontinuar', '\Mg\Produto\ProdutoVariacaoController@reativar');

        // Barras
        Route::post('{codproduto}/barra', '\Mg\Produto\ProdutoBarraController@store');
        Route::put('{codproduto}/barra/{codprodutobarra}', '\Mg\Produto\ProdutoBarraController@update');
        Route::delete('{codproduto}/barra/{codprodutobarra}', '\Mg\Produto\ProdutoBarraController@destroy');

        // Embalagens
        Route::post('{codproduto}/embalagem', '\Mg\Produto\ProdutoEmbalagemController@store');
        Route::put('{codproduto}/embalagem/{codprodutoembalagem}', '\Mg\Produto\ProdutoEmbalagemController@update');
        Route::delete('{codproduto}/embalagem/{codprodutoembalagem}', '\Mg\Produto\ProdutoEmbalagemController@destroy');

        // Abas de leitura
        Route::get('{codproduto}/estoque', '\Mg\Produto\ProdutoController@estoque');
        Route::get('{codproduto}/negocios', '\Mg\Produto\ProdutoController@negocios');
        Route::get('{codproduto}/notas', '\Mg\Produto\ProdutoController@notas');
        Route::get('{codproduto}/compras', '\Mg\Produto\ProdutoController@compras');

        // Saldo físico somado no card da pesquisa em grade (TASK-254): todos os locais, ou um
        Route::get('{codproduto}/saldo/{codestoquelocal?}', '\Mg\Produto\ProdutoController@saldo')
            ->whereNumber(['codproduto', 'codestoquelocal']);

        // Integrações
        Route::get('{codproduto}/mercos', '\Mg\Produto\ProdutoController@mercos');
        Route::post('{codproduto}/mercos/exportar', '\Mg\Produto\ProdutoController@mercosExportar');
        Route::get('{codproduto}/woo', '\Mg\Produto\ProdutoController@woo');

        // Imagens — reordenar/remover (upload reusa /imagem com Slim)
        Route::put('{codproduto}/imagem/ordem', '\Mg\Produto\ProdutoController@imagemOrdem');
        Route::delete('{codproduto}/imagem/{codprodutoimagem}', '\Mg\Produto\ProdutoController@imagemRemover');
    });

    // CEST select (migrado em 31/05/2026)
    Route::get('cest/autocompletar', '\Mg\NaturezaOperacao\CestController@autocompletar');

    // Estoque-saldo grid (agrupamento/drill — migrado em 31/05/2026)
    Route::get('estoque-saldo-grid', '\Mg\Estoque\EstoqueSaldoGridController@index');

    // Estoque-saldo relatórios PDF (migrado em 31/05/2026)
    Route::get('estoque-saldo/relatorio/comparativo-vendas', '\Mg\Estoque\EstoqueSaldoRelatorioController@comparativoVendas');
    Route::get('estoque-saldo/relatorio/fisico-fiscal', '\Mg\Estoque\EstoqueSaldoRelatorioController@fisicoFiscal');
    Route::get('estoque-saldo/relatorio/transferencias', '\Mg\Estoque\EstoqueSaldoRelatorioController@transferencias');

    // NotaFiscal Dashboard
    Route::prefix('nota-fiscal/dashboard')->group(function () {
        Route::get('sefaz/status/{codfilial}', '\Mg\NotaFiscal\Dashboard\DashboardSefazController@status');
        Route::get('kpis/gerais', '\Mg\NotaFiscal\Dashboard\DashboardKpisController@gerais');
        Route::get('kpis/por-natureza', '\Mg\NotaFiscal\Dashboard\DashboardKpisController@porNatureza');
        Route::get('kpis/por-filial', '\Mg\NotaFiscal\Dashboard\DashboardKpisController@porFilial');
        Route::get('graficos/volume-mensal', '\Mg\NotaFiscal\Dashboard\DashboardGraficosController@volumeMensal');
        Route::get('graficos/erro-por-filial', '\Mg\NotaFiscal\Dashboard\DashboardGraficosController@erroPorFilial');
    });

    // NotaFiscal Controle
    Route::prefix('nota-fiscal/controle')->group(function () {
        Route::get('negocios-sem-nfce', '\Mg\NotaFiscal\Controle\ControleController@negociosSemNfce');
        Route::post('gerar-nfce-faltantes', '\Mg\NotaFiscal\Controle\ControleController@gerarNfceFaltantes');
        Route::post('gerar-transferencias', '\Mg\NotaFiscal\Controle\ControleController@gerarTransferencias');
    });

    // NotaFiscal Transferencia
    Route::get('nota-fiscal/dashboard-transferencia', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@index');
    Route::get('nota-fiscal/gera-transferencias/{codfilial}', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@GerarNovaTransferencia');
    Route::get('nota-fiscal/notas-por-emitir', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@NotasPorEmitir');
    Route::get('nota-fiscal/notas-nao-autorizadas', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@NotasNaoAutorizadas');
    Route::get('nota-fiscal/notas-emitidas', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@NotasEmitidas');
    Route::get('nota-fiscal/notas-lancadas', '\Mg\NotaFiscal\NotaFiscalTransferenciaController@NotasLancadas');

    // MDFe
    Route::post('mdfe/criar-da-nota-fiscal/{codnotafiscal}', '\Mg\Mdfe\MdfeController@criarDaNotaFiscal');
    Route::post('mdfe/criar-da-nfechave/{nfechave}', '\Mg\Mdfe\MdfeController@criarDaNfeChave');
    Route::post('mdfe/{codmdfe}/criar-xml', '\Mg\Mdfe\MdfeController@criarXml');
    Route::post('mdfe/{codmdfe}/enviar', '\Mg\Mdfe\MdfeController@enviar');
    Route::post('mdfe/{codmdfe}/consultar-envio/{codmdfeenviosefaz?}', '\Mg\Mdfe\MdfeController@consultarEnvio');
    Route::post('mdfe/{codmdfe}/consultar', '\Mg\Mdfe\MdfeController@consultar');
    Route::post('mdfe/{codmdfe}/cancelar', '\Mg\Mdfe\MdfeController@cancelar');
    Route::post('mdfe/{codmdfe}/encerrar', '\Mg\Mdfe\MdfeController@encerrar');
    Route::get('mdfe/{codmdfe}/damdfe', '\Mg\Mdfe\MdfeController@damdfe');
    Route::get('mdfe/{codmdfe}', '\Mg\Mdfe\MdfeController@show');
    Route::get('mdfe', '\Mg\Mdfe\MdfeController@index');
    Route::put('mdfe/{codmdfe}', '\Mg\Mdfe\MdfeController@update');

    // Etiquetas
    Route::get('etiqueta/barras', '\Mg\Etiqueta\EtiquetaController@barras');
    Route::get('etiqueta/negocio', '\Mg\Etiqueta\EtiquetaController@negocio');
    Route::get('etiqueta/periodo', '\Mg\Etiqueta\EtiquetaController@periodo');
    Route::post('etiqueta/imprimir', '\Mg\Etiqueta\EtiquetaController@imprimir');

    // Boletos
    Route::get('boleto/retorno-pendente', '\Mg\Boleto\BoletoController@retornoPendente');
    Route::get('boleto/retorno-processado', '\Mg\Boleto\BoletoController@retornoProcessado');
    Route::get('boleto/retorno-falha', '\Mg\Boleto\BoletoController@retornoFalha');
    Route::get('boleto/retorno/{codportador}/{arquivo}/{dataretorno}', '\Mg\Boleto\BoletoController@retorno');
    Route::post('boleto/processar-retorno', '\Mg\Boleto\BoletoController@processarRetorno');
    Route::post('boleto/reprocessar-retorno', '\Mg\Boleto\BoletoController@reprocessarRetorno');
    Route::get('boleto/remessa-pendente', '\Mg\Boleto\BoletoController@remessaPendente');
    Route::get('boleto/remessa-enviada', '\Mg\Boleto\BoletoController@remessaEnviada');
    Route::get('boleto/remessa/{codportador}/{remessa}', '\Mg\Boleto\BoletoController@remessa');
    Route::post('boleto/arquivar-remessa/{codportador}/{arquivo}', '\Mg\Boleto\BoletoController@arquivarRemessa');
    Route::post('boleto/gerar-remessa/{codportador}', '\Mg\Boleto\BoletoController@gerarRemessa');

    // Negocio apiResource
    Route::apiResource('negocio', '\Mg\Negocio\NegocioController');

    // Estoque (estatistica + conferencia)
    Route::apiResource('estoque-estatistica', '\Mg\Estoque\EstoqueEstatisticaController');
    Route::get('estoque-saldo-conferencia/busca-listagem', '\Mg\Estoque\EstoqueSaldoConferenciaController@buscaListagem');
    Route::post('estoque-saldo-conferencia', '\Mg\Estoque\EstoqueSaldoConferenciaController@store')->name('estoque-conferencia.store');
    Route::post('estoque-saldo-conferencia/zerar-produto', '\Mg\Estoque\EstoqueSaldoConferenciaController@zerarProduto');
    Route::get('estoque-saldo-conferencia/busca-produto', '\Mg\Estoque\EstoqueSaldoConferenciaController@buscaProduto');
    Route::post('estoque-saldo-conferencia/{id}/inativo', '\Mg\Estoque\EstoqueSaldoConferenciaController@inativar')->name('estoque-conferencia.inativar');

    // Imagem
    Route::apiResource('imagem', '\Mg\Imagem\ImagemController');
    Route::delete('imagem/{id}/inativo', '\Mg\Imagem\ImagemController@ativar')->name('imagem.ativar');
    Route::post('imagem/{id}/inativo', '\Mg\Imagem\ImagemController@inativar')->name('imagem.inativar');

    // Marca planilhas
    Route::put('marca/{id}/planilha/distribuicao-saldo-deposito', '\Mg\Marca\MarcaController@criarPlanilhaDistribuicaoSaldoDeposito');
    Route::put('marca/{id}/planilha/pedido', '\Mg\Marca\MarcaController@criarPlanilhaPedido');

    // Dominio
    Route::get('dominio/empresas', '\Mg\Dominio\DominioController@empresas');
    Route::post('dominio/estoque', '\Mg\Dominio\DominioController@estoque');
    Route::post('dominio/produto', '\Mg\Dominio\DominioController@produto');
    Route::post('dominio/pessoa', '\Mg\Dominio\DominioController@pessoa');
    Route::post('dominio/entrada', '\Mg\Dominio\DominioController@entrada');
    Route::post('dominio/nfe-saida', '\Mg\Dominio\DominioController@nfeSaida');
    Route::post('dominio/nfe-entrada', '\Mg\Dominio\DominioController@nfeEntrada');
    Route::post('dominio/acumulador', '\Mg\Dominio\DominioController@salvarAcumulador');
    Route::delete('dominio/acumulador/{coddominioacumulador}', '\Mg\Dominio\DominioController@excluirAcumulador');

    // Pix (com auth)
    Route::get('pix/portadores', '\Mg\Pix\PixController@portadores');
    Route::post('pix/consultar', '\Mg\Pix\PixController@consultarPixTodos');
    Route::post('pix/{codportador}/consultar', '\Mg\Pix\PixController@consultarPix');
    Route::get('pix/', '\Mg\Pix\PixController@index');
    Route::get('pix/pendentes', '\Mg\Pix\PixController@pendentes');
    Route::get('pix/descobre-nome', '\Mg\Pix\PixController@descobreNome');
    // PIX usado ou sem uso (TASK-219)
    Route::get('pix/{codpix}', '\Mg\Pix\PixController@pix')->whereNumber('codpix');
    Route::post('pix/{codpix}/utilizacao', '\Mg\Pix\PixController@marcar')->whereNumber('codpix');
    Route::delete('pix/{codpix}/utilizacao', '\Mg\Pix\PixController@desmarcar')->whereNumber('codpix');

    // TituloBoleto + Titulo CRUD + Pagamento + Agrupamento
    Route::get('titulo/boleto/abertos/resumo', '\Mg\Titulo\TituloBoletoController@abertosResumo');
    Route::get('titulo/boleto/abertos', '\Mg\Titulo\TituloBoletoController@abertosLista');
    Route::get('titulo/boleto/liquidados/navegacao', '\Mg\Titulo\TituloBoletoController@liquidadosNavegacao');
    Route::get('titulo/boleto/baixados', '\Mg\Titulo\TituloBoletoController@baixadosLista');
    Route::get('titulo/abertos-para-fechamento', '\Mg\Titulo\TituloController@abertosParaFechamento');
    Route::get('titulo/listagem/relatorio', '\Mg\Titulo\TituloController@relatorioListagem');
    Route::get('titulo', '\Mg\Titulo\TituloController@index');
    Route::post('titulo', '\Mg\Titulo\TituloController@store');
    // vale colaborador e adiantamentos (M8 doc-3; o PDV usa v1/pdv/titulo)
    Route::post('titulo/adiantamento', '\Mg\Titulo\TituloAdiantamentoController@store');
    Route::get('titulo/{codtitulo}', '\Mg\Titulo\TituloController@show')->where('codtitulo', '[0-9]+');
    // o vale de credito do titulo (Vale Compras / Contra Vale, TASK-216); assinada para a termica
    Route::get('titulo/{codtitulo}/vale', '\Mg\Titulo\TituloController@vale')->where('codtitulo', '[0-9]+')
        ->name('titulo.vale')->withoutMiddleware('auth:api')->middleware('auth_or_signed');
    Route::put('titulo/{codtitulo}', '\Mg\Titulo\TituloController@update')->where('codtitulo', '[0-9]+');
    Route::post('titulo/{codtitulo}/estornar', '\Mg\Titulo\TituloController@estornar')->where('codtitulo', '[0-9]+');

    // Pagamentos: listagem unica e baixa de titulos (M6/M6.1 doc-3; era liquidacao-titulo)
    Route::get('pagamento', '\Mg\Pagamento\PagamentoController@index');
    Route::get('pagamento/relatorio', '\Mg\Pagamento\PagamentoController@relatorio');
    Route::get('pagamento/contabilidade', '\Mg\Pagamento\PagamentoController@contabilidade');
    Route::get('pagamento/divergencia', '\Mg\Pagamento\PagamentoController@divergencias');
    Route::get('pagamento/{id}', '\Mg\Pagamento\PagamentoController@show')->where('id', '[0-9]+');
    Route::post('pagamento', '\Mg\Pagamento\PagamentoController@store');
    Route::put('pagamento/{id}', '\Mg\Pagamento\PagamentoController@update')->where('id', '[0-9]+');
    Route::post('pagamento/{id}/cancelar', '\Mg\Pagamento\PagamentoController@cancelar')->where('id', '[0-9]+');
    Route::put('pagamento/{id}/referente', '\Mg\Pagamento\PagamentoController@referente')->where('id', '[0-9]+');
    Route::get('pagamento/{id}/recibo', '\Mg\Pagamento\PagamentoController@recibo')->where('id', '[0-9]+');
    // cobranca integrada sem PDV (contas, M6.1 doc-3)
    Route::post('cobranca/pix', '\Mg\Pagamento\CobrancaController@pix');
    Route::post('cobranca/pagar-me', '\Mg\Pagamento\CobrancaController@pagarMe');
    Route::post('cobranca/saurus', '\Mg\Pagamento\CobrancaController@saurus');
    Route::get('cobranca/maquineta/{codfilial}', '\Mg\Pagamento\CobrancaController@maquinetas')->whereNumber('codfilial');

    Route::get('titulo-agrupamento', '\Mg\Titulo\TituloAgrupamentoController@index');
    Route::get('titulo-agrupamento/pendentes', '\Mg\Titulo\TituloAgrupamentoController@pendentes');
    Route::get('titulo-agrupamento/relatorio', '\Mg\Titulo\TituloAgrupamentoController@relatorio');
    Route::get('titulo-agrupamento/relatorio-pendentes', '\Mg\Titulo\TituloAgrupamentoController@relatorioPendentes');
    Route::get('titulo-agrupamento/{id}', '\Mg\Titulo\TituloAgrupamentoController@show')->where('id', '[0-9]+');
    Route::get('titulo-agrupamento/{id}/relatorio', '\Mg\Titulo\TituloAgrupamentoController@relatorioDetalhe')->where('id', '[0-9]+');
    Route::post('titulo-agrupamento', '\Mg\Titulo\TituloAgrupamentoController@store');
    Route::put('titulo-agrupamento/{id}', '\Mg\Titulo\TituloAgrupamentoController@update')->where('id', '[0-9]+');
    Route::post('titulo-agrupamento/{id}/estornar', '\Mg\Titulo\TituloAgrupamentoController@estornar')->where('id', '[0-9]+');
    Route::post('titulo-agrupamento/{id}/gerar-nota-fiscal', '\Mg\Titulo\TituloAgrupamentoController@gerarNotaFiscal')->where('id', '[0-9]+');

    // BoletoBb
    Route::post('titulo/{codtitulo}/boleto-bb', '\Mg\Titulo\BoletoBb\BoletoBbController@registrar');
    Route::get('titulo/{codtitulo}/boleto-bb/{codtituloboleto}', '\Mg\Titulo\BoletoBb\BoletoBbController@show');
    Route::post('titulo/{codtitulo}/boleto-bb/{codtituloboleto}/consultar', '\Mg\Titulo\BoletoBb\BoletoBbController@consultar');
    Route::post('titulo/{codtitulo}/boleto-bb/{codtituloboleto}/baixar', '\Mg\Titulo\BoletoBb\BoletoBbController@baixar');

    // Portador
    Route::get('portador', '\Mg\Portador\PortadorController@index');
    Route::get('portador/intervalo-saldos', '\Mg\Portador\PortadorController@getIntervaloSaldos');
    // painel e tela do portador e do periodo (doc-4)
    Route::get('portador/painel', '\Mg\Portador\PortadorController@painel');
    Route::get('portador/{codportador}/periodo/{codportadorperiodo?}', '\Mg\Portador\PortadorPeriodoController@tela')->whereNumber(['codportador', 'codportadorperiodo']);
    Route::post('portador', '\Mg\Portador\PortadorController@store');
    Route::put('portador/{codportador}', '\Mg\Portador\PortadorController@update');
    Route::delete('portador/{codportador}', '\Mg\Portador\PortadorController@destroy');
    Route::post('portador/{codportador}/inativo', '\Mg\Portador\PortadorController@inativar');
    Route::delete('portador/{codportador}/inativo', '\Mg\Portador\PortadorController@ativar');
    // usuarios do portador e o papel de cada um (doc-4, redefinicao do dinheiro)
    Route::get('portador/{codportador}/usuario', '\Mg\Portador\PortadorUsuarioController@index')->whereNumber('codportador');
    Route::put('portador/{codportador}/usuario', '\Mg\Portador\PortadorUsuarioController@update')->whereNumber('codportador');
    // periodo do portador (doc-4): especie abre, conta, fecha (tolerancia ou
    // pendente), reabre, datas, divide, unifica; banco fecha com corte
    Route::post('portador/{codportador}/periodo/abrir', '\Mg\Portador\PortadorPeriodoController@abrir')->whereNumber('codportador');
    Route::post('portador-periodo/{id}/fechar', '\Mg\Portador\PortadorPeriodoController@fechar')->whereNumber('id');
    Route::post('portador-periodo/{id}/reabrir', '\Mg\Portador\PortadorPeriodoController@reabrir')->whereNumber('id');
    Route::post('portador-periodo/{id}/contagem', '\Mg\Portador\PortadorPeriodoController@contar')->whereNumber('id');
    Route::post('portador-periodo/{id}/datas', '\Mg\Portador\PortadorPeriodoController@datas')->whereNumber('id');
    Route::post('portador-periodo/{id}/dividir', '\Mg\Portador\PortadorPeriodoController@dividir')->whereNumber('id');
    Route::post('portador-periodo/{id}/unificar', '\Mg\Portador\PortadorPeriodoController@unificar')->whereNumber('id');
    Route::get('portador-periodo/{id}/bordero', '\Mg\Portador\PortadorPeriodoController@bordero')->whereNumber('id');
    Route::post('portador-periodo/{id}/bordero/{impressora}', '\Mg\Portador\PortadorPeriodoController@imprimirBordero')->whereNumber('id');
    // taxa, tarifa e rendimento do banco (pagamento sem pessoa)
    Route::post('portador-periodo/lancamento', '\Mg\Portador\PortadorPeriodoController@lancamento');
    Route::post('portador-periodo/lancamento/{codpagamento}/cancelar', '\Mg\Portador\PortadorPeriodoController@cancelarLancamento')->whereNumber('codpagamento');
    // ajuste e transferencia: movimento do portador, nao pagamento
    Route::post('portador-periodo/{id}/ajuste', '\Mg\Portador\PortadorLancamentoController@ajuste')->whereNumber('id');
    Route::post('portador-periodo/{id}/item', '\Mg\Portador\PortadorLancamentoController@item')->whereNumber('id');
    Route::post('portador-periodo/{id}/maquineta', '\Mg\Portador\PortadorLancamentoController@maquineta')->whereNumber('id');
    Route::post('portador-movimento/{id}/foto', '\Mg\Portador\PortadorLancamentoController@foto')->whereNumber('id');
    Route::get('portador-movimento/{id}/foto/{arquivo}', '\Mg\Portador\PortadorLancamentoController@mostrarFoto')->whereNumber('id');
    Route::delete('portador-movimento/{id}/foto/{arquivo}', '\Mg\Portador\PortadorLancamentoController@excluirFoto')->whereNumber('id');
    Route::post('portador-movimento/transferencia', '\Mg\Portador\PortadorLancamentoController@transferir');
    Route::post('portador-movimento/{id}/confirmar', '\Mg\Portador\PortadorLancamentoController@confirmar')->whereNumber('id');
    Route::post('portador-movimento/{id}/cancelar', '\Mg\Portador\PortadorLancamentoController@cancelar')->whereNumber('id');
    // editar a linha do extrato: o comentario (TASK-248) e a data (TASK-204)
    Route::put('portador-movimento/{id}', '\Mg\Portador\PortadorLancamentoController@editar')->whereNumber('id');
    // itens do caixa (doc-4, "Itens do caixa")
    Route::get('caixa-item', '\Mg\Caixa\CaixaItemController@index');
    Route::get('caixa-item/{id}', '\Mg\Caixa\CaixaItemController@show')->whereNumber('id');
    Route::get('caixa-item/{id}/saldo', '\Mg\Caixa\CaixaItemController@saldos')->whereNumber('id');
    Route::get('caixa-item/{id}/descricao', '\Mg\Caixa\CaixaItemController@descricoes')->whereNumber('id');
    Route::get('caixa-item/{id}/tipo', '\Mg\Caixa\CaixaItemController@tipos')->whereNumber('id');
    Route::put('caixa-item/{id}/tipo', '\Mg\Caixa\CaixaItemController@renomearTipo')->whereNumber('id');
    Route::get('caixa-item/{id}/saldo/{codportador}', '\Mg\Caixa\CaixaItemController@fechamentos')->whereNumber(['id', 'codportador']);
    Route::post('caixa-item', '\Mg\Caixa\CaixaItemController@store');
    Route::put('caixa-item/{id}', '\Mg\Caixa\CaixaItemController@update')->whereNumber('id');
    Route::delete('caixa-item/{id}', '\Mg\Caixa\CaixaItemController@destroy')->whereNumber('id');
    Route::post('caixa-item/{id}/inativo', '\Mg\Caixa\CaixaItemController@inativar')->whereNumber('id');
    Route::delete('caixa-item/{id}/inativo', '\Mg\Caixa\CaixaItemController@ativar')->whereNumber('id');
    Route::post('caixa-item/saldo/recalcular', '\Mg\Caixa\CaixaItemController@recalcularSaldos');
    Route::post('caixa-item/{id}/saldo/recalcular', '\Mg\Caixa\CaixaItemController@recalcularSaldo')->whereNumber('id');
    Route::get('caixa-item/{id}/conta', '\Mg\Caixa\CaixaItemController@conta')->whereNumber('id');
    Route::post('caixa-item/{id}/conta/titulo', '\Mg\Caixa\CaixaItemController@gerarTitulo')->whereNumber('id');
    Route::post('caixa-item/{id}/conta/ajuste', '\Mg\Caixa\CaixaItemController@ajustarConta')->whereNumber('id');
    Route::post('caixa-item-acerto/{id}/cancelar', '\Mg\Caixa\CaixaItemController@cancelarAcerto')->whereNumber('id');
    Route::put('caixa-item-acerto/{id}', '\Mg\Caixa\CaixaItemController@editarAcerto')->whereNumber('id');
    Route::post('caixa-item/{id}/conta/corte', '\Mg\Caixa\CaixaItemController@dividirConta')->whereNumber('id');
    Route::delete('caixa-item-corte/{id}', '\Mg\Caixa\CaixaItemController@juntarConta')->whereNumber('id');
    Route::get('portador/{codportador}', '\Mg\Portador\PortadorController@show');
    Route::get('portador/{codportador}/info', '\Mg\Portador\PortadorController@info');
    Route::get('portador/{codportador}/extratos', '\Mg\Portador\PortadorController@listaExtratos');
    Route::get('portador/{codportador}/saldos-portador', '\Mg\Portador\PortadorController@listaSaldosPortador');
    Route::get('portador/{codportador}/consulta-extrato', '\Mg\Portador\PortadorController@consultaExtrato');
    Route::post('portador/importar-ofx', '\Mg\Portador\PortadorController@importarOfx');
    // conciliacao bancaria (TASK-301)
    Route::get('portador/{codportador}/conciliacao', '\Mg\Portador\ConciliacaoController@index')->whereNumber('codportador');
    Route::post('portador/{codportador}/conciliacao', '\Mg\Portador\ConciliacaoController@casar')->whereNumber('codportador');
    Route::post('portador/{codportador}/conciliacao/automatico', '\Mg\Portador\ConciliacaoController@automatico')->whereNumber('codportador');
    Route::post('portador/{codportador}/conciliacao/diferenca', '\Mg\Portador\ConciliacaoController@diferenca')->whereNumber('codportador');
    Route::post('portador/{codportador}/conciliacao/ignorar', '\Mg\Portador\ConciliacaoController@ignorar')->whereNumber('codportador');
    Route::put('portador/{codportador}/saldo-bancario', '\Mg\Portador\ConciliacaoController@saldo')->whereNumber('codportador');
    Route::delete('conciliacao/{codconciliacao}', '\Mg\Portador\ConciliacaoController@desfazer')->whereNumber('codconciliacao');

    // Impressora (TASK-255): cadastro no PDV; o nome e' a fila do CUPS / evento do Ably
    Route::get('impressora', '\Mg\Impressora\ImpressoraController@index');
    Route::post('impressora', '\Mg\Impressora\ImpressoraController@store');
    Route::get('impressora/{codimpressora}', '\Mg\Impressora\ImpressoraController@show')->whereNumber('codimpressora');
    Route::put('impressora/{codimpressora}', '\Mg\Impressora\ImpressoraController@update')->whereNumber('codimpressora');
    Route::post('impressora/{codimpressora}/inativo', '\Mg\Impressora\ImpressoraController@inativar')->whereNumber('codimpressora');
    Route::delete('impressora/{codimpressora}/inativo', '\Mg\Impressora\ImpressoraController@ativar')->whereNumber('codimpressora');

    // Maquineta (M3 doc-3: cadastro unico de terminais de cartao)
    Route::get('maquineta', '\Mg\Maquineta\MaquinetaController@index');
    Route::get('maquineta/adquirente', '\Mg\Maquineta\MaquinetaController@adquirentes');
    Route::post('maquineta', '\Mg\Maquineta\MaquinetaController@store');
    Route::post('maquineta/saurus/qrcode', '\Mg\Maquineta\MaquinetaController@saurusQrCode');
    Route::post('maquineta/saurus/confirmar', '\Mg\Maquineta\MaquinetaController@saurusConfirmar');
    Route::get('maquineta/{codmaquineta}', '\Mg\Maquineta\MaquinetaController@show')->whereNumber('codmaquineta');
    Route::put('maquineta/{codmaquineta}', '\Mg\Maquineta\MaquinetaController@update')->whereNumber('codmaquineta');
    Route::delete('maquineta/{codmaquineta}', '\Mg\Maquineta\MaquinetaController@destroy')->whereNumber('codmaquineta');
    Route::post('maquineta/{codmaquineta}/inativo', '\Mg\Maquineta\MaquinetaController@inativar')->whereNumber('codmaquineta');
    Route::delete('maquineta/{codmaquineta}/inativo', '\Mg\Maquineta\MaquinetaController@ativar')->whereNumber('codmaquineta');
    Route::post('maquineta/{codmaquineta}/juntar', '\Mg\Maquineta\MaquinetaController@juntar')->whereNumber('codmaquineta');

    // Maquineta e seus periodos (TASK-188 M9.8): conferencia do cartao com o bordero
    Route::get('maquineta/{codmaquineta}/periodo/{codmaquinetalote?}', '\Mg\Maquineta\MaquinetaPeriodoController@tela')->whereNumber(['codmaquineta', 'codmaquinetalote']);
    Route::post('maquineta-lote/{id}/conferir', '\Mg\Maquineta\MaquinetaPeriodoController@conferir')->whereNumber('id');
    Route::post('maquineta-lote/{id}/reabrir', '\Mg\Maquineta\MaquinetaPeriodoController@reabrir')->whereNumber('id');
    Route::post('maquineta-lote/{id}/datas', '\Mg\Maquineta\MaquinetaPeriodoController@datas')->whereNumber('id');
    Route::post('maquineta-lote/{id}/dividir', '\Mg\Maquineta\MaquinetaPeriodoController@dividir')->whereNumber('id');
    Route::post('maquineta-lote/{id}/unificar', '\Mg\Maquineta\MaquinetaPeriodoController@unificar')->whereNumber('id');
    Route::post('maquineta-lote/{id}/foto', '\Mg\Maquineta\MaquinetaPeriodoController@foto')->whereNumber('id');
    Route::get('maquineta-lote/{id}/foto/{arquivo}', '\Mg\Maquineta\MaquinetaPeriodoController@mostrarFoto')->whereNumber('id');
    Route::delete('maquineta-lote/{id}/foto/{arquivo}', '\Mg\Maquineta\MaquinetaPeriodoController@excluirFoto')->whereNumber('id');
    Route::post('maquineta-lote/{id}/pagamento/{codpagamento}/data', '\Mg\Maquineta\MaquinetaPeriodoController@data')->whereNumber(['id', 'codpagamento']);

    // Conferencias do que o caixa movimentou (M9 doc-3): venda com diferenca e cheque/vale
    Route::get('conferencia/venda/{id}', '\Mg\Conferencia\ConferenciaController@showVenda')->whereNumber('id');
    Route::post('conferencia/venda/{id}/pagamento', '\Mg\Conferencia\ConferenciaController@incluirPagamento')->whereNumber('id');
    Route::post('conferencia/pagamento/{id}/correcao', '\Mg\Conferencia\ConferenciaController@corrigirPagamento')->whereNumber('id');
    Route::post('conferencia/pagamento/{id}/indevido', '\Mg\Conferencia\ConferenciaController@indevido')->whereNumber('id');
    Route::post('conferencia/pagamento/{id}/conferir', '\Mg\Conferencia\ConferenciaController@conferirPagamento')->whereNumber('id');
    Route::delete('conferencia/pagamento/{id}/conferir', '\Mg\Conferencia\ConferenciaController@reabrirPagamento')->whereNumber('id');

    // Livro de ocorrencias (TASK-205): tela Ocorrencias do contas
    Route::get('ocorrencia', '\Mg\Ocorrencia\OcorrenciaController@index');
    Route::get('ocorrencia/{id}', '\Mg\Ocorrencia\OcorrenciaController@show')->whereNumber('id');
    Route::post('ocorrencia/{id}/conferir', '\Mg\Ocorrencia\OcorrenciaController@conferir')->whereNumber('id');
    Route::delete('ocorrencia/{id}/conferir', '\Mg\Ocorrencia\OcorrenciaController@reabrir')->whereNumber('id');

    // Historico de um registro, auditoria e ocorrencias (TASK-209): MgHistorico
    Route::get('auditoria/{tabela}/{codigo}', '\Mg\Auditoria\AuditoriaController@historico')
        ->where('tabela', 'tbl[a-z]+')
        ->whereNumber('codigo');

    // Painel da filial (TASK-203): tudo pendente na filial, leva 'a tela que resolve
    Route::get('painel', '\Mg\Painel\PainelController@index');
    Route::get('filial/{codfilial}/painel', '\Mg\Painel\PainelController@show')->whereNumber('codfilial');

    // Mercos
    Route::post('pdv/mercos/pedido/importar/{alterado_apos?}', '\Mg\Pdv\PdvMercosController@importarPedido')
        ->middleware('pdv');
    Route::get('pdv/mercos/pedido/', '\Mg\Pdv\PdvMercosController@listagemPedido')->middleware('pdv');
    Route::post('pdv/negocio/{codnegocio}/mercos/{codpedido}/reimportar', '\Mg\Pdv\PdvMercosController@reimportar')
        ->middleware('pdv');
    Route::post('pdv/negocio/{codnegocio}/mercos/{codpedido}/faturamento', '\Mg\Pdv\PdvMercosController@exportarFaturamento');

    // Escala de folgas 5x2, ciente e diarias (doc-10)
    Route::prefix('escala')->group(function () {
        $c = '\\Mg\\Escala\\EscalaController';
        // o mês da escala é o período do RH (TASK-316)
        Route::get('periodo/{codperiodo}', "{$c}@mes")->whereNumber('codperiodo');
        Route::post('periodo/{codperiodo}/unidade/{codunidadenegocio}/montar', "{$c}@montarMes")
            ->whereNumber(['codperiodo', 'codunidadenegocio']);
        Route::post('periodo/{codperiodo}/unidade/{codunidadenegocio}/publicar', "{$c}@publicarMes")
            ->whereNumber(['codperiodo', 'codunidadenegocio']);
        Route::delete('periodo/{codperiodo}/unidade/{codunidadenegocio}/rascunho', "{$c}@excluirMes")
            ->whereNumber(['codperiodo', 'codunidadenegocio']);
        Route::get('semana/{inicio}', "{$c}@semana")->where('inicio', '\\d{4}-\\d{2}-\\d{2}');
        Route::post('semana/montar', "{$c}@montarSemana");
        Route::post('semana/{codescalasemana}/publicar', "{$c}@publicarSemana")->whereNumber('codescalasemana');
        Route::delete('semana/{codescalasemana}', "{$c}@excluirSemana")->whereNumber('codescalasemana');
        Route::get('dia/{data}', "{$c}@dia")->where('data', '\\d{4}-\\d{2}-\\d{2}');

        Route::get('colaborador/{codcolaborador}/dia/{data}', "{$c}@detalheDia")->whereNumber('codcolaborador');
        Route::put('dia', "{$c}@salvarDia");
        Route::post('dia/troca', "{$c}@trocar");

        Route::get('grupo', "{$c}@grupos");
        Route::post('grupo', "{$c}@criarGrupo");
        Route::get('grupo/{codescalagrupo}', "{$c}@grupo")->whereNumber('codescalagrupo');
        Route::put('grupo/{codescalagrupo}', "{$c}@alterarGrupo")->whereNumber('codescalagrupo');
        Route::post('grupo/{codescalagrupo}/inativo', "{$c}@inativarGrupo")->whereNumber('codescalagrupo');
        Route::get('colaborador/{codcolaborador}/rodizio', "{$c}@rodizio")->whereNumber('codcolaborador');

        Route::get('ciente/pendentes', "{$c}@cientesPendentes");
        Route::get('ciente/{codescalaciente}', "{$c}@ciente")->whereNumber('codescalaciente');
        Route::post('ciente/assinatura', "{$c}@assinar");
        Route::get('colaborador/{codcolaborador}/ciente/pendente', "{$c}@cientesDoColaborador")->whereNumber('codcolaborador');
        Route::get('meu-painel', "{$c}@meuPainel");

        Route::post('abertura', "{$c}@abrir");
        Route::delete('abertura/{codunidadenegocio}/{data}', "{$c}@fechar")->whereNumber('codunidadenegocio');

        Route::get('horario', "{$c}@horarios");
        Route::put('unidade/{codunidadenegocio}/horario', "{$c}@salvarHorarioLoja")->whereNumber('codunidadenegocio');
        Route::get('colaborador/{codcolaborador}/horario', "{$c}@horario")->whereNumber('codcolaborador');
        Route::put('colaborador/{codcolaborador}/horario', "{$c}@salvarHorario")->whereNumber('codcolaborador');
        Route::get('colaborador/{codcolaborador}/horario/colegas', "{$c}@colegasHorario")->whereNumber('codcolaborador');
        Route::post('colaborador/{codcolaborador}/horario/copia', "{$c}@copiarHorario")->whereNumber('codcolaborador');
        Route::get('colaborador/{codcolaborador}/afastamento', "{$c}@afastamentos")->whereNumber('codcolaborador');
        Route::post('afastamento', "{$c}@criarAfastamento");
        Route::put('afastamento/{codafastamento}', "{$c}@alterarAfastamento")->whereNumber('codafastamento');
        Route::delete('afastamento/{codafastamento}', "{$c}@excluirAfastamento")->whereNumber('codafastamento');

        Route::post('diaria', "{$c}@criarDiaria");
        Route::put('diaria/{coddiaria}', "{$c}@alterarDiaria")->whereNumber('coddiaria');
        Route::delete('diaria/{coddiaria}', "{$c}@excluirDiaria")->whereNumber('coddiaria');
        Route::post('diaria/{coddiaria}/execucao', "{$c}@executarDiaria")->whereNumber('coddiaria');
        Route::delete('diaria/{coddiaria}/execucao', "{$c}@desfazerDiaria")->whereNumber('coddiaria');
        Route::get('diaria/{coddiaria}/recibo', "{$c}@reciboDiaria")->whereNumber('coddiaria');
    });

    // Ponto pelo aparelho da loja, o REP-P (TASK-313). A tela do aparelho e' so' do
    // dispositivo (X-Pdv), sem ninguem logado: o tablet fica aberto na loja.
    Route::prefix('ponto')->group(function () {
        $c = '\\Mg\\Ponto\\PontoAparelhoController';
        Route::withoutMiddleware('auth:api')->middleware('pdv')->group(function () use ($c) {
            Route::get('aparelho', "{$c}@aparelho");
            Route::post('aparelho/reconhecimento', "{$c}@reconhecer");
            Route::post('aparelho/batida', "{$c}@bater");
            Route::post('aparelho/batida-senha', "{$c}@baterComSenha")->middleware('throttle:10,1');
        });
        Route::get('meu/comprovante', "{$c}@meusComprovantes");
        Route::get('comprovante/{codbatida}', "{$c}@comprovante")->whereNumber('codbatida');
        Route::get('ocorrencia', "{$c}@ocorrencias");
        Route::get('ocorrencia/{id}', "{$c}@ocorrencia")->whereNumber('id');
        Route::post('ocorrencia/{id}/conferencia', "{$c}@conferir")->whereNumber('id');
        Route::delete('ocorrencia/{id}/conferencia', "{$c}@reabrir")->whereNumber('id');
        Route::get('afd/{codfilial}', "{$c}@afd")->whereNumber('codfilial');
    });

    // Relogios de ponto e batidas importadas (TASK-307)
    Route::prefix('relogio-ponto')->group(function () {
        $c = '\\Mg\\Ponto\\RelogioPontoController';
        Route::get('dia/{data}', "{$c}@dia")->where('data', '\\d{4}-\\d{2}-\\d{2}');
        // as batidas sem colaborador que casam depois de o RH corrigir o cadastro (TASK-357)
        Route::post('religacao', "{$c}@religar");
        // o cadastro dos colaboradores nos relógios da rede, no lugar do Secullum (TASK-358)
        Route::get('sincronizacao', "{$c}@sincronizacao");
        Route::post('cadastro/{codcolaborador}', "{$c}@gravarCadastro")->whereNumber('codcolaborador');
        Route::post('{codrelogioponto}/colaborador/{codcolaborador}', "{$c}@incluirColaborador")
            ->whereNumber('codrelogioponto')->whereNumber('codcolaborador');
        Route::post('{codrelogioponto}/colaborador/{codcolaborador}/troca', "{$c}@trocarPis")
            ->whereNumber('codrelogioponto')->whereNumber('codcolaborador');
        Route::post('/', "{$c}@criar");
        Route::put('{codrelogioponto}', "{$c}@alterar")->whereNumber('codrelogioponto');
        Route::post('{codrelogioponto}/importacao', "{$c}@importar")->whereNumber('codrelogioponto');
        // o arquivo AFD do Secullum (TASK-86)
        Route::post('{codrelogioponto}/arquivo', "{$c}@importarArquivo")->whereNumber('codrelogioponto');
        Route::post('{codrelogioponto}/inativo', "{$c}@inativar")->whereNumber('codrelogioponto');
        Route::delete('{codrelogioponto}/inativo', "{$c}@ativar")->whereNumber('codrelogioponto');
    });

    // Ponto: apuracao, ajustes, fechamento do periodo do RH, relatorio, espelho e AEJ (TASK-312, TASK-316)
    Route::prefix('ponto')->group(function () {
        $c = '\\Mg\\Ponto\\PontoController';
        Route::get('periodo', "{$c}@periodos");
        Route::get('periodo/atual', "{$c}@periodoAtual");
        Route::get('periodo/{codperiodo}', "{$c}@periodo")->whereNumber('codperiodo');
        Route::post('periodo/{codperiodo}/fechado', "{$c}@fechar")->whereNumber('codperiodo');
        Route::delete('periodo/{codperiodo}/fechado', "{$c}@reabrir")->whereNumber('codperiodo');
        Route::get('periodo/{codperiodo}/relatorio', "{$c}@relatorioFiliais")->whereNumber('codperiodo');
        Route::get('periodo/{codperiodo}/relatorio/{codfilial}', "{$c}@relatorioContador")
            ->whereNumber(['codperiodo', 'codfilial']);
        Route::get('periodo/{codperiodo}/aej/{codfilial}', "{$c}@aej")->whereNumber(['codperiodo', 'codfilial']);
        Route::get('periodo/{codperiodo}/unidade/{codunidadenegocio}/espelho', "{$c}@espelhos")
            ->whereNumber(['codperiodo', 'codunidadenegocio']);
        Route::get('periodo/{codperiodo}/colaborador/{codcolaborador}', "{$c}@colaborador")
            ->whereNumber(['codperiodo', 'codcolaborador']);
        Route::get('periodo/{codperiodo}/colaborador/{codcolaborador}/espelho', "{$c}@espelho")
            ->whereNumber(['codperiodo', 'codcolaborador']);
        Route::get('colaborador/{codcolaborador}/rescisao', "{$c}@relatorioRescisao")->whereNumber('codcolaborador');
        Route::get('meu', "{$c}@meu");

        // o ciente do espelho, com a assinatura
        Route::get('ciente/{codpontociente}', "{$c}@ciente")->whereNumber('codpontociente');
        Route::post('ciente/{codpontociente}/assinatura', "{$c}@assinarCiente")->whereNumber('codpontociente');

        Route::post('batida', "{$c}@incluirBatida");
        Route::delete('batida/{codbatida}', "{$c}@excluirBatida")->whereNumber('codbatida');
        Route::put('batida/{codbatida}', "{$c}@alterarBatida")->whereNumber('codbatida');
        Route::put('batida/{codbatida}/tratamento', "{$c}@tratarBatida")->whereNumber('codbatida');
        Route::put('batida/{codbatida}/dia', "{$c}@mudarDiaBatida")->whereNumber('codbatida');

        // decisões do dia: Paga ou Folga, folga a mais, diária de CLT e DSR
        Route::put('dia/{codpontodia}/compensacao', "{$c}@compensacao")->whereNumber('codpontodia');
        Route::put('dia/{codpontodia}/compensada', "{$c}@compensada")->whereNumber('codpontodia');
        Route::put('diaria/{coddiaria}/ponto', "{$c}@diaria")->whereNumber('coddiaria');
        Route::put('dsr', "{$c}@dsr");
        Route::delete('dsr/{codcolaborador}/{semana}', "{$c}@desfazerDsr")
            ->whereNumber('codcolaborador')->where('semana', '\\d{4}-\\d{2}-\\d{2}');

        // a correção das contas do dia pelo RH: a carga e os totalizadores (TASK-336, TASK-339)
        Route::put('correcao', "{$c}@correcao");
        Route::delete('correcao/{codcolaborador}/{data}', "{$c}@desfazerCorrecao")
            ->whereNumber('codcolaborador')->where('data', '\\d{4}-\\d{2}-\\d{2}');

        // banco de horas: saldo inicial, ajuste e fechamento por colaborador (TASK-316)
        Route::get('colaborador/{codcolaborador}/banco', "{$c}@banco")->whereNumber('codcolaborador');
        Route::post('banco', "{$c}@lancarBanco");
        Route::delete('banco/{codbancohoras}', "{$c}@excluirBanco")->whereNumber('codbancohoras');
        Route::post('banco/fechamento', "{$c}@fecharBanco");
        Route::delete('banco/fechamento/{codbancohoras}', "{$c}@desfazerBanco")->whereNumber('codbancohoras');

        // convenção coletiva com vigência (TASK-316)
        Route::get('convencao', "{$c}@convencoes");
        Route::post('convencao', "{$c}@criarConvencao");
        Route::put('convencao/{codconvencao}', "{$c}@alterarConvencao")->whereNumber('codconvencao');
        Route::delete('convencao/{codconvencao}', "{$c}@excluirConvencao")->whereNumber('codconvencao');

        // atestados e abonos (com a foto do documento) e gestações
        Route::get('colaborador/{codcolaborador}/atestado', "{$c}@atestados")->whereNumber('codcolaborador');
        Route::post('atestado', "{$c}@criarAtestado");
        Route::post('atestado/{codatestado}', "{$c}@alterarAtestado")->whereNumber('codatestado');
        Route::delete('atestado/{codatestado}', "{$c}@excluirAtestado")->whereNumber('codatestado');
        Route::get('atestado/{codatestado}/arquivo', "{$c}@arquivoAtestado")->whereNumber('codatestado');
        Route::post('atestado/{codatestado}/arquivo', "{$c}@anexarAtestado")->whereNumber('codatestado');
        Route::get('colaborador/{codcolaborador}/gestacao', "{$c}@gestacoes")->whereNumber('codcolaborador');
        Route::post('gestacao', "{$c}@criarGestacao");
        Route::put('gestacao/{codgestacao}', "{$c}@alterarGestacao")->whereNumber('codgestacao');
        Route::delete('gestacao/{codgestacao}', "{$c}@excluirGestacao")->whereNumber('codgestacao');
    });

    // RH
    Route::prefix('rh')->group(function () {
        Route::get('meu-painel/periodos', '\Mg\Rh\MeuPainelController@periodos');
        Route::get('meu-painel/{codperiodo}', '\Mg\Rh\MeuPainelController@index');
        Route::get('meu-painel/{codperiodo}/colaborador/{codperiodocolaborador}', '\Mg\Rh\MeuPainelController@colaborador');

        Route::get('periodo', '\Mg\Rh\PeriodoController@index');
        Route::post('periodo', '\Mg\Rh\PeriodoController@store');
        Route::post('periodo/{codperiodo}/duplicar', '\Mg\Rh\PeriodoController@duplicar');
        Route::post('periodo/{codperiodo}/importar-estrutura', '\Mg\Rh\PeriodoController@importarEstrutura');
        Route::post('periodo/{codperiodo}/fechar', '\Mg\Rh\PeriodoController@fechar');
        Route::post('periodo/{codperiodo}/reabrir', '\Mg\Rh\PeriodoController@reabrir');
        Route::put('periodo/{codperiodo}', '\Mg\Rh\PeriodoController@update');
        Route::delete('periodo/{codperiodo}', '\Mg\Rh\PeriodoController@destroy');

        Route::get('periodo/{codperiodo}/colaborador/disponiveis', '\Mg\Rh\PeriodoColaboradorController@disponiveis');
        Route::get('periodo/{codperiodo}/colaborador', '\Mg\Rh\PeriodoColaboradorController@index');
        Route::post('periodo/{codperiodo}/colaborador', '\Mg\Rh\PeriodoColaboradorController@store');
        Route::delete('periodo/{codperiodo}/colaborador/{codperiodocolaborador}', '\Mg\Rh\PeriodoColaboradorController@destroy');
        Route::post('periodo/{codperiodo}/colaborador/{codperiodocolaborador}/encerrar', '\Mg\Rh\PeriodoColaboradorController@encerrar');
        Route::post('periodo/{codperiodo}/colaborador/{codperiodocolaborador}/estornar', '\Mg\Rh\PeriodoColaboradorController@estornar');
        Route::post('periodo/{codperiodo}/colaborador/{codperiodocolaborador}/recalcular', '\Mg\Rh\PeriodoColaboradorController@recalcular');
        Route::patch('periodo/{codperiodo}/colaborador/{codperiodocolaborador}/gestor', '\Mg\Rh\PeriodoColaboradorController@toggleGestor');
        Route::patch('periodo/{codperiodo}/colaborador/{codperiodocolaborador}/setor', '\Mg\Rh\PeriodoColaboradorController@atualizarSetor');
        Route::patch('periodo/{codperiodo}/colaborador/{codperiodocolaborador}/faltas', '\Mg\Rh\PeriodoColaboradorController@atualizarFaltas');

        // Catalogo de rubricas (tblrubrica)
        Route::get('rubrica', '\Mg\Rh\RubricaController@index');
        Route::post('rubrica', '\Mg\Rh\RubricaController@store');
        Route::put('rubrica/{codrubrica}', '\Mg\Rh\RubricaController@update');
        Route::post('rubrica/{codrubrica}/inativo', '\Mg\Rh\RubricaController@inativar');
        Route::delete('rubrica/{codrubrica}/inativo', '\Mg\Rh\RubricaController@ativar');
        Route::delete('rubrica/{codrubrica}', '\Mg\Rh\RubricaController@destroy');

        // Rubrica alocada ao colaborador
        Route::post('periodo-colaborador/{codperiodocolaborador}/colaborador-rubrica', '\Mg\Rh\ColaboradorRubricaController@store');
        Route::put('colaborador-rubrica/{codcolaboradorrubrica}', '\Mg\Rh\ColaboradorRubricaController@update');
        Route::delete('colaborador-rubrica/{codcolaboradorrubrica}', '\Mg\Rh\ColaboradorRubricaController@destroy');
        Route::patch('colaborador-rubrica/{codcolaboradorrubrica}/concedido', '\Mg\Rh\ColaboradorRubricaController@toggleConcedido');
        Route::post('periodo/{codperiodo}/rubrica-massa', '\Mg\Rh\ColaboradorRubricaController@aplicarMassa');

        Route::get('periodo/{codperiodo}/indicador', '\Mg\Rh\IndicadorController@index');
        Route::post('periodo/{codperiodo}/indicador', '\Mg\Rh\IndicadorController@store');
        Route::get('indicador/{codindicador}/lancamento', '\Mg\Rh\IndicadorController@lancamentos');
        Route::put('indicador/{codindicador}/meta', '\Mg\Rh\IndicadorController@atualizarMeta');
        Route::post('indicador/{codindicador}/lancamento', '\Mg\Rh\IndicadorController@lancamentoManual');
        Route::put('indicador-lancamento/{codindicadorlancamento}', '\Mg\Rh\IndicadorController@atualizarLancamento');
        Route::delete('indicador-lancamento/{codindicadorlancamento}', '\Mg\Rh\IndicadorController@excluirLancamento');
        Route::delete('indicador/{codindicador}', '\Mg\Rh\IndicadorController@destroy');

        Route::post('periodo/{codperiodo}/reprocessar', '\Mg\Rh\IndicadorController@reprocessar');
        Route::get('periodo/{codperiodo}/reprocessar', '\Mg\Rh\IndicadorController@progressoReprocessamento');
        Route::delete('periodo/{codperiodo}/reprocessar', '\Mg\Rh\IndicadorController@cancelarReprocessamento');

        Route::get('dashboard/{codperiodo}', '\Mg\Rh\DashboardController@index');
        Route::get('periodo/{codperiodo}/resumo', '\Mg\Rh\DashboardController@index');
        Route::get('periodo/{codperiodo}/unidade/{codunidade}', '\Mg\Rh\DashboardController@unidade');

        Route::prefix('periodo/{codperiodo}/acertos')->group(function () {
            Route::get('/', '\Mg\Rh\AcertoController@index');
            Route::get('/recibos', '\Mg\Rh\AcertoController@recibos');
            Route::get('/{codperiodocolaborador}/recibos', '\Mg\Rh\AcertoController@recibosColaborador');
            Route::get('/{codperiodocolaboradoracerto}/recibo', '\Mg\Rh\AcertoController@reciboAcerto');
            Route::get('/relatorio-folha', '\Mg\Rh\AcertoController@relatorioFolha');
            Route::get('/{codperiodocolaborador}/titulos', '\Mg\Rh\AcertoController@titulos');
            Route::post('/{codperiodocolaborador}/efetivar', '\Mg\Rh\AcertoController@efetivar');
            Route::post('/{codperiodocolaborador}/estornar', '\Mg\Rh\AcertoController@estornar');
            Route::post('/{codperiodocolaboradoracerto}/inativo', '\Mg\Rh\AcertoController@inativarAcerto');
            Route::delete('/{codperiodocolaboradoracerto}/inativo', '\Mg\Rh\AcertoController@reativarAcerto');
        });

        // Recarga do cartao-beneficio Bee — um lote por EMPRESA MAE (a empresa
        // vem da filial do vinculo: tblcolaborador.codfilial ->
        // tblfilial.codempresa), com o titulo de adiantamento lancado na filial
        // que concentra o maior valor do lote. Nao ha' DELETE em /inativo:
        // reativar nao faz sentido, porque o titulo ja' foi estornado.
        //
        // O POST atende os dois casos, de proposito: sem `itens` gera o lote do
        // mes (todos com saldo, pelo saldo cheio); com `itens`
        // ([{codperiodocolaborador, valor}]) gera o lote avulso. Duas rotas
        // seriam dois lugares pra esquecer o FOR UPDATE do service.
        Route::prefix('periodo/{codperiodo}/recarga')->group(function () {
            Route::get('/', '\Mg\Rh\BeeRecargaController@index');
            Route::get('/empresas', '\Mg\Rh\BeeRecargaController@empresas');
            Route::get('/previa', '\Mg\Rh\BeeRecargaController@previa');
            Route::post('/', '\Mg\Rh\BeeRecargaController@gerar');
            Route::get('/{codbeerecarga}/planilha', '\Mg\Rh\BeeRecargaController@planilha');
            Route::post('/{codbeerecarga}/confirmar', '\Mg\Rh\BeeRecargaController@confirmar');
            Route::delete('/{codbeerecarga}/confirmar', '\Mg\Rh\BeeRecargaController@desconfirmar');
            Route::post('/{codbeerecarga}/inativo', '\Mg\Rh\BeeRecargaController@inativar');
        });

        // Lote da folha de pagamento (TASK-291) — um lote por FILIAL, com o
        // liquido de cada colaborador e UM titulo a pagar anonimo, em nome da
        // filial. Altera ate' o titulo ter baixa; inativar estorna o titulo
        // (nao ha' DELETE em /inativo).
        Route::prefix('folha-pagamento')->group(function () {
            Route::get('/', '\Mg\Rh\FolhaPagamentoController@index');
            Route::get('/colaboradores', '\Mg\Rh\FolhaPagamentoController@colaboradores');
            Route::post('/importar-pdf', '\Mg\Rh\FolhaPagamentoController@importarPdf');
            Route::get('/colaborador/{codcolaborador}', '\Mg\Rh\FolhaPagamentoController@doColaborador');
            Route::post('/colaborador/{codcolaborador}/codigo', '\Mg\Rh\FolhaPagamentoController@corrigirCodigo');
            Route::post('/', '\Mg\Rh\FolhaPagamentoController@store');
            Route::get('/{codfolhapagamento}', '\Mg\Rh\FolhaPagamentoController@show')->where('codfolhapagamento', '[0-9]+');
            Route::put('/{codfolhapagamento}', '\Mg\Rh\FolhaPagamentoController@update')->where('codfolhapagamento', '[0-9]+');
            Route::get('/{codfolhapagamento}/arquivo-bb', '\Mg\Rh\FolhaPagamentoController@arquivoBb')->where('codfolhapagamento', '[0-9]+');
            Route::post('/{codfolhapagamento}/inativo', '\Mg\Rh\FolhaPagamentoController@inativar')->where('codfolhapagamento', '[0-9]+');
            // PDFs do escritório guardados no lote; "inativo" = lixeira
            Route::get('/{codfolhapagamento}/pdf', '\Mg\Rh\FolhaPagamentoController@pdfs')->where('codfolhapagamento', '[0-9]+');
            Route::post('/{codfolhapagamento}/pdf', '\Mg\Rh\FolhaPagamentoController@adicionarPdf')->where('codfolhapagamento', '[0-9]+');
            Route::get('/{codfolhapagamento}/pdf/{status}/{nome}', '\Mg\Rh\FolhaPagamentoController@abrirPdf')->where(['codfolhapagamento' => '[0-9]+', 'status' => 'ativos|inativos', 'nome' => '[A-Za-z0-9._-]+']);
            Route::post('/{codfolhapagamento}/pdf/{nome}/inativo', '\Mg\Rh\FolhaPagamentoController@inativarPdf')->where(['codfolhapagamento' => '[0-9]+', 'nome' => '[A-Za-z0-9._-]+']);
            Route::delete('/{codfolhapagamento}/pdf/{nome}/inativo', '\Mg\Rh\FolhaPagamentoController@ativarPdf')->where(['codfolhapagamento' => '[0-9]+', 'nome' => '[A-Za-z0-9._-]+']);
            Route::delete('/{codfolhapagamento}/pdf/{nome}', '\Mg\Rh\FolhaPagamentoController@excluirPdf')->where(['codfolhapagamento' => '[0-9]+', 'nome' => '[A-Za-z0-9._-]+']);
        });
    });

    // NfeTerceiro (com auth)
    Route::prefix('nfe-terceiro')->group(function () {
        Route::get('/', '\Mg\NfeTerceiro\NfeTerceiroController@index');
        Route::post('upload-xml', '\Mg\NfeTerceiro\NfeTerceiroController@uploadXml');
        Route::get('{codnfeterceiro}', '\Mg\NfeTerceiro\NfeTerceiroController@show');
        Route::put('{codnfeterceiro}', '\Mg\NfeTerceiro\NfeTerceiroController@update');
        Route::post('{codnfeterceiro}/revisao', '\Mg\NfeTerceiro\NfeTerceiroController@revisao');
        Route::post('{codnfeterceiro}/conferencia', '\Mg\NfeTerceiro\NfeTerceiroController@conferencia');
        Route::get('{codnfeterceiro}/icmsst', '\Mg\NfeTerceiro\NfeTerceiroController@icmsst');
        Route::post('{codnfeterceiro}/gerar-guia-st', '\Mg\NfeTerceiro\NfeTerceiroController@gerarGuiaSt');
        Route::get('{codnfeterceiro}/validar-importacao', '\Mg\NfeTerceiro\NfeTerceiroController@validarImportacao');
        Route::post('{codnfeterceiro}/importar', '\Mg\NfeTerceiro\NfeTerceiroController@importar');
        Route::post('{codnfeterceiro}/buscar-item', '\Mg\NfeTerceiro\NfeTerceiroController@buscarItem');
        Route::put('{codnfeterceiro}/item/{codnfeterceiroitem}', '\Mg\NfeTerceiro\NfeTerceiroController@updateItem');
        Route::post('{codnfeterceiro}/item/{codnfeterceiroitem}/conferencia', '\Mg\NfeTerceiro\NfeTerceiroController@conferenciaItem');
        Route::post('{codnfeterceiro}/item/{codnfeterceiroitem}/dividir', '\Mg\NfeTerceiro\NfeTerceiroController@dividirItem');
        Route::get('{codnfeterceiro}/item/{codnfeterceiroitem}/analise', '\Mg\NfeTerceiro\NfeTerceiroController@analiseItem');
        Route::post('{codnfeterceiro}/marcar-tipo-produto', '\Mg\NfeTerceiro\NfeTerceiroController@marcarTipoProduto');
        Route::post('{codnfeterceiro}/conferir-todos', '\Mg\NfeTerceiro\NfeTerceiroController@conferirTodos');
        Route::post('{codnfeterceiro}/informar-complemento', '\Mg\NfeTerceiro\NfeTerceiroController@informarComplemento');
    });

    // Fila de senhas do xerox (TASK-323)
    Route::prefix('atendimento')->group(function () {
        $c = '\\Mg\\Atendimento\\AtendimentoController';
        // o totem da entrada: so' o dispositivo (X-Pdv), sem ninguem logado, como o aparelho do ponto
        Route::withoutMiddleware('auth:api')->middleware('pdv')->group(function () use ($c) {
            Route::get('totem', "{$c}@totem");
            // cada grupo do atendimento tem o seu contador (o 3o parametro): sem ele, o throttle
            // conta por IP junto com todas as outras rotas, e os celulares no wi-fi da loja
            // gastariam o limite do totem e da batida do ponto
            Route::post('totem/senha', "{$c}@emitir")->middleware('throttle:30,1,atendimento-totem');
            // o "Vim buscar": o servico pronto pelo final do celular (TASK-331)
            Route::get('totem/prontos', "{$c}@prontos")->middleware('throttle:30,1,atendimento-totem');
        });
        // o atendente, no PDV de copias: a fila e' a do setor do dispositivo
        Route::middleware('pdv')->group(function () use ($c) {
            Route::get('fila', "{$c}@fila");
            // o contador de cada fila do setor: o PDV zera o de uma fila (TASK-343)
            Route::get('contador', "{$c}@contadores");
            Route::delete('contador/{fila}', "{$c}@zerarContador")->whereAlpha('fila');
            Route::prefix('{codatendimento}')->whereNumber('codatendimento')->group(function () use ($c) {
                Route::post('chamada', "{$c}@chamar");
                // o "Devolver a' fila": desfaz a chamada, no mesmo lugar
                Route::delete('chamada', "{$c}@desfazerChamada");
                // o "Nao veio": volta para a fila, com a espera contando de agora
                Route::post('retorno', "{$c}@devolver");
                Route::post('assumida', "{$c}@assumir");
                Route::post('pronta', "{$c}@aprontar");
                Route::delete('pronta', "{$c}@desfazerPronto");
                Route::post('atendida', "{$c}@atender");
                Route::delete('atendida', "{$c}@reabrir");
                Route::post('cancelada', "{$c}@cancelar");
                Route::delete('cancelada', "{$c}@descancelar");
                Route::put('negocio', "{$c}@ligarNegocio");
                // a senha de retirada: o servico pronto que o cliente veio buscar (TASK-331)
                Route::put('origem', "{$c}@ligarOrigem");
            });
        });
        // a listagem de atendimentos e o detalhe: logado, de qualquer setor
        Route::get('listagem', "{$c}@listagem");
        Route::get('{codatendimento}', "{$c}@detalhe")->whereNumber('codatendimento');
        // o papel da senha: o MGprint baixa pela rota assinada
        Route::get('{codatendimento}/termica', "{$c}@termica")
            ->whereNumber('codatendimento')
            ->name('atendimento.termica')
            ->withoutMiddleware('auth:api')->middleware('auth_or_signed');

        // Pedido do xerox pelo celular (TASK-324)
        $p = '\\Mg\\Atendimento\\AtendimentoPedidoController';
        // o QR da tela do totem, que troca a cada minuto
        Route::get('totem/qr', "{$p}@qrTotem")->withoutMiddleware('auth:api')->middleware('pdv');
        // o atendente adianta e gera o negocio do pedido da fila do setor, e guarda o lugar de
        // quem pediu pelo WhatsApp
        Route::middleware('pdv')->group(function () use ($p) {
            Route::post('whatsapp', "{$p}@whatsapp");
            // o pedido da senha no balcao (TASK-330): o "Atender sem senha", o card do cliente e
            // a chave da aba nova, que abre o passo a passo no app Atendimento
            Route::post('balcao', "{$p}@semSenha");
            Route::prefix('{codatendimento}')->whereNumber('codatendimento')->group(function () use ($p) {
                Route::put('cliente', "{$p}@cliente");
                Route::post('balcao', "{$p}@chaveBalcao");
                Route::post('adiantado', "{$p}@adiantar");
                Route::get('negocio', "{$p}@negocio");
            });
        });
        // o passo a passo do balcao (app Atendimento): o login de quem usa o PDV e a chave do atendimento
        Route::get('balcao/{codatendimento}', "{$p}@balcao")->whereNumber('codatendimento');
        Route::put('balcao/{codatendimento}', "{$p}@salvarBalcao")->whereNumber('codatendimento');
        Route::post('balcao/{codatendimento}/orcamento', "{$p}@orcamentoBalcao")->whereNumber('codatendimento');
        // a foto da montagem: o balcao reabre pela rota assinada
        Route::get('pedido/foto/{codatendimentofoto}', "{$p}@baixarFoto")
            ->whereNumber('codatendimentofoto')
            ->name('atendimento.pedido.foto')
            ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
        // o arquivo do pedido: o navegador do PDV abre pela rota assinada
        Route::get('pedido/arquivo/{codatendimentoarquivo}', "{$p}@baixarArquivo")
            ->whereNumber('codatendimentoarquivo')
            ->name('atendimento.pedido.arquivo')
            ->withoutMiddleware('auth:api')->middleware('auth_or_signed');
        // o passo a passo do cliente (app Atendimento): sem login nem dispositivo
        Route::withoutMiddleware('auth:api')->prefix('publico')->group(function () use ($p) {
            // por IP: os clientes no wi-fi da loja saem pelo mesmo
            Route::middleware('throttle:120,1,atendimento-leitura')->group(function () use ($p) {
                Route::get('setor', "{$p}@setores");
                Route::get('setor/{codsetor}', "{$p}@setor")->whereNumber('codsetor');
                Route::post('setor/{codsetor}/orcamento', "{$p}@orcamento")->whereNumber('codsetor');
                // a pagina do atendimento: o QR do papel, o link do pedido e o do WhatsApp (TASK-343)
                Route::get('atendimento/{token}', "{$p}@publico")->whereUuid('token');
                Route::get('atendimento/{token}/arquivo/{codatendimentoarquivo}', "{$p}@arquivoPublico")
                    ->whereUuid('token')
                    ->whereNumber('codatendimentoarquivo');
            });
            Route::middleware('throttle:60,1,atendimento-escrita')->group(function () use ($p) {
                Route::post('setor/{codsetor}/arquivo', "{$p}@arquivo")->whereNumber('codsetor');
                Route::post('setor/{codsetor}/pedido', "{$p}@criar")->whereNumber('codsetor');
                Route::post('atendimento/{token}/chegada', "{$p}@chegada")->whereUuid('token');
                Route::post('atendimento/{token}/cancelamento', "{$p}@cancelarCliente")->whereUuid('token');
            });
            // as fotos da montagem sobem uma a uma enquanto o cliente monta: o contador e' outro,
            // com folga para os celulares que montam ao mesmo tempo no wi-fi da loja (TASK-330)
            Route::post('setor/{codsetor}/foto', "{$p}@foto")
                ->whereNumber('codsetor')
                ->middleware('throttle:600,1,atendimento-foto');
        });
    });

});
