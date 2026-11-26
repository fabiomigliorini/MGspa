@php
    // Comprovante reduzido da nota de servico, para a bobina de 80 mm (TASK-292). Nao e' o
    // DANFSe (a NT 008/2026 so' admite o DANFSe em A4): leva o numero, a chave e o QR Code
    // da consulta publica no portal nacional.
    $emitente = $nfs->Filial->Pessoa;
    $tomador = $nfs->Pessoa;
    $cancelada = $nfs->status === \Mg\NotaFiscalServico\NotaFiscalServico::STATUS_CANCELADA;
    $desconto = (float) $nfs->valordescontoincondicionado + (float) $nfs->valordescontocondicionado;
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 0.3cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8pt;
        }

        .centro {
            text-align: center;
        }

        .titulo {
            font-size: 11pt;
            font-weight: bold;
        }

        .faixa {
            background-color: black;
            color: white;
            text-align: center;
            padding: 3px;
            font-weight: bold;
        }

        .bloco {
            margin-top: 6px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        td {
            vertical-align: top;
            padding: 1px;
        }

        .direita {
            text-align: right;
        }

        .total td {
            font-weight: bold;
            font-size: 10pt;
            border-top: 1px solid black;
        }

        .chave {
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: 7pt;
            word-wrap: break-word;
        }

        .cinza {
            color: #555;
        }
    </style>
</head>

<body>
    <div class="centro">
        <div class="titulo">{{ $emitente->pessoa }}</div>
        CNPJ {{ formataCnpj($emitente->cnpj) }}
        @if ($emitente->inscricaomunicipal)
            &middot; IM {{ $emitente->inscricaomunicipal }}
        @endif
    </div>

    <div class="faixa bloco">COMPROVANTE DE NOTA DE SERVIÇO (NFS-e)</div>
    <div class="centro cinza">Não é o DANFSe. Consulte a nota pelo QR Code.</div>

    @if ($cancelada)
        <div class="faixa bloco">NOTA CANCELADA</div>
    @endif

    <table class="bloco">
        <tr>
            <td><b>NFS-e</b></td>
            <td class="direita">{{ $nfs->nfsenumero }}</td>
        </tr>
        <tr>
            <td><b>DPS</b></td>
            <td class="direita">Série {{ $nfs->serie }} nº {{ $nfs->numero }}</td>
        </tr>
        <tr>
            <td><b>Emissão</b></td>
            <td class="direita">{{ $nfs->emissao?->format('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td><b>Competência</b></td>
            <td class="direita">{{ $nfs->competencia?->format('d/m/Y') }}</td>
        </tr>
    </table>

    <div class="bloco">
        <b>Tomador:</b>
        @if ($tomador)
            {{ $tomador->pessoa }}<br>
            {{ formataCnpjCpf($tomador->cnpj, $tomador->fisica) }}
        @else
            Consumidor não identificado
        @endif
    </div>

    <div class="bloco">
        <b>Serviço:</b>
        {{ \Mg\NotaFiscalServico\TributacaoNacional::formataCodigo($nfs->TributacaoNacional->codigo) }}
        {{ $nfs->TributacaoNacional->descricao }}
    </div>

    <table class="bloco">
        <tr>
            <td>Valor do serviço</td>
            <td class="direita">{{ number_format($nfs->valorservico, 2, ',', '.') }}</td>
        </tr>
        @if ($desconto > 0)
            <tr>
                <td>Desconto</td>
                <td class="direita">{{ number_format($desconto, 2, ',', '.') }}</td>
            </tr>
        @endif
        @if ($nfs->issretido)
            <tr>
                <td>ISS retido</td>
                <td class="direita">{{ number_format($nfs->iss_valor, 2, ',', '.') }}</td>
            </tr>
        @endif
        <tr class="total">
            <td>Total</td>
            <td class="direita">R$ {{ number_format($nfs->valorservico - $desconto, 2, ',', '.') }}</td>
        </tr>
    </table>

    <div class="bloco centro">
        <img src="data:image/png;base64,{{ preg_replace('/^data:image\/png;base64,/', '', $qrcode) }}"
            style="width: 3.2cm;">
    </div>
    <div class="centro"><b>Chave de acesso</b></div>
    <div class="centro chave">{{ $chave }}</div>
    <div class="bloco centro cinza">www.nfse.gov.br/ConsultaPublica</div>
</body>

</html>
