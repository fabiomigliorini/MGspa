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
        'atendimento' => env('ATENDIMENTO_URL', 'https://atendimento.mgpapelaria.com.br'),
        // o site: as páginas das cópias para o cliente (/copias) estão nele (TASK-367)
        'loja' => env('LOJA_URL', 'https://loja.mgpapelaria.com.br'),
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

    /*
    |--------------------------------------------------------------------------
    | Início do ponto (TASK-342)
    |--------------------------------------------------------------------------
    | O ponto conta a partir deste dia: relatório, banco de horas e apuração do
    | 1º período começam nele, e a importação deixa de fora a batida de antes.
    */
    'ponto_inicio' => env('PONTO_INICIO', '2026-12-16'),

    /*
    |--------------------------------------------------------------------------
    | Fila de senhas do atendimento (TASK-323)
    |--------------------------------------------------------------------------
    | Meta de espera de cada fila, em minutos: o "Chamar próxima" chama a fila
    | que está mais perto de estourar a meta (espera ÷ meta). As mesmas para
    | todos os xerox.
    */
    'atendimento' => [
        'metas' => [
            'preferencial' => (int) env('ATENDIMENTO_META_PREFERENCIAL', 5),
            'rapido' => (int) env('ATENDIMENTO_META_RAPIDO', 10),
            'normal' => (int) env('ATENDIMENTO_META_NORMAL', 20),
            'retirada' => (int) env('ATENDIMENTO_META_RETIRADA', 2),
        ],

        // Pedido do xerox pelo celular (TASK-324)
        // raio, em metros: mais longe do setor do link, o passo a passo pede para confirmar a loja
        'raio' => (int) env('ATENDIMENTO_RAIO_LOJA', 100),
        // acima de tantas paginas (todas as copias) o pedido sem acabamento vai para o normal
        'rapido_paginas' => (int) env('ATENDIMENTO_RAPIDO_PAGINAS', 50),
        // faixa de preco pela quantidade de paginas do pedido: a A ate' o inicio da B
        'faixas' => [
            'B' => (int) env('ATENDIMENTO_FAIXA_B', 100),
            'C' => (int) env('ATENDIMENTO_FAIXA_C', 500),
        ],
        // dias que o arquivo do pedido atendido ou cancelado fica no disco
        'dias_arquivo' => (int) env('ATENDIMENTO_DIAS_ARQUIVO', 7),

        // O catalogo do pedido: o papel e os produtos de cada faixa (barras do cadastro). O papel
        // com 'pb' e 'cor' pergunta a cor; os outros tem um preco so'. 'foto' => false: o sulfite
        // nao leva foto nem impressao chapada (encharca e enrosca na copiadora), entao a montagem
        // de fotos nao oferece esse papel; sem a chave, leva.
        'papeis' => [
            'a4' => [
                'descricao' => 'A4 sulfite',
                'tamanho' => 'A4',
                'frenteverso' => true,
                'foto' => false,
                'barras' => [
                    'pb' => ['A' => '910100', 'B' => '910075', 'C' => '910050'],
                    'cor' => ['A' => '910125', 'B' => '910099', 'C' => '910080'],
                ],
            ],
            'a4-cartao' => [
                'descricao' => 'A4 cartão',
                'tamanho' => 'A4',
                'frenteverso' => false,
                'barras' => ['unico' => ['A' => '910200', 'B' => '910175', 'C' => '910150']],
            ],
            'a4-foto' => [
                'descricao' => 'A4 fotográfico',
                'tamanho' => 'A4',
                'frenteverso' => false,
                'barras' => ['unico' => ['A' => '910300', 'B' => '910275', 'C' => '910250']],
            ],
            'a3' => [
                'descricao' => 'A3 sulfite (projetos)',
                'tamanho' => 'A3',
                'frenteverso' => true,
                'foto' => false,
                'barras' => ['unico' => ['A' => '900250', 'B' => '900225', 'C' => '900200']],
            ],
            'a3-cartao' => [
                'descricao' => 'A3 cartão',
                'tamanho' => 'A3',
                'frenteverso' => false,
                'barras' => ['unico' => ['A' => '900800', 'B' => '900700', 'C' => '900600']],
            ],
            'a3-foto' => [
                'descricao' => 'A3 fotográfico',
                'tamanho' => 'A3',
                'frenteverso' => false,
                'barras' => ['unico' => ['A' => '901000', 'B' => '900900', 'C' => '900799']],
            ],
        ],
        // kit de encadernacao pelo tamanho e pelo numero de folhas de uma copia: ate' tantas
        // folhas. O A3 encaderna so' na borda menor e vai ate' 200 folhas (nao ha' kit maior)
        'encadernacao' => [
            'A4' => [50 => '920500', 100 => '920700', 200 => '921300', 300 => '922000'],
            'A3' => [50 => '920800', 100 => '921200', 200 => '921999'],
        ],
        // kit de plastificacao, uma por folha, pelo tamanho; acima de 10 folhas, o B
        'plastificacao' => [
            'A4' => ['A' => '930800', 'B' => '930700'],
            'A3' => ['A' => '932000', 'B' => '931800'],
        ],
        'plastificacao_b' => 10,
    ],
    'codnaturezaoperacao_transferencia_saida' => env('CODNATUREZAOPERACAO_TRANSFERENCIA_SAIDA'),

];
