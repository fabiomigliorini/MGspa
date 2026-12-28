{{-- Ponto para o contador (TASK-312, TASK-316): os totais do período por pessoa, no empregador.
     Primeiro o que se paga, depois o que se desconta. --}}
<style>
  body { font-family: dejavusanscondensed; font-size: 8pt; color: #222; }
  .titulo { font-size: 13pt; font-weight: bold; }
  .sub { color: #555; font-size: 8.5pt; margin-bottom: 4mm; }
  table { width: 100%; border-collapse: collapse; }
  th { font-size: 7pt; font-weight: normal; color: #555; text-align: right; padding: 1.5mm 1mm;
       border-bottom: 0.3mm solid #222; vertical-align: bottom; }
  th.esq, td.esq { text-align: left; }
  th.grupo { text-align: center; color: #222; font-weight: bold; border-bottom: 0.2mm solid #999; }
  .sep { border-left: 0.3mm solid #999; }
  td { padding: 1.6mm 1mm; text-align: right; border-bottom: 0.2mm solid #ddd; }
  .nota { margin-top: 5mm; color: #555; font-size: 7.5pt; line-height: 1.5; }
  .aberto { color: #e65100; font-size: 6.5pt; }
</style>

<div class="titulo">{{ $titulo }}</div>
<div class="sub">
  {{ $filial->razao ?? $filial->filial }}@if(!empty($filial->cnpj)) · {{ $filial->fisica ? 'CPF' : 'CNPJ' }} {{ formataCnpjCpf($filial->cnpj, (bool) $filial->fisica) }}@endif
  · de {{ $ini->format('d/m/Y') }} a {{ $fim->format('d/m/Y') }}
  · horas em h:mm
</div>

<table>
  <thead>
    <tr>
      <th colspan="2" style="border-bottom:none"></th>
      <th class="grupo sep" colspan="{{ count($percentuais) + 3 }}">A pagar</th>
      <th class="grupo sep" colspan="4">A descontar</th>
    </tr>
    <tr>
      <th class="esq" style="width:14mm">Código</th>
      <th class="esq" style="width:70mm">Colaborador</th>
      @foreach($percentuais as $pct)
      <th @if($loop->first) class="sep" @endif style="width:17mm">Hora extra {{ $pct }}%</th>
      @endforeach
      <th @if(!$percentuais) class="sep" @endif style="width:17mm">Banco pago {{ rtrim(rtrim(number_format($convencao->percentualextra, 2, '.', ''), '0'), '.') }}%</th>
      <th style="width:17mm">Adicional noturno</th>
      <th style="width:19mm">Indenização intervalo 50%</th>
      <th class="sep" style="width:13mm">Faltas (dias)</th>
      <th style="width:15mm">DSR descontados</th>
      <th style="width:15mm">Horas falta</th>
      <th style="width:19mm">Banco descontado</th>
    </tr>
  </thead>
  <tbody>
    @forelse($linhas as $l)
    <tr>
      <td class="esq">{{ $l['codigo'] }}</td>
      <td class="esq">
        {{ mb_strimwidth($l['nome'], 0, 48, '…') }}
        @if(!empty($l['aberto']))<span class="aberto">· ponto aberto</span>@endif
      </td>
      @foreach($percentuais as $pct)
      <td @if($loop->first) class="sep" @endif>{{ $hm($l['extras'][$pct] ?? 0) }}</td>
      @endforeach
      <td @if(!$percentuais) class="sep" @endif>{{ $hm($l['bancopago']) }}</td>
      <td>{{ $hm($l['noturno']) }}</td>
      <td>{{ $hm($l['indenizacao']) }}</td>
      <td class="sep">{{ $l['faltas'] ?: '' }}</td>
      <td>{{ $l['dsr'] ?: '' }}</td>
      <td>{{ $hm($l['atrasos']) }}</td>
      <td>{{ $hm($l['bancodescontado']) }}</td>
    </tr>
    @empty
    <tr><td class="esq" colspan="{{ 9 + count($percentuais) }}">Ninguém que bate ponto nesta filial no período.</td></tr>
    @endforelse
  </tbody>
</table>

<div class="nota">
  @if(collect($linhas)->contains('aberto', true))
    <span class="aberto" style="font-size:7.5pt">Ponto aberto</span>: o RH ainda não fechou o ponto do colaborador no período, e os totais dele podem mudar.<br>
  @endif
  {{ $convencao->convencao }}: hora extra com {{ (float) $convencao->percentualextra }}%,
  domingo com {{ (float) $convencao->percentualdomingo }}% e feriado com {{ (float) $convencao->percentualferiado }}%.
  A indenização do intervalo é o tempo de almoço que faltou, com 50% (CLT art. 71, §4). Horas falta são as horas
  a menos que a jornada de quem não tem banco de horas e os turnos faltados de todos; o dia faltado conta em Faltas. O banco pago e o descontado são os dos fechamentos do banco no período.
  @if($saldoRescisao !== null)
    <br>Rescisão em {{ $fim->format('d/m/Y') }}: saldo do banco de {{ $hm($saldoRescisao) ?: '0:00' }}.
    A sobra é paga com {{ (float) $convencao->percentualextra }}% (cl. 24 G); o saldo negativo não é descontado (cl. 24 I).
  @endif
</div>
