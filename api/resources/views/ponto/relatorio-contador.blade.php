{{-- Ponto para o contador (TASK-312, TASK-316): os totais do período por pessoa, no empregador.
     Primeiro o que se paga, depois o que se desconta. --}}
<style>
  body { font-family: dejavusanscondensed; font-size: 8pt; color: #222; }
  .titulo { font-size: 13pt; font-weight: bold; }
  .sub { color: #555; font-size: 8.5pt; margin-bottom: 4mm; }
  table { width: 100%; border-collapse: collapse; }
  th { font-size: 7pt; font-weight: normal; color: #555; text-align: center; padding: 1.5mm 0.5mm;
       border-bottom: 0.3mm solid #222; vertical-align: bottom; line-height: 1.3; }
  th.esq, td.esq { text-align: left; }
  th.grupo { text-align: center; color: #222; font-weight: bold; border-bottom: 0.2mm solid #999; }
  .sep { border-left: 0.3mm solid #999; }
  td { padding: 1.6mm 1mm; text-align: center; border-bottom: 0.2mm solid #ddd; }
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
      <th class="grupo sep" colspan="3">A descontar</th>
    </tr>
    <tr>
      <th class="esq" style="width:11mm">Código</th>
      <th class="esq">Colaborador</th>
      @foreach($percentuais as $pct)
      <th @if($loop->first) class="sep" @endif style="width:15mm">Hora extra<br>{{ $pct }}%</th>
      @endforeach
      <th @if(!$percentuais) class="sep" @endif style="width:15mm">Banco pago<br>{{ rtrim(rtrim(number_format($convencao->percentualextra, 2, '.', ''), '0'), '.') }}%</th>
      <th style="width:15mm">Adicional<br>noturno</th>
      <th style="width:21mm">Intervalo<br>indenizado 50%</th>
      <th class="sep" style="width:15mm">DSR<br>descontado</th>
      <th style="width:15mm">Horas<br>falta</th>
      <th style="width:15mm">Banco<br>descontado</th>
    </tr>
  </thead>
  <tbody>
    @forelse($linhas as $l)
    <tr>
      <td class="esq">{{ $l['codigo'] }}</td>
      <td class="esq">
        {{ mb_strimwidth($l['nome'], 0, 48, '…') }}
        @if(!empty($l['aberto']))<span class="aberto">·&nbsp;ponto&nbsp;aberto</span>@endif
      </td>
      @foreach($percentuais as $pct)
      <td @if($loop->first) class="sep" @endif>{{ $hm($l['extras'][$pct] ?? 0) }}</td>
      @endforeach
      <td @if(!$percentuais) class="sep" @endif>{{ $hm($l['bancopago']) }}</td>
      <td>{{ $hm($l['noturno']) }}</td>
      <td>{{ $hm($l['indenizacao']) }}</td>
      <td class="sep">{{ $hm($l['dsr']) }}</td>
      <td>{{ $hm($l['atrasos']) }}</td>
      <td>{{ $hm($l['bancodescontado']) }}</td>
    </tr>
    @empty
    <tr><td class="esq" colspan="{{ 8 + count($percentuais) }}">Ninguém que bate ponto nesta filial no período.</td></tr>
    @endforelse
  </tbody>
</table>

<div class="nota">
  @if(collect($linhas)->contains('aberto', true))
    <span class="aberto" style="font-size:7.5pt">Ponto aberto</span>: o RH ainda não fechou o ponto do colaborador no período, e os totais dele podem mudar.<br>
  @endif
  {{ $convencao->convencao }}: hora extra com {{ (float) $convencao->percentualextra }}%,
  domingo com {{ (float) $convencao->percentualdomingo }}% e feriado com {{ (float) $convencao->percentualferiado }}%.
  A indenização do intervalo é o tempo de almoço que faltou, com 50% (CLT art. 71, §4). Horas falta são os dias
  faltados e os turnos faltados de todos, e as horas a menos que a jornada de quem não tem banco de horas. O DSR descontado é um só por semana com falta e vale um dia de trabalho, a carga semanal ÷ 6 (Portaria MTE 2.041/2026, arts. 11 e 12). O banco pago e o descontado são os dos fechamentos do banco no período.
  @if($saldoRescisao !== null)
    <br>Rescisão em {{ $fim->format('d/m/Y') }}: saldo do banco de {{ $hm($saldoRescisao) ?: '0:00' }}.
    A sobra é paga com {{ (float) $convencao->percentualextra }}% (cl. 24 G); o saldo negativo não é descontado (cl. 24 I).
  @endif
</div>
