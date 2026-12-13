<?php

return [

    /*
    |--------------------------------------------------------------------------
    | URLs dos apps MGspa
    |--------------------------------------------------------------------------
    | Mesmo conjunto de variáveis que os frontends já usam nos seus .env, para
    | o backend montar links que apontam de volta pras telas (ex.: link da
    | pessoa no convite do Google Calendar).
    */
    'apps' => [
        'sistema' => env('SISTEMA_URL', 'https://sistema.mgpapelaria.com.br'),
        'negocios' => env('NEGOCIOS_URL', 'https://negocios.mgpapelaria.com.br'),
        'notas' => env('NOTAS_URL', 'https://notas.mgpapelaria.com.br'),
        'contas' => env('CONTAS_URL', 'https://contas.mgpapelaria.com.br'),
        'pessoas' => env('PESSOAS_URL', 'https://pessoas.mgpapelaria.com.br'),
        'estoque' => env('ESTOQUE_URL', 'https://estoque.mgpapelaria.com.br'),
        'agro' => env('AGRO_URL', 'https://agro.mgpapelaria.com.br'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ambiente da SEFAZ (NF-e, NFC-e, MDF-e)
    |--------------------------------------------------------------------------
    | 1 = produção, 2 = homologação. É do servidor, não da filial: assim a cópia
    | da base de produção para o dev não traz o ambiente junto. Só é produção se
    | o .env disser 1 — sem a variável, ou com outro valor, é homologação.
    */
    'nfe_ambiente' => env('NFE_AMBIENTE') == 1 ? 1 : 2,

    /*
    |--------------------------------------------------------------------------
    | Versao da NT 009 da NFS-e Nacional em producao (TASK-279)
    |--------------------------------------------------------------------------
    | A homologacao (producao restrita) ja roda a versao da NT 009 da reforma
    | tributaria: leiaute novo da DPS (finNFSe, indDest...) e consulta da DPS pelos
    | 42 numeros do identificador; a producao ainda roda o "atual" do portal. No dia
    | da troca em producao (TASK-297), ligar aqui (NFSE_LEIAUTE_RTC=true) sem mexer
    | no codigo. Na homologacao vale sempre o novo.
    */
    'nfse_leiaute_rtc' => filter_var(env('NFSE_LEIAUTE_RTC', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Caminhos em disco
    |--------------------------------------------------------------------------
    */
    'paths' => [
        'nfe_php' => env('NFE_PHP_PATH'),
        'pedido' => env('PEDIDO_PATH', '/tmp/'),
        'transferencia' => env('TRANSFERENCIA_PATH', '/tmp/'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Códigos de registros específicos
    |--------------------------------------------------------------------------
    | Chaves de linhas do banco que a regra de negócio referencia direto.
    */
    'codcidade_sinop' => env('CODCIDADE_SINOP'),

    /*
    |--------------------------------------------------------------------------
    | Conferências do caixa (M9 doc-3)
    |--------------------------------------------------------------------------
    | Dia do go-live: pagamentos e vendas de antes não entram em lote de
    | maquineta, sessão de gaveta nem viram pendência.
    */
    'conferencia_inicio' => env('CONFERENCIA_INICIO', '2026-10-02'),
    'codpessoa_safra' => env('SAFRA_CODPESSOA'),

    /*
    |--------------------------------------------------------------------------
    | Ponto pelo aparelho da loja, o REP-P (TASK-313)
    |--------------------------------------------------------------------------
    | Número do registro do programa no INPI (TASK-315), "BR 51 2026 XXXXXX-Y".
    | Vai no AFD e no comprovante da batida; vazio até o registro sair.
    */
    'repp_inpi' => env('REPP_INPI', ''),
    'codnaturezaoperacao_transferencia_saida' => env('CODNATUREZAOPERACAO_TRANSFERENCIA_SAIDA'),

];
