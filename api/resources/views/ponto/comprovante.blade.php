{{-- Comprovante de Registro de Ponto do Trabalhador, REP-P (TASK-313, Portaria 671, art. 79). --}}
<style>
  body { font-family: dejavusanscondensed; font-size: 9pt; color: #222; }
  .titulo { font-size: 12pt; font-weight: bold; text-align: center; }
  table { width: 100%; border-collapse: collapse; margin-top: 5mm; }
  td { padding: 1.6mm 0; border-bottom: 0.2mm solid #ddd; vertical-align: top; text-align: left; }
  .rot { color: #666; width: 30mm; }
  .hora { font-size: 16pt; font-weight: bold; }
  .hash { font-family: dejavusansmono; font-size: 7pt; word-break: break-all; }
  .nota { color: #666; font-size: 7pt; margin-top: 4mm; line-height: 1.4; }
</style>

<div class="titulo">Comprovante de Registro de Ponto do Trabalhador</div>

<table>
  <tr>
    <td class="rot">Data e horário</td>
    <td><span class="hora">{{ $batida->format('d/m/Y H:i') }}</span></td>
  </tr>
  <tr>
    <td class="rot">NSR</td>
    <td>{{ str_pad($b->nsr, 9, '0', STR_PAD_LEFT) }}</td>
  </tr>
  <tr>
    <td class="rot">Trabalhador</td>
    <td>{{ $b->pessoa }} · CPF {{ formataCnpjCpf($cpf, true) }}</td>
  </tr>
  <tr>
    <td class="rot">Empregador</td>
    <td>{{ $emp->razao }} · {{ $emp->tipo === '2' ? 'CPF' : 'CNPJ' }} {{ formataCnpjCpf($emp->documento, $emp->tipo === '2') }}</td>
  </tr>
  <tr>
    <td class="rot">Local</td>
    <td>{{ $emp->local }}@if($b->aparelho)<br>Dispositivo: {{ $b->aparelho }}@endif</td>
  </tr>
  <tr>
    <td class="rot">Registro no INPI</td>
    <td>{{ $inpi !== '' ? $inpi : 'em andamento' }}</td>
  </tr>
  <tr>
    <td class="rot">Código hash (SHA-256)</td>
    <td class="hash">{{ $b->hash }}</td>
  </tr>
</table>

<div class="nota">
  Registro Eletrônico de Ponto via Programa (REP-P) MGspa, Portaria MTP nº 671/2021.
  Documento assinado eletronicamente pela desenvolvedora, com certificado ICP-Brasil (PAdES).
</div>
