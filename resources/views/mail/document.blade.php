<!doctype html>
<html lang="es">
<body style="margin:0;padding:24px;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:10px;overflow:hidden">
    <tr><td style="background:#0E7490;color:#ffffff;padding:18px 24px;font-size:18px;font-weight:bold">{{ $settings->clinic_name }}</td></tr>
    <tr><td style="padding:24px;font-size:15px;line-height:1.55">
      <p style="margin:0 0 12px">Hola{{ $patientName ? ' '.$patientName : '' }}:</p>
      <p style="margin:0 0 12px">Te enviamos {{ $documentLabel }} en el archivo PDF adjunto.</p>
      @if ($note)
        <p style="margin:0 0 12px;padding:12px 14px;background:#f0f9fb;border-left:4px solid #0E7490;white-space:pre-line">{{ $note }}</p>
      @endif
      <p style="margin:0">Cualquier duda, con gusto te atendemos.</p>
    </td></tr>
    <tr><td style="padding:16px 24px;background:#f9fafb;font-size:12px;color:#6b7280">
      {{ $settings->clinic_name }}
      @if ($settings->address)<br>{{ $settings->address }}@endif
      @if ($settings->phone)<br>Tel. {{ $settings->phone }}@endif
    </td></tr>
  </table>
</body>
</html>
