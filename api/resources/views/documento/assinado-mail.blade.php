<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Documento assinado</title>
</head>
<body style="margin:0; padding:0; background:#f5f5f5;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f5;">
    <tr>
      <td align="center" style="padding:32px 16px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background:#ffffff; border-radius:8px; font-family:-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#212121;">
          <tr>
            <td style="padding:32px 32px 0;">
              <div style="font-size:13px; color:#757575;">Documento assinado</div>
              <div style="margin-top:4px; font-size:22px; font-weight:600;">{{ $documento->titulo }}</div>
            </td>
          </tr>
          <tr>
            <td style="padding:24px 32px 8px; font-size:15px; line-height:1.5;">
              <p style="margin:0 0 12px;">Olá, {{ $pessoa }}.</p>
              <p style="margin:0;">Todos assinaram e o documento foi concluído em {{ $concluido->format('d/m/Y') }}, às {{ $concluido->format('H:i') }}. A sua via segue em anexo: guarde este e-mail.</p>
            </td>
          </tr>
          <tr>
            <td style="padding:16px 32px 32px; font-size:13px; color:#757575;">
              {{ $empresa ? $empresa . ' · ' : '' }}Documento #{{ str_pad($documento->coddocumento, 8, '0', STR_PAD_LEFT) }}
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
