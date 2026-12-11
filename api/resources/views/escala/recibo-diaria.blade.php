{{-- Recibo da diária (doc-10, fase 5). Simples, sem retenção; o diarista assina no papel. --}}
<style>
  body { font-family: helvetica; font-size: 11pt; color: #222; }
  .titulo { font-size: 16pt; font-weight: bold; text-align: center; margin-bottom: 4mm; }
  .sub { text-align: center; color: #666; font-size: 9pt; margin-bottom: 10mm; }
  .valor { font-size: 14pt; font-weight: bold; text-align: right; margin-bottom: 8mm; }
  .texto { line-height: 1.7; text-align: justify; margin-bottom: 10mm; }
  table.dados { width: 100%; border-collapse: collapse; margin-bottom: 14mm; }
  table.dados td { border-bottom: 0.2mm solid #ccc; padding: 2mm 1mm; font-size: 10pt; }
  table.dados td.rot { color: #666; width: 35%; }
  .local { text-align: right; margin-bottom: 22mm; }
  .assinatura { text-align: center; }
  .linha { border-top: 0.3mm solid #222; width: 90mm; margin: 0 auto 1mm auto; }
  .via { margin-top: 18mm; border-top: 0.3mm dashed #999; }
</style>

<div class="titulo">RECIBO DE DIÁRIA</div>
<div class="sub">Nº {{ str_pad($diaria->coddiaria, 8, '0', STR_PAD_LEFT) }}</div>

<div class="valor">R$ {{ number_format($valor, 2, ',', '.') }}</div>

<div class="texto">
  Recebi de <b>{{ $filial->razao ?? $filial->filial }}</b>@if(!empty($filial->cnpj)), CNPJ {{ formataCnpjCpf($filial->cnpj, false) }}@endif,
  a quantia de <b>R$ {{ number_format($valor, 2, ',', '.') }}</b> ({{ formataValorPorExtenso($valor) }}),
  referente à diária de trabalho prestada em <b>{{ $diaria->data->format('d/m/Y') }}</b>
  na unidade <b>{{ $diaria->UnidadeNegocio->descricao ?? '' }}</b>@if($diaria->Setor), setor {{ $diaria->Setor->setor }}@endif.
</div>

<table class="dados">
  <tr><td class="rot">Nome</td><td>{{ $diaria->Pessoa->pessoa ?? '' }}</td></tr>
  <tr><td class="rot">CPF</td><td>{{ !empty($diaria->Pessoa->cnpj) ? formataCnpjCpf($diaria->Pessoa->cnpj, true) : '' }}</td></tr>
  <tr><td class="rot">Horário</td><td>{{ $horario ?: '—' }}</td></tr>
  <tr><td class="rot">Valor da diária</td><td>R$ {{ number_format($diaria->valor, 2, ',', '.') }}</td></tr>
  @if($diaria->percentual !== null && (float) $diaria->percentual < 100)
  <tr><td class="rot">Executado</td><td>{{ rtrim(rtrim(number_format($diaria->percentual, 2, ',', ''), '0'), ',') }}%</td></tr>
  @endif
  @if($diaria->observacao)
  <tr><td class="rot">Observação</td><td>{{ $diaria->observacao }}</td></tr>
  @endif
</table>

<div class="local">{{ $filial->cidade ?? 'Sinop' }}/{{ $filial->uf ?? 'MT' }}, {{ formataDataPorExtenso($diaria->data) }}.</div>

<div class="assinatura">
  <div class="linha"></div>
  {{ $diaria->Pessoa->pessoa ?? '' }}
</div>
