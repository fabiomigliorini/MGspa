{{-- Termo da LGPD do rosto (TASK-82): o texto como foi assinado e a assinatura desenhada --}}
<html>
<head>
<style>
  body { font-size: 11pt; color: #212121; line-height: 1.5; }
  h1 { font-size: 14pt; margin: 0 0 6mm 0; }
  p { margin: 0 0 4mm 0; text-align: justify; }
  .assinatura { margin-top: 6mm; text-align: center; }
  .linha { border-top: 1px solid #212121; width: 90mm; margin: 0 auto; padding-top: 1mm; font-size: 9pt; }
  .rodape { margin-top: 12mm; font-size: 8pt; color: #757575; }
  .retirado { margin-top: 4mm; font-size: 10pt; color: #c62828; font-weight: bold; }
</style>
</head>
<body>
  <h1>{{ $titulo }}</h1>
  @foreach (preg_split("/\n\s*\n/", $corpo) as $paragrafo)
    <p>{!! nl2br(e($paragrafo)) !!}</p>
  @endforeach

  <div class="assinatura">
    <img src="data:image/svg+xml;base64,{{ base64_encode($consentimento->assinatura) }}" style="height: 30mm" />
    <div class="linha">{{ $consentimento->Pessoa->pessoa }}</div>
  </div>

  @if ($consentimento->retirada)
    <div class="retirado">
      Consentimento retirado em {{ $consentimento->retirada->format('d/m/Y H:i') }}@if ($consentimento->UsuarioRetirada), por {{ $consentimento->UsuarioRetirada->usuario }}@endif.
    </div>
  @endif

  <div class="rodape">
    Versão {{ $consentimento->versao }} do termo. Assinado em {{ $consentimento->criacao->format('d/m/Y H:i') }}@if ($consentimento->usuariocriacao), no cadastro feito por {{ $consentimento->usuariocriacao }}@endif.
  </div>
</body>
</html>
