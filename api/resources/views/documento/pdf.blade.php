{{-- Documento assinado (TASK-337): o texto como foi emitido e a página de evidências; à mão, só o texto --}}
<html>
<head>
<style>
  body { font-size: 11pt; color: #212121; line-height: 1.5; }
  h1, h2, h3 { margin: 0 0 4mm 0; }
  p, div { margin: 0 0 2mm 0; }
  .evidencias { font-size: 9pt; }
  .evidencias h2 { font-size: 13pt; }
  .evidencias table, .evidencias td { font-size: 9pt; }
  .evidencias table { border-collapse: collapse; }
  .evidencias td { padding: 0; }
  .bloco { border: 1px solid #bdbdbd; padding: 3mm; margin-bottom: 4mm; }
  .nome { font-size: 11pt; font-weight: bold; }
  .cinza { color: #616161; }
  .falta { color: #e65100; font-weight: bold; }
  .cancelado { color: #c62828; font-weight: bold; font-size: 11pt; }
  .hash { font-family: monospace; font-size: 8pt; }
@if ($papel)
  /* à mão: numa página só, para fotografar o papel assinado com o celular */
  body { font-size: 9pt; line-height: 1.3; }
  p, div { margin: 0 0 1.2mm 0; }
@endif
</style>
</head>
<body>
  @if ($cancelado && !$documento->original)
    <div class="cancelado">DOCUMENTO CANCELADO</div>
  @endif

  @unless ($documento->original)
  {!! $documento->texto !!}
  @endunless

  @unless ($papel)
  <pagebreak />

  <div class="evidencias">
    <h2>Página de evidências</h2>
    <p>
      <b>{{ $documento->titulo }}</b><br>
      Documento {{ $codigo }}, emitido por {{ $empresa->pessoa }} em {{ $documento->criacao->format('d/m/Y H:i') }}.<br>
      <span class="cinza">Hash SHA-256 do {{ $documento->original ? 'PDF' : 'texto' }}:</span> <span class="hash">{{ $documento->hash }}</span>
    </p>
    @if ($cancelado)
      <p class="cancelado">
        Cancelado em {{ $documento->cancelado->format('d/m/Y H:i') }}@if ($documento->motivocancelamento): {{ $documento->motivocancelamento }}@endif
      </p>
    @endif

    @foreach ($assinaturas as $a)
      <div class="bloco">
        <div class="nome">{{ $a->nome }}</div>
        @if ($a->documento)<div class="cinza">{{ $a->documento }}</div>@endif

        @if ($a->filial)
          @if ($a->assinado)
            <div>Assinado com o certificado digital ICP-Brasil (A1) da empresa em {{ $a->assinado->format('d/m/Y H:i') }}, depois de todos.</div>
          @else
            <div class="falta">Falta assinar: a empresa assina por último, com o certificado digital.</div>
          @endif
        @elseif ($a->assinado)
          <table width="100%"><tr>
            <td width="60%" valign="top">
              <div>Assinado em {{ $a->assinado->format('d/m/Y H:i:s') }}</div>
              @if ($a->ip)<div class="cinza">IP {{ $a->ip }}</div>@endif
              @if ($a->aparelho)<div class="cinza">Aparelho: {{ $a->aparelho }}</div>@endif
              @if ($a->semelhanca !== null)
                <div>Selfie com prova de vida conferida com o rosto do cadastro (semelhança {{ number_format($a->semelhanca, 4, ',', '.') }}@if ($a->modelorosto ?? null), modelo {{ $a->modelorosto }}@endif){{ $a->foto ? ', guardada ao lado' : '' }}.</div>
              @elseif ($a->foto)
                <div>Selfie com prova de vida, guardada ao lado (sem rosto no cadastro para conferir).</div>
              @endif
              @if ($a->desenho)
                <div><img src="data:image/svg+xml;base64,{{ $a->desenho }}" style="height: 22mm" /></div>
              @endif
            </td>
            <td width="40%" valign="top" align="right">
              @if ($a->foto)
                <img src="data:image/jpeg;base64,{{ $a->foto }}" style="height: 40mm" />
              @endif
            </td>
          </tr></table>
        @else
          <div class="falta">Falta assinar.</div>
        @endif
      </div>
    @endforeach

    <p class="cinza">
      Assinatura eletrônica nos termos do art. 10, § 2º, da MP nº 2.200-2/2001.
    </p>
  </div>
  @endunless
</body>
</html>
