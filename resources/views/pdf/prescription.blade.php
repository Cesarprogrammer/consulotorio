<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Receta {{ $patient->full_name }}</title>
<style>
  @page { margin: 26px 34px 22px; }
  body { font-family: 'DejaVu Serif', serif; font-size: 10.5px; color: #111; margin: 0; }
  table { border-collapse: collapse; width: 100%; }
  td { vertical-align: top; padding: 0; }
  .head { border-bottom: 2px solid #0E7490; padding-bottom: 6px; }
  .doctor { font-size: 15px; font-weight: bold; color: #0E7490; }
  .clinic { text-align: right; font-size: 9px; }
  .clinic-name { font-weight: bold; font-size: 11px; }
  .lbl { color: #555; }
  .patient td { padding-top: 7px; }
  .vitals { font-size: 9px; color: #444; margin-top: 3px; }
  .allergy { margin-top: 5px; color: #b91c1c; font-weight: bold; }
  .dx { margin-top: 5px; }
  .rp { font-size: 19px; font-style: italic; font-weight: bold; color: #0E7490; margin-top: 8px; }
  ol { margin: 2px 0 0 0; padding-left: 20px; }
  li { margin-bottom: 6px; }
  .med { font-weight: bold; font-size: 11.5px; }
  .muted { color: #555; font-style: italic; }
  .block { margin-top: 6px; }
  .sign { width: 210px; margin: 26px 0 0 auto; text-align: center; font-size: 9px; border-top: 1px solid #333; padding-top: 3px; }
  .foot { font-size: 8.5px; color: #666; text-align: center; margin-top: 8px; }
</style>
</head>
<body>
  <table class="head">
    <tr>
      <td>
        <div class="doctor">{{ $doctor?->name }}</div>
        @if ($doctor?->specialty)<div>{{ $doctor->specialty }}</div>@endif
        @if ($doctor?->professional_license)<div>Céd. Prof. {{ $doctor->professional_license }}</div>@endif
      </td>
      <td class="clinic">
        <div class="clinic-name">{{ $s->clinic_name }}</div>
        @if ($s->address)<div>{{ $s->address }}</div>@endif
        <div>{{ implode(' · ', array_filter([$s->phone ? 'Tel. '.$s->phone : null, $s->email])) }}</div>
      </td>
    </tr>
  </table>

  <table class="patient">
    <tr>
      <td><span class="lbl">Paciente:</span> <strong>{{ $patient->full_name }}</strong></td>
      <td><span class="lbl">Edad:</span> {{ $patient->age !== null ? $patient->age.' años' : '—' }}</td>
      <td style="text-align:right"><span class="lbl">Fecha:</span> {{ $c->date->translatedFormat('j \d\e F \d\e Y') }}</td>
    </tr>
  </table>
  @if ($vitals)<div class="vitals">{{ $vitals }}</div>@endif
  @if ($allergies)<div class="allergy">Alergias: {{ $allergies }}</div>@endif
  @if ($showDx && $c->diagnosis)<div class="dx"><span class="lbl">Dx:</span> {{ $c->diagnosis }}</div>@endif

  <div class="rp">Rp.</div>
  @if ($c->items->count())
    <ol>
      @foreach ($c->items as $it)
        <li>
          <div class="med">{{ $it->medication }}</div>
          <div>{{ implode(', ', array_filter([$it->dose, $it->route ? 'vía '.mb_strtolower($it->route) : null, $it->frequency ? mb_strtolower($it->frequency) : null, $it->duration ? 'durante '.$it->duration : null])) }}.</div>
          @if ($it->instructions)<div class="muted">{{ $it->instructions }}</div>@endif
        </li>
      @endforeach
    </ol>
  @else
    <div class="muted">Sin medicamentos.</div>
  @endif

  @if ($c->indications)<div class="block"><span class="lbl">Indicaciones:</span> {!! nl2br(e($c->indications)) !!}</div>@endif
  @if ($c->next_visit)<div class="block"><span class="lbl">Próxima cita:</span> {{ $c->next_visit->translatedFormat('l j \d\e F') }}</div>@endif

  <div class="sign">{{ $doctor?->name }}</div>
  @if ($s->prescription_footer)<div class="foot">{{ $s->prescription_footer }}</div>@endif
</body>
</html>
