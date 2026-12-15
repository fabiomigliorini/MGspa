<?php

// Os discos locais precisam declarar 'visibility' e 'permissions'. Sem isso o
// Laravel assume Visibility::PRIVATE e cria os diretorios com 0700, quebrando o
// rsync do backup e o acesso do grupo www-data-alpine.

return [

    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL') . '/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        'boleto' => [
            'driver' => 'local',
            'root' => env('BOLETO_PATH'),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        'dominio' => [
            'driver' => 'local',
            'root' => env('DOMINIO_PATH'),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        'pagar-me' => [
            'driver' => 'local',
            'root' => env('PAGAR_ME_PATH'),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        'pix' => [
            'driver' => 'local',
            'root' => env('PIX_PATH'),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        'negocio-anexo' => [
            'driver' => 'local',
            'root' => env('NEGOCIO_ANEXO_PATH'),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        // arquivos do pedido do xerox pelo celular (TASK-324): a rotina diaria apaga os dos
        // pedidos atendidos ou cancelados
        'atendimento' => [
            'driver' => 'local',
            'root' => env('ATENDIMENTO_ARQUIVO_PATH', '/opt/www/Arquivos/Atendimento'),
            'visibility' => 'private',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        'pessoa-anexo' => [
            'driver' => 'local',
            'root' => env('PESSOA_ANEXO_PATH'),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        'maquineta-anexo' => [
            'driver' => 'local',
            'root' => env('MAQUINETA_ANEXO_PATH'),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        'portador-anexo' => [
            'driver' => 'local',
            'root' => env('PORTADOR_ANEXO_PATH'),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        'contrato-anexo' => [
            'driver' => 'local',
            'root' => env('CONTRATO_ANEXO_PATH', storage_path('app/contrato-anexo')),
            'visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        // Motor de imagens midia (TASK-82): original/, publico/ (o nginx entrega
        // direto) e privado/, em subpastas ab/cd do uuid. O MidiaService le o
        // root e grava com 0664/0775.
        'midia' => [
            'driver' => 'local',
            'root' => env('MIDIA_PATH', '/opt/www/Arquivos/Midia'),
            'visibility' => 'private',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        // Foto ou PDF do atestado, um arquivo por atestado ({codatestado}.jpg).
        // Dado de saúde: só o RH abre, pela API (TASK-312).
        'atestado' => [
            'driver' => 'local',
            'root' => env('ATESTADO_PATH', storage_path('app/atestado')),
            'visibility' => 'private',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],

        // PDFs do escritório guardados no lote da folha de pagamento (TASK-291):
        // uma pasta por lote, com ativos/, inativos/ (lixeira) e indice.json.
        'folha-pagamento' => [
            'driver' => 'local',
            'root' => env('FOLHA_PAGAMENTO_PATH', storage_path('app/folha-pagamento')),
            'visibility' => 'private',
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir' => ['public' => 0775, 'private' => 0775],
            ],
        ],
    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];

