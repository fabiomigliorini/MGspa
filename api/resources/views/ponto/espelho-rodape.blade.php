{{-- O rodapé do espelho (TASK-373): as assinaturas do colaborador e do RH, com o ciente
     eletrônico quando já assinou, e a página. Estilo em linha: o rodapé é medido antes da
     folha de estilo do espelho entrar. A linha da assinatura é a borda da célula: borda de
     div dentro de célula o mPDF desenha só embaixo do texto. --}}
<table style="width:100%;border-collapse:collapse;font-family:dejavusanscondensed;font-size:7.5pt;color:#222">
  <tr>
    <td style="width:8%"></td>
    <td style="width:34%;height:11mm;text-align:center;vertical-align:bottom">
      @if($ciente)
      <img src="data:image/svg+xml;base64,{{ base64_encode($ciente->assinatura) }}" style="height:10mm" />
      @endif
    </td>
    <td style="width:16%"></td>
    <td style="width:34%"></td>
    <td style="width:8%"></td>
  </tr>
  <tr>
    <td></td>
    <td style="border-top:0.25mm solid #222;padding-top:1mm;text-align:center;vertical-align:top">
      {{ $col['pessoa'] }}<br>
      <span style="color:#666">colaborador</span>
      @if($ciente)
      <br><span style="color:#666;font-size:6.5pt">Assinado eletronicamente em {{ \Carbon\Carbon::parse($ciente->assinado)->format('d/m/Y H:i') }}@if(!empty($ciente->rosto)) · {{ $ciente->rosto }}@endif</span>
      @endif
    </td>
    <td></td>
    <td style="border-top:0.25mm solid #222;padding-top:1mm;text-align:center;vertical-align:top">
      Recursos Humanos<br>
      <span style="color:#666">{{ $empregador }}</span>
    </td>
    <td></td>
  </tr>
</table>
<div style="font-family:dejavusanscondensed;font-size:7pt;color:#888;text-align:right;margin-top:2mm">MGspa · página {PAGENO} de {nbpg}</div>
