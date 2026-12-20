@php
    // Papel da senha do totem (TASK-323): bobina de 80 mm. A senha grande, a fila, a hora e o
    // QR que abre a vez dela no celular, chamando o cliente a mandar os arquivos por ali
    // (TASK-324). A de retirada nao recebe arquivo: so' acompanha a vez.
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 0.3cm 0.4cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            text-align: center;
        }

        .loja {
            font-size: 10pt;
            font-weight: bold;
        }

        .rotulo {
            font-size: 9pt;
            margin-top: 6px;
        }

        .senha {
            font-size: 40pt;
            font-weight: bold;
            line-height: 1;
            margin: 2px 0 2px 0;
        }

        .fila {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        .qr {
            margin-top: 6px;
        }

        .legenda {
            font-size: 8pt;
        }

        .convite {
            font-size: 9pt;
            font-weight: bold;
            margin-top: 2px;
        }
    </style>
</head>

<body>
    <div class="loja">{{ $unidade ?? '' }}</div>
    <div>{{ $senha->Setor?->setor }}</div>
    <div class="rotulo">Sua senha</div>
    <div class="senha">{{ $senha->senha }}</div>
    <div class="fila">{{ \Mg\Atendimento\Atendimento::FILAS[$senha->fila] }}</div>
    <div class="qr"><img src="{{ $qr }}" width="110" height="110"></div>
    @if ($senha->fila === \Mg\Atendimento\Atendimento::FILA_RETIRADA)
        <div class="legenda">Acompanhe sua vez pelo celular</div>
    @else
        <div class="convite">Ganhe tempo e desconto</div>
        <div class="legenda">Leia o QR e adiante seu pedido</div>
        <div class="legenda">e acompanhe sua vez pelo celular</div>
    @endif
    <div class="legenda">{{ $senha->emissao->format('d/m/Y H:i') }}</div>
</body>

</html>
