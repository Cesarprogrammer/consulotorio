<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Recibo {{ $folio }}</title>
<style>
  @page { margin: 28px 36px 22px; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #111; margin: 0; }
  table { border-collapse: collapse; width: 100%; }
  td { vertical-align: top; padding: 0; }
  .head { border-bottom: 2px solid #0E7490; padding-bottom: 6px; }
  .clinic-name { font-size: 15px; font-weight: bold; color: #0E7490; }
  .small { font-size: 9px; color: #444; }
  .title { text-align: right; }
  .title .t { font-size: 14px; font-weight: bold; letter-spacing: 1px; }
  .folio { color: #b91c1c; font-weight: bold; font-size: 12px; }
  .rows td { padding: 6px 0 0; }
  .lbl { color: #555; width: 120px; }
  .amount { margin-top: 12px; border: 1px solid #0E7490; border-radius: 6px; }
  .amount td { padding: 8px 10px; }
  .big { font-size: 18px; font-weight: bold; color: #0E7490; text-align: right; white-space: nowrap; }
  .words { font-size: 9.5px; }
  .sign { width: 200px; margin: 30px 0 0 auto; text-align: center; font-size: 9px; border-top: 1px solid #333; padding-top: 3px; }
  .foot { font-size: 8.5px; color: #666; text-align: center; margin-top: 10px; }
</style>
</head>
<body>
  <table class="head">
    <tr>
      <td>
        <div class="clinic-name">{{ $s->clinic_name }}</div>
        @if ($s->address)<div class="small">{{ $s->address }}</div>@endif
        <div class="small">{{ implode(' · ', array_filter([$s->phone ? 'Tel. '.$s->phone : null, $s->email])) }}</div>
      </td>
      <td class="title">
        <div class="t">RECIBO DE PAGO</div>
        <div>Folio <span class="folio">{{ $folio }}</span></div>
        <div class="small">{{ $p->paid_at->translatedFormat('j \d\e F \d\e Y') }}</div>
      </td>
    </tr>
  </table>

  <table class="rows">
    <tr><td class="lbl">Recibimos de:</td><td><strong>{{ $p->patient?->full_name ?? 'Público en general' }}</strong></td></tr>
    <tr><td class="lbl">Por concepto de:</td><td>{{ $p->concept ?: ($p->appointment?->service?->name ?? 'Servicios médicos') }}@if ($p->appointment) <span class="small">(cita del {{ $p->appointment->starts_at->translatedFormat('j \d\e F') }})</span>@endif</td></tr>
    @if ($p->appointment?->doctor)<tr><td class="lbl">Atendió:</td><td>{{ $p->appointment->doctor->name }}@if ($p->appointment->doctor->specialty) · {{ $p->appointment->doctor->specialty }}@endif</td></tr>@endif
    <tr><td class="lbl">Forma de pago:</td><td>{{ $method }}</td></tr>
  </table>

  <table class="amount">
    <tr>
      <td><div class="lbl" style="width:auto">La cantidad de:</div><div class="words">{{ $words }}</div></td>
      <td class="big">${{ number_format($p->amount, 2) }}</td>
    </tr>
  </table>

  <div class="sign">{{ $p->user?->name ?? 'Recibió' }}<br><span style="color:#666">Recibió</span></div>
  <div class="foot">Este recibo no es un comprobante fiscal (CFDI). Si necesitas factura, solicítala en el consultorio.</div>
</body>
</html>
