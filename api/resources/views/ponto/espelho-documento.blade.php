{{-- O espelho do ponto como texto do documento que o colaborador assina (TASK-341): o mesmo
     HTML abre no celular (app loja) e vai para o PDF do documento (mPDF), por isso o estilo
     em linha. O espelho com a régua é o ponto.espelho. --}}
@php
    $td = 'padding:4px 4px;border-bottom:1px solid #e0e0e0;vertical-align:top;';
    $th = 'padding:4px 4px;border-bottom:1px solid #424242;text-align:left;font-weight:normal;color:#616161;';
    $num = 'text-align:right;white-space:nowrap;';
@endphp
<p><b>Empregador:</b> {{ $empregador }}@if(!empty($filial->cnpj)) · {{ $filial->fisica ? 'CPF' : 'CNPJ' }} {{ formataCnpjCpf($filial->cnpj, (bool) $filial->fisica) }}@endif</p>
<p><b>Colaborador:</b> {{ $col['pessoa'] }}@if(!empty($cpf)) · CPF {{ formataCnpjCpf($cpf, true) }}@endif · admissão em {{ \Carbon\Carbon::parse($col['contratacao'])->format('d/m/Y') }}@if($col['cargo']) · {{ $col['cargo'] }}@endif</p>
<p><b>Período:</b> de {{ $ini->format('d/m/Y') }} a {{ $fim->format('d/m/Y') }}</p>
<p><b>Jornada:</b> {{ $hm((int) round($col['carga'] * 5)) }} por semana @if($horario)· {{ $horario }}@endif</p>
<br>
<table style="width:100%;border-collapse:collapse;font-size:9pt">
  <thead>
    <tr>
      <th style="{{ $th }}">Dia</th>
      <th style="{{ $th }}">Marcações</th>
      <th style="{{ $th }}{{ $num }}">Trab.</th>
      @if($banco)<th style="{{ $th }}{{ $num }}">Banco</th>@endif
    </tr>
  </thead>
  <tbody>
    @foreach($linhas as $l)
    <tr>
      <td style="{{ $td }}white-space:nowrap"><b>{{ $l['data'] }}</b> {{ $l['semana'] }}</td>
      <td style="{{ $td }}">
        {{ $l['marcacoes'] }}
        @if($l['ocorrencias'])<div style="color:#616161">{!! $l['ocorrencias'] !!}</div>@endif
      </td>
      <td style="{{ $td }}{{ $num }}">{{ $hm($l['trabalhado']) }}</td>
      @if($banco)<td style="{{ $td }}{{ $num }}">{{ $hm($l['banco'], true) }}</td>@endif
    </tr>
    @endforeach
  </tbody>
</table>
<br>
<p><b>Totais do período</b></p>
<table style="width:100%;border-collapse:collapse;font-size:9pt">
  @foreach($totais as [$rotulo, $valor])
  <tr>
    <td style="{{ $td }}">{{ $rotulo }}</td>
    <td style="{{ $td }}{{ $num }}">{{ $valor }}</td>
  </tr>
  @endforeach
</table>
@if($banco)
<br>
<p><b>Banco de horas</b></p>
<table style="width:100%;border-collapse:collapse;font-size:9pt">
  <tr>
    <td style="{{ $td }}">Saldo em {{ $saldoAntes->format('d/m/Y') }}</td>
    <td style="{{ $td }}{{ $num }}">{{ $hm($banco['saldoanterior'], true, true) }}</td>
  </tr>
  <tr>
    <td style="{{ $td }}">Dias do período</td>
    <td style="{{ $td }}{{ $num }}">{{ $hm($bancoPeriodo, true, true) }}</td>
  </tr>
  @foreach($ajustes as $a)
  <tr>
    <td style="{{ $td }}">{{ $a['nome'] }}</td>
    <td style="{{ $td }}{{ $num }}">{{ $hm($a['minutos'], true, true) }}</td>
  </tr>
  @endforeach
  <tr>
    <td style="{{ $td }}"><b>Saldo em {{ $saldoAte->format('d/m/Y') }}</b></td>
    <td style="{{ $td }}{{ $num }}"><b>{{ $hm($banco['saldo'], true, true) }}</b></td>
  </tr>
</table>
@endif
<br>
<p style="color:#616161;font-size:8pt">13:30* foi lançada à mão pelo RH; <s>13:30</s> foi desconsiderada; 01:30+1 é da madrugada do dia seguinte e conta no dia. Trabalhado com a hora noturna reduzida (das 22h às 5h, 52min30s valem 1 hora). Horas em h:mm.</p>
<p>Declaro que conferi as marcações e os totais deste espelho.</p>
