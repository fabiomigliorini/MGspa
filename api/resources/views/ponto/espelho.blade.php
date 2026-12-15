{{-- Espelho de ponto do período (TASK-312, TASK-316, Portaria 671, art. 84). --}}
<style>
  body { font-family: dejavusanscondensed; font-size: 7.5pt; color: #222; }
  .titulo { font-size: 13pt; font-weight: bold; }
  .cab td { padding: 0.6mm 0; border: none; text-align: left; vertical-align: top; }
  .rot { color: #666; }
  table { width: 100%; border-collapse: collapse; }
  th { font-size: 6.5pt; font-weight: normal; color: #555; text-align: left; padding: 1.2mm 1mm;
       border-bottom: 0.3mm solid #222; vertical-align: bottom; }
  td { padding: 1mm; text-align: left; border-bottom: 0.2mm solid #ddd; vertical-align: top; }
  .num { text-align: right; }
  .fora td { color: #999; }
  .secao { font-size: 9pt; font-weight: bold; margin-top: 4mm; margin-bottom: 1mm; }
  .nota { color: #666; font-size: 6.5pt; margin-top: 1.5mm; line-height: 1.4; }
  .tot td { border: none; padding: 0.8mm 1mm; }
</style>

<table class="cab">
  <tr>
    <td style="width:60%"><span class="titulo">Espelho de ponto</span></td>
    <td style="text-align:right" class="rot">Emitido em {{ $emissao->format('d/m/Y H:i') }}</td>
  </tr>
</table>

<table class="cab" style="margin-top:2mm">
  <tr>
    <td style="width:18mm" class="rot">Empregador</td>
    <td>{{ $filial->razao ?? $filial->filial }}@if(!empty($filial->cnpj)) · {{ $filial->fisica ? 'CPF' : 'CNPJ' }} {{ formataCnpjCpf($filial->cnpj, (bool) $filial->fisica) }}@endif</td>
  </tr>
  <tr>
    <td class="rot">Colaborador</td>
    <td>
      {{ $col['pessoa'] }}@if(!empty($cpf)) · CPF {{ formataCnpjCpf($cpf, true) }}@endif
      · admissão em {{ \Carbon\Carbon::parse($col['contratacao'])->format('d/m/Y') }}
      @if($col['cargo']) · {{ $col['cargo'] }}@endif
      @if($col['rescisao']) · rescisão em {{ \Carbon\Carbon::parse($col['rescisao'])->format('d/m/Y') }}@endif
    </td>
  </tr>
  <tr>
    <td class="rot">Período</td>
    <td>
      de {{ $ini->format('d/m/Y') }} a {{ $fim->format('d/m/Y') }}
      · jornada contratual de {{ $hm((int) round($col['carga'] * 5)) }} por semana ({{ $hm($col['carga']) }} por dia)
      · {{ $fechado ? 'período fechado' : 'período aberto, pode mudar até o fechamento' }}
    </td>
  </tr>
</table>

<table style="margin-top:3mm">
  <thead>
    <tr>
      <th style="width:17mm">Dia</th>
      <th style="width:42mm">Horário contratual</th>
      <th>Marcações</th>
      <th class="num" style="width:13mm">Trabalhado</th>
      <th class="num" style="width:11mm">Saldo</th>
      <th style="width:44mm">Ocorrência</th>
    </tr>
  </thead>
  <tbody>
    @foreach($dias as $d)
    <tr @if($d['fora']) class="fora" @endif>
      <td>{{ $d['dia'] }}</td>
      <td>{{ $d['contratual'] }}</td>
      <td>{!! $d['marcacoes'] !!}</td>
      <td class="num">{{ $hm($d['trabalhado']) }}</td>
      <td class="num">{{ $hm($d['saldo'], true) }}</td>
      <td>{{ $d['ocorrencia'] }}</td>
    </tr>
    @endforeach
  </tbody>
</table>
<div class="nota">
  Marcações: sem marca, do relógio; (I) incluída; <s>riscada</s> (D) desconsiderada; * na madrugada do
  dia seguinte, conta no dia. Horário contratual: o da escala do dia; no dia sem escala, o horário padrão.
  Trabalhado com a hora noturna reduzida (das 22h às 5h, 52min30s valem 1 hora). Horas em h:mm.
</div>

@if(count($tratadas))
<div class="secao">Marcações tratadas</div>
<table>
  <thead>
    <tr>
      <th style="width:12mm">Dia</th>
      <th style="width:12mm">Hora</th>
      <th style="width:36mm">Tratamento</th>
      <th>Motivo</th>
      <th style="width:24mm">Por</th>
      <th style="width:24mm">Em</th>
    </tr>
  </thead>
  <tbody>
    @foreach($tratadas as $t)
    <tr>
      <td>{{ $t['data'] }}</td>
      <td>{{ $t['hora'] }}</td>
      <td>{{ $t['tratamento'] }}</td>
      <td>{{ $t['motivo'] }}</td>
      <td>{{ $t['quem'] }}</td>
      <td>{{ $t['quando'] }}</td>
    </tr>
    @endforeach
  </tbody>
</table>
@endif

@php($t = $ponto['totais'])
<div class="secao">Totais do período</div>
<table class="tot">
  <tr>
    <td class="rot">Trabalhado</td><td class="num">{{ $hm($t['trabalhado']) ?: '0:00' }}</td>
    <td class="rot">Hora extra</td>
    <td class="num">{{ implode(' · ', array_map(fn($p, $m) => $hm($m) . ' a ' . $p . '%', array_keys($t['extras']), $t['extras'])) }}</td>
    <td class="rot">Faltas (dias)</td><td class="num">{{ $t['faltas'] ?: '' }}</td>
    <td class="rot">Adicional noturno</td><td class="num">{{ $hm($t['noturno']) }}</td>
  </tr>
  <tr>
    <td class="rot">Carga do período</td><td class="num">{{ $hm($t['carga']) ?: '0:00' }}</td>
    <td class="rot">Abonado</td><td class="num">{{ $hm($t['abonado']) }}</td>
    <td class="rot">Atrasos</td><td class="num">{{ $hm($t['atrasofolha']) }}</td>
    <td class="rot">Indenização do intervalo</td><td class="num">{{ $hm($t['indenizacao']) }}</td>
  </tr>
  <tr>
    <td class="rot">DSR descontados</td><td class="num">{{ $t['dsr'] ?: '' }}</td>
    <td></td><td></td>
    <td></td><td></td>
    @if($col['bancohoras'] && $ponto['banco'])
    <td class="rot">Banco no período · saldo</td>
    <td class="num">{{ $hm($t['banco'], true) ?: '0:00' }} · {{ $hm($ponto['banco']['saldo'], true) ?: '0:00' }}</td>
    @else
    <td></td><td></td>
    @endif
  </tr>
</table>

<div class="secao">Ciente do colaborador</div>
@if($ciente && $ciente->assinado)
  <div>Assinado em {{ \Carbon\Carbon::parse($ciente->assinado)->format('d/m/Y H:i') }}</div>
  <img src="data:image/svg+xml;base64,{{ base64_encode($ciente->assinatura) }}" style="height:22mm" />
  @if(!empty($ciente->rosto))
  <div class="rot">{{ $ciente->rosto }}</div>
  @endif
@elseif($fechado)
  <div class="rot">Ainda não assinado.</div>
@else
  <div class="rot">O ciente é pedido quando o RH fecha o ponto do período.</div>
@endif
