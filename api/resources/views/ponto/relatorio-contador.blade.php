{{-- Ponto para o contador (TASK-312): os totais do mês por pessoa, no empregador. --}}
<style>
  body { font-family: dejavusanscondensed; font-size: 8pt; color: #222; }
  .titulo { font-size: 13pt; font-weight: bold; }
  .sub { color: #555; font-size: 8.5pt; margin-bottom: 4mm; }
  table { width: 100%; border-collapse: collapse; }
  th { font-size: 7pt; font-weight: normal; color: #555; text-align: right; padding: 1.5mm 1mm;
       border-bottom: 0.3mm solid #222; vertical-align: bottom; }
  th.esq, td.esq { text-align: left; }
  td { padding: 1.6mm 1mm; text-align: right; border-bottom: 0.2mm solid #ddd; }
  .nota { margin-top: 5mm; color: #555; font-size: 7.5pt; line-height: 1.5; }
</style>

<div class="titulo">{{ $titulo }}</div>
<div class="sub">
  {{ $filial->razao ?? $filial->filial }}@if(!empty($filial->cnpj)) · CNPJ {{ formataCnpjCpf($filial->cnpj, false) }}@endif
  · de {{ $ini->format('d/m/Y') }} a {{ $fim->format('d/m/Y') }}
  · horas em h:mm
</div>

<table>
  <thead>
    <tr>
      <th class="esq" style="width:14mm">Código</th>
      <th class="esq" style="width:70mm">Colaborador</th>
      <th style="width:17mm">Hora extra 60%</th>
      <th style="width:17mm">Hora extra 110%</th>
      <th style="width:17mm">Feriado em dobro</th>
      <th style="width:19mm">Indenização intervalo 50%</th>
      <th style="width:13mm">Faltas (dias)</th>
      <th style="width:15mm">Atrasos</th>
      <th style="width:15mm">DSR descontados</th>
      <th style="width:17mm">Adicional noturno</th>
      <th style="width:17mm">Banco pago 60%</th>
      <th style="width:19mm">Banco descontado</th>
    </tr>
  </thead>
  <tbody>
    @forelse($linhas as $l)
    <tr>
      <td class="esq">{{ $l['codigo'] }}</td>
      <td class="esq">{{ mb_strimwidth($l['nome'], 0, 48, '…') }}</td>
      <td>{{ $hm($l['extra60']) }}</td>
      <td>{{ $hm($l['extra110']) }}</td>
      <td>{{ $hm($l['dobro']) }}</td>
      <td>{{ $hm($l['indenizacao']) }}</td>
      <td>{{ $l['faltas'] ?: '' }}</td>
      <td>{{ $hm($l['atrasos']) }}</td>
      <td>{{ $l['dsr'] ?: '' }}</td>
      <td>{{ $hm($l['noturno']) }}</td>
      <td>{{ $hm($l['bancopago']) }}</td>
      <td>{{ $hm($l['bancodescontado']) }}</td>
    </tr>
    @empty
    <tr><td class="esq" colspan="12">Ninguém que bate ponto nesta filial no mês.</td></tr>
    @endforelse
  </tbody>
</table>

<div class="nota">
  Convenção Sintracom/MT × Fecomércio/MT 2025/2027: hora extra com 60%, domingo com 110% e feriado em dobro.
  A indenização do intervalo é o tempo de almoço que faltou, com 50% (CLT art. 71, §4). Atrasos são só de quem
  não tem banco de horas.
  @if($saldoRescisao !== null)
    <br>Rescisão em {{ $fim->format('d/m/Y') }}: saldo do banco no semestre de {{ $hm($saldoRescisao) ?: '0:00' }}.
    A sobra é paga com 60% (cl. 24 G); o saldo negativo não é descontado (cl. 24 I).
  @endif
</div>
