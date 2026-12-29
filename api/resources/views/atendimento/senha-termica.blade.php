@php
    // Papel da senha do totem (TASK-323): bobina de 80 mm. O setor, a senha grande, a fila, o QR
    // que abre a vez dela no celular, chamando o cliente a mandar os arquivos por ali (TASK-324),
    // e a hora. A de retirada nao recebe arquivo: so' acompanha a vez. O mesmo layout do papel do
    // Gertec, desenhado no app MGpos (PapelSenha.java, TASK-332): mudou um, muda o outro.
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 0.3cm 0.4cm;
        }

        /* quase tudo em negrito: na termica a letra normal pequena sai falhada (TASK-332) */
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            font-weight: bold;
            text-align: center;
        }

        .setor {
            font-size: 12pt;
        }

        .senha {
            font-size: 40pt;
            line-height: 1;
            margin: 2px 0 2px 0;
        }

        .fila {
            font-size: 12pt;
            text-transform: uppercase;
        }

        .qr {
            margin-top: 6px;
        }

        /* uma linha em branco entre o QR, o convite e a data */
        .convite,
        .data {
            margin-top: 10pt;
        }

        .legenda {
            margin-top: 3pt;
        }

        .data {
            font-weight: normal;
        }
    </style>
</head>

<body>
    <div class="setor">{{ $senha->Setor?->setor }}</div>
    <div class="senha">{{ $senha->senha }}</div>
    <div class="fila">{{ \Mg\Atendimento\Atendimento::FILAS[$senha->fila] }}</div>
    <div class="qr"><img src="{{ $qr }}" width="110" height="110"></div>
    @if ($senha->fila === \Mg\Atendimento\Atendimento::FILA_RETIRADA)
        <div class="convite">Acompanhe sua vez pelo celular</div>
    @else
        <div class="convite">GANHE TEMPO E DESCONTO</div>
        <div class="legenda">Leia o QR, adiante seu pedido</div>
        <div>e ainda pague menos!</div>
    @endif
    <div class="data">{{ $senha->emissao->format('d/m/Y H:i') }}</div>
</body>

</html>
