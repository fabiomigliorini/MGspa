{{-- Espelho de ponto do período (TASK-312, TASK-316, TASK-373; Portaria 671, art. 84). As
     assinaturas ficam no rodapé (espelho-rodape). --}}
<style>
  body { font-family: dejavusanscondensed; font-size: 7.5pt; color: #222; }
  table { border-collapse: collapse; }
  td { padding: 0; vertical-align: top; }
  .rot { color: #666; }
  .num { text-align: right; white-space: nowrap; }
  .titulo { font-size: 20pt; font-weight: bold; }
  .nome { font-size: 13pt; font-weight: bold; }
  .info { color: #666; padding-top: 0.6mm; }
  .caixa { border: 0.2mm solid #bbb; border-radius: 2mm; padding: 2mm 2.5mm; margin-bottom: 3mm; }
  .secao { font-size: 9pt; font-weight: bold; margin-bottom: 1mm; }
  .linha td { padding: 0.5mm 0; vertical-align: baseline; }
  th { font-weight: normal; color: #555; font-size: 6.5pt; text-align: left; padding: 0 1mm 1mm 1mm;
       border-bottom: 0.3mm solid #222; vertical-align: bottom; }
  th.num { text-align: right; }
  th.regua { padding: 0 0 0.6mm 0; }
  td.g { height: 4.9mm; padding: 0 1mm; border-bottom: 0.2mm solid #e2e2e2; vertical-align: middle; white-space: nowrap; }
  td.regua { padding: 0; }
  td.oc { padding: 0 0 0 2.5mm; font-size: 6.3pt; color: #555; white-space: normal; line-height: 1.1; }
  tr.fimsemana td.g { border-bottom: 0.35mm solid #888; }
  tr.soma td { border-top: 0.3mm solid #222; border-bottom: none; padding-top: 0.8mm; padding-bottom: 0.8mm; }
  .pq { font-size: 6.5pt; color: #555; }
  .nota { color: #666; font-size: 6.3pt; margin-top: 1.2mm; line-height: 1.35; }
  .lista td { padding: 0.55mm 0; }
  .lista td.sep { border-top: 0.2mm solid #bbb; padding: 0; height: 0.6mm; }
  .lista tr.forte td { font-weight: bold; border-top: 0.2mm solid #bbb; padding-top: 1mm; }
</style>

<table style="width:100%">
  <tr>
    <td style="vertical-align:bottom"><span class="titulo">Espelho de ponto</span></td>
    <td class="rot" style="text-align:right;vertical-align:bottom">Emitido em {{ $emissao->format('d/m/Y H:i') }}</td>
  </tr>
</table>

<table style="width:100%;margin-top:4mm">
  <tr>
    <td class="rot" style="width:18mm;padding-top:1.6mm">Empregador</td>
    <td>
      <div class="nome">{{ $empregador }}</div>
      <div class="info">
        @if(!empty($filial->cnpj)){{ $filial->fisica ? 'CPF' : 'CNPJ' }} {{ formataCnpjCpf($filial->cnpj, (bool) $filial->fisica) }}@endif
      </div>
    </td>
  </tr>
  <tr>
    <td class="rot" style="padding-top:5.1mm">Colaborador</td>
    <td style="padding-top:3.5mm">
      <div class="nome">{{ $col['pessoa'] }}</div>
      <div class="info">
        @if(!empty($cpf))CPF {{ formataCnpjCpf($cpf, true) }} · @endif
        admissão em {{ \Carbon\Carbon::parse($col['contratacao'])->format('d/m/Y') }}
        @if($col['cargo']) · {{ $col['cargo'] }}@endif
        @if($col['rescisao']) · rescisão em {{ \Carbon\Carbon::parse($col['rescisao'])->format('d/m/Y') }}@endif
      </div>
    </td>
  </tr>
</table>

<div style="height:5mm"></div>
<div style="float:left;width:142mm">
  <div class="caixa">
    <table class="linha" style="width:100%">
      <tr>
        <td class="rot" style="width:14mm">Período</td>
        <td>
          de {{ $ini->format('d/m/Y') }} a {{ $fim->format('d/m/Y') }}
          · {{ $fechado ? 'período fechado' : 'período aberto, pode mudar até o fechamento' }}
        </td>
      </tr>
      <tr>
        <td class="rot">Jornada</td>
        <td>{{ $hm((int) round($col['carga'] * 5)) }} por semana ({{ $hm((int) $col['carga']) }} por dia)</td>
      </tr>
      @if($horario)
      <tr>
        <td class="rot">Horário</td>
        <td>{{ $horario }}</td>
      </tr>
      @endif
    </table>
  </div>

  <div class="caixa" style="margin-bottom:0">
    <table style="width:100%">
      <thead>
        <tr>
          <th style="width:14mm">Dia</th>
          <th class="regua">{!! $horas !!}</th>
          <th class="num" style="width:10mm">Trab.</th>
          @if($banco)
          <th class="num" style="width:9mm">Banco</th>
          @endif
          <th style="width:{{ $larguraOcorrencias }}mm;padding-left:2.5mm">Ocorrências</th>
        </tr>
      </thead>
      <tbody>
        @foreach($linhas as $l)
        <tr @if($l['fimsemana']) class="fimsemana" @endif>
          <td class="g" style="width:14mm"><b>{{ $l['data'] }}</b> <span class="pq">{{ $l['semana'] }}</span></td>
          <td class="g regua">{!! $l['regua'] !!}</td>
          <td class="g num" style="width:10mm"><b>{{ $hm($l['trabalhado']) }}</b></td>
          @if($banco)
          <td class="g num pq" style="width:9mm">{{ $hm($l['banco'], true) }}</td>
          @endif
          <td class="g oc" style="width:{{ $larguraOcorrencias }}mm">{!! $l['ocorrencias'] !!}</td>
        </tr>
        @endforeach
        <tr class="soma">
          <td><b>Total</b></td>
          <td></td>
          <td class="num"><b>{{ $hm($trabalhado, false, true) }}</b></td>
          @if($banco)
          <td class="num pq">{{ $hm($bancoPeriodo, true, true) }}</td>
          @endif
          <td></td>
        </tr>
      </tbody>
    </table>
    <div class="nota">
      <svg xmlns="http://www.w3.org/2000/svg" width="6mm" height="2.4mm" viewBox="0 0 60 24"><rect x="0" y="0" width="60" height="24" rx="12" fill="#3a3a3a"/></svg>
      marcações, de entrada a saída &nbsp;
      <svg xmlns="http://www.w3.org/2000/svg" width="6mm" height="2.4mm" viewBox="0 0 60 24"><rect x="0" y="0" width="60" height="24" rx="12" fill="#d4d4d4"/></svg>
      horário contratual (o da escala do dia) &nbsp;
      13:30* lançada à mão pelo RH &nbsp; <s>13:30</s> desconsiderada &nbsp;
      01:30+1 madrugada do dia seguinte, conta no dia.
      Trabalhado com a hora noturna reduzida (das 22h às 5h, 52min30s valem 1 hora). Horas em h:mm.
    </div>
  </div>
</div>

<div style="float:right;width:43mm">
  <div class="caixa">
    <div class="secao">Totais do período</div>
    <table class="lista" style="width:100%">
      @foreach($totais as [$rotulo, $valor])
      <tr>
        <td class="rot">{{ $rotulo }}</td>
        <td class="num">{{ $valor }}</td>
      </tr>
      @endforeach
    </table>
  </div>

  @if($banco)
  <div class="caixa">
    <div class="secao">Banco de horas</div>
    <table class="lista" style="width:100%">
      <tr>
        <td>Saldo em {{ $saldoAntes->format('d/m') }}</td>
        <td class="num">{{ $hm($banco['saldoanterior'], true, true) }}</td>
      </tr>
      <tr><td class="sep" colspan="2"></td></tr>
      @forelse($extrato as $e)
      <tr>
        <td>{{ \Illuminate\Support\Str::limit($e['nome'], 60) }}</td>
        <td class="num" style="vertical-align:top">{{ $hm($e['minutos'], true) }}</td>
      </tr>
      @empty
      <tr><td class="rot" colspan="2">Nenhum dia mexeu no banco</td></tr>
      @endforelse
      <tr class="forte">
        <td>Saldo em {{ $saldoAte->format('d/m') }}</td>
        <td class="num">{{ $hm($banco['saldo'], true, true) }}</td>
      </tr>
    </table>
  </div>
  @endif
</div>
<div style="clear:both"></div>
